<?php

namespace App\Services\Recipes;

use App\Models\ProductVersion;
use App\Models\Recipe;
use RuntimeException;

/**
 * The recipe catalogue is the repo: resources/recipes/<slug>/manifest.json.
 * The `recipes` table row exists so instances have something to point at,
 * and it is written from the file - by the seeder in dev, by the product
 * install, and by `recipes:sync` at every deploy. Same upsert either way.
 * Each sync also stores the version's overlay documents (product_versions).
 */
class RecipeCatalog
{
    /**
     * The shelves of /products, in the order Show all stacks them. A listed
     * manifest carries at most one `category`, and the schema's enum is
     * exactly these keys (pinned by ProductCategoryTest). `label` is the
     * sidebar link and the shelf heading; `lead` is the line under it.
     */
    public const CATEGORIES = [
        'product' => [
            'label' => 'Products',
            'lead' => 'Small chat games your Twitch chat plays together. Perfect games for downtime and BRB scenes.',
        ],
        'alert' => [
            'label' => 'Alerts',
            'lead' => 'This 1-click installer just installs the basic functionality of an alert, but you will need to put in some elbow grease to make it yours. If you are looking for ready-made additions to your stream, check out the Products. Connect Ko-fi, Streamlabs, Fourthwall, Buy Me a Coffee or Throne, and every tip, order or gift lands on your stream with a sound, a spoken line and a message in chat.',
        ],
    ];

    public function __construct(
        private readonly RecipeManifestValidator $validator = new RecipeManifestValidator,
    ) {}

    /**
     * Every manifest on disk, validated, keyed by slug.
     *
     * @return array<string, array<string, mixed>>
     */
    public function all(): array
    {
        $manifests = [];

        foreach (glob(base_path('resources/recipes').'/*/manifest.json') ?: [] as $path) {
            $manifest = $this->read($path);
            $manifests[$manifest['slug']] = $manifest;
        }

        ksort($manifests);

        return $manifests;
    }

    /**
     * The manifests flagged `listed`, which is what /products shows.
     *
     * @return array<string, array<string, mixed>>
     */
    public function listed(): array
    {
        return array_filter($this->all(), fn (array $manifest) => (bool) ($manifest['listed'] ?? false));
    }

    /**
     * The product a legacy URL slug belongs to now, or null when the slug is
     * current, unknown, or was never renamed.
     *
     * Scanned rather than mapped: `url_aliases` sits in the manifest beside
     * the slug that replaced it, so a rename is one file's business and there
     * is no central table to fall out of step with the catalogue. Only ever
     * reached on a miss, so the glob costs nothing on the path people take.
     */
    public function canonicalSlugFor(string $legacy): ?string
    {
        foreach ($this->all() as $slug => $manifest) {
            if (in_array($legacy, $manifest['url_aliases'] ?? [], true)) {
                return $slug;
            }
        }

        return null;
    }

    /**
     * @return array<string, mixed>|null
     */
    public function find(string $slug): ?array
    {
        if (! preg_match('/^[a-z][a-z0-9_-]{0,49}$/', $slug)) {
            return null;
        }

        $path = RecipeInstaller::directoryFor($slug).DIRECTORY_SEPARATOR.'manifest.json';

        return is_file($path) ? $this->read($path) : null;
    }

    /**
     * The catalogue row for a manifest, written or refreshed from the file.
     * Each (slug, version) is its own row; a bumped version never overwrites
     * the old one, so an instance installed from v1 keeps describing v1.
     *
     * @param  array<string, mixed>  $manifest
     */
    public function sync(array $manifest): Recipe
    {
        return $this->syncWithReport($manifest)['recipe'];
    }

    /**
     * Every manifest on disk synced, as the deploy does (`recipes:sync`), so a
     * new version is known the moment it ships rather than at its first install.
     *
     * @return array<string, array{version: int, new: bool, documents: int}>
     */
    public function syncAll(): array
    {
        $report = [];

        foreach ($this->all() as $slug => $manifest) {
            $result = $this->syncWithReport($manifest);
            $report[$slug] = [
                'version' => $result['recipe']->version,
                'new' => $result['new'],
                'documents' => $result['documents'],
            ];
        }

        return $report;
    }

    /**
     * @param  array<string, mixed>  $manifest
     * @return array{recipe: Recipe, new: bool, documents: int}
     */
    private function syncWithReport(array $manifest): array
    {
        $recipe = $this->syncRecipe($manifest);

        return [
            'recipe' => $recipe,
            'new' => $recipe->wasRecentlyCreated,
            'documents' => $this->syncVersionDocuments($recipe, $manifest),
        ];
    }

    /**
     * The shipped overlay documents of this version, one product_versions row
     * per overlay ref. A row is rewritten when the document on disk changed:
     * an Overlabels update changes shipped source without a version bump, so
     * this follows it instead of refusing. A ref the manifest no longer names
     * loses its row. Returns how many rows were written.
     *
     * @param  array<string, mixed>  $manifest
     */
    private function syncVersionDocuments(Recipe $recipe, array $manifest): int
    {
        $written = 0;
        $refs = [];

        foreach ($manifest['installs']['overlays'] ?? [] as $overlay) {
            $path = RecipeInstaller::directoryFor($recipe->slug).DIRECTORY_SEPARATOR.basename($overlay['file']);
            $document = is_file($path) ? file_get_contents($path) : false;

            // The validator already refuses a manifest naming a missing file;
            // a hand-built manifest in a test may name none at all.
            if ($document === false) {
                continue;
            }

            $refs[] = $overlay['ref'];
            $hash = hash('sha256', $document);

            $row = ProductVersion::firstOrNew([
                'slug' => $recipe->slug,
                'version' => $recipe->version,
                'overlay_ref' => $overlay['ref'],
            ]);

            if ($row->exists && $row->source_hash === $hash && $row->file === $overlay['file'] && $row->recipe_id === $recipe->id) {
                continue;
            }

            $row->fill([
                'recipe_id' => $recipe->id,
                'file' => $overlay['file'],
                'document' => $document,
                'source_hash' => $hash,
            ])->save();
            $written++;
        }

        ProductVersion::where('slug', $recipe->slug)
            ->where('version', $recipe->version)
            ->whereNotIn('overlay_ref', $refs)
            ->delete();

        return $written;
    }

    /**
     * @param  array<string, mixed>  $manifest
     */
    private function syncRecipe(array $manifest): Recipe
    {
        return Recipe::updateOrCreate(
            [
                'slug' => $manifest['slug'],
                'version' => $manifest['version'],
            ],
            [
                'name' => $manifest['name'],
                'description' => $manifest['description'],
                'author_name' => $manifest['author']['name'],
                'author_twitch_login' => $manifest['author']['twitch_login'] ?? null,
                'icon_url' => $manifest['icon_url'] ?? null,
                'changelog' => $manifest['changelog'] ?? null,
                'min_overlabels_version' => $manifest['min_overlabels_version'] ?? 1,
                'requires_integrations' => $manifest['requires_integrations'] ?? [],
                'max_instances_per_user' => $manifest['max_instances_per_user'] ?? null,
                'manifest' => $manifest,
                'is_first_party' => true,
            ]
        );
    }

    /**
     * @return array<string, mixed>
     */
    private function read(string $path): array
    {
        $json = file_get_contents($path);
        if ($json === false) {
            throw new RuntimeException("Manifest not readable at {$path}");
        }

        // With the directory, so the overlay documents next to the manifest
        // are checked too: a choice that leaves one reading a control its
        // service never provisions fails here, not on a streamer's install.
        $result = $this->validator->validate($json, dirname($path));
        if (! $result['valid']) {
            throw new RuntimeException(
                "First-party manifest at {$path} failed validation: ".json_encode($result['errors'])
            );
        }

        return json_decode($json, true, 512, JSON_THROW_ON_ERROR);
    }
}

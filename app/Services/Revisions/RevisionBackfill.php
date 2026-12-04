<?php

namespace App\Services\Revisions;

use App\Models\OverlayControl;
use App\Models\OverlayTemplate;
use App\Models\ProductVersion;
use App\Models\RecipeInstance;
use App\Services\Recipes\RecipeCatalog;
use App\Services\Recipes\RecipeInstaller;

/**
 * Gives every overlay that has no history yet its first revision, author
 * `backfill`. Idempotent: an overlay that already has a revision is never
 * touched, so it is safe to run on every deploy.
 *
 * History from before overlay_revisions existed cannot be recovered, so this
 * is the one place `edited` is decided by comparing text: a product overlay
 * whose source or control list differs from what its version ships today,
 * filled with that install's own ingredient answers, is edited. A wrong
 * "edited" is the safe mistake: the next upgrade installs next to the
 * overlay instead of overwriting it. See docs/private/product-versioning.md,
 * section 9, step 2.
 */
class RevisionBackfill
{
    public const NOTE = 'History starts here';

    public function __construct(
        private readonly OverlayRevisions $revisions,
        private readonly RecipeCatalog $catalog,
    ) {}

    /**
     * @return array{overlays: int, edited: int}
     */
    public function run(): array
    {
        // The shipped documents the comparison needs, as the deploy writes them.
        $this->catalog->syncAll();

        $products = $this->productOverlays();
        $written = 0;
        $edited = 0;

        OverlayTemplate::query()
            ->whereDoesntHave('revisions')
            ->orderBy('id')
            ->chunkById(200, function ($templates) use ($products, &$written, &$edited): void {
                foreach ($templates as $template) {
                    $product = $products[$template->id] ?? null;
                    $isEdited = $product !== null && $this->differsFromShipped($template, $product['version'], $product['answers']);

                    $this->revisions->record($template, 'backfill', self::NOTE, $isEdited, $product['version']?->id ?? null);
                    $written++;
                    $edited += $isEdited ? 1 : 0;
                }
            });

        return ['overlays' => $written, 'edited' => $edited];
    }

    /**
     * Every overlay a product install owns, with the shipped document of the
     * install's version and its ingredient answers. A version whose document
     * is not on disk any more has no row: such an overlay counts as edited.
     *
     * @return array<int, array{version: ProductVersion|null, answers: array<string, string>}>
     */
    private function productOverlays(): array
    {
        $overlays = [];

        RecipeInstance::with('recipe')->chunkById(200, function ($instances) use (&$overlays): void {
            foreach ($instances as $instance) {
                foreach ($instance->primitive_map['overlays'] ?? [] as $ref => $templateId) {
                    $overlays[(int) $templateId] = [
                        'version' => ProductVersion::where('slug', $instance->recipe->slug)
                            ->where('version', $instance->recipe->version)
                            ->where('overlay_ref', $ref)
                            ->first(),
                        'answers' => $instance->ingredients ?? [],
                    ];
                }
            }
        });

        return $overlays;
    }

    /**
     * @param  array<string, string>  $answers
     */
    private function differsFromShipped(OverlayTemplate $template, ?ProductVersion $version, array $answers): bool
    {
        if ($version === null) {
            return true;
        }

        $shipped = RecipeInstaller::overlayFromDocument($version->document, $answers);

        foreach (OverlayRevisions::SOURCE_FIELDS as $field) {
            if ((string) ($template->getAttribute($field) ?? '') !== (string) ($shipped['fields'][$field] ?? '')) {
                return true;
            }
        }

        $actual = OverlayControl::where('overlay_template_id', $template->id)
            ->get()
            ->map(fn (OverlayControl $control) => [$control->key, $control->type, (string) $control->label])
            ->sortBy(fn (array $row) => $row[0])
            ->values()
            ->all();

        $expected = collect($shipped['controls'])
            ->map(fn (array $control) => [$control['key'], $control['type'], (string) $control['label']])
            ->sortBy(fn (array $row) => $row[0])
            ->values()
            ->all();

        return $actual !== $expected;
    }
}

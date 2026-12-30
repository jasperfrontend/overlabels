<?php

namespace App\Http\Controllers;

use App\Events\ControlValueUpdated;
use App\Events\TemplateUpdated;
use App\Models\EventTemplateMapping;
use App\Models\ExternalEvent;
use App\Models\ExternalEventTemplateMapping;
use App\Models\ExternalIntegration;
use App\Models\OverlayAccessLog;
use App\Models\OverlayTemplate;
use App\Models\Recipe;
use App\Models\RecipeInstance;
use App\Models\User;
use App\Models\UserChatPreset;
use App\Services\Alerts\AlertsOverlay;
use App\Services\BotModeratedChannels;
use App\Services\ChatArt\ChatArtProduct;
use App\Services\Ducks\DuckProduct;
use App\Services\Kits\FeaturedKits;
use App\Services\Recipes\ProductSetupNotices;
use App\Services\Recipes\ProductUpgrade;
use App\Services\Recipes\RecipeCatalog;
use App\Services\Recipes\RecipeIngredients;
use App\Services\Recipes\RecipeInstaller;
use App\Support\BunnyFonts;
use App\Support\OverlayMarkdown;
use App\Support\ProductDesigner;
use App\Support\ProductNav;
use App\Support\ProductSettings;
use App\Support\ProductSetup;
use App\Support\ServiceConnections;
use App\Support\ServiceTestGuides;
use App\Support\WelcomeFunnel;
use App\Support\WiringFacts;
use App\Support\WiringReport;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;
use Inertia\Response;
use RuntimeException;
use Symfony\Component\HttpFoundation\Response as SymfonyResponse;

/**
 * A product is a listed recipe: something a streamer installs in one click
 * and finishes setting up on its own checklist page. The catalogue is the
 * repo (RecipeCatalog); the install is RecipeInstaller; the "what is left
 * for you to do" block is the product's wiring circuit.
 *
 * Index and pitch are public - a visitor can read what a product does
 * before having an account. manage() is the install/checklist page, and is
 * authed-only: the install button on the pitch page is where the login
 * happens.
 */
class ProductController extends Controller
{
    public function __construct(
        private readonly RecipeCatalog $catalog,
        private readonly RecipeInstaller $installer,
    ) {}

    /**
     * The sidebar filter for what this account has installed. Not a manifest
     * category - it is per account and hidden from a visitor - so it lives
     * beside CATEGORIES rather than in it.
     */
    private const INSTALLED_FILTER = 'installed';

    /** How long a new version wears the "Updated" badge on its shelf card. */
    public const UPDATED_BADGE_DAYS = 28;

    /**
     * The games this account could still install: the dashboard's "Want
     * more?!" lands here. Games only, so alerts are not pitched as more
     * things for chat to do. Same rules as Installed otherwise.
     */
    private const NOT_INSTALLED_FILTER = 'not-installed';

    public function index(Request $request): Response
    {
        $user = $request->user();
        WelcomeFunnel::reachedListing($request);
        $installed = $user ? $this->installedSlugs($user) : [];

        $all = collect($this->catalog->listed())
            ->map(fn (array $manifest) => [
                'slug' => $manifest['slug'],
                'name' => $manifest['name'],
                'description' => $manifest['description'],
                'category' => $manifest['category'] ?? null,
                'requires_bot' => (bool) ($manifest['requires_bot'] ?? false),
                'hero' => $manifest['hero'] ?? null,
                'hero_alt' => $manifest['hero_alt'] ?? $manifest['name'].' on a Twitch stream',
                // The one service a product connects, for the card's icon
                // and its "Connects Ko-fi" line. A product connecting two
                // would need a second visual; none does.
                'service' => $manifest['installs']['integrations'][0] ?? null,
                'installs' => $this->installChips($manifest),
                'installed' => in_array($manifest['slug'], $installed, true),
                'updated' => self::recentlyUpdated($manifest),
            ])
            // Show all is one shelf per category in CATEGORIES order, then
            // anything uncategorised; slug order within a shelf, as before.
            ->sortBy(fn (array $product) => $this->categoryRank($product['category']), SORT_NUMERIC, false)
            ->values();

        // A category the page does not know, or Installed for a visitor, is
        // Show all: a first-timer arriving on a stale link sees the page,
        // not a 404.
        $category = $request->query('category');
        $category = is_string($category) && $this->isFilter($category, $user !== null) ? $category : null;

        $products = $all
            ->filter(fn (array $product) => match ($category) {
                null => true,
                self::INSTALLED_FILTER => $product['installed'],
                self::NOT_INSTALLED_FILTER => ! $product['installed'] && $product['category'] === 'product',
                default => $product['category'] === $category,
            })
            ->values()
            ->all();

        $shelf = $category === null ? null : $this->shelfFor($category);

        view()->share('og', [
            'title' => ($shelf ? $shelf['label'].' - ' : '').'Products - Overlabels',
            'description' => $shelf['lead'] ?? 'Everything here is free, made by Overlabels, and installed with one click. Pick something for your chat to play, or connect a service you already use so its support lands on your stream.',
            'url' => $category === null ? route('products.index') : route('products.index', ['category' => $category]),
        ]);

        // Installed is this account's shelf, not the catalogue's: it renders a
        // different set for every reader and nothing for a crawler, so it must
        // not compete with the listing for the same words. A real shelf is real
        // content and stays indexable, pointing at itself.
        if (in_array($category, [self::INSTALLED_FILTER, self::NOT_INSTALLED_FILTER], true)) {
            view()->share('robots', 'noindex, follow');
            view()->share('canonical', route('products.index'));
        } else {
            view()->share('canonical', $category === null ? route('products.index') : route('products.index', ['category' => $category]));
        }

        return Inertia::render('products/index', [
            'products' => $products,
            'categories' => $this->categories(),
            'category' => $category,
            'shelf' => $shelf,
            'installed_count' => $user ? $this->installedCount($user) : null,
            'not_installed_count' => $user ? $this->notInstalledCount($user) : null,
            // The ready-made alert kits lead the Alerts shelf, so they ride
            // along whenever that shelf is on the page.
            'featured_kits' => in_array($category, [null, 'alert'], true) ? app(FeaturedKits::class)->cards() : [],
        ]);
    }

    /**
     * The sidebar's shelves with their counts, the same on every /products
     * page: the listing filters by them, a product page marks its own.
     *
     * @return list<array{key: string, label: string, lead: string, count: int}>
     */
    private function categories(): array
    {
        $listed = collect($this->catalog->listed());

        return collect(RecipeCatalog::CATEGORIES)
            ->map(fn (array $shelf, string $key) => [
                'key' => $key,
                'label' => $shelf['label'],
                'lead' => $shelf['lead'],
                'count' => $listed->where('category', $key)->count(),
            ])
            ->values()
            ->all();
    }

    private function isFilter(string $category, bool $authed): bool
    {
        if ($category === self::INSTALLED_FILTER || $category === self::NOT_INSTALLED_FILTER) {
            return $authed;
        }

        return array_key_exists($category, RecipeCatalog::CATEGORIES);
    }

    /**
     * @return array{label: string, lead: string}
     */
    private function shelfFor(string $category): array
    {
        if ($category === self::INSTALLED_FILTER) {
            return ['label' => 'Installed', 'lead' => 'What you have installed on your Twitch stream.'];
        }

        if ($category === self::NOT_INSTALLED_FILTER) {
            return ['label' => 'Not installed', 'lead' => "There's more to discover on Overlabels! All Twitch chat games below are free to add to your stream in a few clicks."];
        }

        return RecipeCatalog::CATEGORIES[$category];
    }

    private function categoryRank(?string $category): int
    {
        $rank = array_search($category, array_keys(RecipeCatalog::CATEGORIES), true);

        return $rank === false ? count(RecipeCatalog::CATEGORIES) : $rank;
    }

    /**
     * What an install puts in the account, as card chips: one per kind, in
     * the order a streamer meets them. An alert-type overlay says "Alert",
     * since that is what the person sees on stream, and a chat command is
     * a list appender or a bot alias - both put a `!word` in chat.
     *
     * @param  array<string, mixed>  $manifest
     * @return list<string>
     */
    private function installChips(array $manifest): array
    {
        $installs = $manifest['installs'] ?? [];
        $chips = [];

        foreach ($installs['overlays'] ?? [] as $overlay) {
            $doc = OverlayMarkdown::parse(
                (string) file_get_contents(RecipeInstaller::directoryFor($manifest['slug']).DIRECTORY_SEPARATOR.basename($overlay['file']))
            );
            $chips[] = $doc['type'] === 'alert' ? 'Alert' : 'Overlay';
        }

        if (($installs['integrations'] ?? []) !== []) {
            $chips[] = 'Integration';
        }

        if (($installs['lists'] ?? []) !== []) {
            $chips[] = 'List';
        }

        if (($installs['list_appenders'] ?? []) !== [] || ($installs['bot_aliases'] ?? []) !== []) {
            $chips[] = 'Chat command';
        }

        return array_values(array_unique($chips));
    }

    /**
     * The pitch: what the product is and what it's worth having, readable by
     * a guest and by every search engine. This is the SEO-bearing page for
     * the slug now - the checklist that used to live here moved to
     * manage(), which owns nothing a logged-out visitor needs to see.
     */
    public function pitch(Request $request, string $slug): SymfonyResponse|RedirectResponse
    {
        if ($moved = $this->movedPermanently($slug, 'products.show')) {
            return $moved;
        }

        // Not an Inertia response - HelpController::show() does the same for
        // /help. An in-app <Link> still pointed at products.show hard-navigates
        // instead of trying to parse this Blade HTML as an Inertia payload.
        if ($request->header('X-Inertia')) {
            return response('', 409)->header('X-Inertia-Location', $request->fullUrl());
        }

        $manifest = $this->listedManifest($slug);
        $canonical = route('products.show', $slug);
        WelcomeFunnel::openedProduct($request, $manifest['slug']);

        // A product that declares a `pitch` gets the full sales page; the
        // donation alerts do not declare one and keep the short page.
        return response()->view(isset($manifest['pitch']) ? 'products.page' : 'products.pitch', [
            'page' => isset($manifest['pitch']) ? $this->pitchPage($manifest) : null,
            'product' => [
                'slug' => $manifest['slug'],
                'name' => $manifest['name'],
                'description' => $manifest['description'],
                'highlights' => $manifest['highlights'] ?? [],
                'hero' => $manifest['hero'] ?? null,
                'hero_alt' => $manifest['hero_alt'] ?? $manifest['name'].' on a Twitch stream',
                'version' => $manifest['version'],
                'changelog' => $manifest['changelog'] ?? [],
            ],
            'installed' => $this->installedFor($request->user(), $slug),
            'canonical' => $canonical,
            /*
             * A product IS free installable software, so SoftwareApplication is
             * the honest type: a free Offer is how schema.org says "costs
             * nothing", and it is the one thing on this page a search engine can
             * show without us claiming a rating nobody has given.
             *
             * A @graph rather than a bare node so the breadcrumb rides along in
             * the same block.
             */
            'jsonLd' => [
                '@context' => 'https://schema.org',
                '@graph' => [
                    [
                        '@type' => 'SoftwareApplication',
                        '@id' => $canonical.'#product',
                        'name' => $manifest['name'],
                        'description' => $manifest['description'],
                        'url' => $canonical,
                        'applicationCategory' => 'MultimediaApplication',
                        'operatingSystem' => 'Any',
                        'softwareVersion' => (string) $manifest['version'],
                        'isAccessibleForFree' => true,
                        'image' => url($manifest['hero'] ?? '/ogimage.jpg'),
                        'offers' => [
                            '@type' => 'Offer',
                            'price' => '0',
                            'priceCurrency' => 'EUR',
                            'availability' => 'https://schema.org/InStock',
                        ],
                        'author' => $this->publisher(),
                        'publisher' => $this->publisher(),
                    ],
                    [
                        '@type' => 'BreadcrumbList',
                        'itemListElement' => [
                            ['@type' => 'ListItem', 'position' => 1, 'name' => 'Products', 'item' => route('products.index')],
                            ['@type' => 'ListItem', 'position' => 2, 'name' => $manifest['name'], 'item' => $canonical],
                        ],
                    ],
                ],
            ],
        ]);
    }

    /**
     * The install/manage checklist: the ingredients form before install, the
     * wiring circuit and designer CTA after. Authed-only - the pitch above is
     * where a guest reads about the product.
     */
    public function manage(Request $request, string $slug): Response|RedirectResponse
    {
        if ($moved = $this->movedPermanently($slug, 'products.manage')) {
            return $moved;
        }

        $manifest = $this->listedManifest($slug);
        $user = $request->user();
        $instance = $this->instanceFor($user, $slug);

        if ($instance === null) {
            WelcomeFunnel::openedInstallPage($request, $manifest['slug']);
        }

        // Coming back to the page mid-setup is the moment to re-ask Twitch
        // about mod status rather than serve a five-minute-old answer, since
        // typing /mod overlabels is the step people leave for.
        $inSetup = $instance && ProductSetup::activeSlug($user) === $slug;
        if ($inSetup) {
            app(BotModeratedChannels::class)->forget();
        }

        $installed = $instance ? $this->installedView($instance, $slug) : null;

        // The newest version the catalogue holds (the deploy syncs it).
        $newest = $this->newestRecipe($slug);
        $latest = $newest?->manifest ?? $manifest;
        $upgradeTo = $instance && $newest && $newest->version > $instance->recipe->version ? $newest : null;

        // The page seeing nothing left is what ends the flow: the banner's
        // "Go to installed product" is just a link here.
        //
        // That moment is also the arrival, and the page is told so: it is the
        // one view that scrolls to what is left and lights it. Every road in
        // passes through here - the banner's link, an Install whose steps were
        // already satisfied, the last step finished inline on this page, the
        // Streamlabs OAuth return - and none of them can be faked by a URL or
        // replayed by a reload, because the flow it ends is gone afterwards.
        // The setup flow itself cannot carry it: by the time the shared prop
        // is computed, after this controller, it has already ended.
        $arrived = $inSetup && $installed && $installed['remaining'] === 0;
        if ($arrived) {
            ProductSetup::end($user);
        }

        return Inertia::render('products/show', [
            'product' => [
                'slug' => $manifest['slug'],
                'name' => $manifest['name'],
                'description' => $manifest['description'],
                'category' => $manifest['category'] ?? null,
                'requires_bot' => (bool) ($manifest['requires_bot'] ?? false),
                'hero' => $manifest['hero'] ?? null,
                // The questions the install asks. Integrations are handed over
                // as written, placeholders and all: the page fills them from
                // whatever is currently picked, so the list of what the click
                // gives you follows the pick. Only the first is read (the
                // header's service icon) - a product connecting two would
                // need a second visual, and none does.
                'ingredients' => RecipeIngredients::declared($manifest),
                'integrations' => $manifest['installs']['integrations'] ?? [],
                'notes' => $manifest['notes'] ?? [],
                // The "Tweak the settings" step: the product's own settings
                // page. Null when the manifest declares none.
                'settings' => ProductSettings::forInstallPage($manifest),
                'ready_message' => $manifest['ready_message'] ?? null,
                'obs_hint' => $manifest['obs_hint'] ?? null,
                // The product's designer, for the card that opens it: its fixed
                // looks with the one the overlay currently holds marked, and
                // the group titles the card's copy names. Null for a product
                // whose manifest declares no designer.
                'designer' => ProductDesigner::forProduct($manifest, $instance),
                // The version the install points at, and what the versions
                // after it changed: "You're on version 1. Version 2 is out."
                'version' => $latest['version'],
                'installed_version' => $instance?->recipe?->version,
                'newer' => array_values(array_filter(
                    $latest['changelog'] ?? [],
                    fn (array $entry) => $instance?->recipe !== null && $entry['version'] > $instance->recipe->version,
                )),
            ],
            // What Update would do, for its confirm dialog. Null when the
            // install is on the newest version.
            'upgrade' => $upgradeTo ? $this->upgradePlan($instance, $upgradeTo) : null,
            // "Back to version N", for a product with several overlays that
            // were all updated in place. A one-overlay product goes back from
            // its overlay's history.
            'back' => $instance && ($back = app(ProductUpgrade::class)->backPlan($instance)) ? ['to' => $back['to']] : null,
            'installed' => $installed,
            // The strip under the breadcrumb. Null before the install.
            'nav' => ProductNav::for($user, $manifest, $instance),
            // The chat overlay's redacted-messages setting (`!hide`), for the
            // card that points at /settings/chat. Null for every other
            // product, and before install.
            'chat_redact' => $instance && $manifest['slug'] === 'twitch-chat-overlay' ? $user->chatRedact() : null,
            'arrived' => $arrived,
            'categories' => $this->categories(),
            'installed_count' => $this->installedCount($user),
            'not_installed_count' => $this->notInstalledCount($user),
        ]);
    }

    public function install(Request $request, string $slug): RedirectResponse
    {
        $slug = $this->canonical($slug);
        $manifest = $this->listedManifest($slug);
        $user = $request->user();

        // The result is visible where the button was: the page turns into
        // its installed state. No toast on top of that.
        if ($this->instanceFor($user, $slug)) {
            return redirect()->route('products.manage', $slug);
        }

        // The answers to the product's questions, keyed by ingredient key.
        // Whether each one is a choice the recipe offers is the installer's
        // call, and its refusal lands on the page like any other.
        $ingredients = $request->validate([
            'ingredients' => ['sometimes', 'array'],
            'ingredients.*' => ['string', 'max:50'],
        ])['ingredients'] ?? [];

        $recipe = $this->catalog->sync($manifest);

        try {
            $this->installer->install($recipe, $user, RecipeInstance::instanceSlugFrom($slug), null, $ingredients);
        } catch (RuntimeException $e) {
            return redirect()->route('products.manage', $slug)->withErrors(['install' => $e->getMessage()]);
        }

        // Duck'n Quack's settings row, chat commands and VIP-scope cookie
        // (it is deliberately not a registered integration; see DuckProduct).
        if ($slug === DuckProduct::SLUG) {
            DuckProduct::installed($user);
        }

        // Chat Makes Art's settings row and command word, the same way (see ChatArtProduct).
        if ($slug === ChatArtProduct::SLUG) {
            ChatArtProduct::installed($user);
        }

        WelcomeFunnel::installed($request, $slug);

        // From here every app page carries the setup banner until the
        // product page sees nothing left, or the person says not now.
        ProductSetup::start($user, $slug);

        // No toast: the page turning green is the confirmation, and a toast
        // on top of it repeats the win next to the one step left.
        return redirect()->route('products.manage', $slug);
    }

    /**
     * One click, every designer control. Writes the preset onto the product's
     * overlay and broadcasts every control the way the Values tab does, so
     * OBS changes as the page reloads. The result is the overlay itself; no
     * toast.
     */
    public function applyPreset(Request $request, string $slug, string $preset): RedirectResponse|JsonResponse
    {
        $slug = $this->canonical($slug);

        $designer = ProductDesigner::declared($this->listedManifest($slug));
        $bundle = $designer ? ProductDesigner::preset($designer, $preset) : null;
        abort_if($bundle === null, 404);

        $user = $request->user();
        $instance = $this->instanceFor($user, $slug);
        $template = $instance ? ProductDesigner::overlayFor($designer, $instance) : null;
        abort_if($template === null || $template->owner_id !== $user->id, 404);

        foreach (ProductDesigner::applyValues($template, $bundle['values']) as $control) {
            ControlValueUpdated::dispatch(
                $template->slug,
                $control->broadcastKey(),
                $control->type,
                (string) $control->value,
                $user->twitch_id,
                null,
                null,
                null,
                false,
                null,
                true
            );
        }

        // The designer asks for JSON: it applies a preset without leaving the
        // page, because navigating would reload the preview frame and throw
        // away the chat that is in it. The values come back so the knobs move
        // to match in the same beat the overlay does.
        if ($request->wantsJson()) {
            return response()->json(['values' => $bundle['values']]);
        }

        return redirect()->route('products.manage', $slug);
    }

    /**
     * The product's designer: every knob on the left, the real overlay on the
     * right, arranged as the manifest's `designer` block says.
     *
     * The preview frame is the overlay itself, on this origin, with generated
     * chat instead of the channel's own. That is deliberate on both counts. It
     * is the real renderer, so nothing here can drift from what OBS shows; and
     * a knob writes its control through the ordinary value endpoint, whose
     * broadcast the frame is already listening on - the same broadcast that
     * reaches OBS. There is no preview pipeline to keep in step, because there
     * is no preview: it is the overlay.
     *
     * 404 for a product whose manifest declares no designer, and for an
     * account with no install: there is nothing to design until there is an
     * overlay to design.
     */
    public function design(Request $request, string $slug): Response|RedirectResponse
    {
        if ($moved = $this->movedPermanently($slug, 'products.design')) {
            return $moved;
        }

        $manifest = $this->listedManifest($slug);
        $designer = ProductDesigner::declared($manifest);
        abort_if($designer === null, 404);

        $user = $request->user();
        $instance = $this->instanceFor($user, $slug);
        $template = $instance ? ProductDesigner::overlayFor($designer, $instance) : null;
        abort_if($template === null || $template->owner_id !== $user->id, 404);

        $extras = ProductDesigner::extras($designer);

        $props = [
            'product' => ['slug' => $manifest['slug'], 'name' => $manifest['name']],
            'nav' => ProductNav::for($user, $manifest, $instance),
            'overlay' => ['id' => $template->id, 'name' => $template->name, 'slug' => $template->slug],
            'preview_url' => ProductDesigner::previewUrl($template, ProductDesigner::previewToken($user)),
            'presets' => ProductDesigner::presets($designer),
            'skins' => ProductDesigner::skins($designer),
            'skin_key' => $designer['skin_key'] ?? null,
            'groups' => ProductDesigner::groups($designer),
            'controls' => ProductDesigner::controls($designer, $template),
            // A font row is a search, not a select: its vocabulary is the
            // whole Bunny Fonts catalogue. The catalogue is 118 KB, so it is
            // fetched by the picker when it opens rather than serialised into
            // this page - these six are what the row shows until then, and
            // what it falls back to if the fetch fails.
            'suggested_fonts' => BunnyFonts::SUGGESTED,
            'fonts_url' => asset(BunnyFonts::CATALOGUE_PATH),
            // The streamer's own looks for THIS product, with their values, so
            // the page can derive which one is active the same way it does for
            // the built-in ones - by comparison, on every knob turn, nothing
            // stored.
            'saved_presets' => ProductDesigner::savedPresets($user, $slug),
            'saved_presets_max' => UserChatPreset::MAX_PER_USER,
            'extras' => $extras,
            'stage' => ProductDesigner::stage($designer),
            'scenes' => ProductDesigner::scenes($designer),
        ];

        if (in_array('sample_chat', $extras, true)) {
            $props['sample_chat_max'] = ProductDesigner::sampleChatMax($designer);
        }

        // The chat window is a foreach cap, not a control: it is "how many
        // items does this loop expand to", the same question the other four
        // caps answer, and it is written on /settings/account. The designer
        // writes the same preference through the same endpoint.
        if (in_array('chat_window', $extras, true)) {
            $props['chat_window'] = $user->foreachCaps()['chat'];
            $props['chat_window_max'] = User::FOREACH_CAP_MAX;
        }

        // Asked for explicitly, because chatFilters() is deliberately not
        // appended to a serialised User. Here for the same reason the window
        // cap is: a streamer deciding what their chat looks like should not
        // have to find a settings page to say "not the bot".
        if (in_array('chat_filters', $extras, true)) {
            $props['chat_filters'] = $user->chatFilters();
            $props['max_hidden_logins'] = User::MAX_HIDDEN_LOGINS;
        }

        return Inertia::render('products/design', $props);
    }

    /**
     * The open designer's keep-alive for its preview token: 204 when this
     * session's token got another TOKEN_LIFETIME_MINUTES, 409 when it is
     * already gone and the frame has to recover onto a fresh one. The slug is
     * only the address; the token is per session, not per product.
     */
    public function renewPreviewToken(Request $request): \Illuminate\Http\Response
    {
        return response()->noContent(ProductDesigner::renewPreviewToken($request->user()) ? 204 : 409);
    }

    public function dismissSetup(Request $request): RedirectResponse
    {
        ProductSetup::end($request->user());

        return back();
    }

    /**
     * Move the install to the newest version (docs/private/product-versioning.md,
     * section 5). Every overlay it rewrites keeps its row and slug, so OBS
     * keeps the same link; open overlays are told to reload, as after a save.
     */
    public function upgrade(Request $request, string $slug): RedirectResponse
    {
        $slug = $this->canonical($slug);
        $manifest = $this->listedManifest($slug);
        $user = $request->user();
        $instance = $this->instanceFor($user, $slug);
        $newest = $this->newestRecipe($slug);

        if (! $instance || ! $newest || $newest->version <= $instance->recipe->version) {
            return redirect()->route('products.manage', $slug);
        }

        try {
            $instance = app(ProductUpgrade::class)->upgrade($instance, $newest);
        } catch (RuntimeException $e) {
            return redirect()->route('products.manage', $slug)->withErrors(['upgrade' => $e->getMessage()]);
        }

        if ($user->twitch_id) {
            OverlayTemplate::whereIn('id', array_values($instance->primitive_map['overlays'] ?? []))
                ->pluck('slug')
                ->each(fn (string $overlaySlug) => TemplateUpdated::dispatch($overlaySlug, $user->twitch_id));
        }

        return redirect()->route('products.manage', $slug)
            ->with('success', "{$manifest['name']} is updated to version {$newest->version}.");
    }

    /** Restore every overlay's state from before the last update, and point the install back. */
    public function back(Request $request, string $slug): RedirectResponse
    {
        $slug = $this->canonical($slug);
        $manifest = $this->listedManifest($slug);
        $user = $request->user();
        $instance = $this->instanceFor($user, $slug);

        if (! $instance) {
            return redirect()->route('products.manage', $slug);
        }

        try {
            $instance = app(ProductUpgrade::class)->back($instance);
        } catch (RuntimeException $e) {
            return redirect()->route('products.manage', $slug)->withErrors(['back' => $e->getMessage()]);
        }

        if ($user->twitch_id) {
            OverlayTemplate::whereIn('id', array_values($instance->primitive_map['overlays'] ?? []))
                ->pluck('slug')
                ->each(fn (string $overlaySlug) => TemplateUpdated::dispatch($overlaySlug, $user->twitch_id));
        }

        return redirect()->route('products.manage', $slug)
            ->with('success', "{$manifest['name']} is back to version {$instance->recipe->version}.");
    }

    /**
     * What Update would do. A version whose documents are not stored (a sync
     * that has not run) offers no update rather than breaking the page.
     *
     * @return array<string, mixed>|null
     */
    private function upgradePlan(RecipeInstance $instance, Recipe $to): ?array
    {
        try {
            return app(ProductUpgrade::class)->plan($instance, $to);
        } catch (RuntimeException $e) {
            report($e);

            return null;
        }
    }

    /** The newest synced version of a product, or null when none is synced yet. */
    private function newestRecipe(string $slug): ?Recipe
    {
        return Recipe::where('slug', $slug)->orderByDesc('version')->first();
    }

    public function uninstall(Request $request, string $slug): RedirectResponse
    {
        $slug = $this->canonical($slug);
        $manifest = $this->listedManifest($slug);
        $instance = $this->instanceFor($request->user(), $slug);

        // Nothing installed is nothing to undo; the page already shows that.
        if (! $instance) {
            return redirect()->route('products.manage', $slug);
        }

        try {
            $this->installer->uninstall($instance);
        } catch (RuntimeException $e) {
            return redirect()->route('products.manage', $slug)->withErrors(['uninstall' => $e->getMessage()]);
        }

        if ($slug === DuckProduct::SLUG) {
            DuckProduct::uninstalled($request->user());
        }
        if ($slug === ChatArtProduct::SLUG) {
            ChatArtProduct::uninstalled($request->user());
        }

        if (ProductSetup::activeSlug($request->user()) === $slug) {
            ProductSetup::end($request->user());
        }

        return redirect()->route('products.manage', $slug)->with('success', $manifest['name'].' is uninstalled.');
    }

    /**
     * Everything the full product page shows beyond the manifest's own
     * `pitch` text, derived so nothing is written twice: the setup steps come
     * from requires_bot, the looks fall back to the designer's presets, two
     * questions every product shares are added after its own, and the closing
     * points at the other products that have a page like this one.
     *
     * @param  array<string, mixed>  $manifest
     * @return array<string, mixed>
     */
    private function pitchPage(array $manifest): array
    {
        $pitch = $manifest['pitch'];
        $command = preg_match('/!\w+/', $manifest['description'], $m) ? $m[0] : null;

        $steps = [[
            'title' => 'Get '.$manifest['name'],
            'body' => 'Log in with Twitch. One click puts it in your account.',
        ]];
        if ($manifest['requires_bot'] ?? false) {
            $steps[] = [
                'title' => 'Switch on the bot',
                'body' => 'One button turns on the Overlabels bot, which reads `'.$command.'` in your chat. Type `/mod overlabels` in your chat so it can reply.',
            ];
        }
        $steps[] = [
            'title' => 'Add it to OBS',
            'body' => 'Copy one link into a Browser Source. Streamlabs Desktop and any other app with a browser source work the same way.',
        ];

        $looks = $pitch['looks'] ?? array_map(
            fn (array $preset) => ['title' => $preset['label'], 'body' => $preset['blurb'] ?? ''],
            $manifest['designer']['presets'] ?? [],
        );

        $note = $pitch['plays_note'] ?? null;
        if ($note !== null) {
            $route = $note['link_route'] ?? null;
            $note['link_url'] = $route !== null && Route::has($route) ? route($route) : null;
        }

        // The three products AFTER this one, wrapping round to the start. A
        // plain take(3) gave every page the first three in alphabetical order,
        // so the products at the end of the catalogue were linked from no
        // product page at all. Rotating links every product from three others.
        $pitched = collect($this->catalog->listed())->filter(fn (array $other) => isset($other['pitch']))->values();
        $at = $pitched->search(fn (array $other) => $other['slug'] === $manifest['slug']);
        $more = $pitched->slice($at + 1)->concat($pitched->take($at))
            ->take(3)
            ->map(fn (array $other) => [
                'name' => $other['name'],
                'tagline' => $other['pitch']['tagline'],
                'url' => route('products.show', $other['slug']),
            ])
            ->values()
            ->all();

        // The three beats' label and heading. The defaults describe a product
        // chat drives with a !command; one without (Snow, the chat feed) names
        // its own in the manifest, and the jump bar takes the same label.
        $playsKicker = $pitch['plays_kicker'] ?? null;

        return [
            ...$pitch,
            'plays_kicker' => $playsKicker ?? 'What your chat does',
            'plays_nav' => $playsKicker ?? 'What chat does',
            'plays_heading' => $pitch['plays_heading'] ?? 'One command. Three things happen.',
            'plays_note' => $note,
            // An https:// link leaves the site (new tab); a site path stays.
            'links' => array_map(
                fn (array $link) => [...$link, 'external' => str_starts_with($link['url'], 'https://')],
                $pitch['links'] ?? [],
            ),
            'looks' => $looks,
            'steps' => $steps,
            'steps_word' => count($steps) === 2 ? 'two' : 'three',
            'faq' => [
                ...$pitch['faq'],
                ['q' => 'Is it really free?', 'a' => 'Yes. Overlabels has no tiers, no trial and no card to enter. Every product is free.'],
                ['q' => 'Can I remove it later?', 'a' => "Yes. One button on the product's page removes it and everything it installed."],
            ],
            'more' => $more,
            'teaser' => $this->looksTeaser($manifest),
        ];
    }

    /**
     * The three-knob designer on the Twitch Chat Overlay page: the overlay's
     * REAL stylesheet in a sandboxed preview, the designer's presets, and a
     * script (welcome/looksTeaser.ts) that changes look, accent and font size
     * the way the designer does - a class on .ol-chat and a custom property.
     *
     * Chat-only on purpose: the script builds `.ol-chat > .msg` markup, which
     * is this overlay's and no other product's. The stylesheet's only tags are
     * the `[[[c:key]]]` custom properties on .ol-chat; they are filled with the
     * first preset so the preview is a real look before any script runs, and
     * anything else left in it means the overlay changed shape - no teaser
     * then, and the page falls back to the looks as text.
     *
     * @param  array<string, mixed>  $manifest
     * @return array{css: string, fonts_url: string, skin_key: string, presets: list<array{key: string, label: string, blurb: string, values: array<string, string>}>}|null
     */
    private function looksTeaser(array $manifest): ?array
    {
        $presets = $manifest['designer']['presets'] ?? [];
        $skinKey = $manifest['designer']['skin_key'] ?? null;
        $overlay = $manifest['installs']['overlays'][0]['file'] ?? null;

        if ($manifest['slug'] !== 'twitch-chat-overlay' || $presets === [] || $skinKey === null || $overlay === null) {
            return null;
        }

        $css = OverlayMarkdown::parse(
            (string) file_get_contents(RecipeInstaller::directoryFor($manifest['slug']).DIRECTORY_SEPARATOR.basename($overlay))
        )['css'];

        $first = $presets[0]['values'];
        $css = preg_replace_callback('/\[\[\[c:(\w+)]]]/', fn (array $m) => (string) ($first[$m[1]] ?? ''), $css);

        if (str_contains($css, '[[[')) {
            return null;
        }

        // Every family a preset names, from Bunny in one request; the slug rule
        // is BunnyFonts' (family lowercased, spaces hyphenated).
        $families = collect($presets)
            ->pluck('values.font')
            ->filter()
            ->unique()
            ->map(fn (string $family) => str_replace(' ', '-', strtolower($family)).':400,700')
            ->implode('|');

        return [
            'css' => $css,
            'fonts_url' => 'https://fonts.bunny.net/css?family='.$families,
            'skin_key' => $skinKey,
            'presets' => array_map(fn (array $preset) => [
                'key' => $preset['key'],
                'label' => $preset['label'],
                'blurb' => $preset['blurb'] ?? '',
                'values' => array_map('strval', $preset['values']),
            ], $presets),
        ];
    }

    /**
     * The Organization behind every product, for the structured data above.
     * Same shape as UpdateController's, which is the only other page that
     * publishes any; a third caller is when it becomes worth extracting.
     *
     * @return array<string, mixed>
     */
    private function publisher(): array
    {
        return [
            '@type' => 'Organization',
            'name' => 'Overlabels',
            'url' => url('/'),
            'logo' => [
                '@type' => 'ImageObject',
                'url' => url('/favicon.png'),
            ],
        ];
    }

    /**
     * A 301 to where the product lives now, when $slug is one it used to live
     * at. Null when the slug is current or simply unknown, which 404s below
     * exactly as it did before.
     *
     * Only the two GET routes redirect. A search engine must be told the page
     * moved, and it must be told once, so the old URL never competes with the
     * new one for the same words.
     */
    /**
     * One of a product's extra public pages (App\Support\ProductExtras), for a
     * listed product only. Blade like the product page, for the same reason:
     * a crawler must be able to read it.
     */
    public function extra(Request $request, string $slug, string $page): SymfonyResponse
    {
        if ($request->header('X-Inertia')) {
            return response('', 409)->header('X-Inertia-Location', $request->fullUrl());
        }

        $manifest = $this->listedManifest($slug);

        return response()->view("products.extras.{$slug}.{$page}", [
            'product' => [
                'slug' => $manifest['slug'],
                'name' => $manifest['name'],
                'description' => $manifest['description'],
                'hero' => $manifest['hero'] ?? null,
            ],
            'productUrl' => route('products.show', $manifest['slug']),
            'canonical' => url("/products/{$slug}/{$page}"),
        ]);
    }

    private function movedPermanently(string $slug, string $route): ?RedirectResponse
    {
        $canonical = $this->catalog->canonicalSlugFor($slug);

        return $canonical === null ? null : redirect()->route($route, $canonical, 301);
    }

    /**
     * The current slug for one taken off a URL, which may be a slug the
     * product used to live at.
     *
     * The write actions run every lookup through this. They are form posts,
     * and a page left open across a rename would otherwise submit the old
     * slug, match no `recipes` row, read as "not installed" and build the
     * account a second copy of something it already has.
     */
    private function canonical(string $slug): string
    {
        return $this->catalog->canonicalSlugFor($slug) ?? $slug;
    }

    /**
     * @return array<string, mixed>
     */
    private function listedManifest(string $slug): array
    {
        $manifest = $this->catalog->find($slug);

        if ($manifest === null || ! ($manifest['listed'] ?? false)) {
            abort(404);
        }

        return $manifest;
    }

    /**
     * @return list<string>
     */
    /**
     * How many LISTED products the account has installed: the number the
     * sidebar's Installed link shows, and the number of cards that filter
     * lists. An instance of an unlisted recipe (the picker recipes a seeder
     * or tinker installs) is not a product and must not count.
     */
    private function installedCount(User $user): int
    {
        return count(array_intersect($this->installedSlugs($user), array_keys($this->catalog->listed())));
    }

    /** How many listed games the account has not installed: the Not installed link's count. */
    private function notInstalledCount(User $user): int
    {
        $games = collect($this->catalog->listed())->where('category', 'product')->keys()->all();

        return count(array_diff($games, $this->installedSlugs($user)));
    }

    private function installedSlugs(User $user): array
    {
        return RecipeInstance::query()
            ->where('user_id', $user->id)
            ->join('recipes', 'recipes.id', '=', 'recipe_instances.recipe_id')
            ->pluck('recipes.slug')
            ->unique()
            ->values()
            ->all();
    }

    private function instanceFor(User $user, string $slug): ?RecipeInstance
    {
        return RecipeInstance::with('recipe')
            ->where('user_id', $user->id)
            ->whereIn('recipe_id', Recipe::where('slug', $slug)->select('id'))
            ->orderByDesc('created_at')
            ->first();
    }

    /**
     * Whether the current visitor already has this product, for the pitch
     * page's CTA - "Get" vs "Manage". No wiring circuit is built here; that
     * stays on manage(), which is the only page that needs it.
     */
    private function installedFor(?User $user, string $slug): bool
    {
        return $user !== null && $this->instanceFor($user, $slug) !== null;
    }

    /**
     * The shelf card's "Updated" badge: a version after the first, shipped in
     * the last UPDATED_BADGE_DAYS days by its changelog date (never the day a
     * row was written). A first release is not an update.
     *
     * @param  array<string, mixed>  $manifest
     */
    public static function recentlyUpdated(array $manifest): bool
    {
        $latest = $manifest['changelog'][0] ?? null;

        if (! is_array($latest) || ($latest['version'] ?? 1) < 2 || ! isset($latest['date'])) {
            return false;
        }

        return Carbon::parse($latest['date'])->startOfDay()->greaterThanOrEqualTo(now()->subDays(self::UPDATED_BADGE_DAYS)->startOfDay());
    }

    /**
     * The installed product as the page shows it: its circuit, and each
     * overlay the install created with what the page needs to say about it.
     *
     * A static overlay is the thing that goes into OBS. An alert never does:
     * it fires on an event and renders inside the static overlays it targets,
     * so for one the page says what it fires on and where it shows, read live
     * from the same rows the Triggers and Targeting tabs read, and offers no
     * OBS step at all. `more_events` is what else the connected service can
     * send that the alert does not yet fire on, for the line that points at
     * the Triggers tab.
     *
     * `test_guide` is how to make the picked service send a test event, and
     * `landed` is the latest such event since the install, so the page can
     * say the alert fired rather than leave the person guessing. Both come
     * from the resolved manifest: which service this install actually
     * connected, not the placeholder the catalogue file carries.
     *
     * `services` is every donation service the product's alerts fire on,
     * each with where it stands for this person and the one thing that
     * connects it, so the page can offer the connect for all of them right
     * there rather than call itself done after the first. Read from the
     * same trigger rows as `fires_on`, so a trigger deleted on the Triggers
     * tab takes its row with it.
     *
     * @return array<string, mixed>
     */
    private function installedView(RecipeInstance $instance, string $slug): array
    {
        $report = WiringReport::build(['products' => [WiringFacts::productSubject($instance)]]);
        $circuit = collect($report)->firstWhere('key', 'products');
        $manifest = $instance->resolvedManifest();
        $services = array_values($manifest['installs']['integrations'] ?? []);

        // Every (service, event_type) pair an installed alert fires on, for
        // the "did it land" lookup below.
        $firing = [];

        $overlays = collect($instance->primitive_map['overlays'] ?? [])
            ->map(function (int $id, string $ref) use ($services, &$firing) {
                $template = OverlayTemplate::find($id);
                if (! $template) {
                    return null;
                }

                $overlay = ['ref' => $ref, 'name' => $template->name, 'slug' => $template->slug, 'id' => $template->id, 'type' => $template->type];

                if ($template->type === 'alert') {
                    $external = ExternalEventTemplateMapping::where('overlay_template_id', $template->id)
                        ->where('enabled', true)
                        ->get();

                    $overlay['fires_on'] = EventTemplateMapping::where('template_id', $template->id)
                        ->where('enabled', true)
                        ->get()
                        ->map(fn (EventTemplateMapping $m) => $m->event_type_display)
                        ->concat($external->map(fn (ExternalEventTemplateMapping $m) => ExternalEventTemplateMapping::SERVICE_EVENT_TYPES[$m->service][$m->event_type] ?? "{$m->service} {$m->event_type}"))
                        ->values()
                        ->all();
                    $overlay['targets'] = $template->targetStaticOverlays()->pluck('name')->all();

                    $more = [];
                    foreach ($services as $service) {
                        $firingTypes = $external->where('service', $service)->pluck('event_type')->all();
                        foreach (ExternalEventTemplateMapping::SERVICE_EVENT_TYPES[$service] ?? [] as $eventType => $label) {
                            if (! in_array($eventType, $firingTypes, true)) {
                                $more[] = $label;
                            }
                        }
                    }
                    $overlay['more_events'] = $more;

                    foreach ($external as $m) {
                        $firing[] = ['service' => $m->service, 'event_type' => $m->event_type];
                    }
                }

                return $overlay;
            })
            ->filter()
            ->values()
            ->all();

        // Each stage says when a real overlay link last loaded it, which is
        // the only sign the page has that it went into OBS. Alerts carry no
        // such key: they never go into OBS themselves.
        $loads = $this->lastLoaded($instance->user_id, collect($overlays)->where('type', '!=', 'alert')->pluck('slug')->all());
        $overlays = array_map(
            fn (array $overlay) => $overlay['type'] === 'alert' ? $overlay : [
                ...$overlay,
                'loaded_ago' => $loads[$overlay['slug']] ?? null,
                'size' => ProductDesigner::sourceSize($manifest, $instance, $overlay['id']),
            ],
            $overlays,
        );

        $subject = $circuit['subjects'][0] ?? null;

        $rows = ExternalIntegration::where('user_id', $instance->user_id)->get()->keyBy('service');
        $returnTo = route('products.manage', $slug, false);
        $connectable = collect($firing)
            ->pluck('service')
            ->unique()
            ->filter(fn (string $service) => ServiceConnections::has($service))
            ->map(fn (string $service) => ServiceConnections::for($service, $rows->get($service), $returnTo))
            ->values()
            ->all();

        return [
            'installed_at' => $instance->created_at->toIso8601String(),
            'subject' => $subject,
            'remaining' => (int) ($subject['missing'] ?? 0),
            'overlays' => $overlays,
            'your_overlays' => $this->yourOverlays($instance, $overlays),
            'ingredients' => $instance->ingredients ?? [],
            'services' => $connectable,
            'test_guide' => ServiceTestGuides::firstFor($services),
            'landed' => $this->landed($instance, $firing),
            'removes' => $this->installer->removals($instance),
        ];
    }

    /**
     * For a product that installs an alert and no static overlay: what the
     * OBS beat can say. The alert renders inside a static overlay in OBS
     * (AlertsOverlay): the account's Alerts overlay once OBS has loaded it,
     * every static overlay until then.
     *
     * So the beat is done when the Alerts overlay is live, and also when an
     * overlay link has served any static overlay lately (the access log is
     * the only sign of what OBS loads), because until the Alerts overlay is
     * live the alert really does show in those. Otherwise the beat asks for
     * the Alerts overlay, through `alerts_overlay` (AlertsOverlayPanel).
     * A product with a stage of its own gets an empty answer.
     *
     * @param  list<array<string, mixed>>  $overlays
     * @return array{loaded: bool, overlays: list<array{id: int, name: string, slug: string}>, alerts_overlay: ?array}
     */
    private function yourOverlays(RecipeInstance $instance, array $overlays): array
    {
        $none = ['loaded' => false, 'overlays' => [], 'alerts_overlay' => null];

        if (collect($overlays)->contains(fn (array $overlay) => $overlay['type'] !== 'alert')) {
            return $none;
        }

        $user = User::findOrFail($instance->user_id);
        $state = app(AlertsOverlay::class)->pageState($user);
        $only = fn ($template) => ['id' => $template->id, 'name' => $template->name, 'slug' => $template->slug];

        if ($state['live']) {
            return ['loaded' => true, 'overlays' => [$only($user->alertsOverlay)], 'alerts_overlay' => $state];
        }

        $served = OverlayAccessLog::query()
            ->whereIn('token_id', $this->realLinks($instance->user_id))
            ->where('accessed_at', '>=', now()->subDays(30))
            ->whereNotNull('template_slug')
            ->distinct()
            ->pluck('template_slug')
            ->all();

        $loaded = OverlayTemplate::where('owner_id', $instance->user_id)
            ->where('type', 'static')
            ->whereIn('slug', $served)
            ->orderByDesc('updated_at')
            ->get(['id', 'name', 'slug']);

        return [
            'loaded' => $loaded->isNotEmpty(),
            'overlays' => $loaded->map($only)->values()->all(),
            'alerts_overlay' => $state,
        ];
    }

    /**
     * When an overlay link last loaded each of these overlays, as the page
     * says it ("3 minutes ago"), keyed by slug. A slug no link has loaded is
     * absent.
     *
     * Only real links count: see realLinks().
     *
     * No time window: the overlays were created by this install, so any load
     * is after it, and the relative time keeps an old answer honest. The log
     * itself is pruned at 90 days, so an overlay nobody has loaded in that
     * long reads as never loaded, and the page offers Add to OBS again.
     *
     * @param  list<string>  $slugs
     * @return array<string, string>
     */
    private function lastLoaded(int $userId, array $slugs): array
    {
        if ($slugs === []) {
            return [];
        }

        return OverlayAccessLog::query()
            ->whereIn('token_id', $this->realLinks($userId))
            ->whereIn('template_slug', $slugs)
            ->groupBy('template_slug')
            ->selectRaw('template_slug, max(accessed_at) as last_at')
            ->pluck('last_at', 'template_slug')
            ->map(fn (string $at) => Carbon::parse($at)->diffForHumans(['options' => CarbonInterface::JUST_NOW]))
            ->all();
    }

    /**
     * The ids of this account's real overlay links, as a subquery: every
     * token except the designer's preview. Its frame renders the real overlay
     * through the real render path, so every time the designer is opened it
     * logs a load of the same slug, and counting that would tell someone who
     * has only ever looked at the designer that their overlay has loaded from
     * their link. `metadata.purpose` is how ProductDesigner marks it; an
     * ordinary token has no metadata at all, hence the null branch.
     */
    private function realLinks(int $userId): Builder
    {
        // Shared with the setup reminder, so a reminder never disagrees with
        // what this page says about OBS.
        return ProductSetupNotices::realLinks($userId);
    }

    /**
     * The latest event since the install that one of its alerts fires on, as
     * the sentence the finished band says: who, and how much. Null until one
     * arrives. Read from the stored event rather than remembered by the page,
     * so a reload after the test tip still says it landed.
     *
     * @param  list<array{service: string, event_type: string}>  $firing
     * @return array{from_name: string, formatted_amount: string, at: ?string}|null
     */
    private function landed(RecipeInstance $instance, array $firing): ?array
    {
        if ($firing === []) {
            return null;
        }

        $event = ExternalEvent::where('user_id', $instance->user_id)
            ->where('created_at', '>=', $instance->created_at)
            ->where(function ($query) use ($firing) {
                foreach ($firing as $pair) {
                    $query->orWhere(fn ($q) => $q->where('service', $pair['service'])->where('event_type', $pair['event_type']));
                }
            })
            ->latest()
            ->first();

        if (! $event) {
            return null;
        }

        $tags = $event->normalized_payload ?? [];

        return [
            'from_name' => (string) ($tags['event.from_name'] ?? ''),
            'formatted_amount' => (string) ($tags['event.formatted_amount'] ?? ''),
            'at' => $event->created_at?->toIso8601String(),
        ];
    }
}

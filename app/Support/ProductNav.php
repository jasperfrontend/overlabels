<?php

namespace App\Support;

use App\Models\OverlayAccessLog;
use App\Models\OverlayTemplate;
use App\Models\RecipeInstance;
use App\Models\User;
use App\Services\Alerts\AlertsOverlay;
use App\Services\Recipes\ProductSetupNotices;
use App\Services\Recipes\RecipeCatalog;

/**
 * The strip an installed product wears on every page of its own
 * (ProductNavStrip.vue): what the product is, which of its pages exist, and
 * the overlay its Add to OBS button adds. One answer for Overview, Design and
 * Settings, so the strip cannot differ between them.
 *
 * Which tabs exist is read from the manifest and the install, never from a
 * list of product names.
 */
final class ProductNav
{
    /**
     * Null when the product is not installed: there is nothing to move
     * between, and the page draws no strip.
     *
     * @return array{slug: string, name: string, category: ?string, service: ?string, tabs: list<array{key: string, label: string, url: string}>, obs: ?array{template: array{id: int, name: string, slug: string}, loaded: bool, hint: ?string}}|null
     */
    public static function forSlug(User $user, string $slug): ?array
    {
        $manifest = app(RecipeCatalog::class)->find($slug);

        return $manifest === null ? null : self::for($user, $manifest, ProductSetup::instanceFor($user, $slug));
    }

    /**
     * @param  array<string, mixed>  $manifest
     * @return array{slug: string, name: string, category: ?string, service: ?string, tabs: list<array{key: string, label: string, url: string}>, obs: ?array{template: array{id: int, name: string, slug: string}, loaded: bool, hint: ?string}}|null
     */
    public static function for(User $user, array $manifest, ?RecipeInstance $instance): ?array
    {
        if ($instance === null) {
            return null;
        }

        return [
            'slug' => $manifest['slug'],
            'name' => $manifest['name'],
            'category' => $manifest['category'] ?? null,
            // Which service's logo an alert product wears, as on its card.
            'service' => $manifest['installs']['integrations'][0] ?? null,
            'tabs' => self::tabs($user, $manifest, $instance),
            'obs' => self::obs($user, $manifest, $instance),
        ];
    }

    /**
     * Overview, then Design and Settings where the product has them. Empty
     * when Overview is all there is: one tab leads nowhere.
     *
     * @param  array<string, mixed>  $manifest
     * @return list<array{key: string, label: string, url: string}>
     */
    private static function tabs(User $user, array $manifest, RecipeInstance $instance): array
    {
        $tabs = [['key' => 'overview', 'label' => 'Overview', 'url' => route('products.manage', $manifest['slug'])]];

        // The designer 404s once its overlay is deleted, so the tab asks for
        // the overlay as well as the declaration.
        $designer = ProductDesigner::declared($manifest);
        if ($designer !== null && ProductDesigner::overlayFor($designer, $instance)?->owner_id === $user->id) {
            $tabs[] = ['key' => 'design', 'label' => 'Design', 'url' => route('products.design', $manifest['slug'])];
        }

        $settings = ProductSettings::forInstallPage($manifest)['links'][0]['url'] ?? null;
        if ($settings !== null) {
            $tabs[] = ['key' => 'settings', 'label' => 'Settings', 'url' => $settings];
        }

        return count($tabs) === 1 ? [] : $tabs;
    }

    /**
     * What Add to OBS adds: the product's own overlay, or for a product that
     * installs only an alert the account's Alerts overlay, which is where the
     * alert shows. Null when there is no such overlay (deleted, or the Alerts
     * overlay not created yet), and the strip has no button.
     *
     * `loaded` is whether a real link has served it, the same evidence the
     * Overview's OBS step goes by.
     *
     * @param  array<string, mixed>  $manifest
     * @return array{template: array{id: int, name: string, slug: string}, loaded: bool, hint: ?string}|null
     */
    private static function obs(User $user, array $manifest, RecipeInstance $instance): ?array
    {
        $overlays = OverlayTemplate::where('owner_id', $user->id)
            ->whereIn('id', array_values($instance->primitive_map['overlays'] ?? []))
            ->orderBy('id')
            ->get(['id', 'name', 'slug', 'type']);

        $stage = $overlays->firstWhere('type', '!=', 'alert');
        if ($stage !== null) {
            return [
                'template' => $stage->only(['id', 'name', 'slug']),
                'loaded' => OverlayAccessLog::whereIn('token_id', ProductSetupNotices::realLinks($user->id))
                    ->where('template_slug', $stage->slug)
                    ->exists(),
                'hint' => $manifest['obs_hint'] ?? null,
                'size' => ProductDesigner::sourceSize($manifest, $instance, $stage->id),
            ];
        }

        if ($overlays->isEmpty()) {
            return null;
        }

        $alerts = app(AlertsOverlay::class)->pageState($user);

        return $alerts['overlay'] === null ? null : [
            'template' => ['id' => $alerts['overlay']['id'], 'name' => $alerts['overlay']['name'], 'slug' => $alerts['overlay']['slug']],
            'loaded' => $alerts['live'],
            'hint' => null,
            'size' => null,
        ];
    }
}

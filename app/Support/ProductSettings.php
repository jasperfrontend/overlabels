<?php

namespace App\Support;

use App\Services\Recipes\RecipeCatalog;

/**
 * A product's own settings page, joined to its install page and its designer
 * in both directions, from the manifest's `settings` block and nothing else.
 *
 * Install page -> settings: the "Tweak the settings" step (forInstallPage).
 * Settings page -> install page and designer: the buttons at the top of the
 * settings page (backFor), found by the route name the manifest links to, so
 * a settings page needs no list of which product it belongs to.
 */
class ProductSettings
{
    /**
     * The step's lines and its buttons, the route names resolved to URLs.
     * Null when the manifest declares neither, so the page draws no step.
     *
     * @param  array<string, mixed>  $manifest
     * @return array{texts: list<string>, links: list<array{label: string, url: string}>}|null
     */
    public static function forInstallPage(array $manifest): ?array
    {
        $texts = array_values($manifest['settings']['texts'] ?? []);
        $links = array_values(array_map(fn (array $link) => [
            'label' => $link['label'],
            'url' => route($link['route']),
        ], $manifest['settings']['links'] ?? []));

        return $texts === [] && $links === [] ? null : ['texts' => $texts, 'links' => $links];
    }

    /**
     * The way back from a settings page: the product's install page, and its
     * designer when the manifest declares one. Null when no listed product
     * links to this route.
     *
     * @return array{name: string, installer: string, designer: string|null}|null
     */
    public static function backFor(string $routeName): ?array
    {
        foreach (app(RecipeCatalog::class)->listed() as $manifest) {
            $routes = array_column($manifest['settings']['links'] ?? [], 'route');
            if (! in_array($routeName, $routes, true)) {
                continue;
            }

            return [
                'name' => $manifest['name'],
                'installer' => route('products.manage', $manifest['slug']),
                'designer' => ProductDesigner::declared($manifest) !== null ? route('products.design', $manifest['slug']) : null,
            ];
        }

        return null;
    }
}

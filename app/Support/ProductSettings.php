<?php

namespace App\Support;

/**
 * A product's own settings page, from the manifest's `settings` block and
 * nothing else: the "Tweak the settings" step on the install page, and the
 * Settings tab on the product's strip (ProductNav).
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
}

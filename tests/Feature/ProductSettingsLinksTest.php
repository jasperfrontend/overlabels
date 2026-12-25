<?php

use App\Services\Recipes\RecipeCatalog;
use App\Support\ProductSettings;

/**
 * Every product with a settings page of its own links to it from the install
 * page, and the settings page finds its way back to that product's install
 * page and designer through the same manifest entry.
 */
dataset('products with settings pages', [
    'chat-makes-art' => ['chat-makes-art', 'products.settings.chat-makes-art'],
    'chat-plinko' => ['chat-plinko', 'products.settings.chat-plinko'],
    'chat-tower' => ['chat-tower', 'products.settings.chat-tower'],
    'chat-checkin' => ['chat-checkin', 'products.settings.chat-checkin'],
    'duckn-quack' => ['duckn-quack', 'products.settings.duckn-quack'],
]);

it('links the install page to the settings page and back', function (string $slug, string $route) {
    $manifest = app(RecipeCatalog::class)->find($slug);

    expect(ProductSettings::forInstallPage($manifest)['links'][0]['url'])->toBe(route($route))
        ->and(ProductSettings::backFor($route))->toBe([
            'name' => $manifest['name'],
            'installer' => route('products.manage', $slug),
            'designer' => route('products.design', $slug),
        ]);
})->with('products with settings pages');

it('gives a settings page no product links nobody declared', function () {
    expect(ProductSettings::backFor('settings.integrations.kofi.show'))->toBeNull();
});

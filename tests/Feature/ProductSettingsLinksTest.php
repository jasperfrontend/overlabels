<?php

use App\Services\Recipes\RecipeCatalog;
use App\Support\ProductSettings;

/**
 * Every product with a settings page of its own links to it from the install
 * page, and the settings page finds its way back to that product's install
 * page and designer through the same manifest entry.
 */
dataset('products with settings pages', [
    'chat-makes-art' => ['chat-makes-art', 'settings.integrations.chat-art.show'],
    'chat-plinko' => ['chat-plinko', 'settings.integrations.plinko.show'],
    'chat-tower' => ['chat-tower', 'settings.integrations.tower.show'],
    'chat-checkin' => ['chat-checkin', 'settings.integrations.checkin.show'],
    'duckn-quack' => ['duckn-quack', 'settings.integrations.ducks.show'],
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

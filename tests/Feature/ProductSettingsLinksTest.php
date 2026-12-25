<?php

use App\Services\Recipes\RecipeCatalog;
use App\Support\ProductSettings;

/**
 * Every product with a settings page of its own links to it from the install
 * page, through its manifest. The way back is the product's strip
 * (ProductNavTest).
 */
dataset('products with settings pages', [
    'chat-makes-art' => ['chat-makes-art', 'products.settings.chat-makes-art'],
    'chat-plinko' => ['chat-plinko', 'products.settings.chat-plinko'],
    'chat-tower' => ['chat-tower', 'products.settings.chat-tower'],
    'chat-checkin' => ['chat-checkin', 'products.settings.chat-checkin'],
    'duckn-quack' => ['duckn-quack', 'products.settings.duckn-quack'],
]);

it('links the install page to the settings page', function (string $slug, string $route) {
    $manifest = app(RecipeCatalog::class)->find($slug);

    expect(ProductSettings::forInstallPage($manifest)['links'][0]['url'])->toBe(route($route));
})->with('products with settings pages');

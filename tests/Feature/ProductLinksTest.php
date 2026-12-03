<?php

use App\Services\Recipes\RecipeCatalog;
use App\Services\Recipes\RecipeManifestValidator;
use App\Support\ProductExtras;
use Illuminate\Support\Facades\Route;

/**
 * A product page's "more to see" buttons (`pitch.links`) and the extra pages
 * they usually point at (App\Support\ProductExtras). One list for internal
 * and external links; the URL decides which it is.
 */

/** The duck manifest with its links replaced. Test-only. */
function catalogWithDuckLinks(array $links): void
{
    $real = app(RecipeCatalog::class);
    app()->instance(RecipeCatalog::class, new class($real, $links) extends RecipeCatalog
    {
        public function __construct(private readonly RecipeCatalog $real, private readonly array $links)
        {
            parent::__construct();
        }

        public function find(string $slug): ?array
        {
            $manifest = $this->real->find($slug);
            if ($manifest !== null && $slug === 'duckn-quack') {
                $manifest['pitch']['links'] = $this->links;
            }

            return $manifest;
        }
    });
}

it('shows a site link as a button that stays on the site', function () {
    $html = $this->get(route('products.show', 'duckn-quack'))->assertOk()->getContent();

    expect($html)->toContain('href="/products/duckn-quack/ducks"')
        ->toContain('See all 27 ducks')
        ->not->toMatch('#href="/products/duckn-quack/ducks"\s+target#');
});

it('opens an https link in a new tab and says so', function () {
    catalogWithDuckLinks([['label' => 'Play the demo', 'url' => 'https://example.org/ducks']]);

    $html = $this->get(route('products.show', 'duckn-quack'))->assertOk()->getContent();

    expect($html)->toMatch('#href="https://example\.org/ducks"\s+target="_blank" rel="noopener noreferrer"#')
        ->toContain('(opens in a new tab)');
});

it('refuses a link that is not https or site-relative, and more than three', function () {
    $manifest = app(RecipeCatalog::class)->find('duckn-quack');
    $validator = new RecipeManifestValidator;

    foreach (['http://example.org', 'javascript:alert(1)', 'example.org', '//example.org'] as $url) {
        $manifest['pitch']['links'] = [['label' => 'Demo', 'url' => $url]];
        expect($validator->validate($manifest)['valid'])->toBeFalse("{$url} was accepted");
    }

    $manifest['pitch']['links'] = array_fill(0, 4, ['label' => 'Demo', 'url' => '/products']);
    expect($validator->validate($manifest)['valid'])->toBeFalse();

    $manifest['pitch']['links'] = [['label' => 'Demo', 'url' => 'https://example.org/a b']];
    expect($validator->validate($manifest)['valid'])->toBeFalse();
});

it('serves every extra page, owned by its own route and not shadowed by another', function () {
    $extras = ProductExtras::all();
    expect(collect($extras)->pluck('path'))->toContain('/products/duckn-quack/ducks');

    foreach ($extras as $extra) {
        $route = Route::getRoutes()->match(request()->create($extra['path']));
        expect($route->getName())->toBe("products.extras.{$extra['slug']}.{$extra['page']}");
        $this->get($extra['path'])->assertOk();
    }
});

it('points every site link a product declares at a page that exists', function () {
    foreach (app(RecipeCatalog::class)->listed() as $product) {
        foreach ($product['pitch']['links'] ?? [] as $link) {
            if (str_starts_with($link['url'], '/')) {
                $this->get($link['url'])->assertOk();
            }
        }
    }
});

it('lists the extra pages in the sitemap', function () {
    $this->get('/sitemap.xml')->assertOk()->assertSee('https://overlabels.com/products/duckn-quack/ducks', false)
        ->assertSee('<loc>https://overlabels.com/ducks</loc>', false);
});

it('draws the duck gallery page with the product around it', function () {
    $this->get('/products/duckn-quack/ducks')->assertOk()
        ->assertSee('All 27 ducks.')
        ->assertSee('data-duck-gallery', false)
        ->assertSee('<link rel="canonical" href="'.url('/products/duckn-quack/ducks').'" />', false);
});

it('never turns a //host address in manifest text into a link', function () {
    $real = app(RecipeCatalog::class);
    app()->instance(RecipeCatalog::class, new class($real) extends RecipeCatalog
    {
        public function __construct(private readonly RecipeCatalog $real)
        {
            parent::__construct();
        }

        public function find(string $slug): ?array
        {
            $manifest = $this->real->find($slug);
            if ($manifest !== null && $slug === 'duckn-quack') {
                $manifest['pitch']['lede'] = 'See [elsewhere](//example.org/x) and [home](/products).';
            }

            return $manifest;
        }
    });

    $html = $this->get(route('products.show', 'duckn-quack'))->assertOk()->getContent();

    expect($html)->not->toContain('href="//example.org/x"')
        ->toContain('[elsewhere](//example.org/x)')
        ->toContain('href="/products"');
});

it('gives a product its own strip under the hero only when it has one', function () {
    $this->get(route('products.show', 'duckn-quack'))->assertOk()->assertSee('data-duck-strip', false);
    $this->get(route('products.show', 'chat-tower'))->assertOk()->assertDontSee('data-duck-strip', false);
});

<?php

use App\Support\BubbleGallery;
use App\Support\OverlayMarkdown;

/**
 * The "All bubbles" page of Chat Emote Bubbles
 * (/products/chat-emote-bubbles/bubbles). It reads the overlay's own document
 * (App\Support\BubbleGallery), so a shape added to the overlay turns up here
 * with nothing else to change, and nothing here can drift from what a
 * streamer's overlay draws.
 */
function bubbleGalleryDocument(): array
{
    return OverlayMarkdown::parse((string) file_get_contents(resource_path('recipes/chat-emote-bubbles/bubbles.md')));
}

it('draws every look and every shape the overlay offers, with its own name and hint', function () {
    $controls = collect(bubbleGalleryDocument()['controls'])->keyBy('key');
    $shapes = $controls['shape']['config']['choices'];
    $looks = array_values(array_filter($controls['look']['config']['choices'], fn (array $c) => ! in_array($c['value'], ['shape', 'plain'], true)));

    $html = $this->get('/products/chat-emote-bubbles/bubbles')->assertOk()->getContent();

    expect(substr_count($html, '<li class="pg-tile">'))->toBe(count($looks) + count($shapes));
    foreach ($looks as $look) {
        expect($html)->toContain('class="eb-stage look-'.$look['value'].'"')->toContain(e($look['hint']));
    }
    foreach ($shapes as $shape) {
        expect($html)->toContain('class="eb-stage look-shape shape-'.$shape['value'].'"')
            ->toContain('<mask id="eb-mask-'.$shape['value'].'">')
            ->toContain('mask: url(#eb-mask-'.$shape['value'].')')
            ->toContain(e($shape['label']));
    }
});

it('draws each shape with the overlay path itself', function () {
    preg_match_all('/<path id="ol-shape-([a-z]+)" (transform="[^"]+" d="[^"]+")\/>/', bubbleGalleryDocument()['html'], $paths, PREG_SET_ORDER);
    $html = $this->get('/products/chat-emote-bubbles/bubbles')->assertOk()->getContent();

    expect($paths)->not->toBeEmpty();
    foreach ($paths as [, $key, $drawing]) {
        expect($html)->toContain('<path id="eb-shape-'.$key.'" '.$drawing.'/>');
    }
});

it('carries the overlay styles with every tag filled in, and none of its screen-wide rules', function () {
    $css = BubbleGallery::build()['css'];

    expect($css)->not->toContain('[[[')
        ->toContain('.eb-grid {')
        ->toContain('--size: 96px;')
        ->toContain('--tint: #ffffff;')
        ->toContain('.look-bubble .skin::before')
        ->toContain('.shape-crown {')
        ->toContain('@keyframes ol-sway')
        // Moving bubbles across a screen is the overlay's business, not a tile's.
        ->not->toContain('html, body')
        ->not->toContain('position: fixed')
        ->not->toContain('.bubble')
        ->not->toContain('.dir-')
        ->not->toContain('.popping');
});

it('is linked from the product page as All bubbles', function () {
    $this->get(route('products.show', 'chat-emote-bubbles'))->assertOk()
        ->assertSee('href="/products/chat-emote-bubbles/bubbles"', false)
        ->assertSee('All bubbles');
});

it('frames the page like every product gallery, with its canonical address', function () {
    $this->get('/products/chat-emote-bubbles/bubbles')->assertOk()
        ->assertSee('data-bubble-gallery', false)
        ->assertSee('data-bubble-size="96" aria-pressed="true"', false)
        ->assertSee('<link rel="canonical" href="'.url('/products/chat-emote-bubbles/bubbles').'" />', false);
});

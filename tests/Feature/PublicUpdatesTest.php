<?php

use App\Models\Update;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

function makeUpdate(array $attributes = []): Update
{
    return Update::create(array_merge([
        'title' => 'Overlabels development highlights July 2026',
        'body' => 'Here is what shipped.',
        'excerpt' => 'A month of shipping.',
        'published_at' => now()->subDay(),
    ], $attributes));
}

it('lets a guest read the updates index', function () {
    makeUpdate();

    $this->get('/updates')
        ->assertOk()
        ->assertViewIs('updates.index')
        ->assertSee('Overlabels development highlights July 2026');
});

it('lets a guest read a single update', function () {
    $update = makeUpdate();

    $this->get("/updates/{$update->slug}")
        ->assertOk()
        ->assertViewIs('updates.show')
        ->assertSee('Overlabels development highlights July 2026');
});

it('hides future-dated posts from guests', function () {
    $scheduled = makeUpdate([
        'title' => 'Not out yet',
        'published_at' => now()->addWeek(),
    ]);

    $this->get("/updates/{$scheduled->slug}")->assertNotFound();
    $this->get('/updates')->assertOk()->assertDontSee('Not out yet');
});

// The point of moving off Inertia: a crawler runs no JavaScript, and the post
// used to reach it as an empty shell with the body in a JSON prop.
it('serves the post body as html in the response itself', function () {
    $update = makeUpdate([
        'body' => "## What shipped\n\nA **bold** claim and a [link](https://example.com).\n\n- one\n- two\n",
    ]);

    $html = $this->get("/updates/{$update->slug}")->assertOk()->getContent();

    expect($html)
        ->toContain('<h2>What shipped</h2>')
        ->toContain('<strong>bold</strong>')
        ->toContain('<a href="https://example.com">link</a>')
        ->toContain('<li>one</li>')
        ->not->toContain('data-page=');
});

it('keeps hand-written html in a post, as the browser renderer did', function () {
    $update = makeUpdate(['body' => "<div class=\"text-cyan-400\">Hi</div>\n"]);

    $this->get("/updates/{$update->slug}")
        ->assertOk()
        ->assertSee('<div class="text-cyan-400">Hi</div>', false);
});

it('scopes the post\'s compiled css to the post', function () {
    $update = makeUpdate(['compiled_css' => '.hidden{display:none}']);

    $this->get("/updates/{$update->slug}")
        ->assertOk()
        ->assertSee("<style>@scope (#updates-post) {\n.hidden{display:none}\n}</style>", false);
});

it('sends an in-app Inertia visit for a hard reload instead of html', function () {
    $update = makeUpdate();

    foreach (['/updates', "/updates/{$update->slug}"] as $url) {
        $this->get($url, ['X-Inertia' => 'true'])
            ->assertStatus(409)
            ->assertHeader('X-Inertia-Location', url($url));
    }
});

it('features the newest post on the plain listing only', function () {
    makeUpdate(['title' => 'Older post', 'published_at' => now()->subDays(3)]);
    makeUpdate(['title' => 'Newest post', 'published_at' => now()->subDay()]);

    $listing = $this->get('/updates')->assertOk();

    expect($listing->viewData('featured')['title'])->toBe('Newest post')
        ->and(collect($listing->viewData('cards'))->pluck('title')->all())->toBe(['Older post']);

    $search = $this->get('/updates?search=post')->assertOk();

    expect($search->viewData('featured'))->toBeNull()
        ->and($search->viewData('cards'))->toHaveCount(2);
});

it('filters by tag and leaves the whatsnew plumbing tag out of the topics', function () {
    makeUpdate(['title' => 'Bot news', 'tags' => ['whatsnew', 'bot']]);
    makeUpdate(['title' => 'Alert news', 'tags' => ['alerts']]);

    $response = $this->get('/updates?tag=bot')->assertOk();

    expect($response->viewData('allTags'))->toBe(['alerts', 'bot'])
        ->and(collect($response->viewData('cards'))->pluck('title')->all())->toBe(['Bot news']);
});

it('offers other posts at the end of a post, never the post itself', function () {
    $current = makeUpdate(['title' => 'Current post']);
    makeUpdate(['title' => 'Another post', 'published_at' => now()->subDays(2)]);

    $more = $this->get("/updates/{$current->slug}")->assertOk()->viewData('more');

    expect(collect($more)->pluck('title')->all())->toBe(['Another post']);
});

it('links Updates from the site navbar', function () {
    $this->get('/about')
        ->assertOk()
        ->assertSee('href="'.route('updates.index').'"', false)
        ->assertSee('>Updates</a>', false);
});

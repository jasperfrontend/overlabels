<?php

use App\Models\ImageUpload;
use App\Models\Update;
use App\Models\User;
use App\Services\ImageUploadService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

uses(DatabaseTransactions::class);

// A post's one optional featured image: the same upload as template
// screenshots and kit thumbnails, saved on the post.

beforeEach(fn () => Storage::fake('images'));

function featuredUser(string $role = 'admin'): User
{
    return User::factory()->create(['twitch_id' => (string) fake()->unique()->randomNumber(9), 'role' => $role]);
}

function featuredUpload(User $admin): ImageUpload
{
    return app(ImageUploadService::class)->upload(
        UploadedFile::fake()->image('hero.png', 1600, 900),
        $admin,
        ImageUpload::KIND_UPDATE_FEATURED,
    );
}

function featuredForm(array $overrides = []): array
{
    return [
        'title' => 'A post with a picture',
        'excerpt' => 'Short.',
        'body' => 'The body.',
        'published_at' => now()->subHour()->toIso8601String(),
        ...$overrides,
    ];
}

test('an admin uploads a featured image and gets a webp back', function () {
    $url = $this->actingAs(featuredUser())->post('/images/upload', [
        'image' => UploadedFile::fake()->image('hero.png', 1600, 1200),
        'kind' => ImageUpload::KIND_UPDATE_FEATURED,
    ], ['Accept' => 'application/json'])->assertOk()->json('url');

    $upload = ImageUpload::where('url', $url)->sole();

    expect($upload->path)->toStartWith('updates/featured/')->toEndWith('.webp')
        ->and($upload->width / $upload->height)->toEqualWithDelta(16 / 9, 0.01);
    Storage::disk('images')->assertExists($upload->path);
});

test('nobody else can upload one', function () {
    $this->actingAs(featuredUser('user'))->post('/images/upload', [
        'image' => UploadedFile::fake()->image('hero.png', 1600, 900),
        'kind' => ImageUpload::KIND_UPDATE_FEATURED,
    ], ['Accept' => 'application/json'])->assertUnprocessable()->assertJsonValidationErrors('kind');

    expect(Storage::disk('images')->allFiles())->toBe([]);
});

test('publishing claims the image and shows it on the post and on /updates', function () {
    $admin = featuredUser();
    $upload = featuredUpload($admin);

    $this->actingAs($admin)->post(route('admin.updates.store'), featuredForm(['featured_image' => $upload->url]))
        ->assertSessionHasNoErrors();

    $update = Update::where('featured_image', $upload->url)->sole();

    expect($upload->fresh()->claimed_at)->not->toBeNull();
    $this->get(route('updates.show', $update->slug))->assertOk()->assertSee('src="'.$upload->url.'"', false);
    $this->get(route('updates.index', ['search' => $update->title]))->assertOk()->assertSee('src="'.$upload->url.'"', false);
});

test('the featured image is the link preview image', function () {
    $upload = featuredUpload(featuredUser());
    $update = Update::create(featuredForm(['slug' => 'featured-og-post', 'featured_image' => $upload->url]));

    $this->get(route('updates.show', $update->slug))->assertOk()
        ->assertSee('<meta property="og:image" content="'.$upload->url.'" />', false)
        ->assertSee('<meta name="twitter:image" content="'.$upload->url.'" />', false)
        ->assertSee('<meta property="og:image:width" content="'.$upload->width.'" />', false)
        ->assertSee('<meta property="og:image:height" content="'.$upload->height.'" />', false)
        ->assertSee('<meta property="og:image:type" content="image/webp" />', false)
        ->assertSee('"image":["'.$upload->url.'"]', false);
});

test('a post without one renders no image', function () {
    $this->actingAs(featuredUser())->post(route('admin.updates.store'), featuredForm())->assertSessionHasNoErrors();

    $update = Update::where('title', 'A post with a picture')->latest('id')->first();

    expect($update->featured_image)->toBeNull();
    $this->get(route('updates.show', $update->slug))->assertOk()->assertDontSee('fetchpriority', false);
});

test('replacing or removing the image deletes the old file, saving it unchanged does not', function () {
    $admin = featuredUser();
    $first = featuredUpload($admin);
    $second = featuredUpload($admin);
    $update = Update::create(featuredForm(['featured_image' => $first->url]));
    $save = fn (?string $url) => $this->actingAs($admin)
        ->put(route('admin.updates.update', $update), featuredForm(['featured_image' => $url]))
        ->assertSessionHasNoErrors();

    $save($first->url);
    Storage::disk('images')->assertExists($first->path);

    $save($second->url);
    Storage::disk('images')->assertMissing($first->path);
    Storage::disk('images')->assertExists($second->path);

    $save(null);
    Storage::disk('images')->assertMissing($second->path);
    expect($update->fresh()->featured_image)->toBeNull();
});

test('deleting a post deletes its image, unless another post still uses it', function () {
    $admin = featuredUser();
    $upload = featuredUpload($admin);
    $one = Update::create(featuredForm(['featured_image' => $upload->url]));
    $two = Update::create(featuredForm(['featured_image' => $upload->url]));

    $this->actingAs($admin)->delete(route('admin.updates.destroy', $one));
    Storage::disk('images')->assertExists($upload->path);

    $this->actingAs($admin)->delete(route('admin.updates.destroy', $two));
    Storage::disk('images')->assertMissing($upload->path);
});

test('the preview shows the image before anything is saved', function () {
    $admin = featuredUser();
    $upload = featuredUpload($admin);

    $url = $this->actingAs($admin)
        ->postJson(route('admin.updates.preview.store'), featuredForm(['featured_image' => $upload->url]))
        ->assertOk()->json('url');

    $this->actingAs($admin)->get($url)->assertOk()->assertSee('src="'.$upload->url.'"', false);
});

test('an unsaved featured image outlives the half hour other uploads get', function () {
    $admin = featuredUser();
    $featured = featuredUpload($admin);
    $screenshot = app(ImageUploadService::class)->upload(
        UploadedFile::fake()->image('shot.png', 1280, 720), $admin, ImageUpload::KIND_TEMPLATE_SCREENSHOT,
    );
    $orphans = fn () => ImageUpload::orphaned()->whereKey([$featured->id, $screenshot->id])->pluck('id')->all();

    $this->travel(2)->hours();
    expect($orphans())->toBe([$screenshot->id]);

    $this->travel(8)->days();
    expect($orphans())->toEqualCanonicalizing([$featured->id, $screenshot->id]);

    $featured->update(['claimed_at' => now()]);
    expect($orphans())->toBe([$screenshot->id]);
});

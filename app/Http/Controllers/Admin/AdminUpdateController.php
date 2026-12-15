<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Controllers\UpdateController;
use App\Jobs\SendNotifications;
use App\Models\Update;
use App\Models\User;
use App\Notifications\NotificationKinds;
use App\Notifications\NotificationPayload;
use App\Services\AdminAuditService;
use App\Services\ImageUploadService;
use App\Support\AdminTable\AdminTable;
use App\Support\AdminTable\Column;
use App\Support\Frontmatter;
use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\Response as HttpResponse;

class AdminUpdateController extends Controller
{
    private const string PREVIEW_CACHE_PREFIX = 'admin:update-preview:';

    public const int PREVIEW_TTL_SECONDS = 3600;

    public function __construct(
        private readonly AdminAuditService $audit,
        private readonly ImageUploadService $images,
    ) {}

    public function index(Request $request): Response
    {
        return Inertia::render('admin/updates/index', AdminTable::for(Update::query())
            ->columns([
                Column::text('title', 'Title')->searchable()->sortable(),
                Column::text('tags', 'Tags'),
                Column::date('published_at', 'Published')->sortable(),
            ])
            ->alsoSearch('slug')
            ->searchPlaceholder('Title or slug')
            ->defaultSort('published_at')
            ->project(fn (Update $u) => [
                'id' => $u->id,
                'title' => $u->title,
                'slug' => $u->slug,
                'tags' => $u->tags ?? [],
                'published_at' => $u->published_at?->toIso8601String(),
            ])
            ->resolve($request));
    }

    public function create(): Response
    {
        return Inertia::render('admin/updates/edit', [
            'update' => null,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $this->validated($request);
        $notify = $request->validate(['notify_users' => 'boolean'])['notify_users'] ?? false;

        // A post dated in the future is invisible until then, so a
        // notification now would link to a page that is not there.
        if ($notify && isset($data['published_at']) && Carbon::parse($data['published_at'])->isFuture()) {
            throw ValidationException::withMessages([
                'notify_users' => 'This post is dated in the future, so nobody could open it yet. Notify only when it is published now.',
            ]);
        }

        $update = Update::create([
            'title' => $data['title'],
            'slug' => Update::makeUniqueSlug(($data['slug'] ?? '') ?: $data['title']),
            'tags' => $this->normalizeTags($data['tags'] ?? null),
            'excerpt' => $data['excerpt'] ?? null,
            'body' => $data['body'],
            'compiled_css' => $data['compiled_css'] ?? null,
            'featured_image' => $data['featured_image'] ?? null,
            'published_at' => $data['published_at'] ?? now(),
        ]);

        $this->images->claim($update->featured_image);

        $notified = $notify ? $this->notifyUsers($update) : null;

        $this->audit->log($request->user(), 'update.created', 'Update', $update->id, [
            'slug' => $update->slug,
            'title' => $update->title,
            ...($notified !== null ? ['notified' => $notified] : []),
        ], $request);

        return redirect()
            ->route('admin.updates.edit', $update->id)
            ->with('message', $notified !== null ? 'Update published, and on its way to '.$notified.' accounts.' : 'Update published.');
    }

    /**
     * Park the form as it stands for an hour, under a random key, and hand
     * back the link that shows it. Nothing reaches the updates table, nobody
     * is notified, and the link is admin-only like every route in this file.
     * Sending the key back reuses it, so a preview tab left open shows the
     * newest version on reload.
     */
    public function storePreview(Request $request): JsonResponse
    {
        $data = $request->validate([
            'key' => ['nullable', 'string', 'regex:/^[A-Za-z0-9]{40}$/'],
            'title' => 'nullable|string|max:255',
            'slug' => 'nullable|string|max:255',
            'tags' => 'nullable|array',
            'tags.*' => 'string|max:64',
            'excerpt' => 'nullable|string',
            'body' => 'nullable|string',
            'compiled_css' => 'nullable|string',
            'featured_image' => 'nullable|url:http,https|max:2048',
            'published_at' => 'nullable|date',
        ]);

        $key = $data['key'] ?? Str::random(40);

        Cache::put(self::PREVIEW_CACHE_PREFIX.$key, Arr::except($data, ['key']), now()->addSeconds(self::PREVIEW_TTL_SECONDS));

        return response()->json([
            'key' => $key,
            'url' => route('admin.updates.preview', $key),
        ]);
    }

    /**
     * The parked form, drawn by the public post page on an unsaved model.
     */
    public function showPreview(Request $request, string $key): HttpResponse
    {
        $data = Cache::get(self::PREVIEW_CACHE_PREFIX.$key);

        abort_if(! is_array($data), 404);

        $title = ($data['title'] ?? '') !== '' ? $data['title'] : 'Untitled post';

        $update = new Update([
            'title' => $title,
            'slug' => ($data['slug'] ?? '') ?: Str::slug($title),
            'tags' => $this->normalizeTags($data['tags'] ?? null),
            'excerpt' => $data['excerpt'] ?? null,
            'body' => $data['body'] ?? '',
            'compiled_css' => $data['compiled_css'] ?? null,
            'featured_image' => $data['featured_image'] ?? null,
            'published_at' => $data['published_at'] ?? now(),
        ]);

        // Drawn by the public post template, so the preview is the real page.
        // An admin opens it in a new tab from the form, never with Inertia.
        return response()->view('updates.show', [
            ...UpdateController::postView($update),
            'metaTitle' => "Preview: {$title} - Overlabels",
            'metaDescription' => $update->plainExcerpt(),
            'canonical' => route('admin.updates.preview', $key),
            'robots' => 'noindex, nofollow',
            'more' => [],
            'preview' => true,
        ])->header('X-Robots-Tag', 'noindex, nofollow');
    }

    public function edit(Update $update): Response
    {
        return Inertia::render('admin/updates/edit', [
            'update' => $update,
        ]);
    }

    public function update(Request $request, Update $update): RedirectResponse
    {
        $data = $this->validated($request, $update->id);

        $newSlug = ($data['slug'] ?? '') ?: $update->slug;
        if ($newSlug !== $update->slug) {
            $newSlug = Update::makeUniqueSlug($newSlug, $update->id);
        }

        $oldImage = $update->featured_image;

        $update->update([
            'title' => $data['title'],
            'slug' => $newSlug,
            'tags' => $this->normalizeTags($data['tags'] ?? null),
            'excerpt' => $data['excerpt'] ?? null,
            'body' => $data['body'],
            'compiled_css' => $data['compiled_css'] ?? null,
            'featured_image' => $data['featured_image'] ?? null,
            'published_at' => $data['published_at'] ?? $update->published_at,
        ]);

        $this->images->claim($update->featured_image);
        // After the save, so deleteByUrl() sees who still points at it.
        if ($oldImage !== $update->featured_image) {
            $this->images->deleteByUrl($oldImage);
        }

        $this->audit->log($request->user(), 'update.updated', 'Update', $update->id, [
            'slug' => $update->slug,
            'title' => $update->title,
        ], $request);

        return redirect()
            ->route('admin.updates.edit', $update->id)
            ->with('message', 'Update saved.');
    }

    public function destroy(Request $request, Update $update): RedirectResponse
    {
        $this->audit->log($request->user(), 'update.deleted', 'Update', $update->id, [
            'slug' => $update->slug,
            'title' => $update->title,
        ], $request);

        $update->delete();
        $this->images->deleteByUrl($update->featured_image);

        return redirect()
            ->route('admin.updates.index')
            ->with('message', 'Update deleted.');
    }

    /**
     * The post as a `news` notification to every account (Part N, N6), each
     * account's grid deciding where it goes. Returns how many accounts.
     */
    private function notifyUsers(Update $update): int
    {
        $recipients = User::where('is_system_user', false)->pluck('id')->all();

        SendNotifications::dispatch($recipients, [
            'kind' => NotificationKinds::NEWS,
            'title' => Str::limit($update->title, NotificationPayload::TITLE_MAX - 3),
            'body' => $update->excerpt !== null ? Str::limit(trim(strip_tags(Str::markdown($update->excerpt))), 500) : null,
            'link' => route('updates.show', $update->slug, false),
            'tone' => 'news',
            'details' => ['update_id' => $update->id],
        ]);

        return count($recipients);
    }

    /**
     * @return array{title: string, slug: ?string, tags: ?array, excerpt: ?string, body: string, compiled_css: ?string, featured_image: ?string, published_at: ?Carbon}
     */
    private function validated(Request $request, ?int $ignoreId = null): array
    {
        return $request->validate([
            'title' => 'required|string|max:255',
            'slug' => 'nullable|string|max:255',
            'tags' => 'nullable|array',
            'tags.*' => 'string|max:64',
            // Required, not nullable: an excerpt is the row copy on the
            // What's New card and the list page, and an empty one renders as
            // nothing at all rather than as a placeholder.
            'excerpt' => 'required|string',
            'body' => ['required', 'string', $this->ctaFrontmatterRule()],
            'compiled_css' => 'nullable|string',
            'featured_image' => 'nullable|url:http,https|max:2048',
            'published_at' => 'nullable|date',
        ]);
    }

    /**
     * Validate the optional CTA frontmatter at the top of a body.
     *
     * This is the loud half of the route-name bargain: storing `route:` rather
     * than a pasted URL only pays off if a name that does not resolve is
     * caught while the post is being written. At render time a vanished route
     * quietly drops the link instead - see Update::cta().
     */
    private function ctaFrontmatterRule(): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail): void {
            [$meta] = Frontmatter::split((string) $value, Update::LINK_KEYS);

            if ($meta === []) {
                return;
            }

            $route = $meta['route'] ?? '';
            $url = $meta['url'] ?? '';

            if ($route !== '' && $url !== '') {
                $fail('The frontmatter has both a route: and a url:. Use one or the other.');

                return;
            }

            if ($route === '' && $url === '') {
                $fail('The frontmatter needs a route: or a url: to link to.');

                return;
            }

            if ($route !== '' && ! Route::has($route)) {
                $fail("The frontmatter names a route that does not exist: {$route}");

                return;
            }

            if (($meta['label'] ?? '') === '') {
                $fail('The frontmatter needs a label: for the link text.');
            }
        };
    }

    /**
     * Strip HTML, trim, and de-dupe while preserving the case the user typed.
     *
     * @param  array<int, string>|null  $tags
     * @return array<int, string>|null
     */
    private function normalizeTags(?array $tags): ?array
    {
        if (! $tags) {
            return null;
        }

        $clean = collect($tags)
            ->map(fn ($t) => trim(strip_tags((string) $t)))
            ->filter()
            ->unique()
            ->values()
            ->all();

        return $clean ?: null;
    }
}

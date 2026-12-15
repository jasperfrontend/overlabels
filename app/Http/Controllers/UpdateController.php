<?php

namespace App\Http\Controllers;

use App\Models\ImageUpload;
use App\Models\Update;
use App\Models\UpdateInteraction;
use App\Services\OgImageService;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response as SymfonyResponse;

class UpdateController extends Controller
{
    public function __construct(
        private readonly OgImageService $og,
    ) {}

    /** Posts per page. Page 1 opens with one featured post, leaving an even 14 for the grid. */
    private const int PER_PAGE = 15;

    /** How many other posts the end of a post offers. */
    private const int MORE_POSTS = 2;

    public function index(Request $request): SymfonyResponse
    {
        // Not an Inertia response: the sidebar, the What's New card and the
        // command palette link here with <Link>, so tell Inertia's client to
        // hard-load the page rather than parse HTML as a payload (as /help does).
        if ($request->header('X-Inertia')) {
            return response('', 409)->header('X-Inertia-Location', $request->fullUrl());
        }

        $updates = Update::query()
            ->published()
            ->when($request->input('search'), function ($query, $search) {
                $term = '%'.strtolower($search).'%';
                $query->where(function ($q) use ($term) {
                    $q->whereRaw('LOWER(title) LIKE ?', [$term])
                        ->orWhereRaw('LOWER(excerpt) LIKE ?', [$term])
                        ->orWhereRaw('LOWER(body) LIKE ?', [$term]);
                });
            })
            ->when($request->input('tag'), function ($query, $tag) {
                $query->whereJsonContains('tags', $tag);
            })
            ->when($request->input('from'), function ($query, $from) {
                $query->where('published_at', '>=', $from);
            })
            ->when($request->input('to'), function ($query, $to) {
                $query->where('published_at', '<=', $to.' 23:59:59');
            })
            ->orderByDesc('published_at')
            ->paginate(self::PER_PAGE)
            ->withQueryString();

        $filtered = $request->hasAny(['search', 'tag', 'from', 'to']);
        $cards = collect($updates->items())->map(fn (Update $update) => $this->card($update));

        // The newest post gets the full-width row, but only on the plain
        // listing: a search result has no "latest" worth promoting.
        $featured = ! $filtered && $updates->onFirstPage() ? $cards->shift() : null;

        $canonical = route('updates.index');
        $description = 'What is new on Overlabels - features, fixes, tips and kits, written up as they ship.';

        return response()->view('updates.index', [
            'metaTitle' => 'Updates - Overlabels',
            'metaDescription' => $description,
            'canonical' => $canonical,
            // Filtered and paginated views are the same collection in a
            // different order, so they all point at the clean listing rather
            // than competing with it.
            'robots' => $request->hasAny(['search', 'tag', 'from', 'to', 'page']) ? 'noindex, follow' : null,
            'og' => [
                'image_alt' => 'Twitch Chat Games for Downtime and BRB Breaks, with Chat Tower, Follower Bowling, Twitch Chat Overlay, Chat Checkin and Chat Emote Bubbles',
            ],
            'jsonLd' => [
                '@context' => 'https://schema.org',
                '@type' => 'Blog',
                'name' => 'Overlabels Updates',
                'description' => $description,
                'url' => $canonical,
                'publisher' => $this->publisher(),
            ],
            'featured' => $featured,
            'cards' => $cards->all(),
            'paginator' => $updates,
            'filters' => [
                'search' => (string) $request->input('search', ''),
                'tag' => (string) $request->input('tag', ''),
            ],
            'filtered' => $filtered,
            'allTags' => $this->collectTags(),
        ]);
    }

    public function show(Request $request, string $slug): SymfonyResponse
    {
        $update = Update::query()
            ->where('slug', $slug)
            ->published()
            ->firstOrFail();

        $this->markSeen($request, $update);

        if ($request->header('X-Inertia')) {
            return response('', 409)->header('X-Inertia-Location', $request->fullUrl());
        }

        $more = Update::query()
            ->published()
            ->whereKeyNot($update->id)
            ->orderByDesc('published_at')
            ->limit(self::MORE_POSTS)
            ->get()
            ->map(fn (Update $other) => $this->card($other))
            ->all();

        return response()->view('updates.show', [
            ...$this->postMeta($update),
            ...self::postView($update),
            'more' => $more,
            'preview' => false,
        ]);
    }

    /**
     * What the post template draws, shared with the admin Preview so an
     * unsaved post is drawn by the very same page.
     *
     * @return array<string, mixed>
     */
    public static function postView(Update $update): array
    {
        return [
            'update' => $update,
            'bodyHtml' => $update->bodyHtml(),
            'excerptHtml' => $update->excerptHtml(),
            'tags' => $update->topicTags(),
        ];
    }

    /**
     * One post as the landing page's cards show it.
     *
     * @return array{title:string,url:string,date:string,iso:string,excerpt:string,tags:array<int,string>,image:string|null}
     */
    private function card(Update $update): array
    {
        return [
            'title' => $update->title,
            'url' => route('updates.show', $update->slug),
            'date' => $update->published_at->format('F j, Y'),
            'iso' => $update->published_at->toIso8601String(),
            'excerpt' => $update->plainExcerpt(260),
            'tags' => $update->topicTags(),
            'image' => $update->featured_image,
        ];
    }

    /**
     * Opening a post is reading it, so it leaves the What's New card here.
     *
     * Scoped to posts currently on the reader's card. A guest has no card; a
     * post that predates the account or lacks the tag was never on it, and
     * writing a row for one would light the "all caught up" bar for an
     * account that never cleared anything. Reading a post a second time is
     * not a new event either: the row already carries `dismissed_at`, so it
     * is no longer unseen and the batch Undo would reverse does not move.
     */
    private function markSeen(Request $request, Update $update): void
    {
        $user = $request->user();

        if ($user === null) {
            return;
        }

        $onCard = Update::query()
            ->unseenBy($user)
            ->whereKey($update->id)
            ->exists();

        if (! $onCard) {
            return;
        }

        UpdateInteraction::query()->updateOrCreate(
            ['user_id' => $user->id, 'update_id' => $update->id],
            ['dismissed_at' => now()],
        );
    }

    /**
     * This post's social and search metadata, for layouts/article's head.
     *
     * Every scraper and crawler reads these from the server's HTML: before
     * they existed every post shipped the site-wide default card, with an
     * og:url pointing at the homepage.
     *
     * @return array<string, mixed>
     */
    private function postMeta(Update $update): array
    {
        $canonical = route('updates.show', $update->slug);
        $description = $update->plainExcerpt();
        $tags = $update->topicTags();

        $card = $this->socialImage($update, $canonical);

        return [
            'metaTitle' => "{$update->title} - Overlabels",
            'metaDescription' => $description,
            'canonical' => $canonical,
            'og' => [
                'type' => 'article',
                'title' => $update->title,
                ...$card,
                'image_alt' => $update->title,
                'published_time' => $update->published_at?->toIso8601String(),
                'modified_time' => $update->updated_at?->toIso8601String(),
                'tags' => $tags,
            ],
            'jsonLd' => $this->postJsonLd($update, $canonical, $description, $card['image'], $tags),
        ];
    }

    /**
     * The link preview image: the post's featured image when it has one, the
     * generated title card otherwise.
     *
     * @return array{image:string,image_width:int|null,image_height:int|null,image_type:string|null}
     */
    private function socialImage(Update $update, string $canonical): array
    {
        if ($update->featured_image) {
            $upload = ImageUpload::where('url', $update->featured_image)->first();

            return [
                'image' => $update->featured_image,
                'image_width' => $upload?->width,
                'image_height' => $upload?->height,
                'image_type' => $upload ? 'image/webp' : null,
            ];
        }

        return [
            // urlForUpdate returns a site-relative path, and og:image must be
            // absolute for every scraper that reads it.
            'image' => url($this->og->urlForUpdate($update, $canonical)),
            'image_width' => 1200,
            'image_height' => 630,
            'image_type' => 'image/png',
        ];
    }

    /**
     * @param  array<int, string>  $tags
     * @return array<string, mixed>
     */
    private function postJsonLd(Update $update, string $canonical, string $description, string $image, array $tags): array
    {
        return [
            '@context' => 'https://schema.org',
            '@type' => 'BlogPosting',
            // Google drops an Article rich result whose headline runs past
            // 110 characters, so this is clipped rather than left to chance.
            'headline' => mb_substr($update->title, 0, 110),
            'description' => $description,
            'image' => [$image],
            'url' => $canonical,
            'datePublished' => $update->published_at?->toIso8601String(),
            'dateModified' => ($update->updated_at ?? $update->published_at)?->toIso8601String(),
            'mainEntityOfPage' => ['@type' => 'WebPage', '@id' => $canonical],
            'isPartOf' => ['@type' => 'Blog', 'name' => 'Overlabels Updates', '@id' => route('updates.index')],
            'author' => $this->publisher(),
            'publisher' => $this->publisher(),
            'keywords' => $tags === [] ? null : implode(', ', $tags),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function publisher(): array
    {
        return [
            '@type' => 'Organization',
            'name' => 'Overlabels',
            'url' => url('/'),
            'logo' => [
                '@type' => 'ImageObject',
                'url' => url('/favicon.png'),
            ],
        ];
    }

    /**
     * Collect distinct tags across all published updates so the list page can
     * surface them as filter chips. Cheap because tags is a small JSON array.
     *
     * @return array<int, string>
     */
    private function collectTags(): array
    {
        return Update::published()
            ->whereNotNull('tags')
            ->pluck('tags')
            ->flatten()
            ->unique()
            ->filter()
            // whatsnew says where a post is shown, not what it is about.
            ->reject(fn ($tag) => $tag === Update::CARD_TAG)
            ->sort()
            ->values()
            ->all();
    }
}

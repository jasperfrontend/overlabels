<?php

namespace App\Http\Controllers;

use App\Events\ListUpdated;
use App\Models\OptionSet;
use App\Models\OverlayControl;
use App\Services\Lists\EventFeedService;
use App\Services\Lists\ListActionService;
use App\Support\BotChatGate;
use App\Support\ListItems;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpKernel\Exception\HttpException;

/**
 * CRUD over the authenticated user's OptionSets, exposed to the frontend
 * as "Lists". Both user-authored (recipe_instance_id IS NULL) and recipe-
 * installed lists surface here. Recipe-installed rows are editable when
 * their recipe declared `user_editable: true`; otherwise the items array
 * is locked but the row stays visible so the streamer knows it exists.
 *
 * Items are stored exactly as the user typed them. We do not dedupe, do
 * not strip blank lines, do not trim whitespace - lists are lists. The
 * only filter applied is NUL-byte removal, which is purely for the JSON
 * encode pipeline's sanity and would never be deliberate user input.
 */
class ListController extends Controller
{
    public function __construct(
        private readonly ListActionService $actions,
    ) {}

    /**
     * Tag-safe slug pattern, matching the rest of the c:* namespace
     * conventions. Lowercase, must start with a letter, max 50 chars.
     */
    private const string SLUG_PATTERN = '/^[a-z][a-z0-9_]{0,49}$/';

    /**
     * GET /lists
     */
    public function index(Request $request): Response
    {
        // A ?search[]=x array would fatal on the string ops below; treat
        // anything that isn't a plain string as no search.
        $search = $request->query('search');
        $search = is_string($search) ? $search : '';

        $lists = OptionSet::with('recipeInstance.recipe')
            ->where('user_id', $request->user()->id)
            ->orderBy('label')
            ->orderBy('slug')
            ->get()
            ->map(fn (OptionSet $os) => $this->serialize($os))
            ->values();

        // Same match the page's search box applied when it filtered
        // client-side: case-insensitive substring over slug, label, and item
        // contents. Filtered after serialize so it sees the same value strings
        // the page's own content search saw. Lists are bounded per user, so
        // filtering the full serialized set stays cheap.
        $needle = mb_strtolower(trim($search));
        if ($needle !== '') {
            $lists = $lists
                ->filter(function (array $list) use ($needle): bool {
                    return str_contains(mb_strtolower($list['slug']), $needle)
                        || str_contains(mb_strtolower($list['label'] ?? ''), $needle)
                        || collect($list['items'])->contains(fn ($item) => str_contains(mb_strtolower((string) $item), $needle));
                })
                ->values();
        }

        return Inertia::render('dashboard/lists/index', [
            'lists' => $lists,
            // Echoed raw (untrimmed): the filter bar treats an exact echo of
            // what it sent as "nothing new" - a trimmed echo would count as
            // news and overwrite a search ending in a space mid-typing.
            'filters' => ['search' => $search],
        ]);
    }

    /**
     * GET /lists/{slug}
     *
     * Single-list detail page. Slugs are unique per user (not globally), so
     * we resolve scoped to the authenticated user rather than using implicit
     * {list:slug} route-model binding, which would match globally and could
     * surface another user's row.
     */
    public function show(Request $request, string $slug): Response
    {
        $list = OptionSet::with('recipeInstance.recipe')
            ->where('user_id', $request->user()->id)
            ->where('slug', $slug)
            ->firstOrFail();

        $userId = $request->user()->id;

        return Inertia::render('dashboard/lists/show', [
            'list' => $this->serialize($list),
            // What the chat command reply crafter offers besides the bot and
            // list tags: the account's controls as their tag identifiers and
            // its other Lists by slug.
            'replyTags' => [
                'controls' => OverlayControl::where('user_id', $userId)
                    ->get()
                    ->map(fn (OverlayControl $c) => $c->tagIdentifier())
                    ->unique()
                    ->sort()
                    ->values()
                    ->all(),
                'lists' => OptionSet::where('user_id', $userId)->orderBy('slug')->pluck('slug')->all(),
            ],
        ]);
    }

    /**
     * POST /lists
     */
    public function store(Request $request): RedirectResponse
    {
        $userId = $request->user()->id;

        $validated = $request->validate([
            'slug' => [
                'required',
                'string',
                'max:50',
                'regex:'.self::SLUG_PATTERN,
                function ($attribute, $value, $fail) use ($userId) {
                    if (OptionSet::where('user_id', $userId)->where('slug', $value)->exists()) {
                        $fail("You already have a list with the slug '{$value}'.");
                    }
                },
            ],
            'label' => 'nullable|string|max:255',
            'items' => 'nullable|array',
            'items.*' => 'string',
        ]);

        $built = ListItems::freshFromValues($this->sanitiseItems($validated['items'] ?? []), 1);
        $list = OptionSet::create([
            'user_id' => $userId,
            'recipe_instance_id' => null,
            'slug' => $validated['slug'],
            'label' => $validated['label'] ?? null,
            'items' => $built['items'],
            'next_item_id' => $built['next_id'],
            'min_items' => 0,
            'max_items' => null,
            'user_editable' => true,
        ]);

        $this->broadcastUpdate($request->user()->twitch_id, $list);

        // Land the streamer on the list they just made, rather than bouncing
        // back to the collection where the new row isn't focused.
        return redirect()->route('lists.show', $list->slug);
    }

    /**
     * PUT /lists/{list}
     */
    public function update(Request $request, OptionSet $list): RedirectResponse
    {
        $this->authorize($request, $list);

        $validated = $request->validate([
            'label' => 'nullable|string|max:255',
            'items' => 'nullable|array',
            'items.*' => 'string',
            // Optional - toggling disabled is a one-click action from
            // the dashboard. When present, this PUT only flips the
            // disabled_at timestamp and ignores label/items even if
            // sent. Lets the UI fire a focused PATCH without having
            // to round-trip the items array.
            'disabled' => 'nullable|boolean',
            // Optional expiry-config PATCH. Same focused-update pattern
            // as `disabled` - when either field is present, items/label
            // are ignored and we only persist the TTL changes.
            // entry_ttl_seconds: per-item age-out, applied by the sweep
            // command. Null clears the TTL. Hard cap of 30 days because
            // anything longer should just be permanent.
            // expires_at: Unix seconds when the whole list should be
            // snapshot-cleared-disabled. Must be in the future when set.
            'entry_ttl_seconds' => 'sometimes|nullable|integer|min:10|max:2592000',
            'expires_at' => 'sometimes|nullable|integer|min:0',
            // Per-action chat permission overrides. Same focused-PATCH
            // pattern as `disabled` and the expiry fields. Keys must be
            // known actions; values must be known tier levels. Anything
            // matching the service-side default is dropped at save time
            // so the JSON stays minimal.
            'chat_permissions' => 'sometimes|array',
            'chat_permissions.*' => 'string|in:'.implode(',', array_keys(BotChatGate::TIER_ORDER)),
        ]);

        // Disable / enable is a stand-alone operation. Recipe-locked
        // lists CAN still be disabled by the owner - locking only
        // prevents item edits, not enable/disable state.
        if (array_key_exists('disabled', $validated) && $validated['disabled'] !== null) {
            $list->update([
                'disabled_at' => $validated['disabled'] ? now() : null,
            ]);
            $this->broadcastUpdate($request->user()->twitch_id, $list->fresh());

            return back()->with('flash_list_id', $list->id);
        }

        // Chat-permissions focused PATCH. Stored shape is the partial-
        // override map; keys that match the service-side default get
        // dropped so the JSON stays minimal (and an empty map persists
        // as NULL, signalling "everything default").
        if (array_key_exists('chat_permissions', $validated)) {
            $incoming = $validated['chat_permissions'] ?? [];
            $known = array_keys(ListActionService::ACTION_DEFAULTS);
            $stored = [];
            foreach ($incoming as $action => $level) {
                if (! in_array($action, $known, true)) {
                    continue;
                }
                if ($level === ListActionService::ACTION_DEFAULTS[$action]) {
                    continue;
                }
                $stored[$action] = $level;
            }
            $list->update(['chat_permissions' => $stored === [] ? null : $stored]);
            $this->broadcastUpdate($request->user()->twitch_id, $list->fresh());

            return back()->with('flash_list_id', $list->id);
        }

        // Expiry-config focused PATCH. Either field present alone is
        // enough to trigger this path. Items/label changes are not
        // bundled here - keep the surface single-purpose.
        $hasTtl = array_key_exists('entry_ttl_seconds', $validated);
        $hasExpires = array_key_exists('expires_at', $validated);
        if ($hasTtl || $hasExpires) {
            $updates = [];
            if ($hasTtl) {
                $updates['entry_ttl_seconds'] = $validated['entry_ttl_seconds'];
            }
            if ($hasExpires) {
                // expires_at clears -> re-enable a list that the sweeper
                // had previously expired. Streamers can set expires_at
                // to null to "reopen" a list, which feels more natural
                // than having to also click the Enable button.
                $expiresAt = $validated['expires_at'] !== null
                    ? Carbon::createFromTimestamp($validated['expires_at'])
                    : null;
                $updates['expires_at'] = $expiresAt;
                if ($expiresAt === null && $list->disabled_at !== null) {
                    $updates['disabled_at'] = null;
                }
            }
            $list->update($updates);
            $this->broadcastUpdate($request->user()->twitch_id, $list->fresh());

            return back()->with('flash_list_id', $list->id);
        }

        $newValues = $this->sanitiseItems($validated['items'] ?? []);

        // Recipe-installed lists may declare min/max bounds and a locked
        // flag. Refuse out-of-bounds edits with a clear error rather than
        // silently truncating - the streamer should see why their save
        // didn't take.
        if (! $list->user_editable && $list->recipe_instance_id !== null) {
            throw new HttpException(
                403,
                'This list is locked by the recipe that created it. Uninstall the recipe to edit it.'
            );
        }

        if ($list->min_items > 0 && count($newValues) < $list->min_items) {
            throw new HttpException(422, "This list requires at least {$list->min_items} items.");
        }

        if ($list->max_items !== null && count($newValues) > $list->max_items) {
            throw new HttpException(422, "This list allows at most {$list->max_items} items.");
        }

        // Reconcile the submitted values against the existing item objects:
        // an item matched by value keeps its id, age, label, weight and
        // color (oldest match wins for duplicates); removed values drop;
        // new values mint fresh items. So reordering doesn't reset the
        // entry-TTL clock or lose rich fields, but renames/new entries do.
        $built = ListItems::reconcileByValue($list->items ?? [], $newValues, $list->next_item_id);

        $list->update([
            'label' => $validated['label'] ?? $list->label,
            'items' => $built['items'],
            'next_item_id' => $built['next_id'],
        ]);

        $this->broadcastUpdate($request->user()->twitch_id, $list->fresh());

        return back()->with('flash_list_id', $list->id);
    }

    /**
     * PUT /lists/{list}/event-feed
     *
     * Turn a List into (or out of) a recent-events feed. Configured from the
     * recents page: an enabled flag, an event_type whitelist (empty = all
     * types), and an optional FIFO window. When the feed is switched on we
     * seed the list from events that already happened so the widget isn't
     * empty until the next live event - the user explicitly wants existing
     * activity stuffed in. Re-saving an already-enabled feed only updates the
     * config (no re-seed) so a curated list isn't clobbered.
     */
    public function updateEventFeed(Request $request, OptionSet $list, EventFeedService $feeds): RedirectResponse
    {
        $this->authorize($request, $list);

        $validated = $request->validate([
            'enabled' => 'required|boolean',
            'types' => 'nullable|array',
            'types.*' => 'string|max:100',
            'max_items' => 'sometimes|nullable|integer|min:1|max:500',
        ]);

        $wasEnabled = $list->eventFeedEnabled();
        $types = array_values(array_unique(array_filter(
            $validated['types'] ?? [],
            fn ($t) => is_string($t) && $t !== '',
        )));

        $updates = [
            'event_feed' => [
                'enabled' => $validated['enabled'],
                'types' => $types,
            ],
        ];

        // Apply an explicit cap if sent; otherwise, the first time a feed is
        // enabled on an uncapped list, default a sensible window so the
        // full-state broadcast stays under the Reverb payload limit.
        if (array_key_exists('max_items', $validated)) {
            $updates['max_items'] = $validated['max_items'];
        } elseif ($validated['enabled'] && ! $wasEnabled && $list->max_items === null) {
            $updates['max_items'] = EventFeedService::DEFAULT_FEED_CAP;
        }

        $list->update($updates);

        if ($validated['enabled'] && ! $wasEnabled) {
            // Seeds and broadcasts the populated list.
            $feeds->seed($list->fresh(), $request->user());
        } else {
            $this->broadcastUpdate($request->user()->twitch_id, $list->fresh());
        }

        return back()->with('flash_list_id', $list->id);
    }

    /**
     * DELETE /lists/{list}
     */
    public function destroy(Request $request, OptionSet $list): RedirectResponse
    {
        $this->authorize($request, $list);

        if ($list->recipe_instance_id !== null) {
            throw new HttpException(
                403,
                'This list is owned by a recipe. Uninstall the recipe to remove it.'
            );
        }

        $slug = $list->slug;
        $list->delete();

        ListUpdated::dispatch(
            (string) $request->user()->twitch_id,
            $slug,
            null,
            null,
        );

        // The show page for this list no longer exists; return to the
        // collection.
        return redirect()->route('lists.index');
    }

    private function authorize(Request $request, OptionSet $list): void
    {
        if ($list->user_id !== $request->user()->id) {
            throw new HttpException(404);
        }
    }

    /**
     * NUL-byte strip only. Items are otherwise preserved exactly as the
     * user submitted them - empties, duplicates, leading/trailing
     * whitespace, repeated values, all intentional.
     */
    private function sanitiseItems(array $items): array
    {
        return array_values(array_map(
            fn ($item) => str_replace("\0", '', (string) $item),
            $items
        ));
    }

    private function serialize(OptionSet $list): array
    {
        $recipe = $list->recipeInstance?->recipe;

        return [
            'id' => $list->id,
            'slug' => $list->slug,
            'label' => $list->label,
            // The dashboard editor is a value textarea; expose plain value
            // strings so it (and the index page's content search) keep
            // working unchanged. The rich object fields are not edited here
            // yet - that is a later, frontend-facing slice.
            'items' => ListItems::values($list->items ?? []),
            'min_items' => $list->min_items,
            'max_items' => $list->max_items,
            'user_editable' => $list->user_editable,
            'disabled_at' => $list->disabled_at?->timestamp,
            'entry_ttl_seconds' => $list->entry_ttl_seconds,
            'expires_at' => $list->expires_at?->timestamp,
            'recipe_instance_id' => $list->recipe_instance_id,
            'recipe' => $recipe ? [
                'slug' => $recipe->slug,
                'name' => $recipe->name,
                'version' => $recipe->version,
                'instance_slug' => $list->recipeInstance?->instance_slug,
            ] : null,
            'tag' => "[[[c:list:{$list->slug}]]]",
            'updated_at' => $list->updated_at?->timestamp,
            // Always send the fully-resolved map (defaults merged with
            // stored overrides) so the dashboard has a complete picture
            // without having to know the defaults itself.
            'chat_permissions' => $this->actions->resolveAllPermissions($list),
        ];
    }

    private function broadcastUpdate(?string $broadcasterId, OptionSet $list): void
    {
        ListUpdated::dispatchFor($broadcasterId, $list);
    }
}

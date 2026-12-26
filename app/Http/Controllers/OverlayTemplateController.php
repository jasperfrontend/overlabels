<?php

namespace App\Http\Controllers;

use App\Events\TemplateUpdated;
use App\Models\Checkin;
use App\Models\EventTemplateMapping;
use App\Models\ExternalEventTemplateMapping;
use App\Models\ExternalIntegration;
use App\Models\OptionSet;
use App\Models\OverlayAccessToken;
use App\Models\OverlayControl;
use App\Models\OverlayTemplate;
use App\Models\ProductInstall;
use App\Models\TowerBlock;
use App\Models\User;
use App\Models\UserFreesoundSound;
use App\Services\Alerts\AlertsOverlay;
use App\Services\ChatArt\ChatArtService;
use App\Services\Ducks\DuckService;
use App\Services\HtmlSanitizationService;
use App\Services\ImageUploadService;
use App\Services\OverlayShareService;
use App\Services\StreamSessionService;
use App\Services\TemplateDataMapperService;
use App\Services\TwitchApiService;
use App\Services\TwitchEventSubService;
use App\Services\TwitchTokenService;
use App\Support\BunnyFonts;
use App\Support\Conditionals;
use App\Support\HelpContext;
use App\Support\ListItems;
use App\Support\OverlayContentSecurityPolicy;
use App\Support\OverlayMarkdown;
use App\Support\ProductDesigner;
use App\Support\SignupJourneys;
use Exception;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use InvalidArgumentException;

class OverlayTemplateController extends Controller
{
    protected TwitchApiService $twitchService;

    protected TemplateTagController $templateTagController;

    protected TwitchEventSubService $eventSubService;

    protected TemplateDataMapperService $mapper;

    public function __construct(

        TwitchApiService $twitchService,
        TwitchEventSubService $eventSubService,
        TemplateDataMapperService $mapper,
        TemplateTagController $templateTagController
    ) {
        $this->twitchService = $twitchService;
        $this->eventSubService = $eventSubService;
        $this->mapper = $mapper;
        $this->templateTagController = $templateTagController;
    }

    /**
     * Display a listing of templates
     */
    public function index(Request $request)
    {
        $templates = OverlayTemplate::query()
            ->where(function ($query) use ($request) {
                $query->where('is_public', true)
                    ->orWhere('owner_id', $request->user()->id);
            })
            ->when($request->input('filter') === 'mine', function ($query) use ($request) {
                $query->where('owner_id', $request->user()->id);
            })
            ->when($request->input('filter') === 'public', function ($query) {
                $query->where('is_public', true);
            })
            ->when($request->input('type'), function ($query, $type) {
                $query->where('type', $type);
            })
            // Assignment only means something for alerts, and only relative to
            // the viewer: a mapping row is per-user, so "assigned" is "assigned
            // for YOU" - the same scoping as the eager loads below.
            ->when($request->input('type') === 'alert' && $request->input('assignment') === 'assigned', function ($query) use ($request) {
                $query->where(function ($q) use ($request) {
                    $q->whereHas('eventMappings', fn ($m) => $m->where('user_id', $request->user()->id))
                        ->orWhereHas('externalEventMappings', fn ($m) => $m->where('user_id', $request->user()->id));
                });
            })
            ->when($request->input('type') === 'alert' && $request->input('assignment') === 'unassigned', function ($query) use ($request) {
                $query->whereDoesntHave('eventMappings', fn ($m) => $m->where('user_id', $request->user()->id))
                    ->whereDoesntHave('externalEventMappings', fn ($m) => $m->where('user_id', $request->user()->id));
            })
            ->when($request->input('search'), function ($query, $search) {
                $query->where(function ($q) use ($search) {
                    $searchTerm = '%'.strtolower($search).'%';
                    $q->whereRaw('LOWER(name) LIKE ?', [$searchTerm])
                        ->orWhereRaw('LOWER(description) LIKE ?', [$searchTerm]);
                });
            })
            ->with('owner:id,name,avatar')
            ->with(['eventMappings' => function ($query) use ($request) {
                $query->where('user_id', $request->user()->id);
            }])
            ->with(['externalEventMappings' => function ($query) use ($request) {
                $query->where('user_id', $request->user()->id);
            }])
            ->withCount('forks')
            ->withExists('kits')
            ->orderBy($request->input('sort', 'created_at'), $request->input('direction', 'desc'))
            ->paginate(12);

        return Inertia::render('templates/index', [
            'templates' => $templates,
            'filters' => (object) $request->only(['filter', 'search', 'type', 'assignment', 'sort', 'direction']),
        ]);
    }

    /**
     * Show the form for creating a new template
     */
    public function create(TemplateDataMapperService $templateDataMapper)
    {
        return Inertia::render('templates/create', [
            'sampleData' => $templateDataMapper->getSampleTemplateData(),
            // A brand new template can already read the user-scoped integration
            // controls and the account's Lists, so the editor's autocomplete
            // gets the same set edit() hands it.
            'userScopedControls' => $this->userScopedControlsFor(auth()->id()),
            'userLists' => $this->userListsFor(auth()->id()),
            // Shown when the new template is an alert: it renders inside this.
            'alertsOverlay' => app(AlertsOverlay::class)->pageState(auth()->user()),
        ]);
    }

    /**
     * The user-scoped, source-managed controls every one of this user's
     * overlays can read (the render query's second branch).
     */
    private function userScopedControlsFor(int $userId)
    {
        return OverlayControl::where('user_id', $userId)
            ->whereNull('overlay_template_id')
            ->where('source_managed', true)
            ->orderBy('sort_order')
            ->get();
    }

    /**
     * The user's Lists in the shape the controls modal and the editor share.
     */
    private function userListsFor(int $userId)
    {
        return OptionSet::where('user_id', $userId)
            ->orderBy('slug')
            ->get(['id', 'slug', 'label', 'items', 'disabled_at'])
            ->map(fn ($l) => [
                'id' => $l->id,
                'slug' => $l->slug,
                'label' => $l->label,
                'items_count' => count($l->items ?? []),
                'disabled' => $l->disabled_at !== null,
            ]);
    }

    /**
     * The Builder: compose an overlay from blocks on a CSS grid.
     */
    public function builder(TemplateDataMapperService $templateDataMapper)
    {
        return Inertia::render('builder/create', [
            'sampleData' => $templateDataMapper->getSampleTemplateData(),
            'blocks' => $this->blockLibraryQuery()->get(),
        ]);
    }

    /**
     * JSON block library for the Builder's picker (server-side search).
     */
    public function blockLibrary(Request $request)
    {
        $query = $this->blockLibraryQuery();

        if ($search = $request->input('search')) {
            $query->where(function ($q) use ($search) {
                $q->where('name', 'ilike', "%{$search}%")
                    ->orWhere('description', 'ilike', "%{$search}%");
            });
        }

        return response()->json(['blocks' => $query->get()]);
    }

    /**
     * Code + controls snapshot of a block, fetched at placement time. The
     * Builder stores this snapshot in the composed overlay's metadata - the
     * block is never dereferenced again after placement.
     */
    public function blockSnapshot(OverlayTemplate $template)
    {
        abort_unless($template->type === 'block', 404);
        abort_unless($template->is_public || $template->owner_id === auth()->id(), 404);

        return response()->json([
            'id' => $template->id,
            'slug' => $template->slug,
            'name' => $template->name,
            'head' => $template->head ?? '',
            'html' => $template->html ?? '',
            'css' => $template->css ?? '',
            'default_span' => $template->metadata['block']['default_span'] ?? ['w' => 4, 'h' => 2],
            // Non-service controls only, mirroring Kit::fork - service-managed
            // controls are user-scoped and provisioned by their integration.
            'controls' => $template->controls()
                ->whereNull('source')
                ->orderBy('sort_order')
                ->get(['key', 'label', 'description', 'type', 'value', 'config', 'sort_order']),
        ]);
    }

    /**
     * Light projection of blocks visible to the current user. No code fields -
     * the Builder fetches those per block via blockSnapshot at placement time.
     */
    private function blockLibraryQuery()
    {
        return OverlayTemplate::query()
            ->block()
            ->where(fn ($q) => $q->where('is_public', true)->orWhere('owner_id', auth()->id()))
            ->select(['id', 'slug', 'name', 'description', 'screenshot_url', 'metadata', 'owner_id'])
            ->orderByDesc('fork_count')
            ->orderBy('name')
            ->limit(200);
    }

    /**
     * Display the specified template
     */
    public function show(OverlayTemplate $template)
    {
        // Check if the user can view this template
        if (! $template->is_public && $template->owner_id !== auth()->id()) {
            abort(403, 'This template is private');
        }

        $template->load(['owner:id,name,avatar', 'forkParent:id,name,slug']);
        $template->loadCount('forks');
        $template->loadExists('kits');

        // One route serves blocks, alerts and static overlays, so the URL alone
        // cannot say which help page belongs here. See App\Support\HelpContext.
        HelpContext::add(['type' => $template->type]);

        $canEdit = auth()->id() === $template->owner_id;
        $controls = $canEdit
            ? $template->controls()->orderBy('sort_order')->get()
            : collect();

        $connectedServices = $canEdit
            ? ExternalIntegration::where('user_id', auth()->id())->pluck('service')->toArray()
            : [];

        $targetStaticOverlayIds = ($canEdit && $template->type === 'alert')
            ? $template->targetStaticOverlays()->pluck('overlay_templates.id')->all()
            : [];
        $staticOverlays = ($canEdit && $template->type === 'alert')
            ? OverlayTemplate::where('owner_id', auth()->id())
                ->where('type', 'static')
                ->select(['id', 'name', 'slug'])
                ->orderBy('name')
                ->get()
            : collect();

        $isLive = $canEdit && StreamSessionService::isLive(auth()->user());

        $userScopedControls = $canEdit
            ? OverlayControl::where('user_id', auth()->id())
                ->whereNull('overlay_template_id')
                ->where('source_managed', true)
                ->orderBy('sort_order')
                ->get()
            : collect();

        // User's lists, surfaced so the ControlFormModal's list_writer picker
        // has something to choose from. Light projection (just the columns
        // the picker renders) plus the items count rather than the full
        // array - avoids shipping potentially large list contents that
        // aren't needed for picking.
        $userLists = $canEdit
            ? OptionSet::where('user_id', auth()->id())
                ->orderBy('slug')
                ->get(['id', 'slug', 'label', 'items', 'disabled_at'])
                ->map(fn ($l) => [
                    'id' => $l->id,
                    'slug' => $l->slug,
                    'label' => $l->label,
                    'items_count' => count($l->items ?? []),
                    'disabled' => $l->disabled_at !== null,
                ])
            : collect();

        $triggers = ($canEdit && $template->type === 'alert')
            ? $this->buildTriggerData($template)
            : null;

        return Inertia::render('templates/show', [
            'template' => $template,
            'canEdit' => $canEdit,
            'controls' => $controls,
            'fonts' => $this->fonts(),
            'connectedServices' => $connectedServices,
            'isLive' => $isLive,
            'targetStaticOverlayIds' => $targetStaticOverlayIds,
            'staticOverlays' => $staticOverlays,
            'userScopedControls' => $userScopedControls,
            'userLists' => $userLists,
            'triggers' => $triggers,
            'alertsOverlay' => ($canEdit && $template->type === 'alert') ? app(AlertsOverlay::class)->pageState(auth()->user()) : null,
        ]);
    }

    /**
     * What the Values tab's font picker needs: the shortlist it shows before
     * a search, and where to fetch the rest of the catalogue from. The
     * catalogue is 118 KB, so it is fetched by the picker when it opens rather
     * than serialised into the page. Same pair the product designer gets.
     *
     * @return array{url: string, suggested: list<array{value: string, hint: string}>}
     */
    private function fonts(): array
    {
        return ['url' => asset(BunnyFonts::CATALOGUE_PATH), 'suggested' => BunnyFonts::SUGGESTED];
    }

    /**
     * Show the form for editing the specified template
     */
    public function edit(Request $request, OverlayTemplate $template)
    {
        // Check ownership
        if ($template->owner_id !== auth()->id()) {
            abort(403);
        }

        $template->loadExists('kits');

        $availableTags = [];

        try {
            $availableTagsResponse = $this->templateTagController->getAllTags($request);

            // Extract JSON from the response
            $jsonContent = $availableTagsResponse->getContent();

            // Decode the JSON content into an array
            $decodedResponse = json_decode($jsonContent, true);

            if ($decodedResponse && isset($decodedResponse['success']) && $decodedResponse['success'] === true) {
                $availableTags = $decodedResponse['tags'] ?? [];
            } else {
                Log::error('Failed to fetch available tags', ['response' => $decodedResponse]);
            }
        } catch (Exception $e) {
            Log::error('Failed to fetch available tags', ['error' => $e->getMessage()]);
        }

        $controls = $template->controls()->orderBy('sort_order')->get();

        $connectedServices = ExternalIntegration::where('user_id', auth()->id())->pluck('service')->toArray();

        $targetStaticOverlayIds = $template->type === 'alert'
            ? $template->targetStaticOverlays()->pluck('overlay_templates.id')->all()
            : [];
        $staticOverlays = $template->type === 'alert'
            ? OverlayTemplate::where('owner_id', auth()->id())
                ->where('type', 'static')
                ->select(['id', 'name', 'slug'])
                ->orderBy('name')
                ->get()
            : collect();

        $isLive = StreamSessionService::isLive(auth()->user());

        $userScopedControls = $this->userScopedControlsFor(auth()->id());

        // Same shape as in show() - the modal's list_writer picker needs
        // these to populate the target dropdown.
        $userLists = $this->userListsFor(auth()->id());

        $triggers = $template->type === 'alert'
            ? $this->buildTriggerData($template)
            : null;

        // Sound library for the Sound tab on alert templates. Hotlink-only -
        // these rows are metadata pointing at Freesound's CDN, not stored audio.
        $freesoundLibrary = $template->type === 'alert'
            ? UserFreesoundSound::where('user_id', auth()->id())
                ->orderBy('name')
                ->get()
            : collect();

        return Inertia::render('templates/edit', [
            'template' => $template,
            'availableTags' => $availableTags,
            'controls' => $controls,
            'fonts' => $this->fonts(),
            'connectedServices' => $connectedServices,
            'isLive' => $isLive,
            'targetStaticOverlayIds' => $targetStaticOverlayIds,
            'staticOverlays' => $staticOverlays,
            'userScopedControls' => $userScopedControls,
            'userLists' => $userLists,
            'triggers' => $triggers,
            'freesoundLibrary' => $freesoundLibrary,
            'alertsOverlay' => $template->type === 'alert' ? app(AlertsOverlay::class)->pageState(auth()->user()) : null,
            // Builder-composed overlays get the grid editor on the Code tab;
            // everything else skips these to keep the payload light.
            'sampleData' => $template->isBuilderComposed()
                ? app(TemplateDataMapperService::class)->getSampleTemplateData()
                : null,
            'builderBlocks' => $template->isBuilderComposed()
                ? $this->blockLibraryQuery()->get()
                : null,
        ]);

    }

    /**
     * Remove the specified template from storage
     */
    public function destroy(Request $request, OverlayTemplate $template, ImageUploadService $images)
    {
        // Check ownership
        if ($template->owner_id !== $request->user()->id) {
            abort(403);
        }

        // Prevent deletion if template belongs to a kit
        if ($template->kits()->exists()) {
            $message = 'This template is part of a kit and cannot be deleted. Remove it from all kits first.';

            if ($request->wantsJson() && ! $request->header('X-Inertia')) {
                return response()->json(['error' => $message], 422);
            }

            return back()->withErrors(['error' => $message]);
        }

        $screenshotUrl = $template->screenshot_url;

        $template->delete();

        // Delete the stored image only if no other template/kit still
        // references it (forks share screenshot_url via replicate()).
        $images->deleteByUrl($screenshotUrl);

        // For API/JSON requests
        if ($request->wantsJson() && ! $request->header('X-Inertia')) {
            return response()->json([
                'message' => 'Template deleted successfully',
            ]);
        }

        return redirect()->route('templates.index')
            ->with('success', 'Template deleted successfully');
    }

    /**
     * Serve the public overlay preview page: 2-column screenshot + raw source viewer.
     *
     * Shares an `$og` payload into the root blade view so social-media scrapers
     * (which don't execute JS and never see Inertia's client-side Head) get
     * per-overlay OpenGraph + Twitter card metadata in the initial HTML.
     *
     * Screenshots are served exactly as uploaded. The old "Powered by
     * Overlabels" watermark was a Cloudinary delivery-time URL transformation
     * and did not survive the move to R2, which is plain object storage with
     * no transformation layer.
     */
    public function servePublic(string $slug, OverlayShareService $share)
    {
        $template = OverlayTemplate::where('slug', $slug)
            ->with('owner:id,name,avatar')
            ->firstOrFail();

        if (! $template->is_public) {
            abort(404, 'This overlay is private');
        }

        $template->recordView();

        $ownerName = $template->owner?->name ?: 'an Overlabels user';
        $typeLabel = match ($template->type) {
            'alert' => 'event alert',
            'block' => 'builder block',
            default => 'overlay',
        };

        $description = $template->description
            ?: "A Twitch {$typeLabel} by {$ownerName} on Overlabels. View the source, copy it to your account, and customise it for your stream.";

        $fallbackImage = asset('ogimage.jpg');
        $hasScreenshot = ! empty($template->screenshot_url);
        $image = $template->screenshot_url ?: $fallbackImage;

        view()->share('og', [
            'title' => "{$template->name} - Overlabels {$typeLabel} by {$ownerName}",
            'description' => $description,
            'url' => route('overlay.public', $template->slug),
            'image' => $image,
            'image_alt' => $hasScreenshot
                ? "Screenshot of {$template->name}, an Overlabels {$typeLabel} by {$ownerName}"
                : 'Overlabels - reactive Twitch overlays for people who code',
            'twitter_card' => 'summary_large_image',
        ]);

        // Discovery hint for the markdown twin. `rel="alternate"` is honest
        // here in a way it would not be for llms.txt (see app.blade.php): the
        // .md really is the same overlay in another representation.
        view()->share('alternateMarkdown', route('overlay.public', $template->slug).'.md');

        return Inertia::render('overlay/public-preview', [
            'markdownUrl' => route('overlay.public', $template->slug).'.md',
            'share' => $share->document($template),
            'template' => [
                'id' => $template->id,
                'slug' => $template->slug,
                'name' => $template->name,
                'description' => $template->description,
                'type' => $template->type,
                'head' => $template->head,
                'html' => $template->html,
                'css' => $template->css,
                'screenshot_url' => $template->screenshot_url,
                'view_count' => $template->view_count,
                'fork_count' => $template->fork_count,
                'created_at' => $template->created_at,
                'owner' => $template->owner ? [
                    'name' => $template->owner->name,
                    'avatar' => $template->owner->avatar,
                ] : null,
            ],
            // Signed render timestamp backing the report form's timing trap.
            // See OverlayReportController::issueTicket().
            'reportTicket' => OverlayReportController::issueTicket(),
        ]);
    }

    /**
     * The same public overlay as one self-contained markdown document.
     *
     * Appending `.md` to a URL to get its plain source is an established
     * convention on this site (see the help pages in routes/web.php, and
     * llms.txt). This extends it from prose to overlays, which is what makes
     * "paste this URL into an LLM and it understands my overlay" true: the
     * document carries the source, the controls, the integrations it needs and
     * the alert wiring in one fetch.
     *
     * Gated on is_public exactly like servePublic - this opens no surface that
     * the preview page did not already open. A view is deliberately NOT
     * recorded: view_count is a human-interest metric on the preview page, and
     * crawlers hitting the .md would drown the signal.
     */
    public function servePublicMarkdown(string $slug, OverlayShareService $share)
    {
        $template = OverlayTemplate::where('slug', $slug)
            ->with('owner:id,name')
            ->firstOrFail();

        // The owner can always fetch their own: the .md is also the export,
        // and exporting should not require publishing first.
        if (! $template->is_public && $template->owner_id !== auth()->id()) {
            abort(404, 'This overlay is private');
        }

        return response(
            $share->markdown($template, route('overlay.public', $template->slug).'.md'),
            200,
            ['Content-Type' => 'text/markdown; charset=utf-8']
        );
    }

    public function servePublicScreenshot(string $slug)
    {
        $template = OverlayTemplate::where('slug', $slug)->firstOrFail();

        if (! $template->is_public) {
            abort(404, 'This overlay is private');
        }

        if (! $template->screenshot_url) {
            abort(404, 'No screenshot available');
        }

        return view('overlay.screenshot', [
            'template' => $template,
        ]);
    }

    /**
     * Serve authenticated overlay (parsed with user data)
     */
    public function serveAuthenticated(string $slug)
    {
        // Get token from fragment (handled by JavaScript)
        // The fragment (#token) isn't sent to the server, so we need JavaScript to handle it
        $nonce = Str::random(32);

        return response()
            ->view('overlay.authenticate', ['slug' => $slug, 'nonce' => $nonce])
            ->header('Content-Security-Policy', OverlayContentSecurityPolicy::forNonce($nonce));
    }

    /**
     * API endpoint to render authenticated overlay
     */
    public function renderAuthenticated(Request $request)
    {
        $validated = $request->validate([
            'slug' => 'required|string',
            'token' => 'required|string|size:64',
        ]);

        // Find and validate token
        $token = OverlayAccessToken::findByToken($validated['token'], $request->ip());

        if (! $token || ! ProductDesigner::admits($token, $request)) {
            return response()->json(['error' => 'Invalid token.'], 401);
        }

        // Find template
        $template = OverlayTemplate::where('slug', $validated['slug'])->firstOrFail();

        // Get user and ensure their Twitch token is still valid
        $user = $token->user;

        $tokenService = app(TwitchTokenService::class);
        if (! $tokenService->ensureValidToken($user)) {
            $user->refresh();
        }

        if (! $user->access_token) {
            return response()->json(['error' => 'User has no Twitch connection.'], 400);
        }

        // Check if the template is public or set to private by the owner
        if (! $template->is_public && $template->owner_id !== $token->user_id) {
            return response()->json(['error' => 'This overlay is private.'], 403);
        }

        try {
            // Get Twitch data (cached snapshot)
            $twitchData = $this->twitchService->getExtendedUserData(
                $user->access_token,
                $user->twitch_id
            );

            // Record access
            $token->recordAccess(
                $request->ip(),
                $request->userAgent(),
                $template->slug
            );

            // The first load of the account's Alerts overlay is the moment
            // untargeted alerts move into it. See AlertsOverlay.
            $alertsOverlay = app(AlertsOverlay::class);
            $alertsOverlay->markLive($user, $template);

            // The first load of a product install, for the admin funnel.
            ProductInstall::loaded($token, $template);

            // Inject control values: template-scoped + user-scoped (source_managed)
            $controls = OverlayControl::where(function ($q) use ($template, $user) {
                $q->where('overlay_template_id', $template->id)
                    ->orWhere(function ($q2) use ($user) {
                        $q2->where('user_id', $user->id)
                            ->whereNull('overlay_template_id')
                            ->where('source_managed', true);
                    });
            })->orderBy('sort_order')->get();

            $controlData = [];
            $timerStates = [];
            $expressionsByKey = [];
            $randomControls = [];
            $webfonts = [];
            foreach ($controls as $control) {
                // Service-managed controls use namespaced broadcast key (e.g. "kofi:donations_received")
                // matching the [[[c:kofi:donations_received]]] template tag syntax.
                $dataKey = 'c:'.$control->tagIdentifier();
                $controlData[$dataKey] = $control->resolveDisplayValue();
                // Inject companion _at timestamp (Unix epoch seconds)
                $controlData[$dataKey.'_at'] = $control->updated_at
                    ? (string) $control->updated_at->timestamp
                    : (string) $control->created_at->timestamp;
                if ($control->type === 'timer') {
                    $cfg = $control->config ?? [];
                    $timerStates[$control->key] = [
                        'mode' => $cfg['mode'] ?? 'countup',
                        'base_seconds' => (int) ($cfg['base_seconds'] ?? 0),
                        'offset_seconds' => (int) ($cfg['offset_seconds'] ?? 0),
                        'running' => (bool) ($cfg['running'] ?? false),
                        'started_at' => $cfg['started_at'] ?? null,
                        'target_datetime' => $cfg['target_datetime'] ?? null,
                    ];
                }
                if ($control->type === 'expression') {
                    $expressionsByKey[$control->broadcastKey()] = [
                        'expression' => $control->config['expression'] ?? '',
                        'dependencies' => array_values((array) ($control->config['dependencies'] ?? [])),
                    ];
                }
                if ($control->isRandom()) {
                    $cfg = $control->config ?? [];
                    $randomControls[] = [
                        'key' => $control->tagIdentifier(),
                        'min' => (int) ($cfg['min'] ?? 0),
                        'max' => (int) ($cfg['max'] ?? 100),
                        'interval' => max(100, (int) ($cfg['random_interval'] ?? 1000)),
                    ];
                }
                // A control declared `webfont=true` holds a font family name,
                // and the overlay loads that family rather than relying on a
                // <link> in the head. The head is injected once at load, so a
                // fixed link is exactly what limits an overlay to the fonts it
                // shipped with; this list is what the renderer keeps <link>
                // elements in step with, on load and on every value change.
                if (! empty(($control->config ?? [])['webfont'])) {
                    $webfonts[] = $control->tagIdentifier();
                }
            }

            // Inject user-owned Lists (OptionSets) into the data store. Each
            // list ships as both a JSON-encoded full array (so a template
            // can render the whole list directly or have inline JS parse
            // it) AND as flat indexed scalar keys + .count, which is what
            // the existing foreach machinery materialises against. So
            // [[[c:list:donors]]] gives the array string, while
            // [[[foreach:c:list:donors as donor]]][[[donor]]][[[endforeach]]]
            // iterates and renders each item. Plus derived read tags
            // (:first, :last, :empty, :random, :sum) for template-side
            // convenience without needing a foreach.
            $userLists = OptionSet::where('user_id', $user->id)->get();
            $listData = [];
            $listCountdowns = [];
            foreach ($userLists as $list) {
                // Items are objects ({id,value,...}); every scalar list tag
                // (.N, :first, :last, :random, :sum, the bare JSON-array
                // tag) projects to the value string for backward
                // compatibility, so existing templates and
                // [[[foreach:c:list:slug as item]]] keep iterating scalar
                // values. The full item objects are exposed separately under
                // the colon-namespaced :json tag (invisible to the foreach
                // index synthesiser), which is the rail a richer consumer
                // (a custom wheel/leaderboard) reads label/weight/color off.
                // Per-index rich field access (.N.label etc.) needs a
                // foreach-resolver rework and is a later slice.
                $items = ListItems::values($list->items ?? []);
                $baseKey = 'c:list:'.$list->slug;
                $count = count($items);

                $listData[$baseKey] = json_encode($items, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
                $listData[$baseKey.':json'] = json_encode(array_values($list->items ?? []), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
                $listData[$baseKey.'.count'] = (string) $count;
                $listData[$baseKey.':count'] = (string) $count;
                foreach ($items as $i => $item) {
                    $listData[$baseKey.'.'.$i] = (string) $item;
                }

                // Derived read tags. Empty list -> empty string for value
                // tags, "1" for :empty boolean, "0" for :sum.
                $listData[$baseKey.':first'] = $count > 0 ? (string) $items[0] : '';
                $listData[$baseKey.':last'] = $count > 0 ? (string) $items[$count - 1] : '';
                $listData[$baseKey.':empty'] = $count === 0 ? '1' : '0';
                $listData[$baseKey.':random'] = $count > 0 ? (string) $items[array_rand($items)] : '';
                $listData[$baseKey.':sum'] = $this->sumListItems($list->slug, $items);

                // What `pop` / `draw` most recently took out, and when. The
                // removal itself only ships the remaining items, so this is
                // the one rail the overlay has for "who was drawn / who is
                // up next" after the fact.
                $listData[$baseKey.':last_removed'] = (string) ($list->last_removed ?? '');
                $listData[$baseKey.':last_removed_at'] = $list->last_removed_at
                    ? (string) $list->last_removed_at->timestamp
                    : '';

                // Expiry-related tags: static Unix timestamp + a synthetic
                // timer state the renderer ticks via the same RAF machinery
                // it uses for [type=timer] controls. The countdown key
                // resolves to seconds-until-expiry (clamped >= 0), so a
                // template can render [[[c:list:slug:countdown|duration:mm:ss]]]
                // and get a live ticker without any per-list timer control.
                $listData[$baseKey.':expires_at'] = $list->expires_at
                    ? (string) $list->expires_at->timestamp
                    : '';

                // Only a candidate here: it ships below, once the expression
                // controls are resolved, and only to an overlay that reads it.
                if ($list->expires_at !== null) {
                    $listCountdowns['list:'.$list->slug.':countdown'] = [
                        'mode' => 'countto',
                        'base_seconds' => 0,
                        'offset_seconds' => 0,
                        'running' => true,
                        'started_at' => null,
                        // Renderer parses with new Date(...) - ISO 8601 is
                        // the safe interchange format.
                        'target_datetime' => $list->expires_at->toIso8601String(),
                    ];
                }
            }

            // Filter expression controls: only ship those whose c:<broadcastKey>
            // is referenced in template_tags, plus any they transitively depend
            // on. An unreferenced expression with `now_ms()` still ticks the RAF
            // loop on every frame and cascades through every other watcher
            // subscribed to the data ref, so leaving them in the payload costs
            // O(N^2) re-evaluations per frame for a template that doesn't even
            // use them. Note: alert templates that reference c:<key> are not
            // considered here - those tags live on the alert template, not the
            // static one.
            $referencedControlKeys = [];
            foreach ((array) ($template->template_tags ?? []) as $tag) {
                if (is_string($tag) && str_starts_with($tag, 'c:')) {
                    $referencedControlKeys[substr($tag, 2)] = true;
                }
            }

            $registeredExpressionKeys = [];
            $queue = array_keys($referencedControlKeys);
            while (! empty($queue)) {
                $key = array_shift($queue);
                if (isset($registeredExpressionKeys[$key])) {
                    continue;
                }
                if (! isset($expressionsByKey[$key])) {
                    continue;
                }
                $registeredExpressionKeys[$key] = true;
                foreach ($expressionsByKey[$key]['dependencies'] as $dep) {
                    if (is_string($dep) && ! isset($registeredExpressionKeys[$dep])) {
                        $queue[] = $dep;
                    }
                }
            }

            $expressionControls = [];
            foreach (array_keys($registeredExpressionKeys) as $key) {
                $expressionControls[] = [
                    'key' => $key,
                    'expression' => $expressionsByKey[$key]['expression'],
                ];
            }

            // A List's countdown ticks four times a second in the renderer,
            // and every tick rewrites the overlay's data, so it ships only to
            // an overlay that reads it: in its own tags, or through an
            // expression it ships. Before this, every overlay ticked every
            // expiring List the account had, for as long as the List existed.
            $readsKey = $referencedControlKeys;
            foreach (array_keys($registeredExpressionKeys) as $key) {
                foreach ($expressionsByKey[$key]['dependencies'] as $dep) {
                    if (is_string($dep)) {
                        $readsKey[$dep] = true;
                    }
                }
            }
            foreach ($listCountdowns as $countdownKey => $state) {
                if (isset($readsKey[$countdownKey])) {
                    $timerStates[$countdownKey] = $state;
                }
            }

            // Expand the template-tag allowlist with any `t.<name>` references
            // that appear in expression controls but not in the template HTML.
            // Without this, an expression like `t.twitch.followers_total + t.twitch.subscribers_total`
            // would resolve empty unless the same tags were also written as `[[[...]]]`
            // somewhere in the HTML.
            $allowlist = (array) ($template->template_tags ?? []);
            foreach ($expressionControls as $exprCtrl) {
                foreach (OverlayControl::extractTwitchTagReferences((string) ($exprCtrl['expression'] ?? '')) as $tagName) {
                    $allowlist[] = $tagName;
                }
            }
            $allowlist = array_values(array_unique($allowlist));

            // Map and prune via the single source of truth
            $mapped = $this->mapper->mapForTemplate(
                $twitchData,
                $template->name,
                $allowlist,
                null,
                $user->foreachCaps()
            );

            // Build final data: Twitch data + controls + lists + Twitch ID
            $finalData = array_merge($mapped, $controlData, $listData, [
                'user_twitch_id' => $user->twitch_id,
                // The chat overlay joins Twitch IRC directly, and IRC addresses
                // channels by login (`JOIN #name`), not by the numeric id every
                // other integration uses. Shipped unconditionally next to the id
                // because it is one short public string, and deriving it in the
                // browser would mean an authenticated Helix call from an overlay
                // that deliberately holds no credentials.
                'user_login' => strtolower((string) ($user->twitch_data['login'] ?? '')),
                // [[[plinko_command]]], so a Plinko overlay's own copy says
                // the word the board actually listens for.
                'plinko_command' => $user->plinkoCommand(),
            ]);

            // Checkin pins, merged only when the template actually loops over
            // them: extractForeachTags always emits `<iterable>.count`, so a
            // foreach:checkins block puts `checkins.count` on the allowlist -
            // the same signal mapForTemplate uses for the Twitch iterables.
            // Live updates arrive as checkins.updated deltas; this is the one
            // full window the overlay ever receives.
            if (in_array('checkins.count', $allowlist, true)) {
                $finalData = array_merge($finalData, $this->buildCheckinData($user));
            }

            // Tower blocks, same gate: a foreach:tower block puts `tower.count`
            // on the allowlist. Live updates arrive as tower.updated deltas.
            if (in_array('tower.count', $allowlist, true)) {
                $finalData = array_merge($finalData, $this->buildTowerData($user));
            }

            // The Duck'n Quack pond, only for a template that draws one
            // ([[[duck_pond]]] puts `duck_pond` on the allowlist). Top-level,
            // not tag data: the pond is a Three.js scene that needs numbers
            // (each duck's motion inputs and the server's clock), not strings
            // for a tag pass. Live changes arrive as duck.updated deltas.
            $duckPond = in_array('duck_pond', $allowlist, true)
                ? app(DuckService::class)->pond($user)
                : null;

            // The Chat Makes Art round, the same way: only for a template that
            // draws it ([[[chat_art]]]), top-level, the whole round. Live
            // changes arrive as chat_art.updated broadcasts.
            $chatArt = in_array('chat_art', $allowlist, true)
                ? app(ChatArtService::class)->forOverlay($user)
                : null;

            // Preload every alert template owned by this user that could fire on
            // this static overlay (no targeting = fires everywhere, or explicitly
            // targets this overlay): its source (head, html, css + a content-hash
            // version) and its compiled_css. Shipped once on overlay mount so an
            // AlertTriggered can carry a slug and a version instead of the whole
            // template - Reverb refuses a broadcast over 10 KB, so a template that
            // only travelled on the broadcast could never be bigger than that.
            // A stale or missing copy is refetched via api.overlay.alert-source.
            // alert_sound_url for the same set is shipped alongside so the renderer
            // can emit <link rel="preload" as="audio"> tags on mount, shaving ~1s
            // off first-play latency vs. instantiating Audio() lazily on dispatch.
            $alertCssPreload = [];
            $alertSoundPreload = [];
            $alertSources = [];
            // Whether the emote library is worth downloading for this overlay.
            //
            // The library exists for exactly two alert fields (event.message.text
            // and event.user_input) plus the chat feed, but it was being fetched
            // by every overlay on every load - roughly 77 kB for most of them.
            //
            // Gating on "is this overlay targeted by an alert" would be WRONG:
            // an alert with no targeting fires on every static overlay, which is
            // the deliberate backward-compatible default. So the question is not
            // whether an alert can fire here (almost always yes) but whether any
            // alert that can fire here actually renders an emote-parsed field.
            //
            $alertsNeedEmotes = false;
            if ($template->type === 'static') {
                $alertTemplates = OverlayTemplate::query()
                    ->select(['id', 'slug', 'head', 'html', 'css', 'compiled_css', 'alert_sound_url'])
                    ->where('owner_id', $user->id)
                    ->where('type', 'alert')
                    ->with(['targetStaticOverlays:id'])
                    ->get();

                foreach ($alertTemplates as $alertTemplate) {
                    // Same rule the broadcast sites address alerts by.
                    if (! $alertsOverlay->firesOn($alertTemplate, $template, $user)) {
                        continue;
                    }
                    $html = (string) $alertTemplate->html;
                    if (str_contains($html, 'event.message.text') || str_contains($html, 'event.user_input')) {
                        $alertsNeedEmotes = true;
                    }
                    $alertSources[$alertTemplate->slug] = $alertTemplate->alertSource();
                    if (! empty($alertTemplate->compiled_css)) {
                        $alertCssPreload[$alertTemplate->slug] = $alertTemplate->compiled_css;
                    }
                    if (! empty($alertTemplate->alert_sound_url)) {
                        $alertSoundPreload[$alertTemplate->slug] = $alertTemplate->alert_sound_url;
                    }
                }
            }

            // Directly return JSON as a response so frontend can handle rendering
            return response()->json([
                'template' => [
                    'head' => $template->head,
                    'html' => $template->html,
                    'css' => $template->css,
                    'compiled_css' => $template->compiled_css,
                    'tags' => $template->template_tags,
                ],
                'alert_sources' => (object) $alertSources,
                'alert_css_preload' => $alertCssPreload,
                'alert_sound_preload' => $alertSoundPreload,
                // Tells the overlay whether to preload the emote library. Only a
                // hint: the renderer also loads it lazily if an alert turns up
                // needing it, so a template edited after this overlay mounted
                // still gets emotes rather than silently rendering codes.
                'alerts_need_emotes' => $alertsNeedEmotes,
                'meta' => [
                    'name' => $template->name,
                    'slug' => $template->slug,
                    'description' => $template->description,
                    'is_public' => $template->is_public,
                    'created_at' => $template->created_at,
                    'updated_at' => $template->updated_at,
                ],
                'data' => $finalData,
                'timer_states' => $timerStates,
                'expression_controls' => $expressionControls,
                'random_controls' => $randomControls,
                // Keys whose value is a font family the overlay loads itself.
                // Only the keys travel: the URL is derived from the family
                // name on the client, by the rule BunnyFonts documents, so a
                // control.updated broadcast needs nothing added to it.
                'webfont_controls' => $webfonts,
                'stream_live' => StreamSessionService::isLive($user),
                'locale' => $user->locale ?? 'en-US',
                // Chat display filters. They have to reach the client because
                // the overlay reads chat directly from Twitch - the server
                // never sees a message, so it cannot filter one. Reaching the
                // client means the hidden-logins list is visible to anyone
                // holding this overlay's token, which is already true of
                // everything else in this payload.
                'chat_filters' => $user->chatFilters(),
                // How many messages the chat foreach expands to. The other
                // foreach caps are applied server-side before this payload is
                // built; this one cannot be, because the overlay reads chat
                // directly from Twitch, so it travels to the client and becomes
                // the socket's window size.
                'chat_window' => $user->foreachCaps()['chat'],
                // The word the Plinko board listens for. Top-level as well as
                // in `data`, because `data` only carries tags the template
                // writes, and the board needs the word whatever the copy says.
                'plinko_command' => $user->plinkoCommand(),
                // The word that redacts a chat message (`!hide <text>`), or
                // null while the feature is off. The overlay reads chat
                // itself, so the word has to travel to it like the filters.
                'chat_redact_command' => $user->chatRedactCommand(),
                // How many checkin pins the overlay keeps. The initial window
                // above is already sliced to this; the client re-applies it
                // when trimming after each checkins.updated delta.
                'checkins_window' => $user->foreachCaps()['checkins'],
                // How many tower blocks the overlay keeps: the top of the
                // tower, at the platform ceiling. Applied when trimming
                // after each tower.updated delta.
                'tower_window' => TowerBlock::WINDOW,
                // null unless the template draws a pond (see above). The
                // server clock is re-stamped here, as late as the response
                // allows: the pond measures its own clock against it on
                // arrival, so every millisecond between this stamp and the
                // response leaving puts the ducks that far behind the referee.
                'duck_pond' => $duckPond === null ? null : ['server_now' => microtime(true)] + $duckPond,
                // null unless the template draws Chat Makes Art; its clock is
                // re-stamped as late as the pond's, for the same reason.
                'chat_art' => $chatArt === null ? null : ['server_now' => microtime(true)] + $chatArt,
            ]);

        } catch (Exception $e) {
            Log::error('Failed to render authenticated overlay', [
                'error' => $e->getMessage(),
                'template_slug' => $template->slug,
                'user_id' => $user->id,
            ]);

            return response()->json(['error' => 'Failed to render overlay'], 500);
        }
    }

    /**
     * The checkins iterable for the render payload: `checkins.count` plus
     * `checkins.N.<field>` for the newest pins, index 0 = newest, capped at
     * the user's `checkins` foreach cap. The count is the uncapped window
     * count, matching how the other iterables ship a raw count next to a
     * sliced list. Pin lifetime (per_stream vs persistent) comes from the
     * integration settings; per_stream with no open stream session is an
     * empty window, matching the counters that reset at go-live.
     *
     * @return array<string, string>
     */
    private function buildCheckinData(User $user): array
    {
        $pinLifetime = 'per_stream';

        $integration = ExternalIntegration::where('user_id', $user->id)
            ->where('service', 'checkin')
            ->where('enabled', true)
            ->first();

        if ($integration) {
            $pinLifetime = ($integration->settings ?? [])['pin_lifetime'] ?? 'per_stream';
        }

        $cap = $user->foreachCaps()['checkins'];

        $data = [
            'checkins.count' => (string) Checkin::windowCountFor($user, $pinLifetime),
        ];

        foreach (Checkin::windowFor($user, $pinLifetime, $cap) as $i => $checkin) {
            foreach ($checkin->toPinArray() as $field => $value) {
                $data["checkins.{$i}.{$field}"] = $value;
            }
        }

        return $data;
    }

    /**
     * The tower iterable for the render payload: `tower.count` (the true
     * height, uncapped) plus `tower.N.<field>` for the TOP TowerBlock::WINDOW
     * blocks, index 0 = the lowest block in the window. The camera follows
     * the top, so a taller tower only loses blocks nobody can see.
     *
     * @return array<string, string>
     */
    private function buildTowerData(User $user): array
    {
        $data = ['tower.count' => (string) TowerBlock::heightFor($user)];

        foreach (TowerBlock::windowFor($user, TowerBlock::WINDOW) as $i => $block) {
            foreach ($block->toBlockArray() as $field => $value) {
                $data["tower.{$i}.{$field}"] = $value;
            }
        }

        return $data;
    }

    /**
     * Sum the numeric items in a List for the [[[c:list:slug:sum]]] tag.
     * Whitespace-only / empty items are skipped (treated as 0, since
     * empties are common as placeholders and aren't really mistakes).
     * Any other non-numeric content fails loudly with an inline error
     * string identifying the list slug + offending value + position.
     * Streamers see the error directly in their overlay and can find +
     * fix the broken row.
     *
     * @param  array<int, string>  $items
     */
    private function sumListItems(string $slug, array $items): string
    {
        return ListItems::sum($slug, $items);
    }

    /**
     * Validation rules for the client-writable slice of the metadata json.
     * Only namespaced keys we understand survive normalizeMetadata() below.
     */
    /**
     * Save gate for the alert TTS and chat messages: every `[[[if]]]` closed,
     * no stray `else` / `endif`, no `foreach`. Same check and same wording as a
     * bot command reply, because AlertMessageRenderer runs the same block
     * engine before its tag pass.
     */
    private static function messageBlocksRule(): \Closure
    {
        return function (string $attribute, mixed $value, \Closure $fail): void {
            if (! is_string($value)) {
                return;
            }

            $problem = Conditionals::structuralProblem($value);

            if ($problem !== null) {
                $fail(Conditionals::describeProblem($problem));
            }
        };
    }

    private static function metadataRules(): array
    {
        return [
            'metadata' => 'sometimes|nullable|array',
            'metadata.block' => 'sometimes|array',
            'metadata.block.default_span' => 'required_with:metadata.block|array',
            'metadata.block.default_span.w' => 'required_with:metadata.block|integer|min:1|max:24',
            'metadata.block.default_span.h' => 'required_with:metadata.block|integer|min:1|max:24',
            // Builder state: grid + block placements with code snapshots. The
            // snapshots are what re-editing works from - the source blocks are
            // never dereferenced again after placement.
            'metadata.builder' => 'sometimes|nullable|array',
            'metadata.builder.version' => 'required_with:metadata.builder|integer|min:1',
            'metadata.builder.grid' => 'required_with:metadata.builder|array',
            'metadata.builder.grid.cols' => 'required_with:metadata.builder|integer|min:1|max:24',
            'metadata.builder.grid.rows' => 'required_with:metadata.builder|integer|min:1|max:24',
            'metadata.builder.grid.gap' => 'required_with:metadata.builder|integer|min:0|max:100',
            'metadata.builder.canvas' => 'required_with:metadata.builder|array',
            'metadata.builder.canvas.width' => 'required_with:metadata.builder|integer|min:16|max:7680',
            'metadata.builder.canvas.height' => 'required_with:metadata.builder|integer|min:16|max:4320',
            // The user's own overlay-level CSS and <head>, appended last at
            // compile time. They live here and not in the css/head columns
            // because those are recomposed from scratch on every Builder save.
            'metadata.builder.custom_css' => 'sometimes|nullable|string|max:65535',
            'metadata.builder.custom_head' => 'sometimes|nullable|string|max:65535',
            'metadata.builder.placements' => 'sometimes|array|max:40',
            'metadata.builder.placements.*.instance_id' => 'required|alpha_num:ascii|max:8',
            'metadata.builder.placements.*.block_template_id' => 'required|integer',
            'metadata.builder.placements.*.block_slug' => 'required|string|max:255',
            'metadata.builder.placements.*.block_name' => 'required|string|max:255',
            'metadata.builder.placements.*.x' => 'required|integer|min:1|max:24',
            'metadata.builder.placements.*.y' => 'required|integer|min:1|max:24',
            'metadata.builder.placements.*.w' => 'required|integer|min:1|max:24',
            'metadata.builder.placements.*.h' => 'required|integer|min:1|max:24',
            'metadata.builder.placements.*.snapshot' => 'required|array',
            'metadata.builder.placements.*.snapshot.head' => 'present|nullable|string|max:65535',
            'metadata.builder.placements.*.snapshot.html' => 'present|nullable|string|max:65535',
            'metadata.builder.placements.*.snapshot.css' => 'present|nullable|string|max:65535',
        ];
    }

    /**
     * Strip unknown keys from client-supplied metadata so arbitrary json can
     * never be persisted through this surface, and sanitize the builder
     * snapshots - they re-enter the editor and the compiled output on every
     * Builder re-save, so they get the same treatment as top-level fields.
     */
    private static function normalizeMetadata(array $validated): array
    {
        if (! array_key_exists('metadata', $validated)) {
            return $validated;
        }

        $metadata = $validated['metadata'] ? Arr::only($validated['metadata'], ['block', 'builder']) : [];

        // An explicit builder => null is the eject signal: drop the key.
        if (array_key_exists('builder', $metadata) && $metadata['builder'] === null) {
            unset($metadata['builder']);
        }

        if (isset($metadata['builder']['placements'])) {
            foreach ($metadata['builder']['placements'] as $i => $placement) {
                $metadata['builder']['placements'][$i]['snapshot'] = HtmlSanitizationService::sanitizeTemplateFields(
                    array_merge(['head' => '', 'html' => '', 'css' => ''], $placement['snapshot'] ?? [])
                );
            }
        }

        // The user's own CSS and <head> get the same treatment as the snapshots:
        // both re-enter the editor and the compiled output on every re-save.
        if (isset($metadata['builder'])) {
            $custom = HtmlSanitizationService::sanitizeTemplateFields([
                'css' => $metadata['builder']['custom_css'] ?? '',
                'head' => $metadata['builder']['custom_head'] ?? '',
            ]);
            $metadata['builder']['custom_css'] = $custom['css'];
            $metadata['builder']['custom_head'] = $custom['head'];
        }

        $validated['metadata'] = $metadata ?: null;

        return $validated;
    }

    /**
     * Store new template
     */
    public function store(Request $request, ImageUploadService $images)
    {
        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'description' => 'nullable|string',
            'head' => 'nullable|string',
            'html' => 'present|nullable|string',
            'css' => 'nullable|string',
            'compiled_css' => 'nullable|string',
            'type' => 'required|in:static,alert,block',
            'is_public' => 'boolean',
            'screenshot_url' => 'nullable|url|max:2048',
            'tts_message' => ['nullable', 'string', 'max:2000', self::messageBlocksRule()],
            'chat_message' => ['nullable', 'string', 'max:2000', self::messageBlocksRule()],
            'tts_delay_ms' => 'nullable|integer|min:0|max:60000',
            'alert_sound_url' => 'nullable|url|max:2048',
            ...self::metadataRules(),
        ]);

        $validated = HtmlSanitizationService::sanitizeTemplateFields($validated);
        $validated = self::normalizeMetadata($validated);

        $template = $request->user()->overlayTemplates()->create($validated);

        // Extract and store template tags
        $template->template_tags = $template->extractTemplateTags($request->user()->foreachCaps());
        $template->save();

        SignupJourneys::builtOverlay($request);

        if (! empty($validated['screenshot_url'])) {
            $images->claim($validated['screenshot_url']);
        }

        // For Inertia requests, redirect to the show page
        if ($request->wantsJson() && ! $request->header('X-Inertia')) {
            return response()->json([
                'template' => $template,
                'message' => 'Template created successfully',
            ]);
        }

        return redirect()->route('templates.show', $template)
            ->with('success', 'Template created successfully!');
    }

    /**
     * The page behind "Import .md": what the file is, where to get one, and
     * the drop zone. The example is the Math Engine Showcase on overlabels.com.
     */
    public function importPage()
    {
        return Inertia::render('templates/import', [
            'exampleUrl' => 'https://overlabels.com/overlay/'.self::IMPORT_EXAMPLE_SLUG.'/public',
        ]);
    }

    private const IMPORT_EXAMPLE_SLUG = 'elba-elbe-bergen-rockies';

    /**
     * Create a template from the markdown that `/overlay/{slug}/public.md`
     * emits - the other half of that document's closing "you can also paste
     * the source by hand".
     *
     * Same shape of result as the Copy button: source, the controls the
     * document defines (with their defaults and formulas), and an alert's
     * behaviour fields. Services, Lists and triggers are not in a copy and
     * are not in an import. Everything is validated with the rules store()
     * and the controls store apply, and a bad control anywhere in the file
     * rolls the template back - a half-imported overlay is worse than none.
     */
    public function import(Request $request): RedirectResponse
    {
        // A file, or the document's text pasted in. Errors land on `file`
        // either way: the page shows one message under one drop zone.
        $request->validate([
            'file' => ['required_without:markdown', 'nullable', 'file', 'max:1024'],
            'markdown' => ['required_without:file', 'nullable', 'string', 'max:1048576'],
        ], [
            'file.required_without' => 'Choose a .md file or paste the text of one.',
            'markdown.required_without' => 'Choose a .md file or paste the text of one.',
            'markdown.max' => 'That is more than 1 MB of text. An overlay document is never that big.',
        ]);

        $source = $request->hasFile('file') ? $request->file('file')->get() : (string) $request->input('markdown');

        try {
            $doc = OverlayMarkdown::parse($source);
        } catch (InvalidArgumentException $e) {
            throw ValidationException::withMessages(['file' => $e->getMessage()]);
        }

        $validator = Validator::make(Arr::except($doc, ['controls']), [
            'name' => 'required|string|max:255',
            'description' => 'nullable|string',
            'head' => 'nullable|string',
            'html' => 'nullable|string',
            'css' => 'nullable|string',
            'type' => 'required|in:static,alert,block',
            'tts_message' => ['nullable', 'string', 'max:2000', self::messageBlocksRule()],
            'chat_message' => ['nullable', 'string', 'max:2000', self::messageBlocksRule()],
            'tts_delay_ms' => 'nullable|integer|min:0|max:60000',
            'alert_sound_url' => 'nullable|url|max:2048',
        ]);

        if ($validator->fails()) {
            throw ValidationException::withMessages(['file' => 'Could not import: '.$validator->errors()->first()]);
        }

        // Absent alert fields fall through to the column defaults
        // (`tts_delay_ms` is NOT NULL) rather than being written as null.
        $fields = array_filter(
            HtmlSanitizationService::sanitizeTemplateFields($validator->validated()),
            fn ($value) => $value !== null,
        );
        $fields['is_public'] = false;

        $user = $request->user();

        [$template, $imported] = DB::transaction(function () use ($user, $fields, $doc) {
            $template = $user->overlayTemplates()->create($fields);
            $template->template_tags = $template->extractTemplateTags($user->foreachCaps());
            $template->save();

            $imported = 0;

            foreach ($doc['controls'] as $i => $item) {
                $validator = Validator::make($item, [
                    'key' => ['required', 'string', 'max:50', 'regex:'.OverlayControl::KEY_PATTERN, Rule::notIn(OverlayControl::RESERVED_KEYS)],
                    'label' => 'nullable|string|max:100',
                    'description' => 'nullable|string|max:1000',
                    'type' => 'required|in:'.implode(',', OverlayControl::TYPES),
                    'value' => 'nullable|string|max:1000',
                    'config' => 'nullable|array',
                    'config.expression' => 'nullable|string|max:500',
                ]);

                if ($validator->fails()) {
                    $key = is_string($item['key'] ?? null) ? $item['key'] : '#'.($i + 1);
                    throw ValidationException::withMessages([
                        'file' => "Control `$key` could not be imported: ".$validator->errors()->first(),
                    ]);
                }

                // A list_writer points at control and List IDs on the
                // author's account. They mean nothing here, same as in a fork.
                if ($item['type'] === 'list_writer') {
                    continue;
                }

                $config = $item['config'];
                $value = $item['value'];

                if ($item['type'] === 'expression') {
                    $expression = trim((string) ($config['expression'] ?? ''));

                    if ($expression === '') {
                        throw ValidationException::withMessages([
                            'file' => "Control `{$item['key']}` is an expression control without an expression.",
                        ]);
                    }

                    $config = [
                        'expression' => $expression,
                        'dependencies' => OverlayControl::extractExpressionDependencies($expression),
                    ];
                    $value = null;
                }

                OverlayControl::createForTemplate($template, $user, [
                    'key' => $item['key'],
                    'label' => $item['label'],
                    'description' => $item['description'],
                    'type' => $item['type'],
                    'value' => $value,
                    'config' => $config,
                    'sort_order' => $i,
                ]);

                $imported++;
            }

            return [$template, $imported];
        });

        SignupJourneys::builtOverlay($request);

        return redirect()->route('templates.show', $template)
            ->with('message', "Imported \"{$template->name}\" with $imported control".($imported === 1 ? '' : 's').'.')
            ->with('type', 'success');
    }

    /**
     * Update template
     */
    public function update(Request $request, OverlayTemplate $template)
    {
        // Check ownership
        if ($template->owner_id !== $request->user()->id) {
            abort(403);
        }

        $validated = $request->validate([
            'name' => 'sometimes|string|max:255',
            'description' => 'nullable|string',
            'head' => 'nullable|string',
            'html' => 'sometimes|nullable|string',
            'css' => 'nullable|string',
            'compiled_css' => 'nullable|string',
            'type' => 'sometimes|in:static,alert,block',
            'is_public' => 'sometimes|boolean',
            'tts_message' => ['sometimes', 'nullable', 'string', 'max:2000', self::messageBlocksRule()],
            'chat_message' => ['sometimes', 'nullable', 'string', 'max:2000', self::messageBlocksRule()],
            'tts_delay_ms' => 'sometimes|nullable|integer|min:0|max:60000',
            'alert_sound_url' => 'sometimes|nullable|url|max:2048',
            ...self::metadataRules(),
        ]);

        $validated = HtmlSanitizationService::sanitizeTemplateFields($validated);
        $validated = self::normalizeMetadata($validated);

        $template->update($validated);

        // Re-extract template tags if content changed
        if (isset($validated['html']) || isset($validated['css']) || isset($validated['js'])) {
            $template->template_tags = $template->extractTemplateTags($request->user()->foreachCaps());
            $template->save();
        }

        // Notify any open overlays to reload
        if ($request->user()->twitch_id) {
            TemplateUpdated::dispatch($template->slug, $request->user()->twitch_id);
        }

        // For Inertia requests, redirect to the show page with a success message
        if ($request->wantsJson()) {
            return response()->json([
                'template' => $template,
                'message' => 'Template updated successfully',
            ]);
        }

        return redirect()->route('templates.edit', $template)
            ->with('success', 'Template updated successfully!');
    }

    /**
     * Build the trigger preload payload for an alert template:
     *   - eventTypes: full Twitch event-type catalogue (display labels)
     *   - externalEventTypes: per-service external event-type catalogue
     *   - connectedServices: the services this user has enabled integrations for
     *   - assigned: { twitch: [{event_type, duration_ms, enabled}], external: [{service, event_type, duration_ms, enabled}] }
     *
     * "assigned" only contains rows currently bound to THIS template - other
     * templates' mappings stay invisible to this UI.
     */
    private function buildTriggerData(OverlayTemplate $template): array
    {
        $userId = $template->owner_id;

        $assignedTwitch = EventTemplateMapping::where('user_id', $userId)
            ->where('template_id', $template->id)
            ->get(['event_type', 'condition_type', 'condition_value', 'duration_ms', 'enabled'])
            ->map(fn (EventTemplateMapping $m) => [
                'event_type' => $m->event_type,
                'condition_type' => $m->condition_type,
                'condition_value' => $m->condition_value,
                'duration_ms' => $m->duration_ms,
                'enabled' => (bool) $m->enabled,
            ])
            ->values();

        $assignedExternal = ExternalEventTemplateMapping::where('user_id', $userId)
            ->where('overlay_template_id', $template->id)
            ->get(['service', 'event_type', 'condition_type', 'condition_value', 'duration_ms', 'enabled'])
            ->map(fn (ExternalEventTemplateMapping $m) => [
                'service' => $m->service,
                'event_type' => $m->event_type,
                'condition_type' => $m->condition_type,
                'condition_value' => $m->condition_value,
                'duration_ms' => $m->duration_ms,
                'enabled' => (bool) $m->enabled,
            ])
            ->values();

        $connectedServices = ExternalIntegration::where('user_id', $userId)
            ->where('enabled', true)
            ->pluck('service')
            ->toArray();

        return [
            'eventTypes' => EventTemplateMapping::EVENT_TYPES,
            'externalEventTypes' => ExternalEventTemplateMapping::SERVICE_EVENT_TYPES,
            // Which Twitch event types support a variant condition, and the
            // unit label for each (drives the per-row condition picker).
            'amountFields' => EventTemplateMapping::AMOUNT_FIELDS,
            // Which external (service => event types) support an amount
            // condition (donation variants). Same picker, "amount" unit.
            'externalAmountEventTypes' => ExternalEventTemplateMapping::AMOUNT_EVENT_TYPES,
            'connectedServices' => $connectedServices,
            'assigned' => [
                'twitch' => $assignedTwitch,
                'external' => $assignedExternal,
            ],
        ];
    }

    /**
     * Replace this alert template's trigger bindings.
     *
     * The UI is per-template: only rows where template_id = $template->id
     * (or overlay_template_id = $template->id for external) are owned by this
     * editor. Anything not present in the request body for THIS template is
     * deleted; rows owned by other templates are left untouched. Reassigning a
     * Twitch event to this template overrides the previous (user, event_type)
     * row because of the unique index - that is intentional.
     */
    public function updateTriggers(Request $request, OverlayTemplate $template): RedirectResponse
    {
        abort_unless($template->owner_id === auth()->id(), 403);
        abort_unless($template->type === 'alert', 422);

        $validated = $request->validate([
            'twitch' => ['nullable', 'array'],
            'twitch.*.event_type' => ['required', 'string', 'in:'.implode(',', array_keys(EventTemplateMapping::EVENT_TYPES))],
            'twitch.*.condition_type' => ['nullable', 'string', 'in:'.EventTemplateMapping::CONDITION_AT_LEAST.','.EventTemplateMapping::CONDITION_EXACTLY],
            'twitch.*.condition_value' => ['nullable', 'integer', 'min:1', 'max:100000000', 'required_with:twitch.*.condition_type'],
            'twitch.*.duration_ms' => ['required', 'integer', 'min:1000', 'max:999000'],
            'twitch.*.enabled' => ['required', 'boolean'],
            'external' => ['nullable', 'array'],
            'external.*.service' => ['required', 'string', 'in:'.implode(',', array_keys(ExternalEventTemplateMapping::SERVICE_EVENT_TYPES))],
            'external.*.event_type' => ['required', 'string'],
            'external.*.condition_type' => ['nullable', 'string', 'in:'.ExternalEventTemplateMapping::CONDITION_AT_LEAST.','.ExternalEventTemplateMapping::CONDITION_EXACTLY],
            'external.*.condition_value' => ['nullable', 'integer', 'min:1', 'max:100000000', 'required_with:external.*.condition_type'],
            'external.*.duration_ms' => ['required', 'integer', 'min:1000', 'max:999000'],
            'external.*.enabled' => ['required', 'boolean'],
        ]);

        $userId = auth()->id();
        $twitch = $validated['twitch'] ?? [];
        $external = $validated['external'] ?? [];

        foreach ($external as $row) {
            $service = $row['service'];
            $validEventTypes = array_keys(ExternalEventTemplateMapping::SERVICE_EVENT_TYPES[$service] ?? []);
            abort_if(
                ! in_array($row['event_type'], $validEventTypes, true),
                422,
                "Invalid event type '{$row['event_type']}' for service '{$service}'"
            );
        }

        $keptTwitchEventTypes = array_map(fn ($row) => $row['event_type'], $twitch);
        EventTemplateMapping::where('user_id', $userId)
            ->where('template_id', $template->id)
            ->when(! empty($keptTwitchEventTypes), fn ($q) => $q->whereNotIn('event_type', $keptTwitchEventTypes))
            ->delete();

        foreach ($twitch as $row) {
            // A condition only means something for amount-bearing events
            // (cheer bits, gift count, raid viewers). Strip it otherwise so a
            // stale picker value can't smuggle a non-matchable row in.
            $supportsCondition = isset(EventTemplateMapping::AMOUNT_FIELDS[$row['event_type']]);
            $conditionType = $supportsCondition ? ($row['condition_type'] ?? null) : null;
            $conditionValue = $conditionType !== null ? ($row['condition_value'] ?? null) : null;

            // Key on (user, template, event_type): each template owns one row
            // per event type, but many templates can map the same event type
            // with different conditions - that is what makes the variant ladder.
            EventTemplateMapping::updateOrCreate(
                [
                    'user_id' => $userId,
                    'template_id' => $template->id,
                    'event_type' => $row['event_type'],
                ],
                [
                    'condition_type' => $conditionType,
                    'condition_value' => $conditionValue,
                    'duration_ms' => $row['duration_ms'],
                    'enabled' => $row['enabled'],
                ]
            );

            // Non-amount events keep the one-template-per-event invariant:
            // there is no condition to tell two rows apart, so claiming the
            // event for this template releases it from any other. Amount-bearing
            // events skip this - multiple templates coexisting IS the variant set.
            if (! $supportsCondition) {
                EventTemplateMapping::where('user_id', $userId)
                    ->where('event_type', $row['event_type'])
                    ->where('template_id', '!=', $template->id)
                    ->delete();
            }
        }

        $keptExternalKeys = array_map(fn ($row) => $row['service'].':'.$row['event_type'], $external);
        ExternalEventTemplateMapping::where('user_id', $userId)
            ->where('overlay_template_id', $template->id)
            ->get()
            ->each(function (ExternalEventTemplateMapping $m) use ($keptExternalKeys) {
                if (! in_array($m->service.':'.$m->event_type, $keptExternalKeys, true)) {
                    $m->delete();
                }
            });

        foreach ($external as $row) {
            // A condition only means something for amount-bearing events
            // (donations). Strip it otherwise so a stale picker value can't
            // smuggle a non-matchable row in.
            $supportsCondition = ExternalEventTemplateMapping::supportsCondition($row['service'], $row['event_type']);
            $conditionType = $supportsCondition ? ($row['condition_type'] ?? null) : null;
            $conditionValue = $conditionType !== null ? ($row['condition_value'] ?? null) : null;

            // Key on (user, template, service, event_type): each template owns
            // one row per external event type, but many templates can map the
            // same donation with different conditions - the variant ladder.
            ExternalEventTemplateMapping::updateOrCreate(
                [
                    'user_id' => $userId,
                    'overlay_template_id' => $template->id,
                    'service' => $row['service'],
                    'event_type' => $row['event_type'],
                ],
                [
                    'condition_type' => $conditionType,
                    'condition_value' => $conditionValue,
                    'duration_ms' => $row['duration_ms'],
                    'enabled' => $row['enabled'],
                ]
            );

            // Non-amount events keep the one-template-per-event invariant:
            // there is no condition to tell two rows apart, so claiming the
            // event for this template releases it from any other. Amount-bearing
            // events skip this - multiple templates coexisting IS the variant set.
            if (! $supportsCondition) {
                ExternalEventTemplateMapping::where('user_id', $userId)
                    ->where('service', $row['service'])
                    ->where('event_type', $row['event_type'])
                    ->where('overlay_template_id', '!=', $template->id)
                    ->delete();
            }
        }

        return back()->with('message', 'Triggers saved.')->with('type', 'success');
    }

    /**
     * Update target static overlays for an alert template
     */
    public function updateTargetOverlays(Request $request, OverlayTemplate $template): RedirectResponse
    {
        abort_unless($template->owner_id === auth()->id(), 403);
        abort_unless($template->type === 'alert', 422);

        $validated = $request->validate([
            'overlay_ids' => ['nullable', 'array'],
            'overlay_ids.*' => ['integer', 'exists:overlay_templates,id'],
        ]);

        $ids = $validated['overlay_ids'] ?? [];

        if (! empty($ids)) {
            $validCount = OverlayTemplate::whereIn('id', $ids)
                ->where('owner_id', auth()->id())
                ->where('type', 'static')
                ->count();
            abort_if($validCount !== count($ids), 422, 'Invalid overlay IDs.');
        }

        $template->targetStaticOverlays()->sync($ids);

        return back()->with('message', 'Targeting settings saved.')->with('type', 'success');
    }

    /**
     * Update screenshot URL for a template
     */
    public function updateScreenshot(Request $request, OverlayTemplate $template, ImageUploadService $images): RedirectResponse
    {
        abort_unless($template->owner_id === auth()->id(), 403);

        $validated = $request->validate([
            'screenshot_url' => ['nullable', 'url', 'max:2048'],
        ]);

        $oldUrl = $template->screenshot_url;
        $newUrl = $validated['screenshot_url'];

        if ($oldUrl !== $newUrl) {
            // Delete the previous asset (guarded against forks that share the URL).
            $images->deleteByUrl($oldUrl, excludeTemplateId: $template->id);
        }

        $template->update(['screenshot_url' => $newUrl]);

        // Mark the new upload as claimed so the orphan sweeper leaves it alone.
        $images->claim($newUrl);

        return back()->with('message', 'Screenshot updated.')->with('type', 'success');
    }

    /**
     * Fork a template
     */
    public function fork(Request $request, OverlayTemplate $template)
    {
        // Check if the template is public or set to private by the owner
        if (! $template->is_public && $template->owner_id !== $request->user()->id) {
            abort(403, 'Cannot fork private template');
        }

        $validated = $request->validate([
            'type' => 'sometimes|nullable|in:static,block',
        ]);

        // Only a static source offers a target-type choice; alerts and blocks
        // always copy as themselves.
        $asType = $template->type === 'static' ? ($validated['type'] ?? null) : null;

        $fork = $template->fork($request->user(), $asType);

        $connectedServices = ExternalIntegration::where('user_id', $request->user()->id)
            ->where('enabled', true)
            ->pluck('service')
            ->toArray();

        $wizardPayload = [
            'template' => $fork,
            'source_controls' => $fork->_sourceControls,
            'has_controls' => $fork->_hasControls,
            'required_services' => $fork->_requiredServices,
            'connected_services' => $connectedServices,
        ];

        // Check if this is an AJAX request or a regular form submission
        if ($request->wantsJson()) {
            return response()->json([
                ...$wizardPayload,
                'message' => 'Template copied successfully',
            ]);
        }

        // Non-AJAX paths (Inertia router.post, blade form on overlay preview, etc.)
        // can't open the wizard inline, so flash the wizard payload onto the
        // session and redirect to the new template - the show page reads the
        // flash and triggers the wizard there. Without this, controls on the
        // forked template would never be imported through these entry points.
        return redirect()->route('templates.show', $fork)
            ->with('fork_wizard', $wizardPayload)
            ->with('success', 'Template copied successfully! The template "'.$fork->name.'" has been added to your templates.');
    }
}

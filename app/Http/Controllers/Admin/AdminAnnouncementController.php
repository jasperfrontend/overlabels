<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Jobs\SendNotifications;
use App\Models\AdminAuditLog;
use App\Models\User;
use App\Notifications\NotificationKinds;
use App\Notifications\NotificationPayload;
use App\Services\AdminAuditService;
use App\Services\Recipes\ProductAudience;
use App\Services\Recipes\RecipeCatalog;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Announcements from Overlabels (Part N, N6): a title, a body, a link and a
 * tone, to everyone or to the streamers who have product X installed and use
 * it. Each account's own grid decides where its copy goes. Every send is a
 * row in the admin audit log, which is also where this page reads its list
 * of earlier sends from.
 */
class AdminAnnouncementController extends Controller
{
    public const string AUDIENCE_EVERYONE = 'everyone';

    public const string AUDIENCE_PRODUCT = 'product';

    /** "Uses it" for an announcement: a real load in the access log's whole reach. */
    public const int ACTIVE_DAYS = 90;

    public function __construct(
        private readonly AdminAuditService $audit,
        private readonly RecipeCatalog $catalog,
    ) {}

    public function index(): Response
    {
        return Inertia::render('admin/announcements/index', [
            'products' => $this->products(),
            // Red is for removal and ban notices alone.
            'tones' => array_values(array_diff(NotificationKinds::TONES, ['removal'])),
            'sent' => AdminAuditLog::where('action', 'announcement.sent')
                ->with('admin:id,name')
                ->latest('created_at')
                ->limit(20)
                ->get()
                ->map(fn (AdminAuditLog $log) => [
                    'id' => $log->id,
                    'admin' => $log->admin?->name,
                    'created_at' => $log->created_at?->toIso8601String(),
                    ...$log->metadata,
                ]),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'title' => 'required|string|max:'.NotificationPayload::TITLE_MAX,
            'body' => 'nullable|string|max:2000',
            'link' => ['nullable', 'string', 'max:500', 'regex:#^/(?![/\\\\])#'],
            'tone' => ['required', Rule::in(array_diff(NotificationKinds::TONES, ['removal']))],
            'audience' => ['required', Rule::in([self::AUDIENCE_EVERYONE, self::AUDIENCE_PRODUCT])],
            'product' => ['nullable', 'required_if:audience,'.self::AUDIENCE_PRODUCT, Rule::in(array_keys($this->products()))],
        ], [
            'link.regex' => 'A link stays on Overlabels: start it with a single /.',
        ]);

        $payload = [
            'kind' => NotificationKinds::ANNOUNCEMENT,
            'title' => $data['title'],
            'body' => $data['body'] ?? null,
            'link' => $data['link'] ?? null,
            'tone' => $data['tone'],
            'details' => [],
        ];
        NotificationPayload::make(...$payload);

        $product = $data['audience'] === self::AUDIENCE_PRODUCT ? $data['product'] : null;
        $recipients = $product !== null
            ? ProductAudience::activeUserIds($product, now()->subDays(self::ACTIVE_DAYS))
            : User::where('is_system_user', false)->pluck('id')->all();

        SendNotifications::dispatch($recipients, $payload);

        $this->audit->log($request->user(), 'announcement.sent', null, null, [
            'title' => $payload['title'],
            'body' => $payload['body'],
            'link' => $payload['link'],
            'tone' => $payload['tone'],
            'audience' => $data['audience'],
            'product' => $product,
            'recipients' => count($recipients),
        ], $request);

        return redirect()
            ->route('admin.announcements.index')
            ->with('message', 'Announcement on its way to '.count($recipients).' '.(count($recipients) === 1 ? 'account' : 'accounts').'.');
    }

    /**
     * @return array<string, string> slug => name
     */
    private function products(): array
    {
        return collect($this->catalog->all())
            ->map(fn (array $manifest) => (string) ($manifest['name'] ?? ''))
            ->sort()
            ->all();
    }
}

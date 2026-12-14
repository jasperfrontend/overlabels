<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AdminAuditLog;
use App\Models\ExternalIntegration;
use App\Models\Kit;
use App\Models\ModerationRecord;
use App\Models\OverlayControl;
use App\Models\OverlayTemplate;
use App\Models\User;
use App\Services\AdminAuditService;
use App\Services\External\ExternalControlService;
use App\Services\UserDeletionService;
use App\Support\AdminTable\AdminTable;
use App\Support\AdminTable\Column;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class AdminUserController extends Controller
{
    /**
     * Donation-style integrations whose total_received seed value can be
     * (re)set from the admin panel. Each entry is [service_key => display_name].
     */
    private const SEEDABLE_SERVICES = [
        'kofi' => 'Ko-fi',
        'streamlabs' => 'Streamlabs',
        'fourthwall' => 'Fourthwall',
        'bmac' => 'Buy Me a Coffee',
        'throne' => 'Throne',
    ];

    public function __construct(
        private readonly AdminAuditService $audit,
        private readonly ExternalControlService $controlService,
    ) {}

    public function index(Request $request): Response
    {
        $query = User::withTrashed()
            ->withCount('overlayTemplates')
            ->withCount('overlayAccessTokens')
            // A removal or ban notice given to an earlier, erased account with the same Twitch id.
            ->addSelect(['warned_before' => ModerationRecord::query()
                ->selectRaw('1')
                ->whereColumn('moderation_records.twitch_id', 'users.twitch_id')
                ->whereColumn('moderation_records.created_at', '<', 'users.created_at')
                ->limit(1),
            ]);

        return Inertia::render('admin/users/index', AdminTable::for($query)
            ->columns([
                Column::text('name', 'Name')->field('users.name')->searchable()->sortable(),
                Column::text('twitch_id', 'Twitch ID')->field('users.twitch_id')->searchable()->sortable(),
                Column::choice('role', 'Role', ['user' => 'user', 'admin' => 'admin'])->field('users.role')->sortable(),
                Column::number('overlay_templates_count', 'Templates')->sortable(),
                Column::number('overlay_access_tokens_count', 'Tokens')->sortable(),
                // Biggest channels first: the accounts a raid's follow flood would come from (#343).
                Column::number('twitch_followers_total', 'Followers')->field('users.twitch_followers_total')->sortable(),
                Column::date('created_at', 'Joined')->field('users.created_at')->sortable(),
                Column::boolean('bot_enabled', 'Bot')->field('users.bot_enabled')->sortable(),
                Column::boolean('seen', 'Seen')->field("COALESCE((users.preferences->>'admin_seen')::boolean, false)")->sortable(),
            ])
            ->toggle('include_deleted', 'Include deleted', fn ($q, bool $on) => $on ? $q : $q->whereNull('users.deleted_at'))
            ->defaultSort('created_at', 'desc')
            ->primaryKey('users.id')
            ->perPage(25)
            ->searchPlaceholder('Name or Twitch ID')
            ->project(fn (User $user) => [
                'id' => $user->id,
                'name' => $user->name,
                'twitch_id' => $user->twitch_id,
                'role' => $user->role,
                'is_system_user' => (bool) $user->is_system_user,
                'bot_enabled' => (bool) $user->bot_enabled,
                'deleted_at' => $user->deleted_at,
                'created_at' => $user->created_at,
                'overlay_templates_count' => $user->overlay_templates_count,
                'overlay_access_tokens_count' => $user->overlay_access_tokens_count,
                'twitch_followers_total' => $user->twitch_followers_total,
                'warned_before' => $user->warned_before,
                'seen' => (bool) $user->preference('admin_seen', false),
            ])
            ->resolve($request));
    }

    public function show(int $id): Response
    {
        $user = User::withTrashed()->findOrFail($id);

        $recentTemplates = OverlayTemplate::where('owner_id', $user->id)
            ->latest()
            ->limit(5)
            ->get(['id', 'name', 'slug', 'type', 'is_public', 'created_at']);

        $accessTokens = $user->overlayAccessTokens()
            ->select(['id', 'name', 'token_prefix', 'is_active', 'expires_at', 'access_count', 'last_used_at'])
            ->latest()
            ->get();

        $recentAuditEntries = AdminAuditLog::where('target_type', 'User')
            ->where('target_id', $user->id)
            ->with('admin:id,name')
            ->latest()
            ->limit(10)
            ->get();

        $integrations = ExternalIntegration::where('user_id', $user->id)
            ->whereIn('service', array_keys(self::SEEDABLE_SERVICES))
            ->get()
            ->keyBy('service');

        $integrationSeeds = collect(self::SEEDABLE_SERVICES)
            ->map(function (string $label, string $service) use ($integrations) {
                $integration = $integrations->get($service);
                $settings = $integration?->settings ?? [];

                return [
                    'service' => $service,
                    'label' => $label,
                    'connected' => $integration !== null,
                    'seed_set' => ! empty($settings['donations_seed_set']),
                    'seed_value' => $settings['donations_seed_value'] ?? null,
                ];
            })
            ->values()
            ->all();

        $activeBan = $user->bans()->notExpired()->latest()->first();

        return Inertia::render('admin/users/show', [
            'user' => $user,
            'recentTemplates' => $recentTemplates,
            'accessTokens' => $accessTokens,
            'recentAuditEntries' => $recentAuditEntries,
            'integrationSeeds' => $integrationSeeds,
            'isBanned' => $user->isBanned(),
            'warnedBefore' => $user->twitch_id ? ModerationRecord::warnedBefore($user)->get()
                ->map(fn (ModerationRecord $r) => ['kind' => $r->kind, 'rule' => $r->rule, 'created_at' => $r->created_at->toISOString()])
                ->all() : [],
            'activeBan' => $activeBan ? [
                'id' => $activeBan->id,
                'comment' => $activeBan->comment,
                'expired_at' => $activeBan->expired_at?->toISOString(),
                'created_at' => $activeBan->created_at->toISOString(),
                'ip' => $activeBan->ip,
            ] : null,
        ]);
    }

    public function updateRole(Request $request, int $id): RedirectResponse
    {
        $user = User::withTrashed()->findOrFail($id);
        $admin = $request->user();

        $request->validate(['role' => 'required|in:user,admin']);

        if ($user->id === $admin->id) {
            return back()->withErrors(['role' => 'You cannot change your own role.']);
        }

        if ($user->isGhostUser()) {
            return back()->withErrors(['role' => 'Cannot change the ghost user role.']);
        }

        // Last-admin guard
        if ($user->role === 'admin' && $request->input('role') === 'user') {
            $adminCount = User::where('role', 'admin')->count();
            if ($adminCount <= 1) {
                return back()->withErrors(['role' => 'Cannot remove the last admin role.']);
            }
        }

        $oldRole = $user->role;
        $user->update(['role' => $request->input('role')]);

        $this->audit->log($admin, 'user.role_changed', 'User', $user->id, [
            'from' => $oldRole,
            'to' => $request->input('role'),
        ], $request);

        return back()->with('message', 'Role updated successfully.');
    }

    /**
     * "Seen": an admin has looked at this account's Twitch channel. A note for
     * the admin only - it grants and takes away nothing anywhere else.
     */
    public function updateSeen(Request $request, int $id): RedirectResponse
    {
        $user = User::withTrashed()->findOrFail($id);

        $validated = $request->validate(['seen' => 'required|boolean']);

        $user->setPreference('admin_seen', (bool) $validated['seen'])->save();

        return back();
    }

    public function destroy(Request $request, int $id, UserDeletionService $deletion): RedirectResponse
    {
        $user = User::withTrashed()->findOrFail($id);
        $admin = $request->user();

        $request->validate([
            'strategy' => 'required|in:delete_content,assign_ghost,delete_all',
        ]);

        if ($user->isGhostUser()) {
            return back()->withErrors(['strategy' => 'Cannot delete the ghost user.']);
        }

        if ($user->id === $admin->id) {
            return back()->withErrors(['strategy' => 'Cannot delete your own account.']);
        }

        $strategy = $request->input('strategy');

        // Audit before deletion so user_name / twitch_id are still legible
        // when the row gets hard-deleted under the delete_all strategy.
        $this->audit->log($admin, 'user.deleted', 'User', $user->id, [
            'strategy' => $strategy,
            'user_name' => $user->name,
            'twitch_id' => $user->twitch_id,
        ], $request);

        if ($strategy === 'delete_all') {
            $deletion->eraseAccount($user);

            return redirect()->route('admin.users.index')->with('message', 'User permanently deleted.');
        }

        if ($strategy === 'assign_ghost') {
            $ghost = User::ghostUser();

            OverlayTemplate::where('owner_id', $user->id)->update(['owner_id' => $ghost->id]);
            Kit::where('owner_id', $user->id)->update(['owner_id' => $ghost->id]);
            OverlayControl::where('user_id', $user->id)->update(['user_id' => $ghost->id]);
        }

        // delete_content + assign_ghost: revoke credentials, soft-delete the user
        // so restore() remains meaningful.
        $user->overlayAccessTokens()->delete();
        $user->eventsubSubscriptions()->delete();
        $user->delete();

        return redirect()->route('admin.users.index')->with('message', 'User deleted successfully.');
    }

    /**
     * Admin override for the total_received seed value on any donation-style
     * integration. Bypasses the one-time lock the user-facing settings enforce,
     * so admins can correct mistakes after the fact.
     *
     * Writes through the same service method the user-facing seed uses. It has
     * to be `total_received`, the running monetary total: `donations_received`
     * counts how many donations arrived, not what they were worth, and seeding
     * a euro amount into it silently inflates the count.
     */
    public function updateIntegrationSeed(Request $request, int $id, string $service): RedirectResponse
    {
        if (! array_key_exists($service, self::SEEDABLE_SERVICES)) {
            abort(404);
        }

        $user = User::withTrashed()->findOrFail($id);
        $admin = $request->user();

        // Matches the user-facing seed rule: these values are amounts, so a
        // seed the user set as 65.35 has to survive an admin round-trip.
        $validated = $request->validate([
            'initial_count' => 'required|numeric|decimal:0,2|min:0|max:9999999',
        ]);

        $integration = ExternalIntegration::where('user_id', $user->id)
            ->where('service', $service)
            ->first();

        if (! $integration) {
            $label = self::SEEDABLE_SERVICES[$service];

            return back()->withErrors(['initial_count' => "User has no $label integration."]);
        }

        $seedValue = $this->controlService->normalizeSeedAmount($validated['initial_count']);

        $this->controlService->seedTotalReceived($user, $service, $seedValue);

        $integration->settings = array_merge($integration->settings ?? [], [
            'donations_seed_set' => true,
            'donations_seed_value' => $seedValue,
        ]);
        $integration->save();

        $this->audit->log($admin, 'user.integration_seed_updated', 'User', $user->id, [
            'service' => $service,
            'initial_count' => $seedValue,
        ], $request);

        return back()->with('message', self::SEEDABLE_SERVICES[$service].' seed value updated.');
    }

    public function restore(Request $request, int $id): RedirectResponse
    {
        $user = User::withTrashed()->findOrFail($id);
        $admin = $request->user();

        $user->restore();

        $this->audit->log($admin, 'user.restored', 'User', $user->id, [
            'user_name' => $user->name,
        ], $request);

        return back()->with('message', 'User restored successfully.');
    }
}

<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\OverlayAccessToken;
use App\Notifications\RemovalNotices;
use App\Services\AdminAuditService;
use App\Support\AdminTable\AdminTable;
use App\Support\AdminTable\Column;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

class AdminAccessTokenController extends Controller
{
    public function __construct(private readonly AdminAuditService $audit) {}

    /** A link's state, from the same two columns OverlayAccessToken::isValid() reads. */
    private const STATUS_SQL = "CASE WHEN NOT overlay_access_tokens.is_active THEN 'inactive'"
        ." WHEN overlay_access_tokens.expires_at IS NOT NULL AND overlay_access_tokens.expires_at < NOW() THEN 'expired'"
        ." ELSE 'active' END";

    public function index(Request $request): Response
    {
        $query = OverlayAccessToken::query()->select([
            'overlay_access_tokens.id', 'overlay_access_tokens.name', 'overlay_access_tokens.token_prefix',
            'overlay_access_tokens.access_count', 'overlay_access_tokens.last_used_at',
            'overlay_access_tokens.expires_at', 'overlay_access_tokens.created_at',
        ])->selectRaw(self::STATUS_SQL.' AS status');

        return Inertia::render('admin/tokens/index', AdminTable::for($query)
            ->columns([
                Column::text('name', 'Name')->field('overlay_access_tokens.name')->searchable(),
                Column::user('owner', 'Owner', 'overlay_access_tokens.user_id')->searchable()->sortable(),
                Column::choice('status', 'Status', ['active' => 'Active', 'inactive' => 'Switched off', 'expired' => 'Expired'])
                    ->field(self::STATUS_SQL),
                Column::number('access_count', 'Uses')->field('overlay_access_tokens.access_count')->sortable(),
                Column::date('last_used_at', 'Last used')->field('overlay_access_tokens.last_used_at')->sortable(),
                Column::date('expires_at', 'Expires')->field('overlay_access_tokens.expires_at')->sortable(),
                Column::date('created_at', 'Created')->field('overlay_access_tokens.created_at')->sortable(),
            ])
            ->alsoSearch('overlay_access_tokens.token_prefix')
            ->searchPlaceholder('Name, prefix, owner or Twitch ID')
            ->defaultSort('created_at')
            ->perPage(50)
            ->project(fn (OverlayAccessToken $t) => [
                'id' => $t->id,
                'name' => $t->name,
                'token_prefix' => $t->token_prefix,
                'status' => $t->getAttribute('status'),
                'access_count' => $t->access_count,
                'last_used_at' => $t->last_used_at?->toIso8601String(),
                'expires_at' => $t->expires_at?->toIso8601String(),
                'created_at' => $t->created_at?->toIso8601String(),
                'owner_id' => $t->getAttribute('owner_user_id'),
                'owner_name' => $t->getAttribute('owner_user_name'),
            ])
            ->resolve($request));
    }

    public function show(OverlayAccessToken $token): Response
    {
        $token->load('user:id,name,twitch_id');

        $accessLogs = $token->accessLogs()
            ->latest('accessed_at')
            ->limit(50)
            ->get();

        return Inertia::render('admin/tokens/show', [
            'token' => $token,
            'accessLogs' => $accessLogs,
        ]);
    }

    public function prune(Request $request): RedirectResponse
    {
        $period = $request->input('period', '12');

        $query = OverlayAccessToken::where('access_count', 0);
        if ($period !== 'all') {
            $query->where('created_at', '<', now()->subMonths((int) $period));
        }

        $count = $query->count();
        $query->delete();

        $this->audit->log($request->user(), 'tokens.pruned', null, null, [
            'period' => $period,
            'deleted_count' => $count,
        ], $request);

        return back()->with('message', "Pruned {$count} unused token".($count === 1 ? '' : 's').'.');
    }

    public function destroy(Request $request, OverlayAccessToken $token): RedirectResponse
    {
        $reason = RemovalNotices::validateReason($request);

        DB::transaction(function () use ($request, $token, $reason) {
            $this->audit->log($request->user(), 'token.deleted', 'OverlayAccessToken', $token->id, [
                'prefix' => $token->token_prefix,
                'user_id' => $token->user_id,
                'rule' => $reason['rule'],
            ], $request);

            if ($token->user) {
                $name = $token->name ? ' "'.$token->name.'"' : '';
                RemovalNotices::send($token->user, 'disabled', 'your overlay link'.$name, $reason['rule'], $reason['facts']);
            }

            $token->accessLogs()->delete();
            $token->delete();
        });

        return redirect()->route('admin.tokens.index')->with('message', 'Token deleted.');
    }
}

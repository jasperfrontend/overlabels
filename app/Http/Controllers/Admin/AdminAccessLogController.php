<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\OverlayAccessLog;
use App\Services\AdminAuditService;
use App\Support\AdminTable\AdminTable;
use App\Support\AdminTable\Column;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class AdminAccessLogController extends Controller
{
    public function __construct(private readonly AdminAuditService $audit) {}

    public function index(Request $request): Response
    {
        // The token is joined so the search can reach its name, and its owner through it.
        $query = OverlayAccessLog::query()
            ->leftJoin('overlay_access_tokens as token', 'token.id', '=', 'overlay_access_logs.token_id')
            ->select([
                'overlay_access_logs.id', 'overlay_access_logs.template_slug', 'overlay_access_logs.ip_address',
                'overlay_access_logs.accessed_at', 'overlay_access_logs.token_id',
                'token.name as token_name', 'token.token_prefix as token_prefix',
            ]);

        return Inertia::render('admin/logs/index', AdminTable::for($query)
            ->columns([
                Column::text('template_slug', 'Template')->field('overlay_access_logs.template_slug')->searchable()->sortable(),
                Column::text('token_name', 'Token')->field('token.name')->searchable(),
                Column::user('owner', 'Owner', 'token.user_id')->searchable(),
                Column::text('ip_address', 'IP'),
                Column::date('accessed_at', 'Accessed')->field('overlay_access_logs.accessed_at')->range()->sortable(),
            ])
            ->alsoSearch('token.token_prefix')
            ->searchPlaceholder('Template, token or owner')
            ->defaultSort('accessed_at')
            ->primaryKey('overlay_access_logs.id')
            ->perPage(50)
            ->project(fn (OverlayAccessLog $log) => [
                'id' => $log->id,
                'template_slug' => $log->template_slug,
                'ip_address' => $log->ip_address,
                'accessed_at' => $log->accessed_at?->toIso8601String(),
                'token_id' => $log->token_id,
                'token_name' => $log->getAttribute('token_name'),
                'token_prefix' => $log->getAttribute('token_prefix'),
                'owner_id' => $log->getAttribute('owner_user_id'),
                'owner_name' => $log->getAttribute('owner_user_name'),
            ])
            ->resolve($request));
    }

    public function prune(Request $request): RedirectResponse
    {
        $period = $request->input('period', '90');

        $query = OverlayAccessLog::query();
        if ($period !== 'all') {
            $query->where('accessed_at', '<', now()->subDays((int) $period));
        }

        $count = $query->count();
        $query->delete();

        $this->audit->log($request->user(), 'access_logs.pruned', null, null, [
            'period' => $period,
            'deleted_count' => $count,
        ], $request);

        return back()->with('message', "Pruned {$count} access log entr".($count === 1 ? 'y' : 'ies').'.');
    }
}

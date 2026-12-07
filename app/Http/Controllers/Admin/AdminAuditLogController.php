<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AdminAuditLog;
use App\Support\AdminTable\AdminTable;
use App\Support\AdminTable\Column;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class AdminAuditLogController extends Controller
{
    public function index(Request $request): Response
    {
        $actions = AdminAuditLog::query()->distinct()->orderBy('action')->pluck('action')->all();

        return Inertia::render('admin/audit/index', AdminTable::for(AdminAuditLog::query())
            ->columns([
                Column::choice('action', 'Action', array_combine($actions, $actions))->field('admin_audit_logs.action')->sortable(),
                Column::user('admin', 'Admin', 'admin_audit_logs.admin_id')->searchable()->sortable(),
                // The account an action was taken on. Most targets are users; the rest
                // (a template, a ban) keep their type and id, and the free-text search
                // reaches them through the metadata.
                Column::user('target', 'Target', 'admin_audit_logs.target_id')
                    ->joinWhen("LOWER(admin_audit_logs.target_type) = 'user'")
                    ->searchable()
                    ->sortable(),
                Column::text('ip_address', 'IP')->field('admin_audit_logs.ip_address')->searchable()->sortable(),
                Column::date('created_at', 'When')->field('admin_audit_logs.created_at')->sortable()->range(),
            ])
            ->alsoSearch('admin_audit_logs.metadata')
            ->defaultSort('created_at', 'desc')
            ->perPage(50)
            ->searchPlaceholder('Admin, target, IP or details')
            ->project(fn (AdminAuditLog $log) => [
                'id' => $log->id,
                'action' => $log->action,
                'admin_id' => $log->admin_user_id,
                'admin_name' => $log->admin_user_name,
                'target_type' => $log->target_type,
                'target_id' => $log->target_id,
                'target_name' => $log->target_user_name,
                'ip_address' => $log->ip_address,
                'created_at' => $log->created_at,
            ])
            ->resolve($request));
    }
}

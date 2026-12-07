<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\OverlayReport;
use App\Models\User;
use App\Services\AdminAuditService;
use App\Support\AdminTable\AdminTable;
use App\Support\AdminTable\Column;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class AdminReportController extends Controller
{
    public function __construct(private readonly AdminAuditService $audit) {}

    public function index(Request $request): Response
    {
        $query = OverlayReport::with('template:id,slug,is_public');

        $table = AdminTable::for($query)
            ->columns([
                Column::text('template_name', 'Overlay')->field('overlay_reports.template_name')->searchable(),
                Column::choice('status', 'Status', [OverlayReport::STATUS_OPEN => 'Open', OverlayReport::STATUS_READ => 'Read'])
                    ->field('overlay_reports.status')->defaultChoice(OverlayReport::STATUS_OPEN)->sortable(),
                Column::user('reporter', 'Reporter', 'overlay_reports.reporter_user_id')->searchable(),
                Column::text('reason', 'Reason')->field('overlay_reports.reason')->searchable(),
                Column::date('created_at', 'Reported')->field('overlay_reports.created_at')->sortable(),
                Column::date('reviewed_at', 'Reviewed')->field('overlay_reports.reviewed_at')->sortable(),
                Column::user('reviewer', 'Reviewed by', 'overlay_reports.reviewed_by_id'),
            ])
            ->alsoSearch('overlay_reports.template_slug', 'overlay_reports.reporter_email')
            ->searchPlaceholder('Reason, overlay, reporter or email')
            ->defaultSort('created_at')
            ->perPage(50)
            ->project(fn (OverlayReport $report) => [
                'id' => $report->id,
                'reason' => $report->reason,
                'status' => $report->status,
                'ip_address' => $report->ip_address,
                'created_at' => $report->created_at,
                'reviewed_at' => $report->reviewed_at,
                'reviewer_id' => $report->getAttribute('reviewer_user_id'),
                'reviewer_name' => $report->getAttribute('reviewer_user_name'),
                'reporter' => [
                    // The joined account's name, else the email typed into the form (reporterLabel()).
                    'label' => $report->getAttribute('reporter_user_name') ?? $report->reporter_email,
                    'user_id' => $report->reporter_user_id,
                    // Anonymous reporters are unverified: the email was typed into
                    // a public form, never confirmed. The admin table says so.
                    'is_authenticated' => $report->reporter_user_id !== null,
                ],
                'template' => [
                    'name' => $report->template_name,
                    'slug' => $report->template_slug,
                    // Null once the overlay is deleted. The snapshot above still
                    // says what the report was about.
                    'id' => $report->overlay_template_id,
                    'url' => $report->overlay_template_id
                        ? route('overlay.public', $report->template_slug)
                        : null,
                    'admin_url' => $report->overlay_template_id
                        ? route('admin.templates.show', $report->overlay_template_id)
                        : null,
                    'is_public' => $report->template?->is_public ?? false,
                ],
            ])
            ->resolve($request);

        return Inertia::render('admin/reports/index', [
            ...$table,
            'stats' => [
                'open' => OverlayReport::where('status', OverlayReport::STATUS_OPEN)->count(),
                'read' => OverlayReport::where('status', OverlayReport::STATUS_READ)->count(),
            ],
        ]);
    }

    public function update(Request $request, OverlayReport $report): RedirectResponse
    {
        $admin = $this->resolveAdmin($request);

        $validated = $request->validate([
            'status' => 'required|in:open,read',
        ]);

        $isRead = $validated['status'] === OverlayReport::STATUS_READ;

        $report->update([
            'status' => $validated['status'],
            'reviewed_at' => $isRead ? now() : null,
            'reviewed_by_id' => $isRead ? $admin->id : null,
        ]);

        $this->audit->log($admin, 'report.status_changed', 'OverlayReport', $report->id, [
            'status' => $validated['status'],
            'template_slug' => $report->template_slug,
        ], $request);

        return back()->with('message', $isRead ? 'Report marked as read.' : 'Report reopened.');
    }

    public function destroy(Request $request, OverlayReport $report): RedirectResponse
    {
        $admin = $this->resolveAdmin($request);

        // The reason is copied into the audit log before the row goes: the
        // audit log is the append-only record of what admins acted on, and a
        // deleted report should not vanish from it without a trace.
        $this->audit->log($admin, 'report.deleted', 'OverlayReport', $report->id, [
            'template_slug' => $report->template_slug,
            'template_name' => $report->template_name,
            'reason' => $report->reason,
            'reporter' => $report->reporterLabel(),
        ], $request);

        $report->delete();

        return back()->with('message', 'Report deleted.');
    }

    private function resolveAdmin(Request $request): User
    {
        // During impersonation, get the real admin
        if ($realAdminId = $request->session()->get('real_admin_id')) {
            return User::findOrFail($realAdminId);
        }

        return $request->user();
    }
}

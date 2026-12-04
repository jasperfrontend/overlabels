<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\DuckDesign;
use App\Notifications\RemovalNotices;
use App\Services\AdminAuditService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Every viewer-designed duck (Duck Designer), newest first, for moderation.
 * The page draws each design at exactly the designer's preview size (and
 * 1x/2x/4x/6x), so what is judged is what the viewer saw. "Delete this"
 * removes the design (a duck already swimming keeps it until the round ends);
 * banning the author goes through the existing admin.bans.store.
 */
class AdminDuckDesignController extends Controller
{
    public function __construct(private readonly AdminAuditService $audit) {}

    public function index(Request $request): Response
    {
        $designs = DuckDesign::with('user:id,name,avatar,role,twitch_id,active_duck_design_id')
            ->latest('id')
            ->paginate(48)
            ->withQueryString();

        // Projected, never whole models: the admin page gets what it draws.
        $designs->through(fn (DuckDesign $d) => [
            'id' => $d->public_id,
            'design' => $d->design,
            'created_at' => $d->created_at,
            'swimming' => $d->user?->active_duck_design_id === $d->id,
            'owner' => $d->user ? [
                'id' => $d->user->id,
                'name' => $d->user->name,
                'avatar' => $d->user->avatar,
                'viewer' => $d->user->isDuckDesigner(),
                'admin' => $d->user->isAdmin(),
                'banned' => $d->user->isBanned(),
            ] : null,
        ]);

        return Inertia::render('admin/ducks/index', ['designs' => $designs]);
    }

    public function destroy(Request $request, string $publicId): RedirectResponse
    {
        $design = DuckDesign::with('user')->where('public_id', $publicId)->firstOrFail();
        $reason = RemovalNotices::validateReason($request);

        DB::transaction(function () use ($request, $design, $reason) {
            $design->delete();

            if ($design->user) {
                RemovalNotices::send($design->user, 'removed', 'your saved duck design', $reason['rule'], $reason['facts']);
            }

            $this->audit->log($request->user(), 'duck_design.deleted', 'DuckDesign', $design->id, [
                'public_id' => $design->public_id,
                'owner_id' => $design->user_id,
                'owner_name' => $design->user?->name,
                'design' => $design->design,
                'rule' => $reason['rule'],
            ], $request);
        });

        return back()->with('message', 'Duck design deleted.');
    }
}

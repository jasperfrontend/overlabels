<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\DuckDesign;
use App\Models\User;
use App\Notifications\RemovalNotices;
use App\Services\AdminAuditService;
use App\Support\AdminTable\AdminTable;
use App\Support\AdminTable\Column;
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
    /** A design swims when it is its designer's active one. */
    private const SWIMMING_SQL = "CASE WHEN owner_user.active_duck_design_id = duck_designs.id THEN '1' ELSE '0' END";

    public function __construct(private readonly AdminAuditService $audit) {}

    public function index(Request $request): Response
    {
        // The owner is the table's `owner` user column, joined as `owner_user`;
        // these are the extra owner fields the row draws.
        $query = DuckDesign::query()->select([
            'duck_designs.*',
            'owner_user.avatar as owner_avatar',
            'owner_user.role as owner_role',
        ])->selectRaw('COALESCE(owner_user.active_duck_design_id = duck_designs.id, false) AS swimming_now');

        return Inertia::render('admin/ducks/index', AdminTable::for($query)
            ->columns([
                Column::text('design', 'Duck'),
                Column::user('owner', 'Designer', 'duck_designs.user_id')->searchable()->sortable(),
                Column::text('public_id', 'ID')->field('duck_designs.public_id')->searchable(),
                Column::choice('swimming', 'Swimming', ['1' => 'Swimming', '0' => 'Not swimming'])
                    ->field(self::SWIMMING_SQL),
                Column::date('created_at', 'Created')->field('duck_designs.created_at')->sortable(),
            ])
            ->searchPlaceholder('Designer, Twitch ID or duck ID')
            ->defaultSort('duck_designs.id')
            ->perPage(48)
            // Projected, never whole models: the admin page gets what it draws.
            ->project(fn (DuckDesign $d) => [
                'id' => $d->public_id,
                'design' => $d->design,
                'created_at' => $d->created_at,
                'swimming' => $d->getAttribute('swimming_now') === true,
                'owner' => $d->getAttribute('owner_user_id') ? [
                    'id' => $d->getAttribute('owner_user_id'),
                    'name' => $d->getAttribute('owner_user_name'),
                    'avatar' => $d->getAttribute('owner_avatar'),
                    'viewer' => $d->getAttribute('owner_role') === User::ROLE_DUCK_DESIGNER,
                    'admin' => $d->getAttribute('owner_role') === 'admin',
                    'banned' => false,
                ] : null,
            ])
            ->after(fn (array $rows) => $this->withBanMarks($rows))
            ->resolve($request));
    }

    /** Whether each row's designer is banned, looked up for the page on screen only. */
    private function withBanMarks(array $rows): array
    {
        $ids = collect($rows)->pluck('owner.id')->filter()->unique()->values();
        $banned = $ids->isNotEmpty() ? User::whereIn('id', $ids)->banned()->pluck('id')->all() : [];

        return array_map(function (array $row) use ($banned) {
            if ($row['owner'] !== null) {
                $row['owner']['banned'] = in_array($row['owner']['id'], $banned);
            }

            return $row;
        }, $rows);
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

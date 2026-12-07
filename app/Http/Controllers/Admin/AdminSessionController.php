<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Support\AdminTable\AdminTable;
use App\Support\AdminTable\Column;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;
use Mchev\Banhammer\Models\Ban;

class AdminSessionController extends Controller
{
    public function index(Request $request): Response
    {
        // Never the payload: it is the session itself.
        $query = DB::table('sessions')->select(['sessions.id', 'sessions.ip_address', 'sessions.last_activity']);

        return Inertia::render('admin/sessions/index', AdminTable::for($query)
            ->columns([
                Column::user('user', 'User', 'sessions.user_id')->searchable()->sortable(),
                Column::text('ip_address', 'IP address')->field('sessions.ip_address')->searchable()->sortable(),
                Column::text('bans', 'Status'),
                Column::date('last_activity', 'Last activity')->field('sessions.last_activity')->sortable(),
                Column::text('id', 'Session ID'),
            ])
            ->searchPlaceholder('User, Twitch ID or IP')
            ->defaultSort('last_activity')
            ->primaryKey('sessions.id')
            ->perPage(50)
            ->project(fn (object $s) => [
                'id' => $s->id,
                'user_id' => $s->user_user_id,
                'user_name' => $s->user_user_name,
                'ip_address' => $s->ip_address,
                'last_activity' => date(DATE_ATOM, (int) $s->last_activity),
            ])
            ->after(fn (array $rows) => $this->withBanMarks($rows))
            ->resolve($request));
    }

    /**
     * Whether each row's account and IP are banned, looked up for the page
     * on screen only.
     *
     * @param  list<array<string, mixed>>  $rows
     * @return list<array<string, mixed>>
     */
    private function withBanMarks(array $rows): array
    {
        $userIds = collect($rows)->pluck('user_id')->filter()->unique()->values();
        $bannedUserIds = $userIds->isNotEmpty() ? User::whereIn('id', $userIds)->banned()->pluck('id')->all() : [];

        $ips = collect($rows)->pluck('ip_address')->filter()->unique()->values();
        $bannedIps = $ips->isNotEmpty() ? Ban::whereIn('ip', $ips)->notExpired()->pluck('ip')->all() : [];

        return array_map(fn (array $row) => [
            ...$row,
            'is_user_banned' => $row['user_id'] !== null && in_array($row['user_id'], $bannedUserIds),
            'is_ip_banned' => $row['ip_address'] !== null && in_array($row['ip_address'], $bannedIps),
        ], $rows);
    }

    public function destroy(Request $request, string $session): RedirectResponse
    {
        DB::table('sessions')->where('id', $session)->delete();

        return back()->with('message', 'Session invalidated.');
    }
}

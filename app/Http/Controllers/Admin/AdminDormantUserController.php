<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Support\AdminTable\AdminTable;
use App\Support\AdminTable\Column;
use App\Support\DormantUsers;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Accounts that do not use Overlabels (App\Support\DormantUsers). A list to
 * read, sorted so the ones who still stream come first. Nothing is deleted.
 */
class AdminDormantUserController extends Controller
{
    public function index(Request $request): Response
    {
        $date = fn (?string $value): ?string => $value === null ? null : Carbon::parse($value)->toISOString();

        return Inertia::render('admin/dormant-users/index', [
            ...AdminTable::for(DormantUsers::query())
                ->columns([
                    Column::text('name', 'Account')->field('users.name')->searchable()->sortable(),
                    Column::choice('status', 'Status', [
                        DormantUsers::DORMANT => 'Dormant',
                        DormantUsers::NEVER_LOADED => 'Installed, never loaded',
                    ])->field(DormantUsers::statusSql())->defaultChoice(DormantUsers::DORMANT),
                    Column::date('last_load_at', 'Last load')->field(DormantUsers::lastLoadSql())->sortable()
                        ->hint('The last time one of their overlay links was used, designer previews left out'),
                    Column::date('last_stream_at', 'Last stream')->field(DormantUsers::lastStreamSql())->sortable(),
                    Column::number('products_count', 'Products')->field(DormantUsers::productsSql())->sortable(),
                    Column::number('templates_count', 'Templates')->field(DormantUsers::templatesSql())->sortable(),
                    Column::boolean('bot_enabled', 'Bot')->field('users.bot_enabled')->sortable(),
                    Column::date('created_at', 'Joined')->field('users.created_at')->sortable(),
                ])
                ->alsoSearch('users.twitch_id')
                ->searchPlaceholder('Name or Twitch ID')
                ->defaultSort('last_stream_at')
                ->primaryKey('users.id')
                ->project(fn (User $user) => [
                    'id' => $user->id,
                    'name' => $user->name,
                    'status' => $user->getAttribute('dormant_status'),
                    'last_load_at' => $date($user->getAttribute('last_load_at')),
                    'last_stream_at' => $date($user->getAttribute('last_stream_at')),
                    'products_count' => (int) $user->getAttribute('products_count'),
                    'templates_count' => (int) $user->getAttribute('templates_count'),
                    'bot_enabled' => (bool) $user->bot_enabled,
                    'created_at' => $user->created_at,
                ])
                ->resolve($request),
            'quietDays' => DormantUsers::QUIET_DAYS,
            'setupHours' => DormantUsers::SETUP_HOURS,
        ]);
    }
}

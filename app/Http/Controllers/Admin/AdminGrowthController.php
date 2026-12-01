<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Sign-ups over time, for the growth chart. Counts per UTC hour, so the page
 * can cut them into days and weeks in the reader's own timezone.
 *
 * The same accounts the funnel counts: real ones, not system users, not soft
 * deleted. Accounts the idle sweep erased are gone from the table, so a day
 * counts the sign-ups that stayed, and the last two days can still shrink.
 */
class AdminGrowthController extends Controller
{
    /** Window choices in days; 0 is every account. */
    private const array WINDOWS = [30, 90, 365, 0];

    private const int DEFAULT_WINDOW = 90;

    public function index(Request $request): Response
    {
        $days = (int) $request->query('days', (string) self::DEFAULT_WINDOW);
        $days = in_array($days, self::WINDOWS, true) ? $days : self::DEFAULT_WINDOW;

        $accounts = fn () => User::query()->where('is_system_user', false);

        $since = $days > 0 ? now()->subDays($days) : $accounts()->min('created_at');

        $hours = $since === null ? collect() : $accounts()
            ->where('created_at', '>=', $since)
            ->select(DB::raw("extract(epoch from date_trunc('hour', created_at))::bigint as hour"), DB::raw('count(*) as signups'))
            ->groupBy('hour')
            ->orderBy('hour')
            ->toBase()
            ->get()
            ->map(fn (object $row) => [(int) $row->hour, (int) $row->signups]);

        return Inertia::render('admin/growth/index', [
            'hours' => $hours->values()->all(),
            'before' => $since === null ? 0 : $accounts()->where('created_at', '<', $since)->count(),
            'since' => $since === null ? null : Carbon::parse($since)->timestamp,
            'now' => now()->timestamp,
            'days' => $days,
            'windows' => self::WINDOWS,
        ]);
    }
}

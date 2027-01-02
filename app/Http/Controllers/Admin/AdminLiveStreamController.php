<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\StreamState;
use App\Support\AdminTable\AdminTable;
use App\Support\AdminTable\Column;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Who is live right now: the list behind the dashboard's "Live right now"
 * card. Same rule as StreamState::isConfidentlyLive(), so a stream.online
 * Helix has not confirmed yet is not on it.
 */
class AdminLiveStreamController extends Controller
{
    private const string LIVE_SINCE_SQL = '(SELECT stream_sessions.started_at FROM stream_sessions WHERE stream_sessions.id = stream_states.current_session_id)';

    public function index(Request $request): Response
    {
        $date = fn (?string $value): ?string => $value === null ? null : Carbon::parse($value)->toISOString();

        // AdminTable selects only the base table's own columns; a computed
        // column must be selected here or its cell stays empty.
        $query = StreamState::query()
            ->select('stream_states.*')
            ->selectRaw(self::LIVE_SINCE_SQL.' AS live_since')
            ->selectRaw("(SELECT users.twitch_data->>'login' FROM users WHERE users.id = stream_states.user_id) AS twitch_login")
            ->where('stream_states.state', StreamState::STATE_LIVE)
            ->where('stream_states.confidence', '>=', StreamState::CONFIDENCE_THRESHOLD)
            ->whereHas('user');

        return Inertia::render('admin/live/index', AdminTable::for($query)
            ->columns([
                Column::user('streamer', 'Streamer', 'stream_states.user_id')->searchable()->sortable(),
                Column::text('twitch_login', 'Twitch'),
                Column::date('live_since', 'Live since')
                    ->field(self::LIVE_SINCE_SQL)
                    ->sortable(),
                Column::date('last_verified_at', 'Last checked')->field('stream_states.last_verified_at')->sortable()
                    ->hint('The last time Twitch was asked whether this stream is still on'),
            ])
            ->defaultSort('live_since', 'desc')
            ->primaryKey('stream_states.id')
            ->perPage(50)
            ->searchPlaceholder('Name or Twitch ID')
            ->project(fn (StreamState $state) => [
                'id' => $state->id,
                'streamer_id' => $state->getAttribute('streamer_user_id'),
                'streamer_name' => $state->getAttribute('streamer_user_name'),
                'twitch_login' => $state->getAttribute('twitch_login'),
                'live_since' => $date($state->getAttribute('live_since')),
                'last_verified_at' => $state->last_verified_at,
            ])
            ->resolve($request));
    }
}

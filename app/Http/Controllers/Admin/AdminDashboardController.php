<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\OverlayTemplate;
use App\Models\StreamState;
use App\Models\TwitchEvent;
use App\Models\User;
use Inertia\Inertia;
use Inertia\Response;
use Mchev\Banhammer\Models\Ban;

class AdminDashboardController extends Controller
{
    public function index(): Response
    {
        $stats = [
            'users' => User::count(),
            'templates' => OverlayTemplate::count(),
            'events' => TwitchEvent::count(),
            // Same rule as StreamState::isConfidentlyLive(): Helix-verified, not
            // a bare stream.online that has not been confirmed yet.
            'live_now' => StreamState::where('state', StreamState::STATE_LIVE)
                ->where('confidence', '>=', StreamState::CONFIDENCE_THRESHOLD)
                ->whereHas('user')
                ->count(),
            'active_bans' => Ban::notExpired()->count(),
        ];

        return Inertia::render('admin/Dashboard', [
            'stats' => $stats,
        ]);
    }
}

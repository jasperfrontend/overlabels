<?php

use App\Http\Controllers\Admin\AdminAccessLogController;
use App\Http\Controllers\Admin\AdminAccessTokenController;
use App\Http\Controllers\Admin\AdminAnnouncementController;
use App\Http\Controllers\Admin\AdminAuditLogController;
use App\Http\Controllers\Admin\AdminBanController;
use App\Http\Controllers\Admin\AdminDashboardController;
use App\Http\Controllers\Admin\AdminDormantUserController;
use App\Http\Controllers\Admin\AdminDuckDesignController;
use App\Http\Controllers\Admin\AdminFunnelController;
use App\Http\Controllers\Admin\AdminGrowthController;
use App\Http\Controllers\Admin\AdminHighlightController;
use App\Http\Controllers\Admin\AdminKitController;
use App\Http\Controllers\Admin\AdminLiveStreamController;
use App\Http\Controllers\Admin\AdminLockdownController;
use App\Http\Controllers\Admin\AdminReportController;
use App\Http\Controllers\Admin\AdminSessionController;
use App\Http\Controllers\Admin\AdminTemplateController;
use App\Http\Controllers\Admin\AdminTwitchBotController;
use App\Http\Controllers\Admin\AdminTwitchEventController;
use App\Http\Controllers\Admin\AdminUpdateController;
use App\Http\Controllers\Admin\AdminUserController;
use App\Http\Controllers\Admin\AdminVoidUserController;
use App\Http\Controllers\Admin\ImpersonationController;
use Illuminate\Support\Facades\Route;

Route::prefix('admin')
    ->name('admin.')
    ->middleware(['admin.role'])
    ->group(function () {
        Route::get('/', [AdminDashboardController::class, 'index'])->name('dashboard');

        // Users
        Route::get('/users', [AdminUserController::class, 'index'])->name('users.index');
        Route::get('/users/{user}', [AdminUserController::class, 'show'])->name('users.show')->withTrashed();
        Route::patch('/users/{user}/role', [AdminUserController::class, 'updateRole'])->name('users.role')->withTrashed();
        Route::patch('/users/{user}/seen', [AdminUserController::class, 'updateSeen'])->name('users.seen')->withTrashed();
        Route::delete('/users/{user}', [AdminUserController::class, 'destroy'])->name('users.destroy');
        Route::post('/users/{user}/restore', [AdminUserController::class, 'restore'])->name('users.restore')->withTrashed();
        Route::post('/users/{user}/integration-seed/{service}', [AdminUserController::class, 'updateIntegrationSeed'])
            ->name('users.integration-seed')
            ->withTrashed()
            ->where('service', 'kofi|streamlabs|fourthwall|bmac|throne');

        // Welcome funnel: signup -> products -> install
        Route::get('/funnel', [AdminFunnelController::class, 'index'])->name('funnel.index');

        // Void users: new accounts that looked around and left (SignupJourneys)
        Route::get('/void-users', [AdminVoidUserController::class, 'index'])->name('void-users.index');
        Route::delete('/void-users/prune', [AdminVoidUserController::class, 'prune'])->name('void-users.prune');
        Route::get('/void-users/{journey}', [AdminVoidUserController::class, 'show'])->name('void-users.show');

        // Dormant users: accounts that do not use Overlabels (DormantUsers)
        Route::get('/dormant-users', [AdminDormantUserController::class, 'index'])->name('dormant-users.index');

        // Who is live right now (the dashboard card's list)
        Route::get('/live', [AdminLiveStreamController::class, 'index'])->name('live.index');

        // Sign-ups over time
        Route::get('/growth', [AdminGrowthController::class, 'index'])->name('growth.index');

        // Kits
        Route::get('/kits', [AdminKitController::class, 'index'])->name('kits.index');
        Route::post('/kits/{kit}/set-starter', [AdminKitController::class, 'setStarter'])->name('kits.set-starter');

        // Templates
        Route::get('/templates', [AdminTemplateController::class, 'index'])->name('templates.index');
        Route::get('/templates/{template}', [AdminTemplateController::class, 'show'])->name('templates.show');
        Route::patch('/templates/{template}', [AdminTemplateController::class, 'update'])->name('templates.update');
        Route::delete('/templates/{template}', [AdminTemplateController::class, 'destroy'])->name('templates.destroy');

        // Events
        Route::get('/events', [AdminTwitchEventController::class, 'index'])->name('events.index');
        Route::delete('/events/prune', [AdminTwitchEventController::class, 'prune'])->name('events.prune');
        Route::get('/events/{event}', [AdminTwitchEventController::class, 'show'])->name('events.show');
        Route::patch('/events/{event}', [AdminTwitchEventController::class, 'update'])->name('events.update');
        Route::delete('/events/{event}', [AdminTwitchEventController::class, 'destroy'])->name('events.destroy');
        Route::get('/external-events/{externalEvent}', [AdminTwitchEventController::class, 'showExternal'])->name('events.external.show');

        // Tags — categories must come before {tag} to avoid route conflict

        // Tokens
        Route::get('/tokens', [AdminAccessTokenController::class, 'index'])->name('tokens.index');
        Route::delete('/tokens/prune', [AdminAccessTokenController::class, 'prune'])->name('tokens.prune');
        Route::get('/tokens/{token}', [AdminAccessTokenController::class, 'show'])->name('tokens.show');
        Route::delete('/tokens/{token}', [AdminAccessTokenController::class, 'destroy'])->name('tokens.destroy');

        // Sessions
        Route::get('/sessions', [AdminSessionController::class, 'index'])->name('sessions.index');
        Route::delete('/sessions/{session}', [AdminSessionController::class, 'destroy'])->name('sessions.destroy');

        // Bans
        Route::get('/bans', [AdminBanController::class, 'index'])->name('bans.index');
        Route::post('/bans', [AdminBanController::class, 'store'])->name('bans.store');
        Route::delete('/bans/{ban}', [AdminBanController::class, 'destroy'])->name('bans.destroy');
        Route::post('/bans/from-session', [AdminBanController::class, 'banFromSession'])->name('bans.from-session');

        // Viewer-designed ducks (Duck Designer): see each at its true size, delete, ban the author.
        Route::get('/ducks', [AdminDuckDesignController::class, 'index'])->name('ducks.index');
        Route::delete('/ducks/{publicId}', [AdminDuckDesignController::class, 'destroy'])
            ->where('publicId', '[a-z0-9]{10}')
            ->name('ducks.destroy');

        // User reports (public overlays reported by visitors)
        Route::get('/reports', [AdminReportController::class, 'index'])->name('reports.index');
        Route::patch('/reports/{report}', [AdminReportController::class, 'update'])->name('reports.update');
        Route::delete('/reports/{report}', [AdminReportController::class, 'destroy'])->name('reports.destroy');

        // Logs
        Route::delete('/logs/prune', [AdminAccessLogController::class, 'prune'])->name('logs.prune');
        Route::get('/logs', [AdminAccessLogController::class, 'index'])->name('logs.index');
        Route::get('/audit', [AdminAuditLogController::class, 'index'])->name('audit.index');

        // Impersonation — stop must be before {user} to avoid "stop" being treated as a user ID
        Route::post('/impersonate/stop', [ImpersonationController::class, 'stop'])->name('impersonate.stop');
        Route::post('/impersonate/{user}', [ImpersonationController::class, 'start'])->name('impersonate.start');

        // Every button variant and size on one page, both themes side by side
        Route::inertia('/buttons', 'admin/Buttons')->name('buttons');

        // Lockdown
        Route::get('/lockdown', [AdminLockdownController::class, 'index'])->name('lockdown.index');
        Route::post('/lockdown/activate', [AdminLockdownController::class, 'activate'])->name('lockdown.activate');
        Route::post('/lockdown/deactivate', [AdminLockdownController::class, 'deactivate'])->name('lockdown.deactivate');

        // Twitch Bot (@overlabels shared account)
        Route::get('/twitchbot', [AdminTwitchBotController::class, 'index'])->name('twitchbot.index');

        // Announcements: one notification to everyone, or to a product's active streamers
        Route::get('/announcements', [AdminAnnouncementController::class, 'index'])->name('announcements.index');
        Route::post('/announcements', [AdminAnnouncementController::class, 'store'])->name('announcements.store');

        // Updates (blog-style platform announcements)
        Route::get('/updates', [AdminUpdateController::class, 'index'])->name('updates.index');
        Route::get('/updates/create', [AdminUpdateController::class, 'create'])->name('updates.create');
        Route::post('/updates', [AdminUpdateController::class, 'store'])->name('updates.store');
        Route::post('/updates/preview', [AdminUpdateController::class, 'storePreview'])->name('updates.preview.store');
        Route::get('/updates/preview/{key}', [AdminUpdateController::class, 'showPreview'])
            ->where('key', '[A-Za-z0-9]{40}')->name('updates.preview');
        Route::get('/updates/{update}/edit', [AdminUpdateController::class, 'edit'])->name('updates.edit');
        Route::put('/updates/{update}', [AdminUpdateController::class, 'update'])->name('updates.update');
        Route::delete('/updates/{update}', [AdminUpdateController::class, 'destroy'])->name('updates.destroy');

        // Dashboard highlights: short feature notes with one link each
        Route::get('/highlights', [AdminHighlightController::class, 'index'])->name('highlights.index');
        Route::get('/highlights/create', [AdminHighlightController::class, 'create'])->name('highlights.create');
        Route::post('/highlights', [AdminHighlightController::class, 'store'])->name('highlights.store');
        Route::get('/highlights/{highlight}/edit', [AdminHighlightController::class, 'edit'])->name('highlights.edit');
        Route::put('/highlights/{highlight}', [AdminHighlightController::class, 'update'])->name('highlights.update');
        Route::delete('/highlights/{highlight}', [AdminHighlightController::class, 'destroy'])->name('highlights.destroy');
    });

// Twitch Bot OAuth flow - must live at /auth/twitchbot/callback to match the Twitch app's
// registered redirect URI. Admin-only. Not under the /admin/ prefix.
Route::middleware(['admin.role'])->group(function () {
    Route::get('/auth/twitchbot', [AdminTwitchBotController::class, 'redirect'])->name('admin.twitchbot.redirect');
    Route::get('/auth/twitchbot/callback', [AdminTwitchBotController::class, 'callback'])->name('admin.twitchbot.callback');
});

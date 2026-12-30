<?php

use App\Jobs\VerifyStreamState;
use App\Models\AdminAuditLog;
use App\Models\BotChatOutbox;
use App\Models\Checkin;
use App\Models\ExternalEvent;
use App\Models\ImageUpload;
use App\Models\ListAppendHistory;
use App\Models\ListSnapshot;
use App\Models\ModerationRecord;
use App\Models\OverlayAccessLog;
use App\Models\OverlayReport;
use App\Models\OverloadReport;
use App\Models\StreamState;
use App\Models\TwitchEvent;
use App\Models\User;
use App\Notifications\NotificationPrune;
use App\Services\FireworksTimeZone;
use App\Services\ImageUploadService;
use App\Services\LockdownService;
use App\Services\StreamSessionService;
use App\Support\SignupJourneys;
use Illuminate\Foundation\Inspiring;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schedule;
use Illuminate\Support\Facades\Storage;
use Mchev\Banhammer\IP;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Artisan::command('lockdown:engage {reason? : Optional reason for the lockdown}', function (string $reason = '') {
    $lockdown = app(LockdownService::class);
    if ($lockdown->isActive()) {
        $this->error('System is already in lockdown.');

        return;
    }
    $ghost = User::where('is_system_user', true)->first();
    if (! $ghost) {
        $this->error('No system user found. Cannot engage lockdown via CLI.');

        return;
    }
    $request = Request::capture();
    $lockdown->activate($ghost, $request, $reason);
    $this->info('Lockdown engaged. All overlays are now offline.');
})->purpose('Engage system lockdown mode (emergency kill switch)');

Artisan::command('lockdown:release', function () {
    $lockdown = app(LockdownService::class);
    if (! $lockdown->isActive()) {
        $this->error('System is not in lockdown.');

        return;
    }
    $ghost = User::where('is_system_user', true)->first();
    if (! $ghost) {
        $this->error('No system user found. Cannot release lockdown via CLI.');

        return;
    }
    $request = Request::capture();
    $lockdown->deactivate($ghost, $request);
    $this->info('Lockdown lifted. Access tokens restored.');
})->purpose('Release system lockdown mode');

Artisan::command('stream:fake-live {twitch_id : The Twitch ID of the user to fake as live}', function (string $twitch_id) {
    $user = User::where('twitch_id', $twitch_id)->first();
    if (! $user) {
        $this->error("No user found with Twitch ID {$twitch_id}.");

        return;
    }
    $state = StreamState::forUser($user);
    if ($state->isConfidentlyLive()) {
        $this->warn("User {$user->name} is already confidently live (confidence {$state->confidence}).");

        return;
    }
    $session = app(StreamSessionService::class)->openSession($user);
    $state->update([
        'state' => StreamState::STATE_LIVE,
        'confidence' => 1.0,
        'current_session_id' => $session->id,
        'last_event_at' => now(),
        'last_verified_at' => now(),
        'grace_period_until' => null,
    ]);
    $this->info("User {$user->name} is now faked live (session #{$session->id}).");
    $this->line('Fire test events with the Twitch CLI now - controls will accumulate.');
    $this->line("Within ~5 min the safety-net scheduler may revert this if Helix disagrees; call stream:fake-offline {$twitch_id} when done.");
})->purpose('Force a user into live state for CLI testing (no Helix verification)');

Artisan::command('stream:fake-offline {twitch_id : The Twitch ID of the user to fake as offline}', function (string $twitch_id) {
    $user = User::where('twitch_id', $twitch_id)->first();
    if (! $user) {
        $this->error("No user found with Twitch ID {$twitch_id}.");

        return;
    }
    $state = StreamState::forUser($user);
    app(StreamSessionService::class)->closeSession($user);
    $state->update([
        'state' => StreamState::STATE_OFFLINE,
        'confidence' => 1.0,
        'current_session_id' => null,
        'helix_stream_id' => null,
        'grace_period_until' => null,
        'last_event_at' => now(),
        'last_verified_at' => now(),
    ]);
    $this->info("User {$user->name} is now faked offline.");
})->purpose('Force a user into offline state for CLI testing');

Artisan::command('ban:ip {ip : The IP address to ban} {comment? : Optional reason}', function (string $ip, ?string $comment = null) {
    if (IP::isBanned($ip)) {
        $this->error("IP {$ip} is already banned.");

        return;
    }
    IP::ban($ip, $comment ? ['comment' => $comment] : []);
    DB::table('sessions')->where('ip_address', $ip)->delete();
    $this->info("IP {$ip} has been banned and sessions invalidated.");
})->purpose('Ban an IP address');

Artisan::command('ban:unip {ip : The IP address to unban}', function (string $ip) {
    if (! IP::isBanned($ip)) {
        $this->error("IP {$ip} is not banned.");

        return;
    }
    IP::unban($ip);
    $this->info("IP {$ip} has been unbanned.");
})->purpose('Unban an IP address');

Artisan::command('ban:user {twitch_id : The Twitch ID of the user to ban} {comment? : Optional reason}', function (string $twitch_id, ?string $comment = null) {
    $user = User::where('twitch_id', $twitch_id)->first();
    if (! $user) {
        $this->error("No user found with Twitch ID {$twitch_id}.");

        return;
    }
    if ($user->isAdmin()) {
        $this->error('Cannot ban an admin user.');

        return;
    }
    if ($user->isBanned()) {
        $this->error("User {$user->name} is already banned.");

        return;
    }
    $user->ban(['comment' => $comment ?? 'Banned via CLI']);
    DB::table('sessions')->where('user_id', $user->id)->delete();
    $this->info("User {$user->name} (Twitch: {$twitch_id}) has been banned.");
})->purpose('Ban a user by Twitch ID');

// EventSub Health Monitoring - runs every hour. Ran report-only from Nov
// 21st to 22nd 2026 (the command had crashed on every run since April);
// --fix restored after the first reports were read (issue #342).
$eventsubMonitor = Schedule::command('eventsub:monitor --fix')
    ->hourly()
    ->withoutOverlapping()
    ->runInBackground()
    ->appendOutputTo(storage_path('logs/eventsub-monitor.log'));

// Dead-man's switch (Healthchecks.io), same shape as the backup's below: on
// the SCHEDULE, so a manual run cannot satisfy it. The command exits 1 on a
// crash or when fewer than 80% of subscriptions are enabled, and either sends
// the /fail ping; a monitor that stops running sends nothing, which the check
// reports once its grace period runs out. With runInBackground() the pings are
// sent by schedule:finish, which runs this event's after-callbacks.
if ($monitorHealthcheck = config('services.eventsub_monitor.healthcheck_url')) {
    $eventsubMonitor->pingOnSuccess($monitorHealthcheck)
        ->pingOnFailure(rtrim($monitorHealthcheck, '/').'/fail');
}

// Each account's follower total for /admin/users: which channels could drop a
// big raid's follow flood on the platform (#343). One Helix call per account.
Schedule::command('twitch:refresh-follower-counts')
    ->dailyAt('05:00')->withoutOverlapping();

// Prune Telescope entries older than 48 hours - keeps the DB from ballooning
Schedule::command('telescope:prune --hours=48')
    ->daily();

// Auto-prune high-volume log/event tables weekly (keeps last 90 days)
Schedule::call(fn () => OverlayAccessLog::where('accessed_at', '<', now()->subDays(90))->delete())
    ->weekly()->name('prune:access-logs')->withoutOverlapping();

Schedule::call(fn () => TwitchEvent::where('created_at', '<', now()->subDays(90))->delete())
    ->weekly()->name('prune:twitch-events')->withoutOverlapping();

Schedule::call(fn () => ExternalEvent::where('created_at', '<', now()->subDays(90))->delete())
    ->weekly()->name('prune:external-events')->withoutOverlapping();

// Auto-prune chat messages after 7 days, whatever became of them.
// bot_chat_outbox is a queue, not a log: once a row has been posted or dropped,
// its only remaining value is answering "why did the bot say that" (or not say
// it) for a few days. Nothing else reads it, and it was growing without bound.
//
// Sweeping on created_at covers all three states in one pass, including rows
// still unsent. Those used to be exempt because an unclaimed row was owed to a
// channel - that stopped being true when BotOutboxController started discarding
// anything older than BotChatOutbox::STALE_AFTER_SECONDS at claim time. A row
// that has sat here for seven days is never going out, so leaving it would only
// grow the table.
Schedule::call(fn () => BotChatOutbox::where('created_at', '<', now()->subDays(7))->delete())
    ->daily()->name('prune:bot-chat-outbox')->withoutOverlapping();

// Auto-prune handled overlay reports after 180 days. Only reports an admin has
// actually marked as read are swept, so nothing disappears out of the queue
// unreviewed. This is what caps how long a reporter's email and IP are kept,
// and the privacy policy commits to it.
Schedule::call(fn () => OverlayReport::where('status', OverlayReport::STATUS_READ)
    ->where('reviewed_at', '<', now()->subDays(180))
    ->delete()
)->daily()->name('prune:overlay-reports')->withoutOverlapping();

// Overlabels Overload Reports are kept 90 days, and the page says so (#345).
Schedule::call(fn () => OverloadReport::where('created_at', '<', now()->subDays(OverloadReport::KEEP_DAYS))->delete())
    ->daily()->name('prune:overload-reports')->withoutOverlapping();

// Void-user tracking: events 90 days, the journey row a year (SignupJourneys).
Schedule::call(fn () => SignupJourneys::prune())
    ->daily()->name('prune:signup-journeys')->withoutOverlapping();

// Auto-prune check-in pins after 90 days of not being touched. This table had
// no sweep at all: a viewer who typed !checkin once had their self-declared
// city, its coordinates and their Twitch identity held indefinitely, and
// `pin_lifetime = per_stream` only filters what is DISPLAYED, it never deletes
// a row. A city is not publicly retrievable about a Twitch viewer, so this is
// the one piece of third-party data on the platform that most needed a clock.
// Checking in again refreshes the pin, so an active viewer never ages out.
Schedule::call(fn () => Checkin::where('checked_in_at', '<', now()->subDays(90))->delete())
    ->daily()->name('prune:checkins')->withoutOverlapping();

// Auto-prune list append history after 90 days. The row records which viewer
// submitted which value, and its only mechanical use is same-stream dedup, so
// nothing needs it beyond the stream it was written in. It was append-only with
// no sweep, which for a long-lived raffle command meant a permanent ledger of
// viewer names against free text they typed.
Schedule::call(fn () => ListAppendHistory::where('fired_at', '<', now()->subDays(90))->delete())
    ->daily()->name('prune:list-append-history')->withoutOverlapping();

// Auto-prune ordinary notifications 90 days after they were made, read or not.
// Removal and ban notices are never pruned: NotificationPrune skips them by kind.
Schedule::call(fn () => NotificationPrune::run())
    ->daily()->name('prune:notifications')->withoutOverlapping();

// Auto-prune the moderation record after two years, like the admin audit log.
// It is kept past account erasure on purpose (a warning stays a warning), so
// this sweep is the only thing that ever removes a row.
Schedule::call(fn () => ModerationRecord::prune())
    ->daily()->name('prune:moderation-records')->withoutOverlapping();

// Auto-prune admin audit rows after two years. This table had no sweep at all,
// and its metadata names the user an action was taken against - including rows
// about accounts that no longer exist, since target_id has no foreign key to
// cascade from. Two years is long enough to answer "why was this account
// removed" and short enough that it is not a permanent record of a person.
Schedule::call(fn () => AdminAuditLog::where('created_at', '<', now()->subDays(730))->delete())
    ->daily()->name('prune:admin-audit-logs')->withoutOverlapping();

// Hard-delete accounts that did nothing in the 48 hours after signing up: no
// product installed, no active overlay token, nothing owned beyond the starter
// Kit copy onboarding gave them. See App\Services\IdleAccountSweep.
Schedule::command('users:prune-idle')
    ->hourly()
    ->withoutOverlapping()
    ->name('users:prune-idle')
    ->appendOutputTo(storage_path('logs/prune-idle-accounts.log'));

// One reminder for a product install still unfinished a day later, one
// "fully set up" (and, for a bot product, one chat line) when it finishes.
// See App\Services\Recipes\ProductSetupNotices.
Schedule::command('products:setup-notices')
    ->everyFiveMinutes()
    ->withoutOverlapping()
    ->name('products:setup-notices');

// The Fireworks Overlay's "Midnight in" goes back to the computer's own clock
// when the time the streamer gave it is up. See FireworksTimeZone.
Schedule::call(fn () => app(FireworksTimeZone::class)->endExpired())
    ->hourly()->name('fireworks:end-time-zones')->withoutOverlapping();

// Hard-delete Duck Designer viewer accounts idle for 90 days (no login, no
// design saved). Banned ones are kept. See PruneIdleDuckDesigners.
Schedule::command('ducks:prune-designers')
    ->dailyAt('04:30')
    ->withoutOverlapping()
    ->name('ducks:prune-designers');

// Auto-prune list snapshots older than 30 days. Pinned snapshots are
// exempt - streamers explicitly opt into keeping those forever. Runs
// daily so the 30-day window is honoured to the day (the privacy policy
// commits to this retention period).
Schedule::call(fn () => ListSnapshot::where('pinned', false)
    ->where('created_at', '<', now()->subDays(30))
    ->delete()
)->daily()->name('prune:list-snapshots')->withoutOverlapping();

// Sweep orphaned image uploads. Frontend uploads land in image_uploads
// unclaimed; if no template/kit save references them within 30 minutes (a post's
// featured image gets 7 days), delete the object and the row. Closes the abuse vector where someone uploads then
// abandons the form to use our bucket as free image hosting.
Schedule::call(function () {
    $service = app(ImageUploadService::class);
    $orphans = ImageUpload::orphaned()
        ->limit(200)
        ->get();

    foreach ($orphans as $orphan) {
        $service->deleteByUrl($orphan->url);
    }
})->everyFifteenMinutes()->name('images:sweep-orphans')->withoutOverlapping();

// Stream state safety net - catches stuck states if verification chain breaks
Schedule::call(function () {
    $stuckStates = StreamState::whereIn('state', ['starting', 'live', 'ending'])
        ->where(function ($query) {
            $query->where('last_verified_at', '<', now()->subMinutes(5))
                ->orWhereNull('last_verified_at');
        })
        ->with('user')
        ->get();

    foreach ($stuckStates as $state) {
        if ($state->user) {
            VerifyStreamState::dispatch($state->user)
                ->delay(now()->addSeconds(rand(1, 30)));
        }
    }
})->everyFiveMinutes()->name('stream-state:safety-net')->withoutOverlapping();

// Cleanup old logs - runs daily
Schedule::command('log:clear')
    ->daily()
    ->onFailure(function () {
        // Log cleanup failure if needed
    });

// Sweep aged-out list entries + finalize expired lists. Service is
// idempotent and broadcasts ListUpdated on actual changes so overlays
// react in real time.
Schedule::command('lists:sweep-expired')
    ->everyMinute()
    ->withoutOverlapping()
    ->name('lists:sweep-expired');

// Self-destruct sweep for temporary Bot Commands. Deletes commands
// whose destroy_at timer (set via `!ol cmd options <name> destroy <hours>`)
// has elapsed, plus any aliases that forward to them. DB-backed so timers
// survive restarts; idempotent.
Schedule::command('bot:sweep-destroyed')
    ->everyMinute()
    ->withoutOverlapping()
    ->name('bot:sweep-destroyed');

// Cleanup ElevenLabs TTS audio cache. Files are content-addressed by
// sha256(text + voice + model) so a cache miss after eviction just costs
// one re-synthesis. 7 days keeps frequent alert lines warm without letting
// the directory grow unbounded.
Schedule::call(function () {
    $disk = Storage::disk('public');
    if (! $disk->exists('tts')) {
        return;
    }
    $cutoff = now()->subDays(7)->getTimestamp();
    foreach ($disk->files('tts') as $file) {
        if ($disk->lastModified($file) < $cutoff) {
            $disk->delete($file);
        }
    }
})->weekly()->name('tts:cleanup')->withoutOverlapping();

// Daily Postgres dump to Cloudflare R2 and Scaleway. 16:00 UTC is 18:00 in
// Amsterdam (17:00 in winter), i.e. deliberately during waking hours.
//
// It used to run at 03:00 for the usual reason people pick 03:00: "backups go
// at night". That reasoning does not survive contact with this system. The
// dump is ~1.5 MB and takes about two seconds, so there is no load window to
// hide in, and the audience is worldwide - 03:00 here is the middle of the
// afternoon somewhere else, so there is no globally quiet hour to aim for.
// What 03:00 reliably did produce was an alert timed to arrive while the only
// person who can act on it was asleep. An alert nobody is awake to read is a
// worse alert.
//
// The scheduler container runs in UTC (config/app.php pins it), so this is a
// fixed instant year-round and does not drift with Dutch DST. The local clock
// time therefore shifts by an hour in winter, which is fine: the point is
// "while Jasper is awake", not a precise hour.
//
// Deliberately NOT ->runInBackground(): the command's own catch block is what
// sends the Discord alert, and detaching it would put failures out of reach of
// the scheduler's exit-code handling for no benefit on a job this short.
$backup = Schedule::command('backup:database')
    ->dailyAt('16:00')
    ->withoutOverlapping()
    ->name('backup:database')
    ->appendOutputTo(storage_path('logs/backup-database.log'));

/*
 * Dead-man's switch (Healthchecks.io).
 *
 * The Discord webhook inside BackupDatabase covers "the backup ran and failed".
 * It cannot cover "the backup never ran at all" - a dead scheduler container
 * sends nothing, and silence is indistinguishable from success. Healthchecks
 * alerts on the ABSENCE of this ping, so the check is owned by something that
 * is not us.
 *
 * Deliberately attached to the SCHEDULE and not to the command: a manual
 * `php artisan backup:database` then cannot satisfy the switch, so a scheduler
 * that has quietly stopped firing still gets reported.
 *
 * The `/fail` ping means a failed backup flips the check immediately rather
 * than waiting out the grace period, so Healthchecks and Discord agree.
 *
 * Laravel's pings are already best-effort - Event::pingCallback() catches
 * transport exceptions and reports them - so a Healthchecks outage can never
 * turn a good backup into a failed one.
 */
if ($healthcheck = config('services.backups.healthcheck_url')) {
    $backup->pingOnSuccess($healthcheck)
        ->pingOnFailure(rtrim($healthcheck, '/').'/fail');
}

<?php

namespace App\Providers;

use App\Broadcasting\MeteredBroadcaster;
use App\Events\UserRegistered;
use App\Listeners\OnboardNewUserListener;
use App\Models\BotAlias;
use App\Models\BotBuiltin;
use App\Models\BotChatOutbox;
use App\Models\BotCommand;
use App\Models\ExternalIntegration;
use App\Models\ListAppender;
use App\Models\ListMetaCommand;
use App\Models\RecipeChatTrigger;
use App\Models\User;
use App\Observers\BotChatOutboxObserver;
use App\Observers\BotCommandMapObserver;
use App\Observers\ChatArtCommandObserver;
use App\Observers\UserObserver;
use App\Services\Bot\BotPushAnnouncer;
use App\Services\BroadcastMeter;
use App\Services\DefaultTemplateProviderService;
use App\Services\EventMeter;
use App\Services\Revisions\OverlayRevisions;
use App\Services\TemplateDataMapperService;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Contracts\Broadcasting\Factory as BroadcastFactory;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Broadcast;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\ServiceProvider;
use Laravel\Telescope\TelescopeServiceProvider;
use SocialiteProviders\Manager\SocialiteWasCalled;
use SocialiteProviders\Twitch\Provider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        // Register DefaultTemplateProviderService as singleton
        // This ensures we only load template files once per request cycle
        $this->app->singleton(DefaultTemplateProviderService::class, function ($app) {
            return new DefaultTemplateProviderService;
        });

        // Register TemplateDataMapperService as singleton
        // This handles transformation of nested API data to flat template structure
        $this->app->singleton(TemplateDataMapperService::class, function ($app) {
            return new TemplateDataMapperService;
        });

        // One BroadcastMeter per request so its fail-fast "redis down" flag is
        // shared across the dashboard share and the Usage page reads.
        $this->app->singleton(BroadcastMeter::class);

        // Same per-request singleton treatment for the inbound-event meter.
        $this->app->singleton(EventMeter::class);

        // One announcer per request so its "already nudged the bot about this"
        // bag covers the whole request. Opting into the bot seeds fifteen
        // BotBuiltin rows in a loop; without the shared instance each row
        // would be its own synchronous broadcast.
        //
        // scoped(), NOT singleton(): a queue worker boots the container once
        // and keeps plain singletons for the life of the process, so the
        // dedupe list would never empty and every job after the first would
        // silently skip announcing. Scoped instances are forgotten between
        // jobs, which is exactly the lifetime this wants.
        $this->app->scoped(BotPushAnnouncer::class);

        // Overlay history: collects what a unit of work touched and records one
        // revision per overlay at its end. Scoped for the same reason as above,
        // and flushed at the end of every request, command and job (boot()).
        $this->app->scoped(OverlayRevisions::class);

        // Register Telescope only in local development
        // Use class_exists() to avoid autoload failure when Telescope is not installed (--no-dev)
        if ($this->app->isLocal() && class_exists(TelescopeServiceProvider::class)) {
            $this->app->register(TelescopeServiceProvider::class);
            $this->app->register(\App\Providers\TelescopeServiceProvider::class);
        }
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // Record the overlay history nobody labelled (OverlayRevisions), once
        // per unit of work: after the response, after an artisan command, and
        // after every queue job (a worker never terminates between jobs).
        $this->app->terminating(fn () => $this->app->make(OverlayRevisions::class)->flush());
        Queue::after(fn () => $this->app->make(OverlayRevisions::class)->flush());

        // kamal-proxy terminates TLS and forwards plain HTTP to the container,
        // so Laravel sees an http request and would generate http asset URLs -
        // which the browser then blocks as mixed content on an https page.
        // This is the thing that prevents that. `APP_FORCE_HTTPS` in
        // config/deploy.yml is NOT; nothing reads it.
        if (config('app.env') === 'production') {
            URL::forceScheme('https');
        }

        // Force HTTPS if APP_URL contains https
        if (str_starts_with(config('app.url'), 'https://')) {
            URL::forceScheme('https');
        }

        // Metered broadcaster: decorate the configured underlying connection
        // (reverb) so every broadcast is counted per user before delivery.
        // Active only when BROADCAST_CONNECTION=metered.
        Broadcast::extend('metered', function ($app, array $config) {
            $inner = $app->make(BroadcastFactory::class)->connection($config['connection'] ?? 'reverb');

            return new MeteredBroadcaster($inner, $app->make(BroadcastMeter::class));
        });

        // Configure rate limiters
        RateLimiter::for('overlay', function (Request $request) {
            return Limit::perMinute(100)->by($request->ip());
        });

        // You can also add more specific rate limiters
        RateLimiter::for('overlay-api', function (Request $request) {
            return Limit::perMinute(60)->by($request->user()?->id ?: $request->ip());
        });

        // Rate limiter for failed authentication attempts
        RateLimiter::for('overlay-auth-failed', function (Request $request) {
            return Limit::perMinute(5)->by($request->ip());
        });

        // Image uploads: 20/hour per user, 100/hour per IP. Generous for
        // normal use, hostile to abuse. Frontend uploads are routed through
        // our backend so this is the only choke point.
        RateLimiter::for('image-upload', function (Request $request) {
            $userId = $request->user()?->id;

            return [
                Limit::perHour(20)->by($userId ?: $request->ip()),
                Limit::perHour(100)->by($request->ip()),
            ];
        });

        // Public overlay reports. Deliberately tight: a real person reports a
        // handful of overlays in their life, so anything above this is spam.
        // Keyed per IP because the endpoint is open to logged-out visitors,
        // and this limiter is the main thing standing in for a captcha.
        RateLimiter::for('overlay-report', function (Request $request) {
            return [
                Limit::perHour(3)->by($request->ip()),
                Limit::perDay(10)->by($request->ip()),
            ];
        });

        // Bot internal endpoints (token/commands/controls/outbox/settings and
        // the chat game doors). The bot is one container on the same Linode
        // host, so every call arrives from one address and this bucket is
        // shared by ALL channels. It is a backstop against a leaked internal
        // secret or a looping bot, not a capacity number: since Dec 2026
        // !stack, !checkin and the duck verbs reach us once per chat message,
        // and one busy channel must not starve every other channel's replies.
        RateLimiter::for('bot-internal', function (Request $request) {
            return Limit::perMinute(6000)->by('bot-internal:'.$request->ip());
        });

        // Template creation. Every one of these writes a row and burns a slug,
        // and until Aug 2026 none of them were limited at all: the only guard on
        // templates.store and templates.fork was "are you logged in". The other
        // limiters here all face the overlay-serving and bot-ingress side, so
        // nothing covered authoring. Keyed per user because creating a template
        // requires a session, so the Twitch account is the real identity; the IP
        // fallback is only there for safety if that ever stops being true.
        // 30/min is far above what a person clicking Copy can manage and far
        // below what a script does, and the hourly bucket is what actually caps
        // sustained abuse.
        RateLimiter::for('template-write', function (Request $request) {
            $key = $request->user()?->id ?: $request->ip();

            return [
                Limit::perMinute(30)->by('template-write:'.$key),
                Limit::perHour(200)->by('template-write:'.$key),
            ];
        });

        // Forking a kit is the amplified path: Kit::fork() loops the kit's
        // templates and forks each one, so a single request creates as many rows
        // as the kit holds rather than one. Kits are capped at 50 templates
        // (KitController), so this bucket is deliberately much tighter than
        // template-write - 10/hour * 50 is already 500 rows. Forking a kit is
        // also a rare deliberate act: the largest kit in existence holds 9
        // templates and onboarding forks the starter kit exactly once.
        RateLimiter::for('kit-fork', function (Request $request) {
            $key = $request->user()?->id ?: $request->ip();

            return [
                Limit::perMinute(3)->by('kit-fork:'.$key),
                Limit::perHour(10)->by('kit-fork:'.$key),
            ];
        });

        // Installing a product is a single recipe install, already guarded
        // idempotent by ProductController - unlike kit-fork this has no
        // per-request amplification, so it does not need kit-fork's tight
        // bucket. Sized off the products page itself: up to 8 products, a
        // person could plausibly click install/retry a handful of times on
        // each while connecting a service, with headroom for a slow OAuth
        // round trip. 20/min is a backstop against a tight script loop; the
        // hourly bucket is the one that actually bounds a session.
        RateLimiter::for('product-install', function (Request $request) {
            $key = $request->user()?->id ?: $request->ip();

            return [
                Limit::perMinute(20)->by('product-install:'.$key),
                Limit::perHour(60)->by('product-install:'.$key),
            ];
        });

        // The living title's settings endpoints each end in a Helix call, and
        // three of them in a WRITE to the streamer's channel: save and resume
        // render at once and PATCH the title, the category picker PATCHes
        // game_id. Without a limiter a session could fire those endlessly and
        // Overlabels would relay every one to Twitch. Keyed per user because
        // the Twitch account is the identity; the IP fallback is safety only.
        // 10/min is far above a person clicking Save and far below a loop.
        RateLimiter::for('twitch-write', function (Request $request) {
            $key = $request->user()?->id ?: $request->ip();

            return [
                Limit::perMinute(10)->by('twitch-write:'.$key),
                Limit::perHour(60)->by('twitch-write:'.$key),
            ];
        });

        // The read side of the same page: the live preview renders against
        // Helix (cached, but a cold cache is six calls) and the category box
        // is one Helix search per request. The client debounces both; this
        // is for the client that does not.
        RateLimiter::for('twitch-read', function (Request $request) {
            $key = $request->user()?->id ?: $request->ip();

            return [
                Limit::perMinute(30)->by('twitch-read:'.$key),
                Limit::perHour(300)->by('twitch-read:'.$key),
            ];
        });

        Event::listen(function (SocialiteWasCalled $event) {
            $event->extendSocialite('twitch', Provider::class);
        });

        Event::listen(
            UserRegistered::class,
            OnboardNewUserListener::class
        );

        // BridgePickerLandedToControl is registered via auto-discovery
        // (Laravel scans app/Listeners and binds any handle* method by its
        // typed event parameter), so no explicit Event::listen() call is
        // needed. This also auto-binds RecomputeExpressionControls::handleBatch
        // and ListWriterAppend::handleBatch to ControlValuesBatchUpdated, so a
        // batched service tick drives the same cascades as a single update.

        User::observe(UserObserver::class);

        // Everything the bot's command map is built from. This list must stay
        // in step with BotCommandMapController::index(), which is the endpoint the
        // bot reads - a model that feeds that response but is missing here is
        // one whose changes the bot won't see for up to a minute.
        foreach ([
            BotBuiltin::class,
            BotCommand::class,
            BotAlias::class,
            RecipeChatTrigger::class,
            ListAppender::class,
            ListMetaCommand::class,
        ] as $model) {
            $model::observe(BotCommandMapObserver::class);
        }
        // Chat Makes Art's word lives on its integration row; only that row moves the map.
        ExternalIntegration::observe(ChatArtCommandObserver::class);

        // Queued chat messages: nudge the bot to drain the outbox immediately
        // rather than waiting up to 2s for its next poll.
        BotChatOutbox::observe(BotChatOutboxObserver::class);
    }
}

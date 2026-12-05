<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Third Party Services
    |--------------------------------------------------------------------------
    |
    | This file is for storing the credentials for third party services such
    | as Mailgun, Postmark, AWS and more. This file provides the de facto
    | location for this type of information, allowing packages to have
    | a conventional file to locate the various service credentials.
    |
    */

    'twitch' => [
        // Default to '' so secret-less environments (CI, fresh installs) don't
        // fatal when services type these into non-nullable string properties.
        'client_id' => env('TWITCH_CLIENT_ID', ''),
        'client_secret' => env('TWITCH_CLIENT_SECRET', ''),
        'redirect' => env('TWITCH_REDIRECT_URI'),
        'cache_ttl' => (int) env('TWITCH_CACHE_TTL', 10),
        // Shared with the Cloudflare front desk Worker, which posts queued
        // EventSub batches to /api/twitch/webhook/batch. Empty = endpoint off.
        // See docs/design/eventsub-front-desk.md.
        'front_desk_secret' => env('FRONT_DESK_SECRET', ''),
    ],

    // The Overlabels Twitch Extension ("Duck'n Quack by Overlabels", Part D).
    // A separate Twitch app from the two above. `secrets` are the console's
    // base64 "Key" values, comma separated: after a rotation both keys are
    // valid for an hour. Empty = every extension request is refused.
    // `allow_in_development` lets a receipt for an in-development product
    // (no Bits taken) mint a duck: local and Hosted Test only, never prod.
    'twitch_extension' => [
        'client_id' => env('TWITCH_EXTENSION_CLIENT_ID', ''),
        'secrets' => env('TWITCH_EXTENSION_SECRETS', ''),
        'mint_sku' => env('TWITCH_EXTENSION_MINT_SKU', 'duck-mint'),
        'mint_bits' => 100,
        'allow_in_development' => (bool) env('TWITCH_EXTENSION_ALLOW_IN_DEVELOPMENT', false),
        // The switch-over (Part D, E7): only a minted duck swims. Off until the
        // extension is live on Twitch, or nobody could make a design swim.
        'mint_required' => (bool) env('DUCK_MINT_REQUIRED', false),
    ],

    // Paddle is the merchant of record for the Overlabels store (one-off
    // product purchases, no subscriptions). The webhook secret belongs to ONE
    // notification destination and is not the API key. Sandbox and live are
    // separate accounts with separate keys, secrets and ids.
    'paddle' => [
        'environment' => env('PADDLE_ENVIRONMENT', 'sandbox'),
        'api_key' => env('PADDLE_API_KEY'),
        'client_token' => env('PADDLE_CLIENT_TOKEN'),
        'webhook_secret' => env('PADDLE_WEBHOOK_SECRET'),
    ],

    'streamlabs' => [
        'client_id' => env('STREAMLABS_CLIENT_ID'),
        'client_secret' => env('STREAMLABS_CLIENT_SECRET'),
        'listener_secret' => env('STREAMLABS_LISTENER_SECRET'),
    ],

    'fourthwall' => [
        'client_id' => env('FW_CLIENT_ID'),
        'client_secret' => env('FW_CLIENT_SECRET'),
        'auth_url' => env('FW_AUTH_URL'),
        'redirect_url' => env('FW_REDIRECT_URL'),
        'api_base' => env('FW_API_BASE', 'https://api.fourthwall.com'),
        // App-level HMAC: Fourthwall signs every inbound webhook with this secret
        // using the X-Fourthwall-Hmac-Apps-Sha256 header. Per-webhook secrets from
        // the registerWebhook response are not used (Fourthwall doesn't return them).
        'hmac' => env('FW_HMAC'),
    ],

    'throne' => [
        // Throne signs every inbound webhook with Ed25519. The signature rides in
        // the X-Signature-Ed25519 header over the message "{timestamp}.{rawBody}",
        // verified against Throne's GLOBAL public key (the same key for every
        // creator). The key is published on Throne's webhook help page; we pin it
        // here as the default and allow THRONE_PUBLIC_KEY to override it if Throne
        // ever rotates, so a rotation is a config change rather than a deploy.
        'public_key' => env('THRONE_PUBLIC_KEY', <<<'PEM'
            -----BEGIN PUBLIC KEY-----
            MCowBQYDK2VwAyEAPXbUfxh7XL4SYUVcfhmYMIbxvtR9E9LDd8gPJ1PwSD8=
            -----END PUBLIC KEY-----
            PEM),
    ],

    'twitchbot' => [
        'client_id' => env('TWITCHBOT_CLIENT_ID'),
        'client_secret' => env('TWITCHBOT_CLIENT_SECRET'),
        'redirect' => env('TWITCHBOT_REDIRECT_URI', env('APP_URL').'/auth/twitchbot/callback'),
        'listener_secret' => env('TWITCHBOT_LISTENER_SECRET'),
        // The bot account's Twitch user id. channel.chat.notification names it
        // in the subscription condition next to the broadcaster: the bot's
        // user:bot grant pairs with the streamer's channel:bot, so no streamer
        // has to authorize anything new. Unset = that subscription is skipped.
        'user_id' => env('TWITCHBOT_USER_ID'),
    ],

    'expression_engine' => [
        // Localhost-only HTTP sidecar that evaluates Expression Controls
        // server-side using the same JS engine the overlay runs. See
        // expression-engine.mjs at the repo root.
        'url' => env('EXPRESSION_ENGINE_URL', 'http://127.0.0.1:3010'),
        'secret' => env('EXPRESSION_ENGINE_SECRET'),
        'timeout_ms' => (int) env('EXPRESSION_ENGINE_TIMEOUT_MS', 2000),
    ],

    'deploy' => [
        'webhook_secret' => env('DEPLOY_WEBHOOK_SECRET'),
    ],

    'freesound' => [
        // Static API key for read-only endpoints (search, sound info). Issued
        // alongside CLIENT_ID/CLIENT_SECRET when you create an app at
        // https://freesound.org/apiv2/apply/. We avoid OAuth because we only
        // hit endpoints that accept the static token, and per-user OAuth is
        // unnecessary at our scale (one app key, all users share rate limit).
        'api_key' => env('FREESOUND_API_KEY'),
        // OAuth credentials are reserved for a possible future expansion
        // (downloading originals would require OAuth) - unused right now.
        'client_id' => env('FREESOUND_CLIENT_ID'),
        'client_secret' => env('FREESOUND_CLIENT_SECRET'),
    ],

    'integration_suggestions' => [
        'webhook_url' => env('INTEGRATION_SUGGESTION_WEBHOOK_URL'),
    ],

    // Discord webhook that `backup:database` shouts at when a daily dump
    // fails. A backup system nobody hears fail is worse than none, so this is
    // the only alerting the backup has - leave it unset and failures are
    // log-only.
    'backups' => [
        /*
         * Every disk the daily dump is shipped to. Two providers, so losing
         * one account does not lose every copy - see docs/deploy/database-backups.md.
         *
         * Order is not priority: `backup:database` uploads to all of these and
         * only then decides its exit code, so a dead first disk can never stop
         * the second copy from being written. Adding a disk here is the whole
         * change needed to add a third destination.
         */
        'disks' => array_filter(array_map(
            'trim',
            explode(',', (string) env('BACKUP_DISKS', 'r2,scaleway')),
        )),
        'alert_webhook' => env('BACKUP_ALERT_WEBHOOK_URL'),
        // Healthchecks.io dead-man's switch. The webhook above covers "the
        // backup ran and failed"; this covers "the backup never ran", which
        // nothing inside the app can report on because the thing that would
        // report it is the thing that is down.
        'healthcheck_url' => env('HC_PING_URL'),
    ],

    'eventsub_monitor' => [
        // Healthchecks.io dead-man's switch for the hourly eventsub:monitor run,
        // a separate check from the backup's. The monitor crashed on every run
        // from April to November 2026 and nothing noticed: a dead monitor reports
        // nothing, so only an outside check on the absence of its ping can.
        'healthcheck_url' => env('HC_EVENTSUB_MONITOR_PING_URL'),
    ],

    'elevenlabs' => [
        'api_key' => env('ELEVENLABS_API_KEY'),
        // Kaylin - "the voice of Overlabels". Single voice for all TTS.
        'voice_id' => env('ELEVENLABS_VOICE_ID'),
        // Flash 2.5 is the lowest-latency model and good enough quality for
        // ~3s alert lines. Bumped to eleven_multilingual_v2 because quality was bad on the flash model,
        // especially when pronouncing numbers.
        'model_id' => env('ELEVENLABS_MODEL_ID', 'eleven_multilingual_v2'),
    ],

    // Gotenberg, the HTML-to-PDF printer behind the Overload Report's
    // "Download as PDF" (#345). Private, behind basic auth. No URL = the page
    // offers the browser's own print instead.
    'gotenberg' => [
        'url' => env('BR_GOTENBERG_URL'),
        'username' => env('GOTENBERG_API_BASIC_AUTH_USERNAME'),
        'password' => env('GOTENBERG_API_BASIC_AUTH_PASSWORD'),
    ],

    // Sqids encoding for the public map slug. Encodes a Twitch ID into an
    // opaque short string so /map/{slug} URLs and the public map.{slug}
    // broadcast channel never expose the numeric Twitch ID. Pure CPU,
    // no DB lookup. The alphabet is the only "secret" - it must stay
    // stable across deploys or every previously shared map URL breaks.
    'map_slug' => [
        'alphabet' => env('MAP_SLUG_ALPHABET', 'k4n2pSvBDfWHtgJULRamE6GYqcQA7ujM3i85zVbsX9eyKwoxN1ZhCdrTPlF0OI'),
        'min_length' => (int) env('MAP_SLUG_MIN_LENGTH', 8),
    ],

    // The Overlabels community Discord. A public invite, not a secret, so it
    // lives here rather than in env. Every "Got questions?" link on the site
    // reads it (shared to Vue as the `discordUrl` Inertia prop).
    'discord' => [
        'invite' => 'https://discord.gg/qANdj5QPpd',
    ],

];

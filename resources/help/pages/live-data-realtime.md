---
title: Your live data in realtime - read GPS and controls from your own app
section: Live data
description: "Read the live data your overlays get - GPS, controls, alerts - from your own page or app over WebSocket with an overlay token. Includes a ready-made inspector on CodePen, the GPS keys and the raw protocol."
heading: Your live data in realtime
lead: Everything your overlays receive also reaches your own page or app. Subscribe once with an overlay token and read GPS and control values the moment they change.
canonical: https://overlabels.com/help/live-data-realtime
keywords: api, gps api, realtime api, location api, third party, streamer.bot, custom app, export gps, phone location, live location
context: tokens.index, settings.integrations.overlabels-mobile.show
---

> [!NOTE]
> This is a **builder's guide**, for people writing their own page or app. If you only use
> Overlabels overlays in OBS, you never need any of this.

## The idea

Your overlays get their live data over one private WebSocket channel per account:
`private-alerts.<your Twitch user id>`. Every time a control changes, your phone sends a GPS fix, or an
alert fires, it is pushed down that channel.

Anything that holds one of your overlay access tokens can subscribe to the same channel. So your own
page, a Streamer.bot-style desktop app or a small script can read exactly what your overlays read,
live, with no polling and no extra setup on Overlabels.

```
  your page or app
        |
        |  1. AUTH        POST /api/overlay/broadcasting/auth   (token + socket id -> signature)
        |  2. SUBSCRIBE   WebSocket: private-alerts.<twitch id>
        v
   Overlabels  ---- control.batch / control.updated / ... on every change --->
```

## Step 1 - Make a token for this one use

Create an overlay access token on [overlabels.com/settings/tokens](https://overlabels.com/settings/tokens)
and copy it. It is 64 characters long and shown only once. Leave only **Read** ticked: this app only
needs to listen.

> [!IMPORTANT]
> **Make a separate token for every app or page, and never reuse the token from your overlays.**
> If a token leaks, you revoke it, and everything using it stops working at once. With one token per
> use, revoking the leaked one breaks only that one thing. Share a token between your OBS overlays and
> your realtime app, and a leak takes both down.

> [!WARNING]
> **A token reads everything your overlays read.** That includes alerts with donor names and messages,
> every control value and, if you use Overlabels GPS, your exact live position with no map delay.
> Keep it out of public pages, screenshots and code you share.

## Step 2 - Find your Twitch user id

The channel name uses your Twitch user **id**, a number such as `73327367`, not your login name. You
find it on [overlabels.com/settings/twitchdata](https://overlabels.com/settings/twitchdata). If your app
already talks to Twitch, it has this number too.

## Step 3 - See it working

Open the ready-made inspector on CodePen:
[codepen.io/editor/jasper/pen/01a275e2-a358-7dd6-936d-b6719cfa38c8](https://codepen.io/editor/jasper/pen/01a275e2-a358-7dd6-936d-b6719cfa38c8).

Fill in your token and Twitch user id and press **Connect**. It shows:

- **GPS values** - the latest value of every `gps:*` key, with readable units, flashing as they change.
- **Every event on the channel** - each event's name and full JSON, with a count per event name, so you
  can see what your token can read.

Start a session in the Overlabels GPS phone app, change a control on your dashboard, or send a test
alert, and watch it arrive.

## Step 4 - Connect from your own page

[pusher-js](https://github.com/pusher/pusher-js) speaks the protocol (Overlabels' WebSocket server is
Laravel Reverb, which is Pusher-compatible). This is the whole connection:

```html
<script src="https://cdn.jsdelivr.net/npm/pusher-js@8.4.0/dist/web/pusher.min.js"></script>
<script>
  const TOKEN = 'YOUR_TOKEN';
  const TWITCH_ID = '73327367';

  const pusher = new Pusher('wecfzfxnwrfjyu1taehi', {
    wsHost: 'ws.overlabels.com',
    wsPort: 443,
    wssPort: 443,
    forceTLS: true,
    enabledTransports: ['ws', 'wss'],
    cluster: 'mt1', // unused by Reverb, but pusher-js wants a value
    authorizer: (channel) => ({
      authorize: (socketId, cb) => {
        fetch('https://overlabels.com/api/overlay/broadcasting/auth', {
          method: 'POST',
          headers: { 'Content-Type': 'application/json', Accept: 'application/json' },
          // slug is required but not used for this channel - any text will do
          body: JSON.stringify({ socket_id: socketId, channel_name: channel.name, token: TOKEN, slug: 'my-app' }),
        }).then((r) => r.json()).then((d) => cb(null, d)).catch((e) => cb(e, null));
      },
    }),
  });

  const gps = {}; // key -> latest value

  const channel = pusher.subscribe(`private-alerts.${TWITCH_ID}`);
  channel.bind('control.batch', (data) => {
    for (const u of data.updates) {
      if (u.key.startsWith('gps:')) gps[u.key] = u.value;
    }
    console.log(gps);
  });
  channel.bind('control.updated', (u) => {
    if (u.key.startsWith('gps:')) gps[u.key] = u.value;
  });
</script>
```

The app key `wecfzfxnwrfjyu1taehi` is public: it ships in every overlay. The token is the secret.

## What arrives

### `control.batch`

One event per change of state, carrying every control that changed with it. A GPS fix is one batch.

```json
{
  "updates": [
    { "overlay_slug": "", "key": "gps:lat", "type": "text", "value": "52.3720641" },
    { "overlay_slug": "", "key": "gps:speed", "type": "number", "value": "5" },
    { "overlay_slug": "", "key": "kofi:donations_received", "type": "number", "value": "12" }
  ],
  "updated_at": 1765722345
}
```

- Every `value` is a **string**. Convert it yourself.
- Batches come from every source (GPS, donations, Lists, formulas), so filter on the key prefix you
  want, such as `gps:`.
- The same key can appear twice in one batch if you placed copies of a control on several overlays;
  `overlay_slug` then names the overlay and the values are the same.
- `updated_at` is Unix seconds.

### `control.updated`

A single control, in the same shape as one batch entry plus a few extra fields. GPS uses it when you
press a reset button on the [GPS settings page](/settings/integrations/overlabels-mobile). Handle it the
same way as a batch entry.

### Everything else

The channel also carries alerts, Lists, stream status and the live state of the chat games. The
inspector shows all of it. Those events exist for Overlabels' own overlays and **can change without
notice**, so build only on the two events above.

## The GPS keys

| Key | What it is | Unit |
|---|---|---|
| `gps:lat` / `gps:lng` | Position | Decimal degrees |
| `gps:speed` | Current speed | Metres per second |
| `gps:bearing` | Direction of travel | Degrees |
| `gps:accuracy` | How precise the fix is | Metres |
| `gps:battery` | Phone battery | Percent |
| `gps:charging` | Phone charging | `"1"` or `"0"` |
| `gps:tracking` | A session is running | `"1"` or `"0"` |
| `gps:distance` | All-time distance | Kilometres |
| `gps:session_distance` | Distance this session | Kilometres |
| `gps:session_max_speed` | Top speed this session | Metres per second |
| `gps:session_avg_speed` | Average speed this session | Metres per second |
| `gps:session_duration` | Session length | Seconds |

Speed is always metres per second, whatever unit you picked on the GPS settings page. Multiply by 3.6
for km/h, or by 2.237 for mph. Every key is listed with the rest in
[Integration Presets](/help/integration-presets).

## Good to know

- **Only changes are sent.** Keep the last value of each key. A key missing from a batch means
  "unchanged", never "gone".
- **Tiny movements are ignored on purpose.** Position changes under about a metre, speed changes under
  0.5 m/s and bearing changes under a degree are dropped, and the phone stops sending while you stand
  still. Silence does not mean the connection broke.
- **Nothing arrives when you connect.** You get values from the next change on. Show "no data yet"
  rather than zeros.
- **Session start** sends `gps:tracking` = `"1"` and the four session keys at `"0"`. **Session end**
  sends `gps:tracking` = `"0"` and the final duration. Position keeps its last value.
- **Session duration does not tick by itself.** It updates with each fix. For a running clock, count
  up yourself while `gps:tracking` is `"1"`.
- **Expect a few seconds** between the phone sending a fix and the batch arriving.
- **These are your exact live coordinates.** The delay you set for the public map does not apply here.
  Do not put them on screen or in log files unless you mean to.

## Not using JavaScript?

Any language with a WebSocket client works. The raw protocol is standard Pusher protocol 7:

1. Open `wss://ws.overlabels.com:443/app/wecfzfxnwrfjyu1taehi?protocol=7&client=my-app&version=1.0`.
   The first message is `pusher:connection_established`; its `data` is a JSON **string** holding
   `socket_id`.
2. `POST https://overlabels.com/api/overlay/broadcasting/auth` with header `Accept: application/json`
   and body `{"socket_id": "...", "channel_name": "private-alerts.<id>", "token": "...", "slug": "my-app"}`.
   The answer is `{"auth": "..."}`.
3. Send `{"event":"pusher:subscribe","data":{"channel":"private-alerts.<id>","auth":"<auth>"}}` and
   wait for `pusher_internal:subscription_succeeded`.
4. Every event's `data` is a JSON **string**: parse it a second time.
5. Answer `pusher:ping` with `{"event":"pusher:pong","data":{}}`. After 30 seconds without any message,
   send a `pusher:ping` yourself.
6. After a reconnect you get a new `socket_id`, so repeat steps 2 and 3. An old signature does not
   work on a new connection.

## Troubleshooting

| Symptom | Likely cause and fix |
|---|---|
| `401` from the auth request | The token is wrong, revoked or expired, or limited to other IP addresses. Make a new one on [the tokens page](/settings/tokens). |
| `403` "Channel not permitted" | The Twitch user id is not the one of the account that made the token. Check the number, not your login name. |
| `422` from the auth request | A field is missing, or the token is not 64 characters. Check `slug` is there and `Accept: application/json` is sent. |
| `429` | Too many auth requests from your address (100 a minute). Slow down your reconnects. |
| Connected, but no GPS arrives | No session is running in the phone app, or you are standing still. Start a session and move. |
| Some keys never show up | They have not changed since you connected. Keep last values; see [Good to know](#good-to-know). |

## What we promise

Stable, and changed only with notice: the connection steps on this page, the `control.batch` and
`control.updated` event names, the `key`, `type` and `value` fields of an entry, and the `gps:*` key
names and units. New keys and new fields can appear at any time, so ignore what you do not know.

Everything else on the channel is internal to Overlabels.

## Quick reference

```
Token       https://overlabels.com/settings/tokens  (one per app, never your overlay's)
Auth        POST https://overlabels.com/api/overlay/broadcasting/auth
            { socket_id, channel_name, token, slug }   Accept: application/json
WebSocket   wss://ws.overlabels.com:443   app key wecfzfxnwrfjyu1taehi
Channel     private-alerts.<twitch user id>
Events      control.batch    { updates: [ { overlay_slug, key, type, value } ], updated_at }
            control.updated  { overlay_slug, key, type, value, ..., updated_at }
Inspector   https://codepen.io/editor/jasper/pen/01a275e2-a358-7dd6-936d-b6719cfa38c8
```

Reading a List instead? [Lists in realtime](/help/lists-realtime) covers its own channel and read
endpoint.

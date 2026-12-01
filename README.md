# Overlabels

Overlabels has grown a lot since its inception in July 2025. What started out as a tool for developers to
create interactive overlays and alerts, grew into a realtime data engine powerful enough to build
[Products](https://overlabels.com/products) on myself. These Twitch Chat Games and OBS Overlay product in their current 
shape are quickly explained and linked below. If you want the nerdy-gritty version, 
scroll past the products to [The syntax](#the-syntax), or read the full [Documentation](#documentation).

## Products

Small Twitch chat games and stream additions, each installed into OBS in one click from
[overlabels.com/products](https://overlabels.com/products).

### [Chat Checkin](https://overlabels.com/products/chat-checkin)

Viewers type !checkin in Twitch chat and their city lands as a pin on a spinning globe in your OBS overlay, with a count of
checkins and countries and who checked in from farthest away. Choose from 7 design presets and make it fully
your own style with the included Designer. You switch the bot on and put the overlay in OBS.

### [Chat Emote Bubbles](https://overlabels.com/products/chat-emote-bubbles)

Every emote your chat types floats across your OBS scene in a soap bubble. Type PogChamp five times and five
PogChamps drift up and away. Twitch, 7TV, BTTV and FFZ emotes all count, read straight from Twitch chat with
nothing to connect and no bot to add. Sixteen controls set the look (bubble, snowflake, heart, twenty shapes
or plain), a two-color gradient, the speed, the direction, how many can be on screen, where they appear and
whether they pop.

### [Chat Plinko](https://overlabels.com/products/chat-plinko)

Type !drop in Twitch chat, or any command you choose yourself, and a chip with your name on it drops through
a Plinko board in OBS. Every drop plays in the order chat sent it, one chip per chatter at a time, bouncing
off every peg into a slot worth 5 in the middle and 1000 at the rare edges. Read straight from your chat with
nothing to connect and no bot to add.

### [Chat Tower](https://overlabels.com/products/chat-tower)

One shared tower your whole Twitch chat builds with !stack. Every block lands a little off the one below, the tower
sways more the taller it gets, and when it falls the viewer who placed the last block gets named. Installs
the tower overlay, connects the Chat Tower integration and creates the all-time record list. You switch the
bot on and put the overlay in OBS.

### [Duck'n Quack](https://overlabels.com/products/duckn-quack)

A Twitch chat game for the lower third of your OBS scene. Chat joins the pond with !duck, lobs little snowballs at each other
with !pop and buys time with !quack. Follows, subs and raids fill everyone's pops, and the last duck in the
water wins the round. Rounds start by themselves once two ducks are in, so it runs while you are away.
Installs the pond overlay and the three chat commands. You switch the bot on and put the overlay in OBS.

### [Follower Bowling](https://overlabels.com/products/follower-bowling)

Your ten newest Twitch followers get racked as pins. Chat types !bowl to get in line, first come first served, and
the lane sends the next one down every fifteen seconds. A full-screen scene for when you are away from the
keyboard: put it on its own OBS scene and it runs itself. Installs the lane overlay, the queue List and the
!bowl command. You switch the bot on and put the overlay in OBS.

### [Snow Overlay for OBS](https://overlabels.com/products/snow-overlay)

Snow falling over your stream, as one browser source in OBS. Choose from design presets and make it fully
your own style with the included Designer. Every flake falls at its own speed and drifts a little on its own
rhythm, so it looks like real snow and never like a sheet moving in step. Pick round flakes, square pixel
flakes or real six-armed snowflake crystals, a color or a two-color gradient, how much snow and how fast it
falls, over a transparent or colored background.

### [Twitch Chat Overlay](https://overlabels.com/products/twitch-chat-overlay)

Your chat on stream, with badges and emotes, read straight from Twitch. Nothing to connect and no bot to add:
it works the moment the overlay is in OBS. Ten looks to pick from, from a terminal to speech bubbles to a news
ticker, and thirteen controls behind them for the font, the colors, the layout and how long a message stays.
Every change lands in OBS as you make it.

---

## For developers

Build custom Twitch overlays and alerts in HTML and CSS, powered by live data tags, real-time controls,
and external integrations.

There is no* drag-and-drop editor. There is no proprietary file format. There is no runtime you do not control.
Your overlay is a webpage, and Overlabels is the engine that keeps it alive.

**[overlabels.com](https://overlabels.com)** - free forever, no paywalls, no tiers.

> [!TIP]
> \* There actually *is* a drag-and-drop editor now, but it's not ready for prime time.
> You can definitely use it and it's a lot of fun to play with. The results are great, but the Builder itself is 
definitely not considered "done". *~Jasper, late August 2026.*

---

## The syntax

Overlabels uses one deliberate, collision-resistant syntax: triple square brackets. It never clashes with
HTML, CSS, JavaScript, or any template engine you might meet in the wild.

```html
<span class="followers">[[[followers_total]]]</span>
```

Drop a tag anywhere in your HTML or CSS and Overlabels replaces it with live data when the overlay renders.
The whole system - Twitch data, live controls, conditionals, formatting, math - runs through that one form.

---

## Documentation

Full documentation lives at **[overlabels.com/help](https://overlabels.com/help)**. It is the canonical
source and it stays in sync with what is actually deployed.

**Start here**

| Page                                                         | What it covers                                   |
| ------------------------------------------------------------ | ------------------------------------------------ |
| [Why Overlabels](https://overlabels.com/help/why-overlabels) | The pitch, for people who write code             |
| [For Creators](https://overlabels.com/help/for-creators)     | What it actually is beneath the HTML/CSS surface |
| [For Designers](https://overlabels.com/help/for-designers)   | Handoff guide: what to deliver, what to avoid    |
| [Manifesto](https://overlabels.com/help/manifesto)           | Why it exists and the principles behind it       |

**Building overlays**

| Page                                                                 | What it covers                                        |
| -------------------------------------------------------------------- | ----------------------------------------------------- |
| [Overlays vs Alerts](https://overlabels.com/help/overlays-vs-alerts) | The two surfaces and how they fit together            |
| [The Builder](https://overlabels.com/help/builder)                   | Compose an overlay on a grid, no code required        |
| [Blocks](https://overlabels.com/help/blocks)                         | Reusable pieces: authoring, CSS scoping, controls     |
| [How an overlay renders](https://overlabels.com/help/rendering)      | The pipeline end to end, and why scripts are stripped |
| [Testing your alerts](https://overlabels.com/help/testing)           | Fire real Twitch events from a terminal               |

**The template language**

| Page                                                                   | What it covers                                      |
| ---------------------------------------------------------------------- | --------------------------------------------------- |
| [Conditional and event tags](https://overlabels.com/help/conditionals) | if/elseif/else, comparisons, event payload tags     |
| [Formatting pipes](https://overlabels.com/help/formatting)             | Numbers, durations, currencies, dates. Locale-aware |
| [Math engine](https://overlabels.com/help/math)                        | Waves, modulo wheels, timestamp racing              |

**Live data**

| Page                                                                   | What it covers                                   |
| ---------------------------------------------------------------------- | ------------------------------------------------ |
| [Controls](https://overlabels.com/help/controls)                       | Text, numbers, counters, timers, toggles         |
| [Expression controls](https://overlabels.com/help/expressions)         | Client-side formulas over any other control      |
| [Integration presets](https://overlabels.com/help/integration-presets) | Every auto-managed control, searchable           |
| [Lists](https://overlabels.com/help/lists)                             | Raffles, queues, quote walls, leaderboards       |
| [Lists in realtime](https://overlabels.com/help/lists-realtime)        | Read a list as JSON and subscribe over WebSocket |

**Reference**

| Page                                                        | What it covers                                                 |
| ----------------------------------------------------------- | -------------------------------------------------------------- |
| [Reference](https://overlabels.com/help/reference)          | Every template tag, EventSub event and foreach field           |
| [Overlay access tokens](https://overlabels.com/help/tokens) | The credential in your overlay URL, and what to do if it leaks |
| [Twitch chat bot](https://overlabels.com/help/bot)          | Letting viewers and mods change controls from chat             |
| [Free resources](https://overlabels.com/help/resources)     | Colors, fonts, animations and other tools                      |

> [!TIP]
> **Reading this as a machine?** Every help page is also plain markdown: append `.md` to any URL
> (`/help/conditionals.md`). For a single self-contained primer, start at
> [overlabels.com/llms.txt](https://overlabels.com/llms.txt).

---

## Integrations

Twitch EventSub drives followers, subs, gift subs, resubs, cheers, raids, channel point redemptions, and
stream online/offline. Five donation services sit alongside it - Ko-fi, StreamLabs, Fourthwall,
Buy Me a Coffee, and Throne. Every one of these external integration exposes the same six controls, so a template written
against one ports to another by swapping the namespace.

```html
<span>[[[c:kofi:latest_donor_name]]]</span> <span>[[[c:throne:latest_donor_name]]]</span>
```

Connect a service and its controls appear automatically. See
[integration presets](https://overlabels.com/help/integration-presets) for the full list.

---

## Limits

- Up to 1000 overlays per account, 50 controls per overlay.
- No asset hosting. Although you can upload one screenshot per overlay.
- `<script>`, `<iframe>`, `<embed>` and similar tags are stripped from template content before storage.
  External stylesheets, fonts, icon libraries, and CDN-hosted CSS are all fine. Inline scripts are not.
  ([why](https://overlabels.com/help/rendering))
- Overlay access uses 64-character hex tokens passed in the URL fragment, so they are never sent to the
  server. Tokens are hashed on storage, revocable, and can expire or be pinned to specific client IPs.
  ([details](https://overlabels.com/help/tokens))

---

## Tech stack

| Layer             | Technology                             |
| ----------------- | -------------------------------------- |
| Backend           | Laravel 13, PHP 8.4                    |
| Frontend          | Vue 3 (Composition API), TypeScript    |
| Styling           | TailwindCSS v4                         |
| UI components     | RekaUI/Shadcn/Vue                      |
| Full-stack bridge | Inertia.js                             |
| Real-time         | Laravel Reverb (self-hosted WebSocket) |
| Code editor       | CodeMirror                             |
| Database          | PostgreSQL                             |
| Queue             | Redis                                  |
| Build             | Vite                                   |

---

## Self-hosting

**No support is provided when you self-host Overlabels.** The following is for development and testing.

```bash
git clone https://github.com/jasperfrontend/overlabels
cd overlabels
composer install
npm install
cp .env.example .env
php artisan key:generate
php artisan migrate
npm run build
composer run dev
```

Required environment variables:

```env
TWITCH_CLIENT_ID=
TWITCH_CLIENT_SECRET=
APP_URL=https://your-public-url.com
APP_STARTER_KIT_ID=
QUEUE_CONNECTION=redis
CACHE_DRIVER=redis
DB_CONNECTION=pgsql
BROADCAST_CONNECTION=reverb
```

Optional, for the OAuth-based integrations only. Ko-fi, Buy Me a Coffee and Throne authenticate per-user
with a token or a signature, so they need no environment configuration at all.

```env
# StreamLabs (OAuth + Socket.IO listener)
STREAMLABS_CLIENT_ID=
STREAMLABS_CLIENT_SECRET=
STREAMLABS_LISTENER_SECRET=

# Fourthwall (OAuth)
FW_CLIENT_ID=
FW_CLIENT_SECRET=
FW_AUTH_URL=
FW_REDIRECT_URL=
FW_HMAC=
```

Your `APP_URL` must be publicly reachable for Twitch EventSub webhooks to deliver. For local development,
use [ngrok](https://ngrok.com) or a similar tunnel.

---

## Sustainability

Overlabels is free forever, for anyone. There will never be a paywall for any contents you can use right now.

If you like what this is, a [Ko-fi](https://ko-fi.com/jasperfromoverlabels) tip is always welcome. Mention
this README in your tip so I can link your support back to Overlabels.

---

## License

Overlabels is licensed under the **GNU Affero General Public License, version 3 or later**
(`AGPL-3.0-or-later`), as of August 9th, 2026. The full text is in [LICENSE](LICENSE).

Before that date this repository carried no licence at all. The `"license": "MIT"` line in `composer.json`
arrived untouched in the initial Laravel scaffold commit (`783b81fc`) and was never a deliberate choice; no
`LICENSE` file granting MIT terms was ever published here. The relicense is forward-only and no history has
been rewritten.

In practice: you can read, run, modify, and share the source freely. If you self-host a **modified** version
that other people can reach over a network, AGPL section 13 requires you to offer those users the source of
your modified version. Running an unmodified copy for yourself carries no such obligation. This governs the
Overlabels source code, not the overlay templates, kits, and controls you create with it - those are yours.

---

## Contributing

Questions, ideas, and improvements are welcome. Open an issue or a pull request.

[CONTRIBUTING.md](CONTRIBUTING.md) covers the workflow, the house rules for user-facing copy, and how to
sign off your commits. Participation is covered by the [Code of Conduct](CODE_OF_CONDUCT.md). Security
issues go through [SECURITY.md](SECURITY.md).

Contributions are accepted under the same AGPL-3.0-or-later terms as the rest of the project.

Overlabels has been created by [JasperDiscovers](https://twitch.tv/JasperDiscovers).

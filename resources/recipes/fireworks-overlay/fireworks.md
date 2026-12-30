---
name: Fireworks Overlay
type: static
author: Overlabels
---

# Fireworks Overlay

Fireworks over your stream, with sound. Fifteen kinds of shells in eight looks, from classic peonies to willows, palms and spirals, in a color theme or three colors of your own. On New Year's Eve it counts down the last ten seconds to midnight in fireworks, by the streamer's own clock or in a time zone they pick, and greets the new year with a message and a grand finale. Every change lands in OBS the moment it is made.

An Overlabels **static overlay** by Overlabels.

Overlabels overlays are plain HTML and CSS containing `[[[triple-bracket tags]]]` that resolve against live stream data and update over WebSockets. There is no JavaScript in an overlay - the template language does the work. The complete language specification is at <https://overlabels.com/llms.txt>; read it first if you are not already familiar with the syntax.

This is a static overlay: it stays on screen and updates continuously.

## Source

The three fields below are the entire overlay. Nothing else is rendered.

### `head`

Fonts and `<style>` blocks. No scripts - they are stripped on save. Nothing to load here: the overlay draws fireworks, not text.

```html
<meta name="generator" content="Overlabels fireworks-overlay">
```

### `html`

The markup. `[[[fireworks_show]]]` is the show itself: the overlay draws it, and the CSS custom properties on `.ol-fireworks` set it. Inside it the overlay makes two layers, `.ol-fireworks-sky` for the fireworks and `.ol-fireworks-clock` for the clock to midnight, which the CSS below styles. The classes on the stage switch the background on or off and place the clock, and the midnight message and the clock's text ride attributes on it.

```html
<div class="ol-fireworks-stage bg-[[[c:background]]] clock-at-[[[c:clock_position]]]" data-midnight-text="[[[c:midnight_text]]]" data-clock-label="[[[c:clock_label]]]">
  [[[fireworks_show]]]
</div>
```

### `css`

The styles. Every fireworks control lands in one custom property on `.ol-fireworks`, which the show reads twice a second. Opacity is plain CSS on the fireworks layer, so it fades the fireworks and not the clock. The clock is plain text: it shows on New Year's Eve until ten seconds before midnight, when the overlay takes `data-visible` off it and the fireworks count the rest.

```css
html, body { margin: 0; padding: 0; width: 100%; height: 100%; background: transparent; overflow: hidden; }

.ol-fireworks-stage {
  position: fixed;
  inset: 0;
  overflow: hidden;
  pointer-events: none;
}

.ol-fireworks-stage.bg-color { background: [[[c:background_color]]]; }

.ol-fireworks {
  /* classic, oldSchool, thin, medium, cinematic, bold, spectacle or mixed */
  --fw-look: [[[c:look]]];
  /* default, iceBlue, emberRed, neonGreen, goldenSun, royalPurple, festival or custom */
  --fw-theme: [[[c:color_theme]]];
  /* The three colors of a custom theme. Each shell takes one of them. */
  --fw-color-1: [[[c:color_1]]];
  --fw-color-2: [[[c:color_2]]];
  --fw-color-3: [[[c:color_3]]];
  /* Percent: how much is going on, how big the bursts are, how fast it all moves. */
  --fw-intensity: [[[c:intensity]]];
  --fw-size: [[[c:size]]];
  --fw-speed: [[[c:speed]]];
  /* low, medium, high or ultra: the most sparks and rockets in the sky at once. */
  --fw-quality: [[[c:quality]]];
  /* 1 plays the booms, 0 is silent. Volume is percent. */
  --fw-sound: [[[c:sound]]];
  --fw-volume: [[[c:volume]]];
  /* Percent of the loudest hiss under the show; 0 is none. */
  --fw-ambience: [[[c:ambience]]];
  /* 1 places each sound left or right where its firework is. */
  --fw-stereo: [[[c:stereo]]];
  /* Percent of rockets that whistle on the way up. */
  --fw-whistles: [[[c:whistle_chance]]];
  /* classic, deep, artillery, double, rolling or mixed. */
  --fw-boom-style: [[[c:boom_style]]];
  /* Percent the booms differ from each other, 0 to 50. */
  --fw-boom-variation: [[[c:boom_variation]]];
  /* Percent: how loud the shells closest to the viewer are. */
  --fw-near-booms: [[[c:near_booms]]];
  /* 1 gives the grand finale its rhythmic drumroll of booms. */
  --fw-finale-rhythm: [[[c:finale_rhythm]]];
  /* The most sounds playing at once, 4 to 96. */
  --fw-max-sounds: [[[c:max_sounds]]];
  /* always, countdown or midnight; minutes of show after midnight in midnight mode. */
  --fw-when: [[[c:when]]];
  --fw-after-minutes: [[[c:after_minutes]]];
  /* midnight (only when When is midnight), on or off: the clock to midnight. */
  --fw-clock: [[[c:clock]]];
  /* Whose midnight: local for the computer running OBS, or a time zone like Europe/Madrid. */
  --fw-time-zone: [[[c:time_zone]]];

  position: absolute;
  inset: 0;
}

/* Fades the fireworks, not the clock. */
.ol-fireworks-sky { opacity: [[[c:opacity]]]%; }

.ol-fireworks-clock {
  --clock-font: [[[c:clock_font]]];
  --clock-gap: [[[c:clock_margin]]]px;

  position: absolute;
  display: flex;
  flex-direction: column;
  align-items: center;
  text-align: center;
  font-family: var(--clock-font), "Albert Sans", system-ui, sans-serif;
  font-size: [[[c:clock_size]]]px;
  font-weight: 700;
  font-variant-numeric: tabular-nums;
  line-height: 1;
  color: [[[c:clock_color]]];
  text-shadow: 0 0.04em 0.25em rgba(0, 0, 0, 0.55);
  white-space: nowrap;
  opacity: 0;
  transition: opacity 0.8s ease;
}

.ol-fireworks-clock[data-visible] { opacity: 1; }

.ol-fireworks-clock-label {
  font-size: 0.3em;
  letter-spacing: 0.08em;
  margin-bottom: 0.2em;
}

.ol-fireworks-clock-label:empty { display: none; }

/* Where the clock sits: nine spots a gap in from the edges, or custom. */
.clock-at-top-left .ol-fireworks-clock { top: var(--clock-gap); left: var(--clock-gap); align-items: flex-start; text-align: left; }
.clock-at-top-center .ol-fireworks-clock { top: var(--clock-gap); left: 50%; transform: translateX(-50%); }
.clock-at-top-right .ol-fireworks-clock { top: var(--clock-gap); right: var(--clock-gap); align-items: flex-end; text-align: right; }
.clock-at-middle-left .ol-fireworks-clock { top: 50%; left: var(--clock-gap); transform: translateY(-50%); align-items: flex-start; text-align: left; }
.clock-at-center .ol-fireworks-clock { top: 50%; left: 50%; transform: translate(-50%, -50%); }
.clock-at-middle-right .ol-fireworks-clock { top: 50%; right: var(--clock-gap); transform: translateY(-50%); align-items: flex-end; text-align: right; }
.clock-at-bottom-left .ol-fireworks-clock { bottom: var(--clock-gap); left: var(--clock-gap); align-items: flex-start; text-align: left; }
.clock-at-bottom-center .ol-fireworks-clock { bottom: var(--clock-gap); left: 50%; transform: translateX(-50%); }
.clock-at-bottom-right .ol-fireworks-clock { bottom: var(--clock-gap); right: var(--clock-gap); align-items: flex-end; text-align: right; }
/* Custom: the middle of the clock at X and Y percent of the screen. */
.clock-at-custom .ol-fireworks-clock { left: [[[c:clock_x]]]%; top: [[[c:clock_y]]]%; transform: translate(-50%, -50%); }
```

## Controls

Controls are named, live-updatable values the overlay reads with `[[[c:<key>]]]`. These 36 are defined by the overlay itself and are recreated, with the default values shown, for anyone who copies it.

| Tag | Type | Label | Default | Referenced in source |
|---|---|---|---|---|
| `[[[c:look]]]` | text | Look | `cinematic` | yes |
| `[[[c:color_theme]]]` | text | Colors | `festival` | yes |
| `[[[c:color_1]]]` | color | First color | `#ff3d7f` | yes |
| `[[[c:color_2]]]` | color | Second color | `#ffd23f` | yes |
| `[[[c:color_3]]]` | color | Third color | `#3ec5ff` | yes |
| `[[[c:intensity]]]` | number | Intensity | `60` | yes |
| `[[[c:size]]]` | number | Size | `100` | yes |
| `[[[c:speed]]]` | number | Speed | `100` | yes |
| `[[[c:opacity]]]` | number | Opacity | `100` | yes |
| `[[[c:quality]]]` | text | Quality | `high` | yes |
| `[[[c:sound]]]` | boolean | Sound | `1` | yes |
| `[[[c:volume]]]` | number | Volume | `50` | yes |
| `[[[c:ambience]]]` | number | Background hiss | `0` | yes |
| `[[[c:stereo]]]` | boolean | Stereo | `1` | yes |
| `[[[c:whistle_chance]]]` | number | Whistles | `3` | yes |
| `[[[c:boom_style]]]` | text | Booms | `mixed` | yes |
| `[[[c:boom_variation]]]` | number | Boom variety | `25` | yes |
| `[[[c:near_booms]]]` | number | Close booms | `100` | yes |
| `[[[c:finale_rhythm]]]` | boolean | Finale rhythm | `1` | yes |
| `[[[c:max_sounds]]]` | number | Sounds at once | `36` | yes |
| `[[[c:when]]]` | text | When | `countdown` | yes |
| `[[[c:after_minutes]]]` | number | Minutes after midnight | `5` | yes |
| `[[[c:midnight_text]]]` | text | Midnight message | `HAPPY {year}` | yes |
| `[[[c:time_zone]]]` | text | Midnight in | `local` | yes |
| `[[[c:time_zone_for]]]` | text | For how long? | `new_year` | no |
| `[[[c:clock]]]` | text | Clock to midnight | `midnight` | yes |
| `[[[c:clock_label]]]` | text | Clock text |  | yes |
| `[[[c:clock_position]]]` | text | Clock position | `top-center` | yes |
| `[[[c:clock_x]]]` | number | Clock X | `50` | yes |
| `[[[c:clock_y]]]` | number | Clock Y | `50` | yes |
| `[[[c:clock_margin]]]` | number | Clock distance from the edge | `48` | yes |
| `[[[c:clock_size]]]` | number | Clock size | `96` | yes |
| `[[[c:clock_font]]]` | text | Clock font | `Albert Sans` | yes |
| `[[[c:clock_color]]]` | color | Clock color | `#ffffff` | yes |
| `[[[c:background]]]` | text | Background | `transparent` | yes |
| `[[[c:background_color]]]` | color | Background color | `#070b1a` | yes |

### Control detail

- `c:look` - The kind of fireworks. Each look has its own shells, trails and flashes.
  - choices=[{"value":"cinematic","label":"Cinematic","hint":"Big shells with shimmer and glow, like a film's big night."},{"value":"classic","label":"Classic","hint":"Round peonies and starbursts, the fireworks everyone knows."},{"value":"oldSchool","label":"Old school","hint":"Simple, crisp bursts with no trails."},{"value":"thin","label":"Thin","hint":"Fine, delicate sparks."},{"value":"medium","label":"Medium","hint":"A bit of everything, in between."},{"value":"bold","label":"Bold","hint":"Heavy, bright shells with thick trails."},{"value":"spectacle","label":"Spectacle","hint":"Every shell type at once, big and busy."},{"value":"mixed","label":"Mixed","hint":"A different look for every shell."}]
- `c:color_theme` - The colors of the sparks. Custom uses the three colors below.
  - choices=[{"value":"festival","label":"Festival","hint":"Pink, gold, cyan and purple together."},{"value":"default","label":"Rainbow","hint":"Every color, a different mix per shell."},{"value":"goldenSun","label":"Golden","hint":"Gold and warm white."},{"value":"iceBlue","label":"Ice blue","hint":"Cool blues and white."},{"value":"emberRed","label":"Ember red","hint":"Reds and oranges with a touch of gold."},{"value":"neonGreen","label":"Neon green","hint":"Bright greens and lime."},{"value":"royalPurple","label":"Royal purple","hint":"Purples and lavender."},{"value":"custom","label":"Custom","hint":"Your own three colors, each shell one of them."}]
- `c:color_1` - The first of your own colors, when Colors is Custom.
  - enabled_if=["c:color_theme = custom"]
- `c:color_2` - The second of your own colors, when Colors is Custom.
  - enabled_if=["c:color_theme = custom"]
- `c:color_3` - The third of your own colors, when Colors is Custom.
  - enabled_if=["c:color_theme = custom"]
- `c:intensity` - How much is going on, in percent. Low is a firework now and then, 100 is a sky that never rests.
  - min=5, max=100, step=5, reset_value=60, random=false, random_interval=null
- `c:size` - How big the fireworks are, in percent. Above 100 they burst closer and fill more of the screen.
  - min=40, max=200, step=5, reset_value=100, random=false, random_interval=null
- `c:speed` - How fast everything moves, in percent. Lower is slow motion.
  - min=25, max=300, step=5, reset_value=100, random=false, random_interval=null
- `c:opacity` - How see-through the whole show is, in percent.
  - min=0, max=100, step=1, reset_value=100, random=false, random_interval=null
- `c:quality` - The most sparks and rockets in the sky at once. Turn it down if OBS struggles.
  - choices=[{"value":"high","label":"High","hint":"Up to 5,000 sparks. Smooth on most computers."},{"value":"medium","label":"Medium","hint":"Fewer sparks, for a busy computer."},{"value":"low","label":"Low","hint":"The lightest show, for an older computer."},{"value":"ultra","label":"Ultra","hint":"Up to 8,000 sparks, for a strong graphics card."}]
- `c:sound` - Plays the launches, whistles, booms and crackle. The sound comes from the browser source, so OBS can mix it like any other audio.
- `c:volume` - How loud the fireworks are, in percent.
  - min=0, max=100, step=1, reset_value=50, random=false, random_interval=null, enabled_if=["c:sound = 1"]
- `c:ambience` - A soft, steady hiss under the show, like a crowd far away or rain. 0 is none.
  - min=0, max=100, step=1, reset_value=0, random=false, random_interval=null, enabled_if=["c:sound = 1"]
- `c:stereo` - Each sound comes from the left or the right, where its firework is. Off plays everything in the middle.
  - enabled_if=["c:sound = 1"]
- `c:whistle_chance` - How many rockets whistle on the way up, in percent.
  - min=0, max=100, step=1, reset_value=3, random=false, random_interval=null, enabled_if=["c:sound = 1"]
- `c:boom_style` - What the bursts sound like.
  - choices=[{"value":"mixed","label":"Mixed","hint":"A different boom for every shell."},{"value":"classic","label":"Classic","hint":"A clean, round boom."},{"value":"deep","label":"Deep","hint":"Low and heavy, felt more than heard."},{"value":"artillery","label":"Artillery","hint":"A hard, sharp crack."},{"value":"double","label":"Double","hint":"Two booms in quick succession."},{"value":"rolling","label":"Rolling","hint":"A boom that rumbles on, like thunder."}], enabled_if=["c:sound = 1"]
- `c:boom_variation` - How much the booms differ from each other in length, loudness and tone, in percent. 0 makes every boom alike.
  - min=0, max=50, step=1, reset_value=25, random=false, random_interval=null, enabled_if=["c:sound = 1"]
- `c:near_booms` - How loud the shells that burst closest to the viewer are, in percent of the rest.
  - min=20, max=1000, step=10, reset_value=100, random=false, random_interval=null, enabled_if=["c:sound = 1"]
- `c:finale_rhythm` - Gives the grand finale its rhythmic drumroll of booms.
  - enabled_if=["c:sound = 1"]
- `c:max_sounds` - The most sounds playing at the same time. Lower keeps a busy sky from turning into one long roar.
  - min=4, max=96, step=1, reset_value=36, random=false, random_interval=null, enabled_if=["c:sound = 1"]
- `c:when` - When the show runs. The countdown uses the clock of the computer running OBS, unless you pick a place under Midnight in.
  - choices=[{"value":"countdown","label":"All the time, with a New Year countdown","hint":"Fireworks all the time, and on New Year's Eve a countdown from ten and a finale at midnight."},{"value":"always","label":"All the time","hint":"Fireworks all the time, no countdown."},{"value":"midnight","label":"Only at midnight","hint":"Nothing until ten seconds before midnight on New Year's Eve, then the countdown, the finale and a few minutes of fireworks."}]
- `c:after_minutes` - How long the fireworks go on after midnight, in minutes, when When is Only at midnight.
  - min=1, max=120, step=1, reset_value=5, random=false, random_interval=null, enabled_if=["c:when = midnight"]
- `c:midnight_text` - The message the fireworks write at midnight. {year} becomes the new year.
  - enabled_if=["c:when != always"]
- `c:time_zone` - Where it has to be midnight. Pick a place when the computer running OBS is somewhere else than you are. The times are the ones on New Year's Eve.
  - choices=[{"value":"local","label":"This computer's clock","hint":"Midnight on the clock of the computer running OBS."},{"value":"Pacific/Pago_Pago","label":"Pago Pago (UTC-11)"},{"value":"Pacific/Honolulu","label":"Honolulu (UTC-10)"},{"value":"Pacific/Marquesas","label":"Marquesas Islands (UTC-9:30)"},{"value":"America/Anchorage","label":"Anchorage (UTC-9)"},{"value":"America/Los_Angeles","label":"Las Vegas, Los Angeles, Seattle (UTC-8)"},{"value":"America/Denver","label":"Denver, Salt Lake City (UTC-7)"},{"value":"America/Phoenix","label":"Phoenix, Vancouver, Whitehorse (UTC-7)"},{"value":"America/Chicago","label":"Chicago, Dallas, Houston (UTC-6)"},{"value":"America/Regina","label":"Calgary, Edmonton, Regina (UTC-6)"},{"value":"America/Mexico_City","label":"Mexico City (UTC-6)"},{"value":"America/Costa_Rica","label":"Costa Rica, Guatemala (UTC-6)"},{"value":"America/New_York","label":"Miami, New York, Toronto (UTC-5)"},{"value":"America/Lima","label":"Bogota, Jamaica, Lima (UTC-5)"},{"value":"America/Panama","label":"Panama, Winnipeg (UTC-5)"},{"value":"America/Halifax","label":"Bermuda, Halifax (UTC-4)"},{"value":"America/Puerto_Rico","label":"Caracas, Puerto Rico, Santo Domingo (UTC-4)"},{"value":"America/St_Johns","label":"St. John's (UTC-3:30)"},{"value":"America/Sao_Paulo","label":"Buenos Aires, Rio de Janeiro, Sao Paulo (UTC-3)"},{"value":"America/Santiago","label":"Santiago (UTC-3)"},{"value":"America/Noronha","label":"Fernando de Noronha (UTC-2)"},{"value":"Atlantic/Azores","label":"Azores (UTC-1)"},{"value":"Atlantic/Cape_Verde","label":"Cape Verde (UTC-1)"},{"value":"Atlantic/Canary","label":"Canary Islands (UTC+0)"},{"value":"Europe/Dublin","label":"Dublin (UTC+0)"},{"value":"Europe/Lisbon","label":"Lisbon (UTC+0)"},{"value":"Europe/London","label":"London (UTC+0)"},{"value":"Africa/Abidjan","label":"Accra, Dakar (UTC+0)"},{"value":"Africa/Monrovia","label":"Casablanca, Marrakesh (UTC+0)"},{"value":"Atlantic/Reykjavik","label":"Reykjavik (UTC+0)"},{"value":"Europe/Amsterdam","label":"Amsterdam, Brussels (UTC+1)"},{"value":"Europe/Berlin","label":"Berlin, Vienna, Zurich (UTC+1)"},{"value":"Europe/Madrid","label":"Madrid (UTC+1)"},{"value":"Europe/Paris","label":"Paris (UTC+1)"},{"value":"Europe/Prague","label":"Budapest, Prague (UTC+1)"},{"value":"Europe/Rome","label":"Rome (UTC+1)"},{"value":"Europe/Stockholm","label":"Copenhagen, Oslo, Stockholm (UTC+1)"},{"value":"Europe/Warsaw","label":"Warsaw (UTC+1)"},{"value":"Africa/Lagos","label":"Algiers, Lagos, Tunis (UTC+1)"},{"value":"Europe/Athens","label":"Athens, Bucharest, Helsinki, Kyiv (UTC+2)"},{"value":"Africa/Cairo","label":"Cairo (UTC+2)"},{"value":"Africa/Johannesburg","label":"Cape Town, Johannesburg (UTC+2)"},{"value":"Asia/Jerusalem","label":"Jerusalem, Tel Aviv (UTC+2)"},{"value":"Europe/Istanbul","label":"Istanbul, Moscow, Nairobi, Riyadh (UTC+3)"},{"value":"Asia/Tehran","label":"Tehran (UTC+3:30)"},{"value":"Asia/Dubai","label":"Abu Dhabi, Baku, Dubai, Tbilisi (UTC+4)"},{"value":"Asia/Kabul","label":"Kabul (UTC+4:30)"},{"value":"Asia/Karachi","label":"Karachi, Tashkent (UTC+5)"},{"value":"Asia/Kolkata","label":"Colombo, Delhi, Mumbai (UTC+5:30)"},{"value":"Asia/Kathmandu","label":"Kathmandu (UTC+5:45)"},{"value":"Asia/Dhaka","label":"Dhaka (UTC+6)"},{"value":"Asia/Yangon","label":"Yangon (UTC+6:30)"},{"value":"Asia/Bangkok","label":"Bangkok, Ho Chi Minh City, Jakarta (UTC+7)"},{"value":"Asia/Makassar","label":"Bali (UTC+8)"},{"value":"Asia/Hong_Kong","label":"Hong Kong (UTC+8)"},{"value":"Asia/Manila","label":"Manila (UTC+8)"},{"value":"Australia/Perth","label":"Perth (UTC+8)"},{"value":"Asia/Singapore","label":"Kuala Lumpur, Singapore (UTC+8)"},{"value":"Asia/Taipei","label":"Taipei (UTC+8)"},{"value":"Asia/Tokyo","label":"Osaka, Seoul, Tokyo (UTC+9)"},{"value":"Australia/Darwin","label":"Darwin (UTC+9:30)"},{"value":"Australia/Brisbane","label":"Brisbane, Guam (UTC+10)"},{"value":"Australia/Adelaide","label":"Adelaide (UTC+10:30)"},{"value":"Australia/Sydney","label":"Canberra, Hobart, Melbourne, Sydney (UTC+11)"},{"value":"Pacific/Noumea","label":"New Caledonia, Solomon Islands (UTC+11)"},{"value":"Pacific/Tarawa","label":"Fiji (UTC+12)"},{"value":"Pacific/Auckland","label":"Auckland, Wellington (UTC+13)"},{"value":"Pacific/Tongatapu","label":"Samoa, Tonga (UTC+13)"},{"value":"Pacific/Chatham","label":"Chatham Islands (UTC+13:45)"},{"value":"Pacific/Kiritimati","label":"Kiritimati (UTC+14)"}], enabled_if=["c:when != always"]
- `c:time_zone_for` - How long the place under Midnight in counts. After that Overlabels switches it back to the clock of the computer running OBS.
  - choices=[{"value":"new_year","label":"Until New Year is over","hint":"Goes back to this computer's clock on January 2nd."},{"value":"3_days","label":"3 days","hint":"Then it goes back to this computer's clock. Counts from your last change here or to the place, so check that New Year's Eve falls inside it."},{"value":"1_week","label":"1 week","hint":"Then it goes back to this computer's clock. Counts from your last change here or to the place, so check that New Year's Eve falls inside it."},{"value":"2_weeks","label":"2 weeks","hint":"Then it goes back to this computer's clock. Counts from your last change here or to the place, so check that New Year's Eve falls inside it."},{"value":"1_month","label":"1 month (30 days)","hint":"Then it goes back to this computer's clock. Counts from your last change here or to the place, so check that New Year's Eve falls inside it."},{"value":"always","label":"Until I change it","hint":"Stays on this place, next New Year too."}], enabled_if=["c:when != always", "c:time_zone != local"]
- `c:clock` - A clock counting down to New Year's midnight, from any day of the year, until the fireworks count the last ten seconds. It counts to the midnight you picked under Midnight in. Press Midnight above the preview to see the handover.
  - choices=[{"value":"midnight","label":"When only at midnight","hint":"Shows the clock when When is Only at midnight, so the screen is not empty while the fireworks wait."},{"value":"on","label":"On","hint":"Shows the clock in both New Year modes."},{"value":"off","label":"Off","hint":"No clock."}], enabled_if=["c:when != always"]
- `c:clock_label` - A line above the clock, like Midnight in. Leave it empty for the clock alone.
  - enabled_if=["c:when != always", "c:clock != off"]
- `c:clock_position` - Where the clock sits. Custom places its middle at the X and Y below.
  - choices=[{"value":"top-center","label":"Top center"},{"value":"top-left","label":"Top left"},{"value":"top-right","label":"Top right"},{"value":"middle-left","label":"Middle left"},{"value":"center","label":"Center"},{"value":"middle-right","label":"Middle right"},{"value":"bottom-left","label":"Bottom left"},{"value":"bottom-center","label":"Bottom center"},{"value":"bottom-right","label":"Bottom right"},{"value":"custom","label":"Custom","hint":"Its middle at the X and Y below, in percent of the screen."}], enabled_if=["c:when != always", "c:clock != off"]
- `c:clock_x` - How far from the left the middle of the clock is, in percent of the screen.
  - min=0, max=100, step=1, reset_value=50, random=false, random_interval=null, enabled_if=["c:when != always", "c:clock != off", "c:clock_position = custom"]
- `c:clock_y` - How far from the top the middle of the clock is, in percent of the screen.
  - min=0, max=100, step=1, reset_value=50, random=false, random_interval=null, enabled_if=["c:when != always", "c:clock != off", "c:clock_position = custom"]
- `c:clock_margin` - How far the clock stays from the edge of the screen, in pixels.
  - min=0, max=400, step=4, reset_value=48, random=false, random_interval=null, enabled_if=["c:when != always", "c:clock != off", "c:clock_position != custom"]
- `c:clock_size` - How big the clock's numbers are, in pixels.
  - min=16, max=480, step=4, reset_value=96, random=false, random_interval=null, enabled_if=["c:when != always", "c:clock != off"]
- `c:clock_font` - The clock's font, any family Bunny Fonts serves. The overlay loads it itself.
  - webfont=true, enabled_if=["c:when != always", "c:clock != off"]
- `c:clock_color` - The color of the clock and its text.
  - enabled_if=["c:when != always", "c:clock != off"]
- `c:background` - `transparent` lays the fireworks over whatever is below them in OBS, `color` paints Background color behind them.
  - choices=[{"value":"transparent","label":"Transparent","hint":"Fireworks over whatever is below them in OBS."},{"value":"color","label":"Color","hint":"Fireworks over Background color."}]
- `c:background_color` - Behind the fireworks, when Background is Color.
  - enabled_if=["c:background = color"]

Every control also exposes a companion `[[[c:<key>_at]]]` holding the Unix timestamp in seconds of when it last changed.

## Live data tags used

- `[[[fireworks_show]]]` - the fireworks themselves. The overlay draws them, and the CSS custom properties on `.ol-fireworks` set the look, the colors, the amount, the sound and the New Year countdown. It also holds the clock to midnight. It reads nothing from your stream or chat.

## Copying this overlay

Installed by the Fireworks Overlay for OBS product at <https://overlabels.com/products/fireworks-overlay>. The install creates your own editable copy of the source above, along with the thirty-six controls listed under Controls.

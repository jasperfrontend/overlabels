---
name: Fireworks Overlay
type: static
author: Overlabels
---

# Fireworks Overlay

Fireworks over your stream, with sound. Fifteen kinds of shells in eight looks, from classic peonies to willows, palms and spirals, in a color theme or three colors of your own. On New Year's Eve it counts down the last ten seconds to midnight in fireworks, by the streamer's own clock, and greets the new year with a message and a grand finale. Every change lands in OBS the moment it is made.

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

The markup. `[[[fireworks_show]]]` is the show itself: the overlay draws it, and the CSS custom properties on `.ol-fireworks` set it. The class on the stage switches the background on or off, and the midnight message rides an attribute on it.

```html
<div class="ol-fireworks-stage bg-[[[c:background]]]" data-midnight-text="[[[c:midnight_text]]]">
  [[[fireworks_show]]]
</div>
```

### `css`

The styles. Every fireworks control lands in one custom property on `.ol-fireworks`, which the show reads twice a second. Opacity is plain CSS on the same element, so it fades the whole show.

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
  /* Fades the whole show. */
  opacity: [[[c:opacity]]]%;

  position: absolute;
  inset: 0;
}
```

## Controls

Controls are named, live-updatable values the overlay reads with `[[[c:<key>]]]`. These 25 are defined by the overlay itself and are recreated, with the default values shown, for anyone who copies it.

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
- `c:when` - When the show runs. The countdown uses the clock of the computer running OBS, so midnight is your midnight.
  - choices=[{"value":"countdown","label":"All the time, with a New Year countdown","hint":"Fireworks all the time, and on New Year's Eve a countdown from ten and a finale at midnight."},{"value":"always","label":"All the time","hint":"Fireworks all the time, no countdown."},{"value":"midnight","label":"Only at midnight","hint":"Nothing until ten seconds before midnight on New Year's Eve, then the countdown, the finale and a few minutes of fireworks."}]
- `c:after_minutes` - How long the fireworks go on after midnight, in minutes, when When is Only at midnight.
  - min=1, max=120, step=1, reset_value=5, random=false, random_interval=null, enabled_if=["c:when = midnight"]
- `c:midnight_text` - The message the fireworks write at midnight. {year} becomes the new year.
  - enabled_if=["c:when != always"]
- `c:background` - `transparent` lays the fireworks over whatever is below them in OBS, `color` paints Background color behind them.
  - choices=[{"value":"transparent","label":"Transparent","hint":"Fireworks over whatever is below them in OBS."},{"value":"color","label":"Color","hint":"Fireworks over Background color."}]
- `c:background_color` - Behind the fireworks, when Background is Color.
  - enabled_if=["c:background = color"]

Every control also exposes a companion `[[[c:<key>_at]]]` holding the Unix timestamp in seconds of when it last changed.

## Live data tags used

- `[[[fireworks_show]]]` - the fireworks themselves. The overlay draws them, and the CSS custom properties on `.ol-fireworks` set the look, the colors, the amount, the sound and the New Year countdown. It reads nothing from your stream or chat.

## Copying this overlay

Installed by the Fireworks Overlay for OBS product at <https://overlabels.com/products/fireworks-overlay>. The install creates your own editable copy of the source above, along with the twenty-five controls listed under Controls.

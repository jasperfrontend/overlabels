---
name: Duck'n Quack
type: static
author: Overlabels
---

# Duck'n Quack

The pond for Duck'n Quack, the Twitch chat game where ducks pop little snowballs at each other and the last duck in the water wins the round. Chat joins with !duck, pops with !pop and buys time with !quack; follows, subs and raids fill everyone's pops. The ducks float along the bottom of the screen with nothing behind them, so the pond sits over your game or camera. A small how-to-play in the top left corner of the pond tells chat what to type. Nine controls set the look: the name bubble colors, the champion's ring, the pop squares, how big the ducks are, whether they bob, how tall the pond is, what the ducks throw and whether the how-to-play shows.

An Overlabels **static overlay** by Overlabels.

Overlabels overlays are plain HTML and CSS containing `[[[triple-bracket tags]]]` that resolve against live stream data and update over WebSockets. There is no JavaScript in an overlay - the template language does the work. The complete language specification is at <https://overlabels.com/llms.txt>; read it first if you are not already familiar with the syntax.

This is a static overlay: it stays on screen and updates continuously.

## Source

The three fields below are the entire overlay. Nothing else is rendered.

### `head`

Fonts and `<style>` blocks. No scripts - they are stripped on save. The pond brings its own pixel font.

```html
<meta name="generator" content="Overlabels duckn-quack">
```

### `html`

The markup. `[[[duck_pond]]]` is the pond itself: the server referees every round and the pond draws the ducks, the snowballs and the name bubbles. The list under it is the how-to-play, which the `show_hint` control switches on and off.

```html
<div class="dq-stage">
  [[[duck_pond]]]
  [[[if:c:show_hint]]]
  <dl class="dq-howto">
    <dt>!duck</dt><dd>join the pond</dd>
    <dt>!pop left/right</dt><dd>throw a snowball</dd>
    <dt>!quack</dt><dd>stay longer, dive in hail</dd>
  </dl>
  [[[endif]]]
</div>
```

### `css`

The styles. The stage is a strip along the bottom of the screen; every look control lands in one custom property on `.ol-duck-pond`, which the pond reads twice a second.

```css
html, body { margin: 0; padding: 0; width: 100%; height: 100%; background: transparent; overflow: hidden; }

.dq-stage {
  position: fixed;
  left: 0;
  right: 0;
  bottom: 0;
  height: [[[c:pond_height]]]px;
  pointer-events: none;
}

/* How to play, top left and behind the ducks. It wears the name bubbles' colors and font. */
.dq-howto {
  position: absolute;
  z-index: 0;
  left: 24px;
  top: 8px;
  display: grid;
  grid-template-columns: auto auto;
  gap: 4px 16px;
  margin: 0;
  padding: 10px 14px;
  background: [[[c:bubble_bg]]];
  color: [[[c:bubble_color]]];
  font-family: 'Pixel Code', monospace;
  font-size: 18px;
  line-height: 1.25;
  white-space: nowrap;
}
.dq-howto dt { font-weight: 700; }
.dq-howto dd { margin: 0; }

.ol-duck-pond {
  position: relative;
  z-index: 1;
  width: 100%;
  height: 100%;
  /* The name bubbles: background, text, the winner's ring, the pop squares. */
  --duck-bubble-bg: [[[c:bubble_bg]]];
  --duck-bubble-color: [[[c:bubble_color]]];
  --duck-highlight: [[[c:highlight]]];
  --duck-pip-color: [[[c:pip_color]]];
  /* One sprite pixel in screen pixels: 3 draws a duck 96 by 60. */
  --duck-scale: [[[c:duck_scale]]];
  /* 1 bobs the ducks up and down, 0 keeps them level. */
  --duck-bob: [[[c:bob]]];
  /* What the ducks throw: snowball, egg, bauble or pepernoot. */
  --duck-ball: [[[c:ball]]];
}
```

## Controls

Controls are named, live-updatable values the overlay reads with `[[[c:<key>]]]`. These 9 are defined by the overlay itself and are recreated, with the default values shown, for anyone who copies it.

| Tag | Type | Label | Default | Referenced in source |
|---|---|---|---|---|
| `[[[c:bubble_bg]]]` | color | Bubble background | `#120c09` | yes |
| `[[[c:bubble_color]]]` | color | Bubble text | `#ffffff` | yes |
| `[[[c:highlight]]]` | color | Champion ring | `#f472b6` | yes |
| `[[[c:pip_color]]]` | color | Pop squares | `#facc15` | yes |
| `[[[c:duck_scale]]]` | number | Duck size | `3` | yes |
| `[[[c:bob]]]` | text | Bobbing | `1` | yes |
| `[[[c:pond_height]]]` | number | Pond height | `360` | yes |
| `[[[c:ball]]]` | text | Season ball | `snowball` | yes |
| `[[[c:show_hint]]]` | boolean | Show how to play | `1` | yes |

### Control detail

- `c:bubble_bg` - The name bubble above every duck. Flips with Bubble text when a duck quacks.
- `c:bubble_color` - The name in the bubble, and the quack dots above it.
- `c:highlight` - The ring around the champion's bubble, carried into the next round so chat knows who to aim at.
- `c:pip_color` - The little squares under each name, one per pop the duck holds.
- `c:duck_scale` - How big the ducks are: one pixel of the duck's 32 by 20 sprite in screen pixels. Whole numbers keep the pixel art crisp.
  - min=2, max=6, step=1, reset_value=3, random=false, random_interval=null
- `c:bob` - Whether the ducks bob up and down on the water.
  - choices=[{"value":"1","label":"Bobbing","hint":"Every duck bobs on its own rhythm."},{"value":"0","label":"Level","hint":"The ducks glide without bobbing."}]
- `c:pond_height` - How tall the pond is, in pixels from the bottom of the screen. Balls are thrown up to the top of it, the round line sits at the top.
  - min=200, max=1080, step=10, reset_value=360, random=false, random_interval=null
- `c:ball` - What the ducks throw. Only the look changes: every ball flies and lands the same.
  - choices=[{"value":"snowball","label":"Snowball","hint":"White and round, for winter or any time."},{"value":"egg","label":"Egg","hint":"A cream egg, for Easter."},{"value":"bauble","label":"Bauble","hint":"A red Christmas bauble."},{"value":"pepernoot","label":"Pepernoot","hint":"A little spiced biscuit, for Sinterklaas."}]
- `c:show_hint` - The three commands in the top left corner of the pond. Switch off once your chat knows the game.

Every control also exposes a companion `[[[c:<key>_at]]]` holding the Unix timestamp in seconds of when it last changed.

## Live data tags used

- `[[[duck_pond]]]` - the pond itself. The server is the referee: it sends the ducks, every pop and every round, and the pond only draws them. The CSS custom properties on `.ol-duck-pond` set the look.

## Copying this overlay

Installed by the Duck'n Quack product at <https://overlabels.com/products/duckn-quack>. The install creates your own editable copy of the source above, along with the nine controls listed under Controls.

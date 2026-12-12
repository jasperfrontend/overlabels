---
name: Chat Makes Art
type: static
author: Overlabels
---

# Chat Makes Art

The canvas for Chat Makes Art, the Twitch chat game where every viewer adds one shape to a stack and the stack turns into art. Chat types !shape with a number of points and a color number from the palette on the left; when the stack is full, or nobody adds a shape for a while, the shapes spin, split into triangles and fly into a formation. The server referees every round and the canvas only draws it. Eight controls set the look: how the shapes blend, which way they spin and how fast, the order the triangles fly in, how the art leaves the screen, whether the formation's name shows, and the text and countdown colors.

An Overlabels **static overlay** by Overlabels.

Overlabels overlays are plain HTML and CSS containing `[[[triple-bracket tags]]]` that resolve against live stream data and update over WebSockets. There is no JavaScript in an overlay - the template language does the work. The complete language specification is at <https://overlabels.com/llms.txt>; read it first if you are not already familiar with the syntax.

This is a static overlay: it stays on screen and updates continuously.

## Source

The three fields below are the entire overlay. Nothing else is rendered.

### `head`

Fonts and `<style>` blocks. No scripts - they are stripped on save.

```html
<meta name="generator" content="Overlabels chat-makes-art">
<link rel="preconnect" href="https://fonts.bunny.net" crossorigin>
<link href="https://fonts.bunny.net/css2?family=Albert+Sans:wght@500;600;700&display=swap" rel="stylesheet">
```

### `html`

The markup. `[[[chat_art]]]` is the canvas: the numbered palette, the countdown, the stack and the reveal.

```html
<div class="cma-stage">
  [[[chat_art]]]
</div>
```

### `css`

The styles. The canvas fills the whole screen; every look control lands in one custom property on `.ol-chat-art`, which the canvas reads twice a second.

```css
html, body { margin: 0; padding: 0; width: 100%; height: 100%; background: transparent; overflow: hidden; }

.cma-stage {
  position: fixed;
  inset: 0;
  pointer-events: none;
}

.ol-chat-art {
  width: 100%;
  height: 100%;
  --art-font: "Albert Sans", system-ui, sans-serif;
  /* How overlapping shapes mix: difference, screen, exclusion, add or none. */
  --art-blend: [[[c:blend]]];
  /* Which way the shapes spin: random, same or alternating. */
  --art-direction: [[[c:direction]]];
  /* 1 spins as designed; never changes how long a round takes. */
  --art-speed: [[[c:speed]]];
  /* The order the triangles fly into the formation: shuffle, color or chatter. */
  --art-order: [[[c:order]]];
  /* How the art leaves: fall_apart, fall_inward, gravity, centrifuge, fade or nothing. */
  --art-exit: [[[c:exit]]];
  /* 1 shows the formation's name while it holds, 0 hides it. */
  --art-show-name: [[[c:show_name]]];
  --art-text: [[[c:text_color]]];
  --art-accent: [[[c:accent_color]]];
}
```

## Controls

Controls are named, live-updatable values the overlay reads with `[[[c:<key>]]]`. These 8 are defined by the overlay itself and are recreated, with the default values shown, for anyone who copies it.

| Tag | Type | Label | Default | Referenced in source |
|---|---|---|---|---|
| `[[[c:blend]]]` | text | Blend mode | `difference` | yes |
| `[[[c:direction]]]` | text | Spin direction | `random` | yes |
| `[[[c:speed]]]` | number | Spin speed | `1` | yes |
| `[[[c:order]]]` | text | Triangle order | `shuffle` | yes |
| `[[[c:exit]]]` | text | Exit | `fall_apart` | yes |
| `[[[c:show_name]]]` | boolean | Show the formation name | `1` | yes |
| `[[[c:text_color]]]` | color | Text | `#f4f1ff` | yes |
| `[[[c:accent_color]]]` | color | Countdown | `#22d3ee` | yes |

### Control detail

- `c:blend` - How shapes mix where they overlap. Difference turns overlaps into new colors, and the art is never the same twice.
  - choices=[{"value":"difference","label":"Difference","hint":"Overlaps turn into new colors. The wildest look."},{"value":"screen","label":"Screen","hint":"Overlaps get lighter, like light on a wall."},{"value":"exclusion","label":"Exclusion","hint":"Like Difference, softer."},{"value":"add","label":"Add","hint":"Overlaps glow brighter and brighter."},{"value":"none","label":"None","hint":"Every shape covers the ones under it."}]
- `c:direction` - Which way the shapes spin before they split.
  - choices=[{"value":"random","label":"Random","hint":"Every shape picks its own way."},{"value":"same","label":"All the same","hint":"The whole stack turns together."},{"value":"alternating","label":"Alternating","hint":"Every other shape turns the other way."}]
- `c:speed` - How fast the shapes spin and the formation turns. A round always takes the same time.
  - min=0.25, max=3, step=0.05, reset_value=1, random=false, random_interval=null
- `c:order` - The order the triangles fly into the formation.
  - choices=[{"value":"shuffle","label":"Shuffled","hint":"Colors mix all over the formation."},{"value":"color","label":"By color","hint":"Each color gets its own part of the formation."},{"value":"chatter","label":"By chatter","hint":"Triangles fly in the order chat added the shapes."}]
- `c:exit` - How the art leaves the screen at the end of a round. Every exit takes the same second and a half.
  - choices=[{"value":"fall_apart","label":"Fall apart","hint":"Every triangle flies outward, tumbling."},{"value":"fall_inward","label":"Fall inward","hint":"Everything shrinks into the middle."},{"value":"gravity","label":"Gravity drop","hint":"The triangles drop to the bottom and bounce once."},{"value":"centrifuge","label":"Centrifuge","hint":"The art spins faster and flings itself apart."},{"value":"fade","label":"Fade out","hint":"The art stays put and fades away."},{"value":"nothing","label":"Nothing","hint":"The art is gone at once."}]
- `c:show_name` - Shows the formation's name at the bottom while it holds.
- `c:text_color` - The palette numbers, the points left and the formation's name.
- `c:accent_color` - The countdown bar along the left edge while it runs.

Every control also exposes a companion `[[[c:<key>_at]]]` holding the Unix timestamp in seconds of when it last changed.

## Live data tags used

- `[[[chat_art]]]` - the canvas. The server is the referee: it sends the round, every shape and the reveal, and the canvas only draws them. The CSS custom properties on `.ol-chat-art` set the look.

## Copying this overlay

Installed by the Chat Makes Art product at <https://overlabels.com/products/chat-makes-art>. The install creates your own editable copy of the source above, along with the eight controls listed under Controls.

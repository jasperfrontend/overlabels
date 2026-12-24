---
title: Chat Makes Art Help - Overlabels
section: Bot & chat
description: A chat game for your stream. Every viewer adds one shape with !shape, a number of points and a color from the palette on screen, and when the stack is full the shapes split into triangles and fly into one of nine formations. How to set it up, play it and tune it.
heading: Chat Makes Art
lead: Every viewer adds one shape with !shape. When the stack is full, or chat goes quiet, the shapes spin, split into triangles and fly into a formation, and now and then a rare one.
keywords: chat makes art, shape, shapes, polygon, triangles, formation, kaleidoscope, art game, chat game, palette, point budget, rare formation
---

Chat Makes Art turns your chat into one piece of art per round. Every viewer adds one shape to a
stack in the middle of your screen. When the stack is done, the shapes spin, break into triangles
and fly into a formation. Then the next round starts.

## Set it up

Everything happens on the [Chat Makes Art product page](/products/chat-makes-art). Every step is a
button there.

1. **Get Chat Makes Art.** Log in with Twitch and press the install button. One click puts the
   overlay and the `!shape` command in your account.
2. **Switch on the bot.** The Overlabels bot reads `!shape` in your chat. Type `/mod overlabels` in
   your own chat too, so the bot can name the art when it shows.
3. **Add it to OBS.** Copy the overlay link the page gives you, add a Browser Source, paste the link
   and make it your whole canvas, 1920 by 1080. Put it above your game and camera. Streamlabs Desktop
   and any other app with a browser source work the same way.

Chat can only add shapes while you are live and the overlay is open in OBS. To try it while you are
offline, switch on **Test mode** in the [Chat Makes Art settings](/settings/integrations/chat-makes-art).
While you are offline it also lets one viewer add as many shapes as they like, so you can fill a
whole stack on your own.

## The command

`!shape` with two numbers: how many points the shape has, from 3 to 30, and a color number from the
palette on screen.

- `!shape 3 1` is a triangle in color 1.
- `!shape 5 3` is a pentagon in color 3.
- `!shape 12 4 40` adds a third number, from 5 to 100: how see-through the shape is. 100 is solid.

Every viewer gets one shape per round, unless you allow more in the settings. A command with a number
out of range, a color the palette does not have, or one shape more than a viewer is allowed does
nothing, and the bot stays quiet about it, so chat is never flooded with error messages.

The word `shape` is yours to change on the settings page.

## How a round goes

1. The round shows its palette on the left, each color with its number, and how many points are
   left.
2. The first `!shape` starts the stack. Every shape lands in the middle, spinning slowly.
3. The bar on the left edge counts down to the art. Every new shape starts it again.
4. The art starts when one of three things happens: the stack has as many shapes as you allow, the
   shapes have used up the point budget, or nobody adds a shape before the bar runs out.
5. The shapes spin, split into triangles and fly into a formation. The formation's name shows under
   it, and the bot names it in chat.
6. The art leaves the screen, and the next round starts with a fresh palette.

## Formations

Nine formations take turns: Sunflower, Kaleidoscope, Bloom, Starburst, Snowflake, Vortex, Compass
Rose, Fireworks and Spirograph. Chat sees each one before any of them comes back.

Three are rare and turn up by chance instead: the **Galaxy**, about 1 round in 30, and the **Heart**
and the **Butterfly**, about 1 round in 60 each. When one shows, the overlay and the bot both make a
big deal of it.

You can switch any formation off on the settings page, as long as one of the nine stays on. If you
saved your formation list before a new one arrived, switch the new one on there.

## The point budget

Every point of every shape becomes a triangle OBS has to draw. The point budget is how many points
all the shapes in one round can add up to. When a shape would go over, it gets the points that are
left, and the art starts.

A higher budget makes bigger art, and it can lower your overlay's frame rate. 200 is the default and
still looks smooth. You can set it from 30 to 600.

## Settings

On the [Chat Makes Art settings](/settings/integrations/chat-makes-art):

- **Chat command.** The word after the `!`. Default `shape`.
- **Shapes per round.** The art starts once the stack has this many shapes, 1 to 20. Default 10.
- **Allow more than 1 shape per stack.** Off by default. Switch it on and set **Shapes per viewer**,
  the most one viewer can add to a stack: from 2 up to one less than Shapes per round.
- **Point budget.** See above. Default 200.
- **Seconds to wait for the next shape.** How long the countdown bar runs after each shape. Default
  30.
- **Seconds between rounds.** A break after each round. Default 0, which starts the next round at
  once.
- **Palettes.** Five to start from: Neon, Candy, Ocean, Sunset and Forest. Rounds can take a
  different palette each time, go through them in order, or always use the same one. You can make up
  to five palettes of your own, with 2 to 12 colors each. Saving one tells you when two colors look
  too much alike, or when your blend mode will hide the dark ones.
- **Formations.** Which ones can show, and whether the bot names them in chat.
- **Test mode.** Lets chat play while you are offline, with no limit per viewer.

A change applies from the next round. The round chat is building keeps what it was shown.

## The look

The [designer](/products/chat-makes-art/design) sets how the art looks, live in the preview and in
OBS at the same moment. Start from one of three looks, then change:

- **Blend mode.** How overlapping triangles mix. Difference turns overlaps into new colors.
- **Spin direction and spin speed.** Which way the shapes turn, and how fast.
- **Triangle order.** The order the triangles fly into the formation.
- **Exit.** How the art leaves the screen at the end of a round.
- **Text.** Whether the formation's name shows, and the colors of the text and the countdown bar.

The buttons above the preview play a whole made-up round into one formation, so you can see a look
from the first shape to the end.

## The tag

The overlay draws everything with one tag, `[[[chat_art]]]`. It fills its box with a canvas. The
product's overlay puts it in a full-screen box, so the art sits in the middle of your canvas.

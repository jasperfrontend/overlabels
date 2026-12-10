---
title: Follower Bowling - your newest followers become bowling pins your chat knocks down - Overlabels
section: Bot & chat
description: A bowling lane for your stream. Your ten newest followers are the pins, chat types !bowl to get in line, and the next viewer bowls every fifteen seconds by itself. How to install it, put it in OBS, change its colors and run it.
heading: Follower Bowling
lead: Your ten newest followers are racked up as bowling pins, with their avatars and names. Chat types !bowl to get in line, and the lane rolls the next viewer down every fifteen seconds, all by itself.
keywords: bowling, follower bowling, bowl, pins, strike, chat game, follower game, brb game, downtime game, break scene, queue game
---

Follower Bowling is a full-screen scene for when you are away from the keyboard. Put it on its own
scene in OBS, switch to it for your break, and it runs itself for as long as chat keeps joining the
line.

## Set it up

Everything happens on the [Follower Bowling product page](/products/follower-bowling). Every step is
a button there, so you never have to go looking for a setting.

1. **Get Follower Bowling.** Log in with Twitch and press the install button. One click puts the
   lane, its line and the `!bowl` command in your account.
2. **Switch on the bot.** One button turns on the Overlabels bot, which reads `!bowl` in your chat.
   Then type `/mod overlabels` in your own chat so the bot can reply.
3. **Add it to OBS.** Copy the overlay link the page gives you, add a Browser Source in OBS, paste
   the link and make it your whole canvas, 1920 by 1080. Streamlabs Desktop and any other app with a
   browser source work the same way.

That is all. Your chat can type `!bowl` right away.

## How a game goes

- **The pins** are your ten newest followers, each with their avatar and name. Fewer than ten
  followers so far? The lane fills the missing pins for you, so there is always a full rack.
- **`!bowl`** puts a viewer in line, once at a time. First come, first served, and after your throw you
  can join again.
- **Every fifteen seconds** the next viewer in line bowls. Nobody has to call the next bowler. The
  lane shows the next few names in line and how many are waiting.
- **The ball rolls, pins fall and the score shows.** Where the ball goes is luck. Knock all ten
  down and the lane says STRIKE; miss everything and it says GUTTER.

The bot stays quiet while the lane runs. The score is on screen, not in chat.

## Change its colors

From the product page, open the designer. It shows the real lane on the right and its settings on
the left. Start from one of three themes:

- **Twilight** - deep violet with pink highlights.
- **Nordic** - night blue with yellow highlights.
- **Moss** - dark forest green with lime highlights.

Then change any of the six colors (background, lane, text, soft text, labels and lines, highlight)
to match your stream. The Bowl button throws a practice ball so you can see the colors in action.
Every change reaches OBS as you make it, and you can come back and change the look any time.

## Questions

**Do my viewers need to sign up for anything?** No. They type `!bowl` in your Twitch chat, like any
other chat command.

**Can I clear the line?** Yes. The line is a List called Bowling lane on your
[Lists page](/lists), where you can remove names or empty it.

**Does it have to fill the screen?** It is designed as a full scene. It works best on a BRB or
downtime scene rather than over your game.

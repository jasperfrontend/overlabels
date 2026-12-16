---
title: Duck'n Quack - a Twitch chat game of pixel ducks and snowballs - Overlabels
section: Bot & chat
description: A lower-third chat game for your stream. Chat joins the pond with !duck, lobs snowballs with !pop and buys time with !quack. Follows, subs and raids refill everyone's pops, and the last duck in the water wins. How to set it up, play it and run it.
heading: Duck'n Quack
lead: Your chat joins the pond with !duck and lobs little snowballs at each other with !pop. One hit and a duck is done for the round. Follows, subs and raids fill everyone's pops, and the last duck in the water wins.
keywords: duck, ducks, duckn quack, duck n quack, quack, pop, pond, chat game, snowball, lower third, brb game, last duck standing, battle royale, custom duck, duck designer, design your own duck
---

Duck'n Quack floats a row of pixel ducks along the bottom of your screen, with nothing behind them,
so it sits over your game or camera. Every duck belongs to a viewer, and rounds start by themselves,
so it keeps going on your BRB screen or in a quiet moment.

## Set it up

Everything happens on the [Duck'n Quack product page](/products/duckn-quack). Every step is a
button there.

1. **Get Duck'n Quack.** Log in with Twitch and press the install button. One click puts the pond
   overlay and the three chat commands in your account.
2. **Switch on the bot.** One button turns on the Overlabels bot, which reads the commands in your
   chat. Then type `/mod overlabels` in your own chat so the bot can talk there.
3. **Add it to OBS.** Copy the overlay link the page gives you, add a Browser Source, paste the link
   and make it your whole canvas, 1920 by 1080. Put it above your game and camera. Streamlabs Desktop
   and any other app with a browser source work the same way.

Rounds only start while you are live and the pond is open in OBS. To try it while you are offline,
switch on **Test mode** in the [Duck'n Quack settings](/settings/integrations/ducks).

## What chat types

- **`!duck`** joins the pond. Every viewer gets one duck, one of 27 pixel species, or their own duck
  if they designed one (see below).
- **`!pop`** throws a snowball. `!pop left` and `!pop right` aim it; a bare `!pop` lets the duck pick
  the side with nobody on it, because ducks do not really want to pop each other. The angle is up to
  the snowball: a high lob, a long arc, a flat throw at the next duck, and once in a while straight up
  and back down on the thrower's own head.
- **`!quack`** shows QUACK! above the duck and keeps it in the pond a little longer. Three a round.
  In a hailstorm it is also a dive (see below).

A duck that goes quiet swims off after about 60 seconds. Popping and quacking keep it in.

## Your own duck

Any viewer can design their own duck at [overlabels.com/ducks](/ducks): start from one of the
[27 ducks](/products/duckn-quack/ducks), pick every colour, the crest, the bill and the tail, save it
and press "Use this duck". From then on, whenever they type `!duck` in any channel that plays
Duck'n Quack, their duck swims in instead of a random one.

- Viewers log in with Twitch to save a duck. Overlabels asks Twitch for nothing beyond who they are.
- A duck is colours and a few shapes from the duck template, never drawn pixels or text, so there
  is no way to put a picture or a word on one.
- There is no switch to turn viewers' ducks off in your channel. If you really dislike someone's
  duck, the answer is the one you already have for anything a viewer does in your chat: ban them
  on Twitch, and they cannot type `!duck` there. `!ol duck stop` ends a round on the spot.

## How a round goes

1. Once two ducks are in the pond, a short countdown starts.
2. The round is on. A snowball that lands on a duck sinks it: it blinks three times and drops away.
   That duck is out until the round ends.
3. When every duck still in the water is out of pops, the whole pond freezes for five seconds and
   a big countdown runs in the middle, so viewers watching on a stream delay see it coming. Then the
   hailstorm starts: the sky drops hail on the pond, faster and closer to the ducks the longer it lasts, and a duck the
   hail lands on is out like any other. The hail never takes the last duck, so the storm always
   ends with a winner.
4. When one duck is left in the water, it wins: confetti, and a ring on its name that carries into
   the next round, so chat knows who to aim at.
5. The pond rests for a moment, everyone who was out can join again, and the next round counts down
   by itself.

## Dive in the hailstorm

During a hailstorm, `!quack` is a dive: the duck ducks underwater for three seconds and nothing
lands on it, not hail and not a snowball. Its name stays above the water so chat can see who dived.
A duck still has only three quacks a round, so the trick is when to use them: dive too early and
there is nothing left when the hail speeds up.

If the last ducks swim off at the same time, nobody wins and the next round starts over.

## Where the pops come from

The little squares under a duck's name are its pops.

- Everyone starts with 1. Tier 2 subs start with 2, tier 3 subs with 3, and a VIP gets one more.
- **A follow** refills every duck in the pond.
- **A sub or resub** fills the subscriber's own duck, and brings it into the pond if it was not there.
  A tier 3 sub stacks it to 6.
- **A gift sub** fills the gifter's duck, never the people who received it.
- **A raid** refills every duck and brings the raiding streamer's own duck.

Bits and donations do not count.

## Fake ducks for a quiet pond

`!ol duck spawn 3` puts three fake ducks in the pond. They waddle, quack and pop like anyone, so the
real ducks have company, and they are marked with a dashed outline so nobody mistakes them for a
viewer. There are never more than 10 at once.

- `!ol duck spawn auto 2 30` adds two every 30 seconds, topping the pond up to 10 at most.
- `!ol duck spawn auto off` stops that.
- Fake ducks start with no pops so your viewers have something to aim at. Change that in the
  settings, or with `!ol duck options spawn pops 2`.

## Running it from chat

You and your mods have these:

| Command | What it does |
|---|---|
| `!ol duck start` | Starts a round now, skipping the countdown. |
| `!ol duck stop` | Ends the round with no winner and rests the pond until the next start. |
| `!ol duck reset` | Starts the round over, with everyone who was hit back in the water. |
| `!ol duck reload` | Tops every duck in play back up to 3 pops. The round, the hits and the quacks stay as they are. |
| `!ol duck disable` | Switches the whole game off. `!ol duck enable` switches it back on. |

## Change the look

From the product page, open the designer. It shows the pond with its settings beside it. Press
**Play sample ducks** and up to 30 made-up ducks play a game of their own, so you can judge the look
with snowballs flying; they only ever show in the designer. Start from one of three looks, Midnight, Daylight or Reed bed, then change the bubble
colors, the champion's ring, the pop squares, the duck size, whether the ducks bob and how tall the
pond is. Season ball picks what the ducks throw: a snowball, an Easter egg, a Christmas bauble or a
pepernoot for Sinterklaas. Only the look changes, every ball flies the same. Every change reaches OBS
as you make it.

The top left corner of the pond lists the three commands, so new viewers know what to type. Switch
off **Show how to play** once your chat knows the game. If you installed Duck'n Quack before
December 16th, 2026, press **Update** on the product page to get it.

## Questions

**Do my viewers need to sign up for anything?** No. They type in your Twitch chat, like any other
chat command.

**What if I already have a `!pop` command?** Installing never takes a command name you use. Yours
keeps working, and the settings page tells you which duck command was left out. You can also give
each duck command a word of your own there, say `!splash` for `!pop`; the original words keep
working beside it.

**Does the bot spam my chat?** No. The game talks on the overlay, never in chat.

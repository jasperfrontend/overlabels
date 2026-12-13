---
title: Bot Commands - Overlabels Help
description: Every chat command the @overlabels Twitch bot understands - controls, !ol chat-admin meta-command, list operations, and built-ins.
heading: Bot Commands
lead: Every chat command the @overlabels Twitch bot understands - controls, !ol chat-admin meta-command, list operations, and built-ins.
canonical: https://overlabels.com/help/bot/commands
context: settings.bot.commands.*, settings.bot.builtins.*
section: Bot & chat
---

Warning: This page is... Slightly overwhelming. I'm fully aware of that and I hope to make this page less
of a knowledge bomb in the future. For now: if you learn how `!ol` works, you're well on your way to
become an Overlabels Bot Commands expert.

> [!WARNING]
> **Control commands are OFF by default.** Everything in the *Controls* section below is gated behind
> a per-channel switch. The default is **off**: until you flip it on, the bot will ignore `!control`,
> `!set`, `!increment`, `!decrement`, `!reset`, `!enable`, `!disable`, and `!toggle` entirely. **The !ol
> chat-admin commands and !list meta-command work regardless** - they don't touch your controls
> layer.
>
> To open the controls surface for your channel, type `!enablecontrols` in your own chat (broadcaster
> only). To close it again, `!disablecontrols`.

## Controls

Read and write your overlay controls from chat. The bot only ever touches controls you created yourself -
service-managed controls (Ko-fi, Streamlabs, Fourthwall counters) are intentionally invisible to
chat. Requires `!enablecontrols` on your channel.

| Command | Tier | What it does |
|---|---|---|
| `!control <key>` | Everyone | Read the current value of one of your controls. |
| `!set <key> <value>` | Mod+ | Set a control to an exact value. |
| `!increment <key> [amount]` | Mod+ | Add to a number/counter control. Amount defaults to 1. |
| `!decrement <key> [amount]` | Mod+ | Subtract from a number/counter control. Amount defaults to 1. |
| `!reset <key>` | Broadcaster | Reset a number or counter control to its reset value (0 unless the control sets another). |
| `!enable <key>` | Mod+ | Enable a boolean control. |
| `!disable <key>` | Mod+ | Disable a boolean control. |
| `!toggle <key>` | Mod+ | Flip a boolean control to the opposite state. |

```
chat: !control level
@overlabels: @viewer level: 8

chat: !set level 8
@overlabels: @mod set level to 8

chat: !inc wins
@overlabels: @mod wins is now 4

chat: !dec lives 1
@overlabels: @mod lives is now 2

chat: !reset wins
@overlabels: @broadcaster reset wins to 0

chat: !toggle mute
@overlabels: @mod mute is now enabled
```

`!increment` has the shorthand `!inc`, and `!decrement` has `!dec`. Negative amounts work - `!inc wins -2`
subtracts 2.

## Controls-access switch

Broadcaster-only toggles that open or close the entire *Controls* section above. Useful when you want
chat to drive your overlay state for one stream and not the next.

| Command | Tier | What it does |
|---|---|---|
| `!enablecontrols` | Broadcaster | Open the controls surface on this channel. Default is closed. |
| `!disablecontrols` | Broadcaster | Close the controls surface again. Chat can no longer touch your controls. |

## `!forgetme`

The one command in the bot that belongs to your viewers rather than to you.

| Command | Tier | What it does |
|---|---|---|
| `!forgetme` | Everyone | Deletes everything Overlabels holds about that viewer, across every channel, and stops storing them in future. |
| `!unforgetme` | Everyone | The way back: Overlabels may store that viewer again. Nothing deleted earlier comes back. Works 24 hours after their most recent `!forgetme`, so the pair cannot be flipped to spam your chat. |

Both ask first. The bot explains what is about to happen and waits for `!forgetme confirm` (or
`!unforgetme confirm`) from the same viewer within two minutes, so a `!forgetme` typed at the end of a
bad night does nothing on its own.

A viewer who confirms has their check-ins, their blocks in any chat game, the record of anything they
added to a list and the Twitch events about them deleted, everywhere, not only in your channel.

From then on they are invisible rather than absent. `!checkin` and `!stack` quietly do nothing for
them. If they follow, subscribe, cheer or raid, **you still get the event, the alert and the
counter** - it simply arrives without a name, the same way an anonymous cheer does. They can keep
chatting and still count towards your chat totals; their name and message just never reach
`[[[c:latest_chatter_name]]]` or `[[[c:latest_chat_message]]]`.

It deliberately does **not** touch your Lists. A name sitting in your raffle pool is your content, and
a viewer's request to us is not a licence to edit your dashboard. If they want out of a list, they ask
you, and the command's own reply tells them so.

You cannot switch it off, and you cannot raise its tier. A viewer has no account here and most have
never heard of Overlabels, so this is their only route to us from the place their data was collected;
a channel being able to close that route would defeat the point of having it. Everything a viewer needs
to know is at [overlabels.com/viewers](/help/viewers), which is also where the bot points them.

## `!ol` chat-admin

Manage your custom commands and aliases without leaving Twitch. `!ol` is namespaced this way so it
doesn't fight with other bots (StreamElements, Wizebot, Nightbot, Streamlabs Cloudbot all already own
`!command` / `!cmd` / `!commands`).

All `!ol` subverbs are moderator+. The replies are queued through the bot's outbox so they thread
normally in chat. Validation runs server-side - the same rules that gate the dashboard form catch
chat-side typos too (reserved names, self-looping aliases, bad placeholder syntax, etc).

| Command | Tier | What it does |
|---|---|---|
| `!ol cmd add <name> <payload>` | Mod+ | Create a Bot Command - a custom !command that speaks a templated reply. |
| `!ol cmd edit <name> <payload>` | Mod+ | Replace the reply template on an existing command. |
| `!ol cmd delete <name>` | Mod+ | Remove a Bot Command from your channel. |
| `!ol cmd options <name> <option> <value>` | Mod+ | Tune one option on a command. Options: cooldown, permission, enabled, destroy. |
| `!ol alias add <name> <target>` | Mod+ | Create a Bot Alias - a short command that rewrites to a longer one. |
| `!ol alias edit <name> <target>` | Mod+ | Change what an existing alias rewrites to. |
| `!ol alias delete <name>` | Mod+ | Remove an alias. |
| `!ol alias options <name> <option> <value>` | Mod+ | Tune one option on an alias. Options: cooldown, permission, enabled. |
| `!ol title set <text>` | Mod+ | Set your living Twitch title from chat. Tags work, so `!ol title set Road to 2K \| [[[followers_total]]] followers` keeps itself true. Same rules as the settings page. |
| `!ol title show` | Mod+ | Print the title template, whether it is on, paused or off, and what was last written to Twitch. |
| `!ol title resume` | Mod+ | Take over again after the title was changed on Twitch by hand. |
| `!ol title off` | Mod+ | Stop updating the title. Whatever is on Twitch stays. |
| `!ol report stop` | Mod+ | Switch Overload Reports off: no more report pages and no more report links in chat. Switch them back on at /settings/overload-report. |
| `!ol duck start` | Mod+ | Start a [Duck'n Quack](/help/duckn-quack) round now, skipping the countdown. |
| `!ol duck stop` | Mod+ | End the round with no winner and rest the pond until the next start. |
| `!ol duck reset` | Mod+ | Start the round over, with everyone who was hit back in the water. |
| `!ol duck reload` | Mod+ | Top every duck in play back up to 3 pops. The round, the hits and the quacks stay as they are. |
| `!ol duck spawn <n>` | Mod+ | Put fake ducks in the pond, 10 at most. `!ol duck spawn auto 2 30` adds two every 30 seconds, `!ol duck spawn auto off` stops that. |
| `!ol duck options spawn auto <ducks> <seconds>` | Mod+ | Save what a bare `!ol duck spawn auto` means. `!ol duck options spawn pops <n>` sets how many pops a fake duck starts with. |
| `!ol duck disable` | Mod+ | Switch Duck'n Quack off. `!ol duck enable` switches it back on. |
| `!ol discord` | Mod+ | Point chat at the Overlabels Discord, the best place to ask questions about Overlabels. Anything typed after it is ignored. |
| `!ol list [cmd\|alias]` | Mod+ | Print every command and alias you have. Optional filter. |
| `!ol help` | Mod+ | Link to this page, where everything `!ol` can do is explained. |

```
chat: !ol cmd add lol HAHA [[[bot:from_user]]]
@overlabels: @mod added !lol

chat: !ol cmd options lol cooldown 30
@overlabels: @mod !lol cooldown is now 30s

chat: !ol alias add w !inc wins {1}
@overlabels: @mod added alias !w -> !inc wins {1}

chat: !ol list
@overlabels: @mod commands: !lol !discord | aliases: !w

chat: !ol discord
@overlabels: If you have questions about Overlabels, the best place to ask is our Discord. Please visit https://overlabels.com/discord
```

Notes worth knowing:

- A bare `!ol` answers `try !ol help`, and a word `!ol` does not know answers
  `unknown !ol command - try !ol help`.
- A `!ol cmd add` payload can include any template tag: `[[[c:foo]]]` for controls,
  `[[[bot:from_user]]]` for the chatter, `[[[followers_total]]]` for Helix data.
- Alias targets use `{1}`, `{2}`, ... for positional args from the call site, and `{*}` to capture all
  remaining args. Aliases can target builtins or your commands, but not other aliases (one hop only).
- The target command's own permission still applies after an alias rewrite, so
  `!ol alias options` only restricts who can trigger the alias itself.
- `!ol list` output is clipped to ~480 characters so it stays inside Twitch chat's message limit.

### Options vocabulary

`!ol cmd options <name> <option> <value>` and the alias equivalent both accept these option keys:

- `cooldown` - integer seconds, 0 to 86400. Broadcaster bypasses cooldown.
- `permission` - `everyone` / `sub` / `vip` / `mod` / `broadcaster`. `all` is a synonym for everyone,
  `bc` for broadcaster.
- `enabled` - `true` or `false` (also accepts on/off, yes/no, 1/0).
- `destroy` - integer hours, 0 to 8760 (1 year).

## `!list` meta-command

One command exposes the action vocabulary of your Lists to chat. The shape is
`!list <slug> <action> [args]` and the verbs cover reading (`count`, `first`, `random`, `search`,
`countall`...), taking out (`draw`, `pop`, `clear`), copying (`clone`), and switching a List off and on
(`disable`, `enable`).

Every action except `mine` starts out for moderators only; `mine`, which tells a viewer how many
entries are theirs, starts out open to everyone. You can open any action to everyone, one List at a time,
with the switches in that List's **Chat actions** panel on [/lists](/lists): `countall` on a leaderboard
List for everyone, while `clear` and `draw` stay with your mods.

| Command | Tier | What it does |
|---|---|---|
| `!list <slug> <action> [args]` | Mod+, or everyone per action | Operate on one of your Lists. A viewer running an action that is not open to them gets a reply saying it is for moderators. |

```
chat: !list raffle count
@overlabels: @mod 'raffle' has 17 entries
```

The verb after the slug is the action. Full action reference:
[/help/lists - the action vocabulary in detail](/help/lists#the-action-vocabulary-in-detail).

## Your own commands

Everything above is built into the bot. On top of that you can author four kinds of custom command -
each is managed from the dashboard, and three of them are also reachable through `!ol` in chat.

- **[Bot Aliases](/help/bot/aliases)** - short commands that rewrite to longer ones before dispatch.
  `!w 2` becomes `!inc wins 2`. Positional placeholders: `{1}`, `{2}`, `{*}`.
- **[List Appenders](/help/lists#chat-appenders-viewers-grow-your-list)** - chat commands that append a chatter's input to one of
  your Lists. Raffle entries, quote walls, song requests - one verb per kind of growing list.

A custom command can't take a name your channel already answers to: a built-in (`!control`, `!ol`,
`!ping`, ...), the `!list` command, an alias, a List appender or a product's chat command. Saving one
is refused with a sentence naming what has the name, on the dashboard and in `!ol cmd add` alike.

### Random rolls and counters

Two tags you can write straight into a command: `[[[rand:0-69]]]` rolls a random number, and
`[[[counter:wins]]]` adds one to a running total and shows it.

```
!ol cmd add steven your Steven Level is [[[rand:0-69]]]%! Kappa.
!ol cmd add wins So far, Jasper has won [[[counter:wins]]] times
```

The counter is created for you on save, and it's an ordinary Control - so `!set`, `!reset` and
`[[[c:wins]]]` in an overlay all work on it, and the on-screen number moves the moment chat does.

**[Random Rolls and Counters](/help/bot/random-and-counters)** covers both tags properly.

### Conditions

`[[[if:...]]]`, `[[[elseif:...]]]`, `[[[else]]]` and `[[[endif]]]` work in a reply the same way they do
in an overlay, so a command can change what it says based on a Control, the chatter's arguments, or any
other tag:

```
!ol cmd add wins Jasper has won [[[counter:wins]]] time[[[if:c:wins != 1]]]s[[[endif]]]
```

A formatter on the left of a condition tidies up what a chatter typed before it is compared, so
`[[[if:bot:args.0|login = overlabels]]]` matches `overlabels`, `@overlabels` and `Overlabels` alike.

For a command that gives something to someone, `[[[if:bot:args.0_is_sender]]]` is true when the
chatter named themselves, with or without the `@` and in any capitals. Swap the `0` for another number
to check a later word, like `bot:args.1_is_sender` for `!give 50 name`:

`[[[if:bot:args.0_is_user]]]` is true when that word is a real Twitch account, so a made-up name can
be ignored instead of being passed to. Anything longer than a Twitch login can be is refused straight
away; a real-looking name is checked with Twitch once and remembered. An empty branch makes the bot
say nothing:

```
[[[if:bot:args.0_is_sender]]][[[bot:from_user|mention]]] tries to pass it to... themselves. Pick someone else![[[elseif:bot:args.0_is_user]]][[[bot:from_user|mention]]] passes it to [[[bot:args.0|mention]]][[[elseif:bot:args]]][[[else]]]Usage: !pass name[[[endif]]]
```

The [Conditionals](/help/conditionals) page lists every comparison. `[[[foreach]]]` is the one block
that doesn't work in chat - a reply is one line, so there's nothing to repeat into - and saving a
command that uses it is refused with a reason.

## Miscellaneous

| Command | Tier | What it does |
|---|---|---|
| `!followage [@user]` | Everyone | How long the chatter (or a named user) has followed this channel. |
| `!accountage [@user]` | Everyone | How long ago a Twitch account was created. |
| `!checkin <place>` | Everyone | Pin yourself on the streamer's map, city-level: `!checkin Rotterdam, NL`. Needs the Chat Checkin integration connected, and only works while the stream is live. |
| `!ping` | Mod+ | Liveness check. The bot says pong. |

```
chat: !followage
@overlabels: @viewer you have been following JasperDiscovers for 4 years, 4 months, 11 days, 11 hours, 55 minutes

chat: !accountage
@overlabels: @viewer your account was created 11 years, 7 months, 1 day, 12 minutes, 26 seconds ago

chat: !ping
@overlabels: @viewer pong
```

Target a different user with `!followage @someone`. It returns "you don't follow JasperDiscovers yet" if
there's no follow relationship. Every reply names the streamer, so it stays clear in Shared Chat, where
each channel's bot answers the same `!followage`. The broadcaster querying their own follow date gets a friendly bounce -
Twitch auto-follows broadcasters to themselves on signup. Account creation dates are public Twitch data,
so `!accountage` needs no broadcaster permission.

## Permission tiers

Permission tiers stack from least to most privileged: a moderator can invoke anything tagged Moderator+,
VIP+, Sub+, or Everyone. Broadcaster can invoke anything.

`Everyone` → `Sub+` → `VIP+` → `Mod+` → `Broadcaster`

Founder counts as Sub+ on the @overlabels tier ladder. The bot doesn't model founder as a separate tier.

## Switching built-ins off

Every built-in command on this page has a switch and a tier of its own, per channel, on
**Settings -> Built-in commands**. Don't want `!followage` in your chat? Switch it off and the bot
stops answering it. Want everyone to be able to `!ping`? Move its tier.

Two kinds stay as they are. A command a product installed - `!stack` and `!tower` from Chat Tower,
`!checkin` from Chat Checkin - belongs to that product and is set up on the product's own page,
cooldown included; switching it off from somewhere else would quietly break the thing you installed.
And `!enablecontrols` / `!disablecontrols` are always on, because they are the switch for every
chat control command and turning them off would leave you no way to turn controls back on from chat.
`!forgetme` and `!unforgetme` are always on for the same structural reason, from the other direction:
they are your viewers' only way to reach us.

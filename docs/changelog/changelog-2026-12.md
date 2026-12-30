# Changelog - December 2026

## OL-2612-057 - December 31st, 2026 - feat(dashboard): the welcome dialog lets new accounts pick a product, and the funnel follows it

Someone who signs up without choosing a product lands on the dashboard, where a dialog explained in two
paragraphs that they needed a product and had one button to a page full of them. From there it took
another two pages to reach an Install button.

- **Pick one right there.** The dialog asks "What do you want on your stream?" and shows three products
  with a picture: Twitch Chat Overlay, Chat Plinko and one that changes with the season, now Snow Overlay
  for OBS. A click opens that product's install page. "See all products" and "Maybe later" are below them.
- **One file to change the cards.** `config/welcome.php` holds the three products and their lines. An
  empty seasonal slot, or a product that is no longer available, is filled with another one.
- **When it shows is the same.** On the first visit to the dashboard, and again after a month without a
  product.
- **The funnel follows it.** The dashboard group shows who picked a product and which one, who went on
  to all products and who closed the dialog. Accounts deleted since are included.
- **Skipped is not lost.** A pick passes over the products page and the product page. The signups list
  says "skipped" there, and Void users has "An install page" as a step of its own.
- **Before and since.** Two new windows on the funnel compare signups from before the picker with those
  since. Clicks on the old button, from deleted accounts too, are recovered from what was already stored.

## OL-2612-056 - December 30th, 2026 - feat(products): Fireworks Overlay v5, say how long the time zone counts

Version 4, an hour earlier, let a streamer pick whose midnight the fireworks count down to, and then
kept that place until somebody remembered to change it back. Somebody would not. A trip to Málaga this
winter would have put next year's countdown at home an hour early.

- **For how long?** A second question under Midnight in: until New Year is over, 3 days, 1 week,
  2 weeks, 1 month, or until you change it. It starts on New Year, which ends on January 2nd in the
  place itself.
- **It really goes back.** When the time is up, the place in the designer switches to "This computer's
  clock" and the overlay in OBS follows. The designer never shows a place that no longer counts.
- **Counted from the last change** to the place or to the time.
- **Version 4 gets it with an update.** A place already picked comes along and ends after New Year.

## OL-2612-055 - December 30th, 2026 - feat(products): Fireworks Overlay v4, midnight in the time zone you pick

The countdown runs on the clock of the computer running OBS. A streamer spending New Year's Eve in
Málaga, with OBS on a PC at home in Leicester, would have seen it go off at 1 AM: midnight in England.

- **Midnight in.** A new setting in the designer, with a list of places all over the world. Pick Madrid and the clock,
  the countdown and the finale all go by midnight in Spain. Left alone, it is the computer's own clock,
  exactly as before.
- **Looks never change it.** It has its own group, so trying another preset or a saved look leaves it.
- **An update, not a reinstall.** Press Update on the product page: every setting comes along and the
  overlay in OBS reloads itself.
- **Places that stopped changing their clocks in 2026.** Vancouver, Calgary, Winnipeg and Morocco did,
  and OBS brings its own browser with time zone data from 2022 (seen in OBS 33.0.3). Those places are
  listed under a time zone that did not change, so an old OBS gets them right too.
- **It stays set.** Nothing switches it back after the trip, so next New Year it still counts for the
  place picked now.

## OL-2612-053 - December 30th, 2026 - feat(admin): the funnel shows the two ways people sign up, and counts deleted accounts

The admin funnel drew one road from sign-up to stream: see the welcome dialog, reach the products page,
open a product, install. Hardly anyone walks it. Most people read a product page before they have an
account, press its button, log in with Twitch and land on the install page seconds later. They never
see the dashboard, so the page showed a big loss at the welcome dialog and then installs out of nowhere.

- **Two groups, each with its own steps.** "Came to install a product" and "Came in through the
  dashboard". A step counts only when it came before the first install, and only the steps everybody
  has to pass show a loss.
- **Opening the install page is a step now.** It is the last page before the Install button, and it
  was not on the list.
- **We save which page a new account was heading to.** That says which product they came for. It is
  one of our own page names and nothing else, noted once at the first login. Visitors who are not
  logged in are still not followed.
- **Deleted accounts count.** An account that does nothing is removed after 48 hours, and it used to
  disappear from this page too, which left only the people who stayed.
- **The list of product installs has pages.** Fifteen at a time.
- **Void users no longer fills up with "Deleted account".** The list hides them unless you switch on
  "Include deleted", and they can be pruned. They used to stay for a year with no way to clear them.

## OL-2612-050 - December 29th, 2026 - feat(obs): one tile to drag into OBS, and the link is no longer shown

We watched a new streamer set up two overlays live on stream. He skipped every word in the Add to OBS
window, went straight for the link, selected it by hand and pasted it into a browser source he had
made himself. OBS starts those at 800 by 600, so his overlays came out small. The link also holds a
personal token, and it was on his stream while he did it.

- **One big button: Drag me into OBS.** Drop it on OBS, click Yes, done. The source gets the name of
  the overlay instead of "overlabels.net", and the right size: your whole canvas, or 500 by 800 for
  Twitch Chat (1920 by 80 when you use the ticker).
- **Your link is not on our screen anymore,** so the warning that used to come first is gone too. OBS
  still shows the link for a moment when you drop it, so keep that window off your stream.
- **Copying still works.** Click the button instead of dragging it, and it tells you the width and
  height to fill in.

## OL-2612-049 - December 29th, 2026 - feat(bot): a refused !stack or !checkin has Twitch asked again

The fix below asks Twitch once, right after sign-up, whether a stream is already running. This is the
second chance. When we miss the start of a stream, chat is the first to notice: somebody types
`!stack` on a stream that is plainly live and gets told to come back later. Now that command makes us
look again.

- **The bot says it is checking.** "I don't see this stream as live yet, so I'm checking with Twitch.
  Give it a minute and try again!" Once the stream is confirmed it follows up in chat: "Found it,
  you're live! !stack away!" The same goes for `!checkin`.
- **Nobody has to fix anything.** Not the streamer, not a moderator. Twitch knows whether a stream is
  running, so we ask Twitch.
- **A stream that really is offline gets the answer it always got.** Once Twitch has said so, chat
  hears "Come back then!" and is not sent round in circles.
- **It keeps to itself.** At most one check a minute per channel, and never right after a stream ended.

## OL-2612-048 - December 29th, 2026 - fix(streams): notice a stream that was already running at sign-up

A streamer signed up in the middle of a stream, installed Chat Tower, and every `!stack` was answered
with "The tower only stands while the stream is live. Come back then!" They were live the whole time.

Twitch tells us a stream started once, at the moment it starts. Anyone who signed up after that moment
counted as offline until their next stream. Everything that waits for a live stream stayed asleep:
Chat Tower, Chat Checkin, Duck'n Quack, Chat Makes Art and the per-stream counters. Chat Plinko
worked, because its overlay reads chat directly and never asks whether the stream is live.

- **Signing up mid-stream works now.** Once an account is connected to Twitch, we ask Twitch whether
  a stream is already running. If it is, the account counts as live within about a minute.
- **The check that filters out false starts is the same.** A running stream still has to be confirmed
  before anything counts, exactly like a stream that just started.
- **It also covers reconnecting.** Reconnecting your Twitch events during a stream we had missed
  picks that stream up too.

## OL-2612-046 - December 26th, 2026 - feat(checkin): zoom the globe out so more names fit on screen

A viewer far from the equator sat at the very top or bottom of the Chat Checkin globe, partly out of
the picture, so their name often never showed.

- **Chat Checkin has a Zoom setting.** You find it under Settings in the Designer, from 50 to 150. It
  starts at 100, so nothing on your stream changes until you move it. Picking a look leaves it alone.
- **Zoomed out, more pins get their name.** At 70 and below, every pin you can see has one. At 100 it
  works as before.
- **If you already have Chat Checkin,** this is version 2 of the product: press update on its page.
  Your settings stay, and so does your link in OBS. An overlay you edited by hand is left as it is,
  with the new version installed next to it.

## OL-2612-044 - December 26th, 2026 - feat(designer): changes show the moment you make them, and your location shows on the globe

Changing a setting in the Designer could take three seconds or more to show up. The change waited in
line for a worker that only looked every three seconds.

- **Changes you make by hand are sent right away.** The Designer, your saved looks and the Values tab
  no longer wait in line. OBS gets the change at the same moment as the preview.
- **Alerts wait less too.** The worker that sends them now looks for work ten times a second instead
  of once every three seconds.
- **Chat Checkin: "Your location" now does something you can see.** Saving it says which place was
  found, or that none was, and puts a larger pin on the preview globe. The globe turns and tips to
  it, holds for five seconds and carries on.
- **That pin is for the preview only.** Nobody is checked in and it never shows on stream. To get on
  your own globe, type `!checkin` with your city in your chat while you are live.

## OL-2612-043 - December 26th, 2026 - fix(privacy): never store what is on screen in the new-account click record

For the first 48 hours of a new account we note which pages it opens and what it clicks, to see where
new streamers get stuck. Our privacy page says we never record what you type. That record broke the
promise: a click was saved with the text on screen, whatever it said.

- **What could end up in it:** the name of an overlay or a list, a viewer's name from the activity
  feed, and the start of an overlay token, because the link you drag into OBS shows the whole address.
  Labels were cut off at 80 characters, so the one token we found was incomplete and could not open
  anything.
- **Only our own button texts are saved now.** There is a fixed list, checked in the browser and again
  on the server. Any other text is dropped, so a new button cannot leak by accident.
- **Links are saved without names or numbers.** We see that someone opened a list, not which one.
- **What was already saved is blanked.** Backups keep the old texts for up to 30 days, then they are
  gone there too.

## OL-2612-041 - December 26th, 2026 - feat(products): one navigation strip over an installed product, with its settings on board

Getting around a product you had installed was a mess. The designer had a button back to the
product, the settings sat in another part of the site under Integrations, and each page had its own
way out. Now every installed product has one bar at the top, and it stays there while you scroll.

- **Overview, Design and Settings are tabs**, in the same spot on every page of the product. A
  product without a designer or settings has no tab for it.
- **Add to OBS is in the bar too**, on all three pages.
- **Settings moved in with the product.** They are at `/products/<product>/settings` now. Old links
  and bookmarks still work, and saving works the way it did.
- **Chat Tower and Chat Checkin settings come with the product.** They show up under Integrations
  once you have installed it, and not before. Connecting them by hand is gone, and the help pages
  say so.
- **Less around it.** The back links are gone, the designer starts higher on the page, and the list
  of product categories no longer shows next to a product you already have.

## OL-2612-040 - December 24th, 2026 - feat(chat-art): let viewers add more than one shape per stack

In Chat Makes Art every viewer added one shape to a stack. You can now let them add more.

- **A new switch** in the Chat Makes Art settings, under Game rules: "Allow more than 1 shape per
  stack". It is off until you switch it on.
- **You set the limit** with Shapes per viewer, from 2 up to one less than Shapes per round, so one
  viewer can never fill a stack alone.
- **Nothing else changes.** A shape over the limit is ignored without a message in chat, like any
  other command that does nothing, and Test mode still has no limit while you are offline.

## OL-2612-039 - December 23rd, 2026 - feat(chat-art): three new formations, a longer split, and a new Bloom

Chat Makes Art has three more things your chat's shapes can turn into.

- **Fireworks** bursts in several places at once, and **Spirograph** draws a new looping figure every
  round. Both take turns with the others.
- **Butterfly** is a third rare find, about 1 round in 60.
- **The split lasts longer.** Once the shapes have broken into triangles, they circle for a second
  before flying into the formation. A reveal now takes 14.5 seconds.
- **Bloom is rebuilt.** It often came out lopsided or thin, mostly in small rounds. It now lays even
  layers of petals around a small heart.
- If you saved your formation list earlier, switch the three new ones on in the settings. Refresh
  the browser source in OBS once to get them.

## OL-2612-037 - December 22nd, 2026 - feat(overlay): sanitize overlays with an HTML parser instead of regexes

Overlays are display only: no scripts, no handlers, no forms, no embedded pages. Until now a list of
regular expressions kept them that way. Now the rules are applied to what a browser reads, not to
what the text looks like.

- **On save**, the server reads tags the way the HTML standard describes and takes out only the
  forbidden pieces. PHP's own HTML5 parser then judges the result. The rest of your source stays
  exactly as you typed it, conditions like `[[[if:c:hp < 5]]]` included.
- **On screen**, the overlay is parsed in a separate document where nothing loads or runs, cleaned,
  and only then shown. This covers overlays saved long ago, and what an overlay's own logic puts
  together while it runs.
- **Nobody's overlay changes.** Every saved overlay and every version in its history came through
  the new code byte for byte the same.
- The editor and the server now run the same list of cases, so they cannot drift apart.
- Credit to Ugur Celik (ucsurf) - [https://uc.surf](https://uc.surf) for safely reporting this vulnerability through 
  the correct channel.

## OL-2612-036 - December 22nd, 2026 - feat(overlay): add a Content-Security-Policy to the overlay page

The hosted overlay page now tells the browser which scripts it may run: our own build, the page's
one inline script, and Cloudflare's analytics. Overlays have always been display only, and the
browser now holds them to it.

- **Nothing to do for streamers.** The policy comes with the page, so it covers every overlay,
  including ones saved long ago.
- **Only script is restricted.** Styles, fonts, images and connections work as before, and so do
  Lottie animations and everything Overlabels draws itself.

## OL-2612-035 - December 22nd, 2026 - refactor(overlay): timer and random controls move out of the renderer

The third structural step in cleaning up `OverlayRenderer.vue`, after the widget slots
(OL-2612-032) and alerts (OL-2612-033). Timer and random controls tick in the overlay itself: the
server sends a timer's state or a random control's range once, and the overlay counts and rolls on
its own clock. That code had no tests on the client.

- **Tests first.** A new test file runs the real renderer on a faked clock and pins today's
  behaviour: count-up, a countdown stopping at 0, a count-to-a-moment that stops its interval when
  it gets there, a paused timer that starts no interval, timers started and paused from a broadcast,
  a List's expiry countdown that blanks when the expiry is cleared, random rolls in range on every
  interval and with an upside-down range, a plain value stopping a roll, and everything stopping on
  unmount. Eight deliberate breaks of the old renderer failed one test each.
- **The code is now `useTickingControls`** (`composables/useTickingControls.ts`), moved byte for
  byte. The renderer kept four call sites: it creates it, stops it on unmount, asks whether a key is
  rolling (`isRandom`) and whether a List countdown already arrived (`hasTimer`). It went from 1,748
  to 1,645 lines.
- **Nothing on screen changes.** Checked in Chrome on the Follower Bowling demo: a count-up
  counted, a count-to reached 0, a random control rolled all six values, and stopping each worked.

## OL-2612-033 - December 22nd, 2026 - refactor(overlay): alerts move out of the renderer, two alert bugs fixed

The second structural step in cleaning up `OverlayRenderer.vue`, after the widget slots
(OL-2612-032). Everything an overlay does with an alert lived in the renderer, spread over six
places in the file: the queue alerts take turns in, the source an alert renders from, its styles
and head, its sound and its voice.

- **Tests first.** A new test file fires alerts at the real renderer and pins what happens today:
  the alert renders with the overlay's data and its own head, its compiled CSS sits before its own
  CSS, chat message fields are not encoded twice, targeting holds for alerts and for voices, alerts
  take turns, the sound plays when an alert reaches the screen, a voice waits for its alert and
  then for its delay, and an alert that arrived without its source fetches it. Six deliberate
  breaks of the old renderer failed one test each.
- **The alert code is now `useOverlayAlerts`** (`composables/useOverlayAlerts.ts`). It was cut out
  of the renderer by line range rather than retyped; the only changes to it are eight names that
  now come from the composable's options. The renderer keeps the element alerts render into, the
  two channel listeners, one call at mount and one at unmount. It went from 2,250 to 1,748 lines.
- **Fixed: an alert without CSS of its own wore the last alert's.** The old style tag was only
  replaced when the new alert brought CSS. It is now removed every time, as the compiled CSS
  already was.
- **Fixed: a reloaded overlay could keep talking.** On unmount only the queue was cleared. A voice
  still waiting for its delay played anyway, and the sound and voice already playing went on. When
  an OBS browser source reloads, all three now stop.

## OL-2612-032 - December 22nd, 2026 - refactor(overlay): the six drawn widgets share one slot helper

The first structural step in cleaning up `OverlayRenderer.vue`. The six widgets an overlay can draw
(the checkin globe, Plinko, snow, fireworks, the duck pond and Chat Makes Art) were six copies of the
same 60-line block, and a seventh meant touching seven places in the renderer.

- **Tests first.** A new test file mounts the real renderer with all six widgets faked and pins what
  each one does today: it loads only when its tag is in the template, mounts once, keeps what it
  drew through re-renders, disappears behind an `[[[if]]]` and comes back, is destroyed on unmount,
  and gets its live data (pins, ducks, art rounds, `!drop` from chat). It also covers presence
  channels, product demos and an alert firing. Breaking the old renderer on purpose in five places
  failed one test each.
- **One helper, `createWidgetSlot()`** (`utils/widgetSlot.ts`), does the lazy loading, the instances
  keyed by placeholder, the sync and the destroy. Each widget is now a short definition built from
  its existing tag helpers, plus what is its own: the globe's pins, the pond's ducks, the art round,
  silent fireworks in a demo, the Plinko sample burst.
- **The renderer keeps one list.** The tag replacement, the guard that stops a re-render wiping a
  widget, the sync and the unmount each became a single loop. A new widget is one more entry.
- **Nothing on screen changes.** All six widgets were checked drawing on the local dev build. The
  file went from 2,544 to 2,250 lines.

## OL-2612-031 - December 21st, 2026 - perf(overlay): keep the overlay data a shallowRef

The last of today's three overlay speedups (after OL-2612-029 and OL-2612-030). What was left of a
write was the copy every writer makes of the overlay data, and nearly all of that was Vue: the data
was a deep `ref`, so each copy read every key through Vue's tracking proxy.

- **The data is a `shallowRef` now.** One line. No writer changed: they already replaced the whole
  object on every write, which is all a `shallowRef` needs to notice a change.
- **Measured on the local dev build:** a write in Follower Bowling with a 50-message chat window
  went from 0.73 ms to 0.023 ms; Chat Tower with 50 blocks from 0.63 ms to 0.040 ms. That same
  Bowling write was 19.5 ms this morning.
- **The rule it rests on is now written down where the data is declared:** a change reaches the
  screen only by replacing the whole object, never by editing it in place. Nothing edits it in
  place today, and the expression engine and template memo from the earlier two changes depend on
  the same rule.
- **Considered and not done:** the refactor doc's original step 4, changing every writer to edit in
  place and signal per key. It touches about 30 writers across six features and would have undone
  the change detection the other two speedups rely on, for a cost that turned out to be almost
  entirely the proxy.

## OL-2612-030 - December 21st, 2026 - perf(overlay): skip a template render when nothing it read changed

The follow-up to OL-2612-029. With expressions no longer re-running for nothing, the biggest cost
left in a write was the template: every write to the overlay data ran the block engine and the tag
pass over the whole template again, even when the write was a `now_ms()` expression ticking a value
the template never shows.

- **A render now repeats only when something it read has changed.** Each render records the keys it
  looked up, and whether it walked the whole key set (a foreach does, to find its items). A write
  that changes none of them gets the last result back. A key appearing or disappearing still
  re-renders a template that loops.
- **Measured on the local dev build:** a write in Follower Bowling went from 0.40 ms to 0.094 ms,
  down from 2.4 ms this morning. Chat Tower with 50 blocks went from 1.6 ms to 0.63 ms, and
  Follower Bowling with a 50-message chat window from 1.43 ms to 0.77 ms.
- **Nothing an overlay shows changes.** The template engine reads no clock and rolls no dice, so a
  render depends only on the template, the data and the locale. In Chrome the result matched a
  fresh render on every one of 329 checks across both games, and a test compares the two after
  each of 500 random writes.
- **Not in this change:** copying the whole data object on every write, which is most of what is
  left with a chat window. That is step 4 in the OverlayRenderer refactor doc.

## OL-2612-029 - December 21st, 2026 - perf(expressions): re-run an expression only when a key it read changes

Every product writes into one shared overlay data object: chat messages, tower blocks, checkin
pins, Lists, timers, and the expressions themselves. Every Expression Control used to re-run on
every one of those writes, whether or not anything it reads had changed. An overlay with a
`now_ms()` expression writes 60 times a second, so a game like Follower Bowling re-ran all nineteen
of its expressions on every frame for nothing.

- **An expression now re-runs only when a key it read last time has changed.** It still evaluates
  through the shared engine's own context, so results cannot drift from the server's; the overlay
  only records which keys each run read.
- **Measured on the local dev build:** a write in Follower Bowling went from 2.4 ms to 0.49 ms.
  With a 50-message chat window in the same overlay it went from 19.5 ms to 1.55 ms, and the
  overlay went from 38 fps with visible stutter back to a steady 60. Chat Tower with 50 blocks went
  from 4.4 ms to 1.6 ms per write.
- **Nothing an overlay shows changes.** A control that appears later, a key picked at runtime, a
  removed key and one expression reading another all still update, and an overwritten result is
  still put back. Each case has a test.
- **Not in this change:** the template is still recompiled on every write, and the shared data
  object stays as it is. Both are written up in the OverlayRenderer refactor doc as later steps.

## OL-2612-027 - December 20th, 2026 - feat(products): Fireworks Overlay v3, a clock counting down to midnight

A friend of Jasper's had a plan for New Year's Eve: go live for ten hours, count down to midnight on
screen the whole time, and only then let the fireworks go. "Only at midnight" already kept the sky
empty until the last ten seconds. What it lacked was something to look at in the hours before, so
version 3 adds a clock.

- **A clock to midnight**, plain text in the overlay: `9:59:59`, then `59:12` in the last hour, then
  `59` in the last minute. At ten seconds it fades out and the fireworks count the rest. It runs on
  the clock of the computer running OBS, like the countdown, and only on December 31st.
- **On when the sky waits for midnight.** By default it shows only when When is Only at midnight,
  where the screen is otherwise empty; "On" shows it in both New Year modes, and "Off" never.
- **Nine spots or anywhere.** A position choice (corners, the middle of each edge, the center) with
  a distance from the edge, or Custom with X and Y in percent of the screen. Size, font, color and
  an optional line above it ("MIDNIGHT IN") complete the Clock group in the designer.
- **Opacity fades the fireworks, not the clock.** The fireworks now draw in their own layer beside
  the clock, and the opacity control moved onto it.
- **The Midnight button starts 20 seconds out** instead of 12, so a rehearsal shows the clock
  handing over. The live demos on the product page and the homepage loop 8 seconds longer.
- **Existing installs see no clock until they update**: their overlay has no styles for one, so the
  setting reads as off.

## OL-2612-026 - December 20th, 2026 - feat(products): Fireworks Overlay v2, eight sound controls and no background hiss

The Fireworks Overlay shipped this morning with two sound settings, on and volume, while the engine
under it has ten. One of the eight left over was audible from the first minute: grand-fireworks-js
plays a faint looping noise under every show by default, which sounds like rain and does not stop.
Version 2 hands all eight to the streamer and turns that one off.

- **Eight new controls in the Sound group**: Background hiss, Stereo, Whistles, Booms (mixed,
  classic, deep, artillery, double or rolling), Boom variety, Close booms, Finale rhythm and Sounds
  at once. All gray out while Sound is off, and all land live like the rest.
- **The hiss is off for everyone, updated or not.** Its control starts at 0, and an overlay from
  version 1, which has no control for it, now sends 0 too instead of leaving the engine's default.
  The other seven start at the engine's own values, so nothing else sounds different.
- **The presets carry the default sound settings**, all five of them, so picking one never brings
  the hiss back.

## OL-2612-024 - December 20th, 2026 - feat(products): Fireworks Overlay for OBS, with a New Year countdown

Snow Overlay for OBS brought in most of the recent sign-ups, and New Year's Eve is eleven days out,
so the eighth product is fireworks. The fireworks are drawn by grand-fireworks-js (MIT, Travis
MacDonald): fifteen shell types, WebGL 2, and sound made in the browser. Overlabels adds the
controls, the designer and a countdown to midnight. It is the first overlay with sound.

- **Same setup as Snow.** `[[[fireworks_show]]]` is swapped for a placeholder, a lazy chunk mounts
  the engine in it, and the controls reach it as CSS custom properties read twice a second, so
  every designer change lands in OBS live.
- **Seventeen controls, five presets.** Look (eight engine styles), colors (seven themes or three of
  your own), intensity, size, speed, opacity, quality, sound and volume, when, minutes after
  midnight, the midnight message, and background. Presets: New Year's Eve, Only at midnight, Golden
  gala, Classic, Night sky.
- **The countdown.** By the clock of the computer running OBS, so it is the streamer's midnight.
  Ten seconds out the numbers count down in fireworks, then the message ("HAPPY {year}" by default)
  appears during a grand finale. When can be all the time, all the time with the countdown, or only
  at midnight, which keeps the sky quiet until the countdown and runs a show for a set number of
  minutes after.
- **A Midnight button in the designer** plays the countdown now, by running the same rules against
  a clock shifted to twelve seconds before midnight. The product page and the homepage use it too:
  their demo is the real overlay rehearsing midnight on a loop, always silent.
- **Sound** works in OBS without a click. The FAQ tells streamers to tick Control audio via OBS so
  the fireworks get their own mixer slider.
- **The engine's copyright notice** is kept in the built chunk as a string, because the production
  build strips comments, license comments included. The product page FAQ credits the library too.

## OL-2612-023 - December 19th, 2026 - feat(products): install page, designer and settings page link to each other

A streamer uninstalled Chat Makes Art because they did not like its colors. The palettes they could
have changed live on the product's own settings page, and nothing on the install page linked there:
"Good to know" only said to switch on Test mode "in the Chat Makes Art settings". Half the product
was a page you had to know existed.

- **"Tweak the settings" on the install page.** A new step between "Make it yours" and "Good to
  know", with a line about what the settings page holds and a "Visit the settings" button. Before
  install it is greyed out with no button, since the settings page only opens once installed.
- **Declared in the manifest.** A product's `settings` block holds zero or more lines of text and
  zero or more links, each link drawn as a button on its own line. A link names a route, not a URL,
  and the manifest is refused when the route does not exist or needs parameters, so a renamed
  route fails the catalog read instead of showing a broken button.
- **And back again.** Every product settings page now opens with "Back to the designer", in the
  same drifting color as "Open the designer", and "Back to the product installer" on the right. The
  page finds its product through the manifest that links to it; no list to keep.
- **Five products.** Chat Makes Art, Chat Plinko, Chat Tower, Chat Checkin and Duck'n Quack.

## OL-2612-022 - December 13th, 2026 - feat(conditions): a pipe on the left of a condition formats the value before comparing

A condition can now tidy up the value it reads before comparing it:
`[[[if:bot:args.0|login = overlabels]]]`. A `!pass` command that answers differently when someone
passes to the bot used to need the same branch twice (`overlabels` and `@overlabels`) and still
missed `Overlabels`, because comparisons are exact. `|login` drops the `@` and lowercases, so one
branch covers all three. Issue #349.

- **Every place conditions run.** Bot replies, alert TTS and chat lines, the Living Title, overlays
  and `enabled_if` on control knobs. The server and the overlay apply the same formatter, so a
  condition reads the same everywhere.
- **The right-hand side stays a literal.** Only the value being read is formatted.
- **Nothing stays nothing.** An absent value is not run through the formatter, so `|round` cannot
  turn an empty value into "0" and make a bare condition true.
- **Typos are refused at save time.** `[[[if:bot:args.0|lgoin = x]]]` used to resolve silently and
  never fire; saving it now says which formatters exist.
- `|number`, `|currency` and the other locale formatters turn a number into text like `1,234`, which
  then compares as text. `/help/conditionals` says so; `|round` is the one to use for numbers.

## OL-2612-021 - December 12th, 2026 - feat(templates): an import page that explains the .md and takes pasted text

"Import .md" on `/templates` used to open a file picker with no word about what file it wanted. It
now opens `/templates/import`, a page that says what the file is, where to get one and what
importing does, with the drop zone underneath.

- **Leads with the AI angle.** An overlay is one text file, so any AI chat can write a whole one.
  The page has a ready-made prompt to copy that points the AI at `llms.txt` and the Math Engine
  Showcase `.md`. Tried in a fresh chat: the overlay it wrote imported and rendered with live
  followers on the first try.
- **Paste the text, not just a file.** Opening a `.md` link shows plain text: select all, copy,
  paste into the drop zone. Files still work by drag and drop or Browse files. Pasting a link
  instead of the text explains the difference and links to the `.md`.
- **Same as Copy.** The page says plainly that importing makes the same private copy Copy does, and
  that integrations, Lists and alert triggers stay behind.
- `llms.txt` now tells an AI that the document imports, so it answers in that format.

## OL-2612-019 - December 12th, 2026 - feat(chat-art): Chat Makes Art, a chat game where every viewer adds a shape

A new chat game on the Products shelf. Every viewer adds one shape with `!shape`, a number of points
and a color number from the palette on screen. When the stack is full, the point budget is spent, or
chat goes quiet for a moment, the shapes spin, split into triangles and fly into a formation.

- **Nine formations.** Sunflower, Kaleidoscope, Bloom, Starburst, Snowflake, Vortex and Compass Rose
  take turns, and chat sees each one before any comes back. The Galaxy (1 in 30) and the Heart (1 in
  60) turn up by chance, and the bot makes a big deal of them in chat when it is a moderator.
- **The server referees, the overlay draws.** The same arrangement as Duck'n Quack: one round per
  channel, every rule on the server, and the overlay plays the reveal on the server's clock. Chat can
  only play while the streamer is live and the overlay is open in OBS, or in Test mode.
- **A point budget keeps OBS smooth.** Every point is a triangle on screen, so a round has a budget,
  200 by default, and the shape that would go over gets what is left and starts the art. The
  settings page says what a bigger budget costs in frame rate.
- **Palettes.** Neon, Candy, Ocean, Sunset and Forest, plus up to five of the streamer's own, used at
  random, in order or always the same. Saving one warns about colors chat cannot tell apart and dark
  colors the blend mode would hide.
- **The look.** Blend mode, spin direction and speed, the order the triangles fly in, six ways for
  the art to leave the screen, and the text colors, in the product designer with three starting looks.
  The designer's buttons play a whole made-up round into a chosen formation, and the product page
  runs the real overlay as a live demo.
- **The settings page**, `/settings/integrations/chat-makes-art`: the command word, shapes per round,
  the budget, the wait for the next shape, the break between rounds, palettes, formations and the
  chat announcement.

The bot repo forwards the streamer's command word to the app; it has to be deployed first.

## OL-2612-017 - December 11th, 2026 - feat(lists): craft a list command's replies, and refuse a broken if block on save

A List command's three templates were bare text boxes: you had to know the tag syntax by heart, the
example text could not be reused, and nothing told you a reply was broken until it misbehaved in
chat. Now every field has a Craft button.

- **The reply crafter.** A tag menu on the left, searchable and grouped the way you think about a
  reply (who typed it, what they typed, this list, how a tag looks, saying different things, your
  other lists and controls, Twitch). Click a tag and it lands at your cursor. A formatter like "As a
  ping" goes into the tag you are on, so `[[[bot:from_user]]]` becomes `[[[bot:from_user|mention]]]`.
  On the right, an editor that autocompletes when you type `[[[`, and "What chat sees": the reply
  rendered live, as if CoolChatter typed the command, with the character count.
- **Checks before you save.** A missing `[[[endif]]]`, a reply starting with `/` and a reply over 500
  characters are named under the editor. A number followed by a plural word that would read "1
  apples" gets a hint, and two snippets fix it: "apple, apples" and "entry, entries".
- **The save gate caught up.** A List command now refuses a broken `if` / `else` / `endif` or a loop in
  any of its three templates, with the same sentence a Bot Command reply gets. Before, it saved and
  then swallowed the rest of the reply in chat.
- **The dialog itself.** Fields are named for what they do ("What gets added to the list", "Reply when
  it's added"), the text boxes resize when dragged, the optional replies have a "Use the example" link,
  a new command starts with a success reply that pluralizes properly, the examples ping with
  `|mention` instead of a typed `@`, and the cooldown has Off / 1 min / 5 min / 1 hour / 1 day buttons
  with a readout that says the whole chat waits.
- **The autocomplete learned chat.** The same `[[[` completion the overlay editor has, in a chat mode:
  the `bot:` tags, the List fields chat can read (`:mine` included), and no loops or `!bang` snippets,
  because a `!` in a chat line is usually a command.

## OL-2612-015 - December 10th, 2026 - feat(lists): countall, "how many are mine" in chat replies, and a real queue for !bowl

Lists could tell a viewer what was in them, never how much of it was theirs. Asking for that meant
nesting one tag inside another, which the one-pass tag rule forbids. Now a reply can just say it.

- **`!list <slug> countall <keyword>`.** "'jasper' matches 4 entries in 'giveaway'." It counts exactly
  what `searchall` lists, so the two always agree. Moderators by default, opened per List like every
  other action, and on the List page as a button.
- **`[[[c:list:<slug>:mine]]]` in chat replies.** How many entries are the person who typed the
  command, by display name or login, whole entries only. "You have 3 entries in the giveaway." Overlays
  have no one typing, so it renders nothing there.
- **A queue rule for appenders: "Once in the list at a time".** A viewer is refused while their entry
  is waiting and can join again once it leaves. Follower Bowling's `!bowl` uses it, so after your throw
  you can bowl again. Existing lanes move over on deploy.
- **One namespace for chat commands, checked once.** Built-ins, Bot Commands, aliases, product
  commands, List appenders and the `!list` command all ask the same question before saving, and a
  taken name is refused with one sentence naming what has it. A Bot Command can no longer quietly take
  `!enter` away from a giveaway appender.
- **Privacy, tightened to what the docs promise.** The public live map sends position, speed and
  bearing only. Buy Me a Coffee payloads go through the same scrubber as every other donation service.
  New logins stop asking for a Twitch moderation permission nothing used.
- **Two goal tags that never worked now do.** `[[[goals_latest_current]]]` and `[[[goals_latest_target]]]`
  read the fields Twitch actually sends.
- **The help docs, read against the code.** Nine readers went through every guide and reference
  entry, and about forty pages were corrected where they disagreed with the product: currency
  formatting, control types, alert targeting, bot tiers, the deep dives of the bowling lane and the
  math showcase, and what we keep about viewers.

## OL-2612-013 - December 8th, 2026 - feat(extension): the whole duck inside the Twitch panel, and ducks.cards/<n>

Twitch denied the Duck'n Quack extension under rule 4.5: its panel linked out to overlabels.com,
where the duck was designed and its card lived. Now nothing has to leave Twitch. A viewer designs,
saves, owns and admires their duck inside the 318-pixel panel, and the card link the bot posts in
chat gets a short home of its own.

- **Design in the panel.** The same 27 species, colours, crest, bill and tail as /ducks, on a bench
  pinned above the controls. Save keeps up to ten, as on the site.
- **A viewer account from the Twitch id.** The first save from the panel makes the same viewer
  account /ducks would, so a viewer who logs in on the site later finds their ducks already there.
  Looking around makes nothing. The privacy policy says so.
- **Own it, with a full preview.** Pick a number with a live "Free" check, a sheen and a border, then
  "Preview your duck" shows the real card with "Own it for 100 Bits" right under it, no scrolling.
  A finished purchase lands on the new card.
- **The real card.** The WebGL card from the site now runs in the panel too, fonts bundled in the
  zip. In the panel it says "Owned"; the site's card is unchanged.
- **Own, not mint, in chat.** "Johnny56 just claimed Duck #440,493,494.", "Duck #455 is owned by
  Johnny56." and "you don't own a duck yet.", none of them naming a website.
- **ducks.cards/455** shows that card and nothing else lives on the host; `@<slug>` is kept for the
  cabinet. The bot switches its links to the short form with one setting, once the host is up.

## OL-2612-010 - December 6th, 2026 - feat(products): a reminder for an unfinished install, and a reward when it is done

A product install could stop halfway and nobody would ever say so: the setup banner only reaches
someone who comes back to Overlabels. Notifications are a day old, and this is their first use that
reaches a streamer about their own setup.

- **One reminder.** A day after an install, if a step is still open (the bot off or not a mod, an
  integration not connected, the overlay never loaded in OBS), the streamer gets one notification:
  "Hey, we noticed you haven't finished installing something. There's 1 step missing before you can
  show Chat Checkin on your stream: type /mod overlabels in your own chat. Click here to make that
  work for you!" With more steps open it counts them and names the first. It opens the product page.
- **One reward.** When the last step lands, "Chat Checkin is fully set up". For a bot product the
  bot also says so in the streamer's chat, once, and only when Twitch confirms the bot is a moderator
  at that moment, so the line is itself the proof that it works.
- **Same answer as the product page.** "Done" is the product page's checklist plus its OBS step,
  read the same way, so a notification can never disagree with the page it links to.
- **Existing installs** that are unfinished get their reminder on the first run. Ones already
  finished are closed quietly: a celebration weeks after the fact would come out of nowhere.
- "Unfinished product setups" has its own row on the notification settings, in the app by default
  and on Discord for whoever opts in.

## OL-2612-009 - December 6th, 2026 - feat(bot): the bot settings page is two steps, and it sees the mod land

Of the fourteen streamers with Chat Checkin installed, six never modded the bot, so it could never
reply in their chat. The bot settings page was the reason: clicking Enable showed a green
"Connected" badge, said "The bot is in your chat", and hid the only `/mod overlabels` instruction on
the page at the moment it became the next step.

- **Two steps.** Step 1 is "Switch the bot on", which turns into a green check. Step 2 is "Make the
  bot a mod so it can reply in chat", with the command on a big copy button and an "Open my Twitch
  chat" button beside it.
- **The chat opens beside the page.** The button opens the streamer's own Stream Manager chat as a
  small window at the right edge of the screen, so the settings page stays in view. A blocked popup
  falls back to a normal tab.
- **It sees the mod land.** The page asks Twitch every five seconds while step 2 is open and in
  view, and straight away when the streamer comes back to the window. Once Twitch lists the channel,
  the box becomes one green "The bot is ready", with the way back to the product during an install.
  When Twitch cannot be asked, a grey line says so; nothing turns red over something that is not the
  streamer's fault.
- **Off is a link, not a button.** "Switch the bot off" sits under the box in small text instead of
  next to the main action at the same weight.

## OL-2612-007 - December 5th, 2026 - feat(notifications): the bell, notices, bans, Discord and announcements

Overlabels can tell a streamer things now. Until this, a removed overlay simply vanished, a ban was a
bare 404 with no reason, and a new product version reached nobody unless they happened to open the
product page.

- **The bell.** A bell in the app header with an unread count, a panel of the latest eight and a
  full history at `/notifications`. It updates live over the user's own private channel. Ordinary
  notifications are pruned 90 days after they arrive, read or not. Every notification has a kind
  (what it is) and a tone (how it feels); the tone is drawn as a shape first and a colour second,
  and red belongs to removal and ban notices alone.
- **Removal notices.** Every admin action that removes, hides or disables something a streamer made
  (an overlay, an overlay link, a saved duck) asks for the rule and the facts, and writes a notice
  in the same transaction: a removal without a notice, or a notice without a removal, cannot happen.
  A notice blocks the app until it is acknowledged, but never overlays, the API or the bot, and
  never account deletion.
- **Ban notices.** A banned account now logs in to one page: why it was banned, until when, its
  earlier notices and how to object. It is never remembered across sessions, and everything else
  still answers 404. IP bans are unchanged. A small moderation record (Twitch id, kind, rule, date)
  survives account erasure for two years, so the admin user list can say "warned before".
- **Discord.** `/settings/notifications` is a grid of kinds against destinations. In Overlabels is on
  by default; Discord is off for everything until the streamer saves a webhook and ticks kinds. The
  URL is encrypted and never shown back, mentions are switched off, removal notices link to their
  page instead of posting the reasons, and a webhook Discord says is gone is reported once and left
  alone. Never email, never Twitch whispers or chat.
- **The senders.** A product version the deploy meets for the first time is announced to the
  streamers who have it installed and loaded it from a real overlay link since the previous version.
  Admins can send an announcement to everyone or to one product's active streamers, and an
  `/updates` post can go out as News on publishing.

## OL-2612-004 - December 4th, 2026 - feat(versions): overlay history, restore, and product updates

Every overlay now keeps a history, and every product can get a new version without anyone losing
their own work. Until now a product was installed once and frozen: a better version could only
reach a streamer by uninstalling and starting over, and an overlay broken at 2 a.m. had no way back.

- **History on every overlay.** The editor has a History tab: the state before every change to the
  code or the controls, with who made it (you, an install, an update, a restore), a preview at
  1920x1080 and Restore. A restore is WordPress style: the code, the streamer's own values and the
  control list come back exactly; live values (counters, timers, anything a service fills) never
  move. What you had is kept first, so a restore is undone the same way. Every existing overlay got
  its first entry at deploy ("History starts here").
- **What's new on every product.** The manifest changelog is a list now, one entry per version,
  validated newest first. Product pages show it, the product list shows an Updated badge for four
  weeks, and an install on an older version reads "You're on version 1. Version 2 is out."
- **Update, for an unchanged overlay**: written in place, so the OBS browser source keeps working.
  A value comes along when the setting still exists, with the same type, and the choice is still
  allowed; the dialog names every one that falls back to a default and why. Lists, integration
  settings, live data, install answers and alert assignments are never touched.
- **Update, for an overlay the streamer changed**: left exactly as it is on its OBS link, renamed
  "(your edited version 1)" and no longer part of the product, so an uninstall never takes it. The
  new version installs next to it, clean. An edited alert keeps playing on its events.
- **Going back**: restoring "Before the upgrade to version 2" from the history is the downgrade and
  points the product back at version 1. A product with several overlays has "Back to version 1".
- "Edited" is decided by who wrote the last change, never by comparing text, and moving a Designer
  slider never makes an overlay edited.
- New guide: [History and product updates](/help/history-and-updates).

## OL-2612-003 - December 3rd, 2026 - feat(ducks): share a saved duck, and its link preview shows the duck

A duck made in the Duck Designer can now be shown off. Every saved duck has a Share button that
copies a short link, and when that link is pasted into Discord or anywhere else that shows link
previews, the preview is a picture of the duck itself: "Designed in the Overlabels Duck Designer",
with "Design your own: overlabels.com/ducks" underneath. Opening the link puts the duck on the
designer's bench, ready to be changed and saved as your own.

- **Saved ducks only.** Design links (`/ducks?d=...`) still open the exact design, but their preview
  is the plain Duck Designer card. Anyone can invent millions of design links, and each picture is
  drawn and stored once; saved ducks are at most ten per Twitch account, so the pictures that can
  exist stay bounded.
- **Gone is gone.** A deleted duck, or one whose author is banned, falls back to the plain card, the
  same rule the pond already uses.
- **The server draws the duck now.** A link preview is an image a crawler fetches without running
  any JavaScript, so the server needed its own copy of the duck drawing. A shared file of 31 ducks
  (the 27 built-ins plus four designs using every switch) is drawn by both copies in the test suite,
  and both must agree pixel for pixel.
- Earlier the same day, without an entry of their own: `/ducks` got its own share text and a
  canonical URL (Search Console counted the 27 species links as duplicates), it links back to the
  Duck'n Quack product page, and every edit now lives in the address bar and in the browser, so a
  closed tab or a Twitch login no longer loses a design.

## OL-2612-001 - December 3rd, 2026 - feat(snow): opacity slider, and flakes take their color only from the designer

The default snow could be too harsh on stream, and picking a color with transparency in the designer
did not do what it said: the snow renderer read colors through three.js, which throws alpha away, and
an 8-digit hex fell back to white. Now the designer is the only place a flake gets its color, any
transparency picked there shows as picked, and a new Opacity slider fades the whole snowfall on top.

- **Colors keep their alpha.** The renderer lets the browser's own canvas read the color, so hex with
  alpha digits, `rgba()`, `hsla()` and anything typed into the field read as CSS reads them. The two
  gradient colors are mixed premultiplied, as CSS does, so fading into a transparent second color
  fades out instead of darkening.
- **No color, no snow.** New installs start with both flake colors empty, and the renderer has no
  white of its own to fall back to. Picking a look or a color in the designer starts the snowfall.
- **Opacity slider** (0 to 100, default 100) in the designer's Flakes group and every look. It is
  plain CSS opacity on the snow, so it stacks with the colors' own transparency.
- **Existing installs are upgraded** by a migration, on the palette move's rule: only an overlay whose
  stylesheet is still exactly what shipped on November 27th gets the opacity line and the slider.
  Their flake colors are left exactly as they are. A hand-edited one is logged and left alone; its
  owner reinstalls to get the slider.

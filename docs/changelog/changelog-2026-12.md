# Changelog - December 2026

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

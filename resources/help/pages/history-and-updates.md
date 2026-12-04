---
title: Overlay history and product updates - restore an earlier version - Overlabels
section: Building overlays
description: Every overlay keeps a history you can restore from, and every product tells you when a new version is out. How restoring works, what an update keeps of your own settings, what happens to an overlay you changed yourself, and how to go back.
heading: History and product updates
lead: Every overlay keeps the versions before each change, so a broken overlay is one click from yesterday's. And when a product gets better, you choose when to update, keep your settings, and can always go back.
canonical: https://overlabels.com/help/history-and-updates
keywords: history, restore, undo, revert, earlier version, older version, rollback, roll back, update, upgrade, new version, product update, what's new, changelog, go back, downgrade, edited version
---

Two things keep your overlays safe: a **History** on every overlay, and **updates** to products that
you start yourself, when it suits you. Nothing on your stream changes without you pressing a button.

## Your overlay's history

Open any overlay in the editor and pick the **History** tab. Every time the overlay's code or its
controls change, the version before is kept there, newest first, each with when it happened and who
made it:

- **Saved by you** - a save of your own in the editor.
- **Installed** - the overlay as a product put it in your account.
- **Updated by Overlabels** - a product update you started.
- **Restored** - you went back to an earlier version.
- **Kept before a change** - a copy made just before an update or a restore, so nothing is lost.
- **History starts here** - the overlay as it was when history began.

The version marked **What you have now** is the one on your stream. Press **Preview** to see any
version with sample data before you decide.

## Restore an earlier version

Pick the version you want and press **Restore**. Your overlay goes back to exactly how it was then:
the code, your own values and the list of controls (a control you deleted since comes back, one you
added since goes).

Some values are not yours to restore, because your stream fills them in: counters, timers, and
everything a service like Ko-fi or Streamlabs writes. Those stay as they are now, so a restore never
sets your follower count back.

What you have right now is kept in the history first, so a restore can be undone the same way: pick
the version from before it and restore that.

> [!TIP]
> Moving a slider in the designer is not a new version on its own. Your values are saved along with
> the next change to the overlay, and always right before an update or a restore.

## When a product gets a new version

Products get better over time. When a new version of one you installed is out, the product shows an
**Updated** badge in the product list for a few weeks, and its page says so: "You're on version 1.
Version 2 is out", with what each newer version changed. Every product page also has a **What's new**
list with its whole story.

Nothing updates by itself. Press **Update to version 2** when it suits you, not in the middle of a
stream. Before anything changes, the dialog tells you what the update will do with your overlay.

## An overlay you have not changed

This is nearly everyone. The new version goes into your existing overlay, so **the browser source in
OBS keeps working**, with no trip into OBS.

Your own settings come along: every value you picked stays, as long as the new version still has
that setting, it still works the same way, and your choice is still one of its options. When one
cannot come along, it goes back to the new version's default, and the dialog names it and says why:
the setting is gone, it works differently now, or your choice is no longer one of its options.

Left alone, always: your counters and timers, your Lists, your integration settings, the answers you
gave when you installed, and which events your alerts play on.

## An overlay you changed yourself

If you edited an overlay's code or its controls in the editor, it is yours now, and an update never
writes over it:

- **Your overlay stays exactly as it is**, still on its link in OBS, renamed to "(your edited
  version 1)" so you can tell the two apart.
- **The new version is installed next to it**, clean, with the product's defaults. Nothing of yours
  is copied into it.
- **Your OBS keeps showing your own version** until you switch the browser source to the new one.
  The product page gives you its link.
- **An alert you changed keeps playing on its events.** The new alert is not assigned to any event
  yet; pick its event on the [Triggers](/settings/triggers) page when you want it.
- Uninstalling the product later never removes your edited overlay. It is a plain overlay of yours.

Changing values in the designer does not count as changing the overlay. Only edits to the code or
the controls do.

## Going back to the version before

Changed your mind after an update? Open the overlay's **History**, pick **Kept before a change**
("Before the upgrade to version 2") and press **Restore**. Your overlay and your settings are back as
they were, and the product page shows the old version again, so you can update later.

A product with more than one overlay has a **Back to version 1** button on its page, which takes
every overlay back together.

If the update installed a new overlay next to one you had changed, there is nothing to undo: your
own version is still in your overlay list, exactly as you left it.

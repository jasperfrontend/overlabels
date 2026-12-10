---
title: help-reference-index.json - Overlabels Help
section: For machines
description: The entire Overlabels reference - every template tag, EventSub event, EventSub tag, foreach loop field and integration control - as one JSON array at /help-reference-index.json. No auth, no key.
heading: help-reference-index.json
lead: The entire reference - every template tag, EventSub event, EventSub tag, and foreach loop field - as one JSON array. No auth, no key, nothing to sign up for.
canonical: https://overlabels.com/help/help-reference-index-json
keywords: json, help-reference-index.json, byof, tag catalogue, autocomplete, machine readable
---

**<https://overlabels.com/help-reference-index.json>**

Build your own frontend over it, feed it to an editor's autocomplete, or load it into an assistant's
context. It is a static file that changes rarely, so cache it rather than fetching it on every
keystroke.

## Shape

```json
[
  {
    "category": "template-tags",
    "categoryLabel": "Template Tags",
    "slug": "channel_followers",
    "title": "channel_followers",
    "body": "# channel_followers\n\nThe total number of ..."
  }
]
```

| Field | Meaning |
|---|---|
| `category` | Directory slug. One of `template-tags`, `eventsub-tags`, `eventsub-events`, `foreach-loops`, `integration-controls`. |
| `categoryLabel` | Human label for that category. |
| `slug` | URL segment. For `template-tags` this is also the tag name, so `[[[<slug>]]]` is a valid tag. |
| `title` | First `#` heading of the body, falling back to a humanised slug. |
| `body` | The full markdown source of the entry. |

Each entry maps to a page at `https://overlabels.com/help/reference/{category}/{slug}`.

The file is regenerated from the markdown sources, so it is always a mirror of what the site serves.
The site's own search does not read this file: it loads the unified `/help-index.json`, which covers
the guides and tutorials as well.

The `integration-controls` category is itself generated, one step further back: it is emitted from the
external service drivers in PHP rather than hand-written, so the control keys listed for Ko-fi,
Streamlabs, Fourthwall, Buy Me a Coffee, Throne, Overlabels GPS, Chat Checkin and Chat Tower are the
keys the running app actually provisions. Those pages are regenerated with
`php artisan help:build-integration-controls`, and a test fails when the committed pages drift from
the drivers.

For the template language itself rather than the tag catalogue, read [llms.txt](/help/llms-txt). For
the prose help pages, see [Markdown endpoints](/help/markdown-endpoints).

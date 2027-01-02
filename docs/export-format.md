<!--
SPDX-FileCopyrightText: Copyright 2026  Heinz Wiesinger, Amsterdam, The Netherlands
SPDX-License-Identifier: AGPL-3.0-or-later
-->

# The export format

`GET /api/v1/export` gives a user their own wardrobe as one file, and
`POST /api/v1/import` reads such a file into their own wardrobe
(`docs/spec.md` §11). This is what the file is, for anyone who wants to
read or write one without Wardrobe.

Format `wardrobe-export`, version 1.

## The archive

A ZIP archive with:

| Entry | What it is |
|---|---|
| `wardrobe.json` | Everything but the images, as UTF-8 JSON |
| `photos/<id>.jpg`, `.png` or `.webp` | The original of a photo, as it was uploaded (without metadata, as the server stores it) |
| `photos/<id>.mask.png` | The mask of a photo, if it has one: a greyscale PNG of the original's size, white where the item is |
| `photos/<id>.pretty.png` | The accepted pretty image of a photo, if it has one |

`<id>` is the id of the photo in `wardrobe.json`. Cut-outs and
thumbnails are not in the archive: they are made again from the
original and the mask. The attempts of the prettifier are not in it
either, only the image that was accepted, which can't be made again.

## `wardrobe.json`

```json
{
  "format": "wardrobe-export",
  "version": 1,
  "exported_at": "2026-12-15T20:00:00.000Z",
  "app_version": "0.1.0",
  "layers": [],
  "storage_places": [],
  "care_kinds": [],
  "categories": [],
  "attributes": [],
  "items": [],
  "conditions": [],
  "photos": [],
  "combos": [],
  "wear_events": [],
  "care_events": [],
  "packing_lists": []
}
```

A reader accepts a file whose `format` is `wardrobe-export` and whose
`version` it knows; a missing list is an empty one. `exported_at` and
`app_version` are for people and are not read.

Each entry of a list is the entity as the API gives it
(`api/openapi.yaml`: `Layer`, `StoragePlace`, `CareKind`, `Category`,
`Attribute`, `Item`, `Condition`, `Photo`, `Combo`, `WearEvent`,
`CareEvent`, `PackingList`), with these differences:

- **Left out:** `wardrobe` (the archive is of one wardrobe), `etag`,
  `updated_at`, and everything that is derived: an item's `wear_count`,
  `last_worn`, `wears_since_care`, `care_due`, `cost_per_wear`,
  `open_conditions` and `photo`; a photo's `has_original`, `has_mask`, `has_pretty`,
  `missing`, `displayed`, `version`, `width` and `height`; a combo's
  `unavailable_items`; a wear event's `partial`; and `logged_by` of wear
  and care events.
- **Added to an item:** `states`, its history of states in the order
  they were recorded, each with `state`, `state_note`, `retired_reason`,
  `since` (a date) and `recorded_at`. The last one is the item's state.
- **Added to a photo:** `files`, with `original`, `mask` and `pretty`:
  the names of the entries in the archive, or `null`. (`pretty` since
  the prettifier exists; an archive without it has no pretty images.)
  `pretty_stale` is kept, so the mark that the pretty image is older
  than the mask survives. So is `white`, the colour that the photo's
  colours are corrected with, or `null`; an archive from before has none.
- **Added to a wear event:** `worn_at`, when it was marked as worn, or
  `null`. Whether a wear counts since a care of the same day depends on
  it.
- **Nothing of another wardrobe:** members of a combo that are items or
  combos of another wardrobe are left out, as are gaps (members that are
  `missing`), and so are such items of a wear event, with their
  `item_wardrobe` and `combo_wardrobe`. A wear event names its `outfit` only if it is of this wardrobe, and has no
  `outfit_wardrobe`. A wear event that says something was worn, and
  nothing of this wardrobe was, is left out.

References are ids within the archive: a category's `parent` and
`default_layer`, an item's `category` and `storage_place`, a photo's
`item` and `condition`, and so on. Dates are `YYYY-MM-DD`, times of day
`HH:MM`, points in time ISO 8601 in UTC with milliseconds. Prices are in
the currency's smallest unit.

`packing_lists` was added after the first archives were written,
without a new `version`: a reader that doesn't know the list leaves it
out, and one that does reads an archive without it as one with none.
Members whose item or combo the wardrobe doesn't have are left out on
import, like those of a combo.

Grants are not part of an archive: who may see a wardrobe is not a
property of its content.

## Importing

- **Into an empty wardrobe** (no items, combos, wear events, care events,
  storage places or packing lists), the archive is read as it is: the lists the
  wardrobe was seeded with make way for those of the archive. Exporting
  again gives the same archive, apart from `exported_at`.
- **Into a wardrobe with content**, `mode` decides what happens to an
  entity whose id is there already: `skip` keeps the one that is there,
  `replace` overwrites it. What the archive doesn't hold stays as it is.
- An archive is checked like the requests of the API, entity by entity,
  and read whole or not at all. An error names the field as
  `<list>.<id>.<field>`.
- A reference to something that is neither in the archive nor in the
  wardrobe is dropped where the field allows it (the answer counts them
  as `dropped_references`), and is an error where it doesn't.
- `created_at`, the states of an item and `worn_at` are kept, and a wear
  event of today in the archive changes no state;
  `updated_at` is the time of the import, and who logged an event is the
  user who imports.
- An entry of `files` that is not in the archive leaves the photo
  without that file; with `replace`, a photo whose original is not in the
  archive keeps the files it has.

## Changes to the format

A change that an older reader can ignore (a new member, a new list) keeps
the version. Anything else gets a new version, and the import goes on
reading the old ones.

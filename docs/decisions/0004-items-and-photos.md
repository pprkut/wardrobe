<!--
SPDX-FileCopyrightText: Copyright 2026  Heinz Wiesinger, Amsterdam, The Netherlands
SPDX-License-Identifier: AGPL-3.0-or-later
-->

# 0004. Items and photos

Milestone 3, December 2026.

## Context

`docs/spec.md` §5 and §6 say what an item and a photo are. They leave
open how the API takes a photo's files, what exactly happens to orphaned
attribute values on a write, and how the list of items is filtered on
three databases.

## Decisions

### Who sees an item is asked in one place

`Viewer::item()` answers for a row of an item. Today the answer is the
item's wardrobe; a grant on a category or an item would be decided
there. `ItemService` asks it for every row, and conditions and photos
ask it about their item (`EntityService::sees()`), so the later scopes
need no change outside `lib/Access`.

### Orphaned values

The values of attributes are stored together, by key, with the item. On
reading they are told apart: a value that fits a definition of the
item's category (or one above it) is in `attributes`, every other one is
in `orphaned`. So a value comes back by itself when the item returns to
its category or the option it names is added again.

On `PUT`:

- A key in `attributes` must fit its definition, unless the item has
  exactly that value already: a client that sends an item back as it was
  read, with another category, is not refused.
- A value that was shown in `attributes` and is left out is cleared, as
  everything else that a `PUT` leaves out, unless the new category
  doesn't define it: then it becomes an orphan.
- Orphans stay. Only a body with `orphaned` drops those it doesn't list.
  The values in `orphaned` are not read, so an orphan can't be made up.

### The list is filtered and sorted in PHP

Tags, colours, materials and attribute values are JSON in the item's row.
Filtering by them in SQL needs either JSON functions, which differ on
SQLite, MySQL and PostgreSQL, or side tables kept in step with every
write. A wardrobe has hundreds of items, perhaps a few thousand, so the
list reads the rows of the visible wardrobes (narrowed in SQL by
category, state and storage place), filters the rest in PHP and cuts the
page. The cursor is an offset.

This is the place to change when a wardrobe is too large for it: the
filters are in `ItemService::filter()` and `refine()`, and nothing else
knows how they are answered. Milestone 10 measures a large wardrobe.

Unlike the lists of milestone 2, the list of items is one list in one
order across wardrobes: with `merged` things appear among one's own (§9),
and a list sorted by name that starts again for each wardrobe is not one.

### A photo is a record, then files

`PUT /photos/{id}` makes the record (item, role, position, condition) as
JSON, like every other entity: it syncs through the change feed, and its
id is made by the client. The files follow by `PUT
/photos/{id}/original` and `/mask` with the image as the body.

The alternative, one multipart request, can't be repeated safely and
keeps a phone from recording a photo while it is offline. With two
steps the original can be sent again after a broken connection: the same
bytes are accepted, other bytes are refused with `original_exists`,
because an original is never changed (§6).

### The mask is drawn on what is seen

A phone stores a photo as the sensor saw it and says in the metadata how
to turn it. Every viewer turns it, so the photo's `width` and `height`
are those of the turned image, and the mask must have that size. The
server turns the original before it applies the mask.

### The cut-out

Made with GD: the original scaled so that its longer side is at most
1600 pixels, the mask scaled with it, the mask's grey as transparency,
trimmed to what is kept, written as PNG. A pixel that the mask hides
becomes transparent black: its colour is not in the file. That matters
because the cut-out is what the prettifier sends away (§7).

Everything derived is drawn anew from pixels, which is what removes the
metadata; the test looks for a marker and for any Exif block in every
derived file.

Each image is scaled down right after it was decoded, before it is
turned and before the next one is decoded, so that at most one is in
memory in full.

The orientation is read with PHP's `exif` extension. Without it photos
would be stored sideways with nothing to say so, so the app requires it,
as it does GD.

Imagick would be faster and could read HEIC, but is not on every server.
The loop over the pixels in PHP takes about half a second for a phone's
photo (see `progress.md`), once per mask.

Thumbnails (128, 256, 512, 1024 pixels) are WebP where GD can write it,
and are kept in the app's data, not in the user's files: they can be
made again. Their names carry the photo's `version`, and a change of the
files removes them.

### Where the files are, and `missing`

In the owner's files, `<folder>/<item id>/<photo id>.<ext>`, with
`<photo id>.<random>.mask.png` and `<photo id>.cutout.png` beside it (a
mask has a name of its own since decision 0017). The row holds file ids, so a
renamed or moved file is still found. A file is looked for in the
owner's files only; one in the bin is not there.

Whether the original is still there is looked at when a photo is asked
for by id, with the photos of one item, or for one of its files. A
change is written to the row (with a new `etag`, so the change feed
tells it). The list of all photos doesn't look, because that would be a
file lookup per row: it says what was last seen.

A cut-out that was deleted is made again from the original and the mask;
a mask that was deleted is no mask.

Deleting a photo, an item or the wardrobe deletes the files the app
wrote for them. Nextcloud puts them into the owner's bin.

## Consequences

- An item is fetched again by clients when its photos or conditions
  change: its `etag` changes with them, because it is shown with them.
- A grantee who may edit can add photos, which are stored in the owner's
  files and count against the owner's quota.
- The largest original is 32 MB and 50 megapixels. GD holds about 200 MB
  for such a photo while it makes the cut-out, outside PHP's memory
  limit.

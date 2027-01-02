<!--
SPDX-FileCopyrightText: Copyright 2026  Heinz Wiesinger, Amsterdam, The Netherlands
SPDX-License-Identifier: AGPL-3.0-or-later
-->

# Wardrobe: specification

Wardrobe is a Nextcloud app that keeps an inventory of clothes and other
personal items, composes them into outfits, and records how they are worn
and cared for. It has three clients, all of which use the same HTTP API:

- the web UI inside Nextcloud (this repository),
- the Android app (`wardrobe-android`, a repository of its own),
- other programs of the owner, with an app password.

No client has a private path to the data. What the web UI can do, the API
can do.

This document says what to build. `milestones.md` says in which order.
Where this document leaves a detail open, decide it, and write the decision
down in `progress.md`.

## 1. Principles

1. **Nothing is locked in.** Everything a user entered, and every photo,
   can be exported and imported again (§11).
2. **The original is never changed.** Photos are kept as taken; masks,
   cut-outs and generated images are separate files derived from them (§6).
3. **Visibility is decided in one place, in code, and tested.** A user
   sees their own wardrobe and what a grant gives them, nothing else, on
   every path: lists, single reads, search, counts, statistics, photos,
   the change feed, the export, error messages (§9).
4. **Categories are data.** Nothing in the code knows what a "shirt" is.
   Categories, their attributes, layers, storage places and kinds of care
   are defined by the user; the app only seeds a starting set (§4).
5. **Works offline on the phone.** Ids are made by the client, writes are
   idempotent, and a change feed lets a client catch up (§10).
6. **Nothing leaves the server unasked.** The only outbound call is the
   prettifier (§7), on a user's explicit request, for one photo.

## 2. Words

| Word | Meaning |
|---|---|
| Wardrobe | Everything one Nextcloud user owns in this app. One per user, made on first use. |
| Item | One thing, or a number of identical things (`quantity`). |
| Category | A node in a user-defined tree. Defines attributes and a default layer. |
| Attribute | A field a category defines for its items and those of its subcategories. |
| Layer | A named level of an outfit, ordered from the body outwards. User-defined. |
| Combo | A named set of items and other combos, defined once and reused. |
| Outfit | A combo that is listed as something to wear. Otherwise the same thing. |
| Wear event | A record that items were worn on a day, usually from an outfit. |
| Care event | A record that an item was washed, cleaned, repaired or the like. |
| Condition | A dated remark on an item: damaged, no longer fits. |
| Photo | An original image of an item, with a mask and derived renditions. |
| Grant | Access to a wardrobe (later: a category or an item) for a user or group. |

## 3. Ids, time, money

- Every entity has a **UUID made by whoever creates it** (the client, or
  the server when none is given). `PUT` with a new id creates, so a
  retried request can't make a duplicate. The database may use its own
  integer keys internally; they never appear in the API.
- Timestamps are UTC, ISO 8601, with milliseconds. A wear or care event
  carries a **local calendar date** (`2026-12-15`) and an optional time;
  the date is what the user means and is never shifted by a time zone.
- Money is an integer in minor units plus an ISO 4217 currency code.
- Every entity carries `created_at`, `updated_at` and an `etag`.

## 4. Categories, attributes and the other user-defined lists

### Categories

A tree per wardrobe: `name`, `parent`, `position`, `default_layer`
(optional), `wears_before_care` (optional, for items without their own,
see §5), `icon` (optional, a
name from the icon set the UI ships).

A category can't be deleted while items use it; the API says how many do.
Moving a category under one of its own descendants is refused.

### Attributes

A category defines attributes; its subcategories inherit them. An
attribute definition has a `key` (stable, unique within the wardrobe), a
`label`, a `type` and, by type, `options` or a `unit`:

| Type | Value |
|---|---|
| `text` | a string |
| `number` | a number, with an optional unit |
| `boolean` | true or false |
| `date` | a calendar date |
| `choice` | one of `options` |
| `choices` | several of `options` |
| `measurement` | a number in a unit of length or weight |

An item's attribute values are validated against the definitions of its
category and its ancestors. A value for a definition that was deleted, or
that the item lost by moving to another category, is kept and returned as
`orphaned`, not dropped: the user decides.

### Layers

An ordered list per wardrobe, from the body outwards: `name`, `position`.
Deleting a layer in use is refused.

A user doesn't manage layers. The editor of an outfit shows them in their
order and without names, and adds one when it is needed (§8); the
`default_layer` of a category only says where its items start. The names
are for clients that show them.

### Storage places

A list per wardrobe of where things are kept: `name`, `parent` (optional),
`note`.

### Kinds of care

A list per wardrobe: `name`, `resets_wear_counter` (bool). "Washed" resets
the count of wears since the last care; "repaired" doesn't.

### Seeds

A new wardrobe gets a starting set, all of it editable and deletable:

- layers: Underwear, Main, Outerwear, Accessories;
- a small category tree for clothing, shoes, bags and jewellery, each with
  a sensible default layer; one category per kind of thing ("Hats" and
  "Caps" below "Headwear", not "Hats and caps");
- attribute definitions on the clothing root: pattern, season (choices),
  formality (choice), warmth (choice), and measurements where they apply;
- kinds of care: Washed (resets), Dry-cleaned (resets), Repaired;
- no storage places.

The seed is data in the repository, translated with the app, and applied
once. It is never re-applied to a wardrobe that already exists.

## 5. Items

Fixed fields, the same for every category:

| Field | Notes |
|---|---|
| `name` | optional; the UI falls back to brand and category |
| `category` | required |
| `quantity` | default 1; identical things are one item |
| `brand` | free text, with suggestions from earlier values |
| `size_label` | the size as written on the label, free text |
| `colours` | a list of colours (name and RGB), in order of importance |
| `materials` | a list of material and optional percentage |
| `tags` | free text labels |
| `notes` | free text |
| `storage_place` | optional |
| `wears_before_care` | optional; after how many wears it wants care, if not as its category says |
| `purchase` | date, price, currency, shop, `second_hand` (all optional) |
| `state` | see below |
| `attributes` | values for the category's attribute definitions |

### State

One of:

| State | Meaning |
|---|---|
| `active` | in the closet: "In my closet", where an item starts |
| `wearing` | out of the closet, worn and not in need of care yet |
| `stored` | put away for long, for instance out of season: "In long-term storage" |
| `in_care` | being washed or cleaned |
| `at_repair` | away for repair |
| `lent` | lent to someone; `state_note` says to whom |
| `wanted` | not owned yet: a wish or a planned purchase |
| `retired` | gone; `retired_reason` is `sold`, `donated`, `discarded` or `other` |

A change of state is recorded with its date, so the history can be shown.
Retired items stay in the database and in the statistics, and are left out
of the normal lists. Wanted items can't be worn or cared for.

Logging a wear for today puts an item that is `active` or `stored` in
`wearing`; a plan, or a wear of a day that is past, doesn't. The way back
is the user's (decision 0015).

### Conditions

Dated remarks, any number per item: `kind` (`damaged`, `no_longer_fits`,
`other`), `since`, `note`, `resolved_at`. An item with an unresolved
condition is marked in lists, and can be filtered for. Photos with the
role `damage` can be attached to a condition.

### Derived values

Computed by the server and returned with an item, never stored by a
client: `wear_count`, `last_worn`, `wears_since_care`, `care_due` (when
the item's own `wears_before_care`, or without one its category's, is
reached), `cost_per_wear`.

## 6. Photos

An item has any number of photos, in order. Each has a `role`: `main`,
`label`, `detail`, `damage`, `worn`. The first `main` photo represents the
item in lists and in outfits.

A photo is up to four kinds of file:

| File | What | Made by |
|---|---|---|
| original | the image as taken, never changed | client upload |
| mask | 8-bit greyscale, same size: white is kept, black is hidden | client upload |
| cut-out | the original with the mask applied, transparent background, trimmed | server, from original and mask |
| pretty | a generated image in the style of a shop photo | the prettifier (§7) |

- **The mask is editable for ever.** A client shows the hidden part of the
  original dimmed and lets the user paint it in or out. Detecting the
  subject automatically only proposes the first mask.
- **A plain background is hidden by its colour,** with one click in the
  mask editor. The browser works it out, from the colour at the photo's
  edges; how much may differ can be changed. Where the background isn't
  plain, or the item has nearly its colour, the editor says so and hides
  nothing. A click also hides one patch of one colour: the gap in a bag's
  strap, or a shadow under a shoe.
- **Colours are corrected with something white in the photo.** The user
  lays white paper beside the item and clicks on it. Kept with the photo
  is the colour the paper has in the original (`white`), so the
  correction can be changed and taken away. Everything made from the
  original has it; the original is never changed.
- **A cut-out is shown on white with a soft shadow,** the same for every
  item, in lists and on the item's page. An outfit's picture has neither.
  The formula of the correction and the numbers of the shadow are in
  `item-pictures.md`, for every client to do the same.
- **A new mask or correction makes a new cut-out**, and marks an accepted pretty image
  as `stale`. Stale images stay in use until the user makes a new one or
  dismisses the mark. Nothing is regenerated automatically.
- **A photo without a mask** is shown as it is, with its colours
  corrected if they are.
- **What is displayed** is, in order of preference: the accepted pretty
  image, the cut-out, the original. The API returns which one that is, and
  each on request.

### Where the files are

In the owner's own Nextcloud files, in a folder the user can choose
(default `Wardrobe/`), one subfolder per item. They are ordinary files:
they sync, they are backed up with the rest, and they can be read by
WebDAV. The app refers to them by file id, so renaming or moving them is
harmless. A file that was deleted outside the app makes its photo
`missing`, not an error.

Metadata is stripped from every derived file. The original keeps its
metadata, and is only ever served to someone who may see the item.

### Serving

Photos are served by the app's API, with the app's access check, from the
**owner's** storage. This is what makes a grant cover an item's photos
without a file share. Thumbnails in a few fixed sizes are generated and
cached. Responses carry an `ETag` and are cacheable privately.

## 7. The prettifier

On request, for one photo, a generative image model turns the cut-out into
something that looks like a shop photo. It is a paid third-party service,
so:

- **It is off until an administrator configures it:** a provider, its key
  and a monthly limit of attempts per user. The key is stored with
  Nextcloud's means for secrets and never returned by the API.
- **A request is one attempt.** It may carry a short hint ("keep the print
  exactly", "lay it flat"). The attempt is `pending`, then `done` or
  `failed`. A user shouldn't wait for the next cron run: the attempt is
  worked on at once where the server allows it, and a background job picks
  up what was left. Clients poll the attempt.
- **Attempts are kept** until the user accepts one or discards them, so a
  second try can't lose a better first one. Accepting one makes it the
  photo's pretty image; the others may then be deleted by the user.
- **Only the cut-out is sent,** with metadata stripped, plus a fixed
  instruction and the hint. Never the original, never anything else about
  the item.
- **The provider is an interface** with a fake for the tests. The first
  real implementation is chosen when the milestone is built, from the
  provider's current documentation, not from memory. A second provider
  must be a new class and a setting, nothing more.
- **Limits and failures are plain:** over the limit, not configured and
  provider errors each have their own error code, and the client says
  which it was. A failed attempt doesn't count against the limit.

## 8. Combos, outfits and wearing

### Combos

A combo has a `name`, an optional note, tags, and a `listed` flag: a
listed combo is an **outfit** and appears in the outfit views. Unlisted
combos are building blocks, such as underwear that is usually worn
together. Apart from the flag they are the same thing.

A combo's members are, each in a layer:

- an **item**,
- another **combo** (any depth; a cycle is refused),
- an **open slot**: "any item from this category", to be chosen when the
  outfit is worn.

The layer of a member defaults to the default layer of the item's
category, and for a nested combo to the layer most of its items are in. It
can be set per member. A nested combo may be put into a single layer as a
whole, or keep the layers of its own members. The editor makes a layer
when something is dropped between two others, and shows none that nothing
is in.

### The picture

An outfit is shown as one picture of its items. Each member may carry a
placement (position, scale, rotation, order). A nested combo keeps the
arrangement of its own members and is placed as a block.

- **Without placements the picture arranges itself,** by layer and by an
  optional `body_zone` of the category (head, top, bottom, feet, whole,
  hand, other). The automatic arrangement must look acceptable for the
  seed categories without any manual work.
- **Dragging a member sets its placement** for that outfit only.
- **Layers decide what is in front,** also for what was dragged. The order
  of a placement only counts within a layer (decision 0016).
- **Layers can be switched on and off** in the view: the same outfit with
  and without the outerwear.

### Wear events

A wear event has a date, an optional time, an optional outfit it started
from, a note, an optional rating (1 to 5), an optional occasion (free
text, with suggestions), and **the list of items actually worn, each with
its layer**. That list is the truth: wear counts come from it and nothing
else.

Wearing an outfit means: take the outfit, fill its open slots, optionally
swap or add or leave out members ("today with other underwear"), and store
the resulting items. The outfit is not changed and no new outfit is made.

A wear event has a `status`: `planned` or `worn`. Planned events are the
calendar's future; they don't count until they are marked worn, and can be
changed freely.

Every wear event records who logged it.

### Care events

A care event has an item (or several, sharing one event), a kind, a date
and a note. A kind that resets the wear counter sets `wears_since_care` to
zero. Logging care for an item in the state `in_care` offers to set it
back to `active`, and so it does for `wearing`.

### Packing lists

A packing list has a name, optional dates, and members: items and combos,
each with a `packed` mark.

### Statistics

For a wardrobe and a period: most and least worn items, items not worn for
a given time, cost per wear, wears by category and by layer, care counts.
Statistics follow the visibility rules exactly as lists do.

## 9. Sharing

### Grants

A grant gives a **grantee** (a Nextcloud user or group) a **permission**
(`view` or `edit`) on a **scope** of someone's wardrobe:

| Scope | Covers |
|---|---|
| `wardrobe` | everything in it |
| `category` | the items in a category and its subcategories |
| `item` | one item |

**The first version implements the `wardrobe` scope only.** The schema,
the API shapes and the access check are built for all three, and the
other two are refused with a clear error until they are implemented. No
code may assume that a grant covers a whole wardrobe.

What the administrator restricts for sharing in Nextcloud holds for
grants, too (decision 0013).

Only the owner makes and removes grants. `edit` allows everything the
owner can do with the covered things except granting, exporting and
deleting the wardrobe.

### What a grantee sees

By default, shared things are **marked**: they carry their owner, appear
under "Shared with you", and can be filtered out of every list.

A grantee can set **`merged`** on a grant they received. Merged things
appear among the grantee's own, in every view, without a mark. This is the
grantee's choice alone, is off by default, and the owner can't see it.

### Across wardrobes

- A combo belongs to the wardrobe it was made in, and may contain any item
  its author can see, from any wardrobe.
- **A combo is visible to someone only if they may see the combo's
  wardrobe and every item in it,** at any depth. Otherwise it doesn't
  exist for them: not in lists, not by id, not in counts.
- **The owner of the combo's wardrobe always sees the combo.** An item in
  it that they can no longer see is a gap: that something is missing, and
  where, but nothing of the item. The gap can be kept, removed or
  replaced, and is the item again when they can see it again.
- **Who may see an item may wear it.** The event is in the wearer's
  wardrobe, and counts for the item as every wear does: how often and when
  it was last worn, and whether care is due, is the same for everyone who
  sees the item, so that they know whether they can wear it themselves.
  They may log care for it too, and change or delete the care they
  logged, but not what others did.
- **Who may only look borrows, who may edit co-owns.** Of wearing and care,
  who may only look sees what they logged themselves; what others did
  shows only in the numbers of the item. Who may edit sees all of it, and
  who it was (decision 0014).
- **A wear event is shown per item.** Someone who may edit the wardrobe of
  an item, but not see the event as a whole, sees that the item was worn,
  when, and by whom.
  They see the outfit only if that outfit is visible to them, and the
  other items of the event only as far as each is visible to them. That an
  item is planned to be worn is shown in the same way, but only to the
  item's owner.
- An item is moved to another wardrobe by its owner, to a wardrobe they
  can edit. Its photos move with it, into the new owner's files, and its
  history stays attached.

### The wall

These rules are the part of the app that must not fail. They are
implemented once, in a single service that every query goes through, and
tested as a matrix: for each kind of entity and each way of reaching it
(list, by id, search, count, statistics, photo, thumbnail, change feed,
export, error message), a user without access gets exactly what they would
get if the thing didn't exist. "Not found" and "not allowed" are the same
answer.

A change to that service needs a test that shows the wall still holds.

## 10. The API

- Under `/apps/wardrobe/api/v1/`. JSON. Authenticated as Nextcloud does:
  the session for the web UI, an app password for everything else.
- **`api/openapi.yaml` is the contract.** It is written before or with
  the code, never after. The tests check every response of the API tests
  against it. A change to the contract is a deliberate change, and
  `api/CHANGELOG.md` says what changed for clients.
- Within `v1`, changes only add: new paths, new optional fields. Clients
  ignore fields they don't know.
- Errors are JSON with a stable `code`, a human-readable `message` (never
  containing the content of an item) and, for validation, the fields.
- Lists are paged with a cursor. Filters and sorting are given in the
  query; the item list filters by category (with subcategories), state,
  tag, colour, brand, storage place, attribute value, unresolved
  condition, `care_due`, owner, and free text.
- Writes are idempotent: `PUT` by id creates or replaces, with `If-Match`
  for replacing. A stale `If-Match` is answered with the current state, so
  the client can merge and try again.

### The change feed

`GET /changes?since=<cursor>` returns what changed for this user since the
cursor: entities created or changed, and ids deleted, in the order of a
server-wide sequence, with the next cursor.

- It covers everything the user may see, across wardrobes.
- When what the user may see changes (a grant made, removed or changed),
  the feed answers `reset`: the client throws away what it has from that
  wardrobe and fetches it again. Nothing is ever sent that the user may
  no longer see.
- Deletions are kept as tombstones long enough for a phone that was off
  for some months, and a cursor older than that also gets `reset`.

## 11. Export and import

- **Export** streams one archive of the user's own wardrobe: a
  `wardrobe.json` with every entity and the schema version, and every
  photo file (original, mask, accepted pretty image; cut-outs can be made
  again). The format is documented in `docs/export-format.md` and
  versioned.
- **Import** reads such an archive into the user's wardrobe: into an empty
  one as it is, into one with content by id (existing ids are skipped or
  replaced, as the user chose). An export of an older format version is
  still read.
- Grants are not exported. Things shared with the user are not exported.

## 12. The web UI

Built with Nextcloud's own components, so it looks and behaves like the
rest of Nextcloud, in light and dark, and with a keyboard.

- **Adding an item** starts from a photo and asks for little: the photo,
  the category, a name and a brand, of which only the category is
  required. Everything else is in "Edit".
- **Items:** a grid of pictures with the filters of §10, a list view,
  selection of several for a change in bulk; an item page with its photos,
  fields, attributes, history (wears, care, states, conditions) and the
  outfits it is in.
- **Photos:** upload, order, role; the mask editor (the original dimmed
  where hidden, a brush to hide and show, undo); the prettifier with its
  attempts side by side with the original.
- **Outfits:** the list as pictures; the outfit view with its layers
  switched on and off; the editor, which shows the picture while it is
  being made: items are chosen by their pictures, put into layers, which
  are added on demand, and dragged; "wear this", with slots and swaps.
- **Calendar:** worn and planned, by month and week.
- **Categories and the other lists:** the tree with its attributes,
  storage places and kinds of care.
- **Packing lists** and **statistics.**
- **Sharing:** the grants made and received, the `merged` switch.
- **Settings:** the folder for photos, export and import; for the
  administrator, the prettifier.

Finding an item on any background is not part of the web UI at first: a
photo uploaded there starts without a mask, and gets one by hand or, on a
plain background, with one click (§6).

## 13. Not in the first version

Listed so that nobody builds them by the way, and so that the model
doesn't rule them out:

- grants on a category or an item (schema and checks are ready, §9);
- subject detection on the server or in the browser (planned since, as
  milestones 15 and 18);
- suggestions of outfits, by weather or otherwise;
- reading a shop page or a barcode to fill in an item;
- public links;
- federated sharing with other Nextcloud servers.

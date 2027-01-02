<!--
SPDX-FileCopyrightText: Copyright 2026  Heinz Wiesinger, Amsterdam, The Netherlands
SPDX-License-Identifier: AGPL-3.0-or-later
-->

# Changes to the contract

What changed in `openapi.yaml`, for those who write clients. Newest first.
Within `v1`, changes only add.

## Unreleased

- The colours of a photo can be corrected with something white in it:
  `PUT /photos/{id}/white` takes the colour it has in the original,
  `DELETE` takes the correction away, and a photo has the new member
  `white`. The server applies it to the cut-out and, for a photo without
  one, to what `/photos/{id}/displayed` answers; the original stays as it
  was taken. `docs/item-pictures.md` has the formula and
  `fixtures/white.json` examples, for clients that show it before it is
  stored.
- An item's `photo` has the new member `has_pretty`. A photo that is
  displayed with its cut-out is drawn on white with a soft shadow;
  `docs/item-pictures.md` has the numbers.
- Where files of photos are read or written the answer may be 423
  `files_locked`: something else is at the same files, and the same request
  works a little later. So for import and export, the files of a photo,
  accepting a pretty image and moving an item. Before, writing answered with
  an error 500, and reading as if the file weren't there (404, or 409
  `no_original` for a mask) or with 507 `storage_failed`. An import whose files can't be
  stored answers 507 `storage_failed`, where it said 422.
- The picture of an outfit: layers decide what is in front, always, also
  between the pieces of a nested combo. The `z` of a placement only orders
  what is in the same layer; before, it put a member in front of
  everything. Within a layer, a member without a placement is drawn by its
  place in the list, where members that are `missing` count, too. No shape
  changed. `docs/outfit-layout.md` has a new
  rule 7 and a simpler rule 1,
  `fixtures/layout/07-placement.json` another output, and
  `11-between.json` and `12-gap.json` are new. Who drags a piece for the
  first time starts from the size it is drawn at, not from `scale` 1.
- `fixtures/combo-items.json`: examples of how `GET /combos/{id}/items`
  takes a combo apart, for clients that show a combo which isn't stored
  yet. Nothing of `openapi.yaml` changed.
- Items have a new state, `wearing`: out of the closet, worn and not in
  need of care yet. A client that knows the states has to learn it. The
  web UI now calls `active` "In my closet" and `stored` "In long-term
  storage"; their names in the API stay.
- A `PUT /wear-events/{id}` that says an item is worn today sets its state
  to `wearing`, if it was `active` or `stored` and the user may edit its
  wardrobe. The item's `state_since` and the history of its states follow.
- Who may only look at a wardrobe (`permission: view`) no longer gets the
  wear events and care events others logged, nor their occasions as
  suggestions. The numbers of the items stay. Who may edit gets them as
  before. No shape changed; every cursor of `/changes` answers `reset`
  once.
- `PUT /grants/{id}` answers 403 with the code `sharing_restricted` when
  the administrator doesn't allow the sharing. `message` says why, in the
  user's language, and is meant to be shown.
- Items have `wears_before_care`: after how many wears they want care, if
  it isn't what their category says. `care_due` follows it, so a client
  that works out `care_due` itself has to look there first. A `PUT`
  without it leaves it as it is. (After `contract-1`.)
- `mine` on `GET /packing-lists` and `GET /statistics`, as on the lists
  of items, combos and wear events: only what is in the user's own
  wardrobe and in the wardrobes they merged.
- Packing lists: `/packing-lists` and `/packing-lists/{id}`, with
  `name`, `from`, `to`, `note` and `members` (items and combos of the
  list's own wardrobe, each with `packed`). The change feed has the
  kind `packing_list`; an export has the list `packing_lists`, and an
  import reads it.
- Statistics: `GET /statistics` with `wardrobe`, `from`, `to`, `today`,
  `not_worn_for` and `limit`: totals, the most and least worn items,
  items not worn for a time, cost per wear, wears by category and by
  layer, and care by kind.
- The prettifier: `/prettifier` (whether it is set up, and what is left
  of this month's limit), `/pretty-attempts` and `/pretty-attempts/{id}`
  with `/accept` and `/image`, and for administrators
  `/admin/prettifier`. A photo has `has_pretty` and `pretty_stale`, the
  file `pretty` (`GET` and `DELETE /photos/{id}/pretty`), and
  `DELETE /photos/{id}/pretty/stale`; its `displayed` can now be
  `pretty`. New error codes: `prettifier_not_configured`, `no_cutout`,
  `prettifier_limit_reached` (with `limit` and `used`),
  `attempt_not_done`. `capabilities.prettifier` is now true where it is
  set up, and carries `attempts_left`.
- An item's `photo` says `has_mask`: a picture that puts items on top of
  each other draws `/photos/{id}/cutout` then, not `displayed`, which
  may be a pretty image with a background.
- `fixtures/layout/`: examples of how the picture of an outfit arranges
  members without a `placement` (`docs/outfit-layout.md`), for clients
  that draw it. Nothing of `openapi.yaml` changed.
- The files of a photo (`GET /photos/{id}/original`, `mask`, `cutout`,
  `displayed`) are served to a browser session without the request
  token, so that an image element can load them. (After `contract-1`.)
- `/changes`: the change feed, with `cursor`, `has_more` and `reset`.
- `GET /export` and `POST /import` for an archive of one's own wardrobe
  (`docs/export-format.md`).
- A combo's `etag` changes when a combo nested in it changes.
- Wear events: `/wear-events` and `/wear-events/{id}`, with the `items`
  that were worn and their layers, a `status` (`planned` or `worn`) and
  the `outfit` they started from. An event is shown per item: a user who
  may see only an item of it gets it with `partial` set. Who may see an
  item may log wearing it.
- Care events: `/care-events` and `/care-events/{id}`. Who may see an
  item may log care for it, and change what they logged.
- Items carry `wear_count`, `last_worn`, `wears_since_care`, `care_due`
  and `cost_per_wear`; the list takes `care_due` and sorts by
  `wear_count` and `last_worn`. An item's `etag` changes when they do.
- `POST /items/{id}/move` moves an item of one's own to another wardrobe.
- `/suggestions` takes `field=occasion`.
- Combos: `/combos` and `/combos/{id}` with their `members` (items,
  combos, open slots), and `/combos/{id}/items` for the flattened list
  with layers. A member may be of another wardrobe (`item_wardrobe`,
  `combo_wardrobe`). A combo of someone else exists for a user only if they
  may see everything in it. In a combo of their own, what they may not
  see (any more) is a member that is `missing`. A combo holds at most 1000 items and slots, counted
  through the combos in it: more is refused when it is written, and
  `combo_too_large` (409) for the flattened list if a combo in it grew.
- Items: `/items` and `/items/{id}`, with the filters and `sort` of the
  list, `/items/{id}/states` for the history of the state, and
  `/suggestions` for earlier values of a field. The list is one list
  across the wardrobes a user may see.
- An item's `attributes` are checked against its category; what doesn't
  fit any more comes back as `orphaned` and stays until a `PUT` carries
  `orphaned` without it.
- Conditions: `/conditions` and `/conditions/{id}`.
- Photos: `/photos` and `/photos/{id}` for the record; `PUT
  /photos/{id}/original` and `PUT`/`DELETE /photos/{id}/mask` for the
  files; `GET /photos/{id}/original`, `/mask`, `/cutout` and `/displayed`
  for the images, with `?size=` for a thumbnail and `?v=` (the photo's
  `version`) to make the answer cacheable for ever.
- The mask has the `width` and `height` of the photo, which are those of
  the image as it is looked at, after the orientation in its metadata.
- `/settings` with `photo_folder`.
- Errors may carry `width` and `height` (with `mask_size_mismatch`).
- The user-defined lists: `/layers`, `/storage-places`, `/care-kinds`,
  `/categories` and `/attributes`, each with `GET` (list), and `GET`,
  `PUT` and `DELETE` by id. An entity carries its `wardrobe`; a body may
  name the `wardrobe` to make it in, a list can be narrowed with
  `?wardrobe=`, and a by-id request can say which one it means the same
  way.
- `PUT` replaces: members that are left out are null or their default
  (but `position`, which stays). Members a body has beyond those of the
  input are ignored, so an entity can be sent back as it was read.
- Deleting what is in use is 409 `in_use` with `count`.
- A new wardrobe starts with layers, kinds of care, categories and
  attribute definitions, in the language of its owner. They are ordinary
  entities.
- Wardrobes: `GET /wardrobe` (made on first use), `DELETE /wardrobe`,
  `GET /wardrobes`, `GET /wardrobes/{id}`.
- Grants: `/grants` and `/grants/{id}` for the owner; `/received-grants`
  and `/received-grants/{wardrobe}/{id}` for the grantee, with `PATCH` for
  `merged`. The scopes `category` and `item` are refused with
  `scope_not_implemented`.
- Ids are unique within a wardrobe: key what you store by wardrobe and id.
- Lists are `{items, next_cursor}` with the parameters `limit` and
  `cursor`.
- Writes: `PUT` answers 201 or 200; `If-Match` and `If-None-Match: *` are
  honoured, and a failed one is 412 `etag_mismatch` with `current`.
- Errors: 400 `bad_request`, 403 `forbidden`, 409 with its own code, 422
  `validation_failed` with `fields`.
- Every request of a client other than the web UI carries the header
  `OCS-APIRequest: true`; without it the answer is 412
  (`precondition_failed`).
- The 401 for wrong credentials comes from the Nextcloud server itself and
  has no `code`.
- The skeleton: `GET /capabilities`, the error shape, the id type.

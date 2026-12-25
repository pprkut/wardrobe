<!--
SPDX-FileCopyrightText: Copyright 2026  Heinz Wiesinger, Amsterdam, The Netherlands
SPDX-License-Identifier: AGPL-3.0-or-later
-->

# Changes to the contract

What changed in `openapi.yaml`, for those who write clients. Newest first.
Within `v1`, changes only add.

## Unreleased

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

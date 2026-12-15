<!--
SPDX-FileCopyrightText: Copyright 2026  Heinz Wiesinger, Amsterdam, The Netherlands
SPDX-License-Identifier: AGPL-3.0-or-later
-->

# Changes to the contract

What changed in `openapi.yaml`, for those who write clients. Newest first.
Within `v1`, changes only add.

## Unreleased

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

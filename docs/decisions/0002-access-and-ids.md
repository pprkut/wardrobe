<!--
SPDX-FileCopyrightText: Copyright 2026  Heinz Wiesinger, Amsterdam, The Netherlands
SPDX-License-Identifier: AGPL-3.0-or-later
-->

# 0002: The access check, and ids that are unique within a wardrobe

Milestone 1, December 2026.

## Context

The specification wants one service that decides visibility, for three
scopes of grants of which one is implemented, and a wall: a user without
access gets exactly what they would get if a thing didn't exist. Ids are
UUIDs made by clients, and `PUT` with a new id creates.

## Decisions

### The Viewer

`AccessService` answers one question, "who is asking, and what applies to
them", with a `Viewer`: the user's own wardrobe and every grant made to
them or to a group they are in, loaded once per request and never cached
between requests. That is what makes a removed grant and a left group
take effect with the next request.

The rules are in `Viewer` and its companions, which have no database and
are unit-tested as they are. Services build their queries from what the
`Viewer` says (`wardrobeIds()`, `wardrobe()`), and no service reads the
grants table to decide access.

### Scopes that are not implemented cover nothing

All three scopes are in the schema (`scope`, `scope_ref`), in the contract
and in `Scope`. Making a grant of the scope `category` or `item` is
refused with `scope_not_implemented` (422). If such a row existed anyway,
it would open nothing: `Viewer` makes a wardrobe visible as a whole only
for the scope `wardrobe`, and keeps the others in `grants()` for the
checks of items to come. So the code never assumes that a grant covers a
whole wardrobe, and the day the narrower scopes are implemented, the
change is in `Viewer` and in the item checks, not spread over the
services.

### The stronger grant counts; one `merged` is enough

Several grants can apply to one user for one wardrobe (to them, and to
groups). The permission is the strongest of them. `merged` is kept per
grant and user (`wdr_grant_prefs`), and a wardrobe is merged for a user if
they merged any of the grants that cover it. The owner never reads that
table's content: their view of a grant, including its `etag`, doesn't
change when a grantee chooses.

### Ids are unique within a wardrobe, not on the server

With ids unique on the server, a `PUT` with an id that someone else
already used would have to be refused, and the refusal would tell an
outsider that the id exists; someone who once had access knows such ids.
So the unique key of every entity is (wardrobe, id).

- A write with an id creates or replaces in the wardrobe the write is
  for. An outsider who uses an id of someone else gets an entity of their
  own (`WallTest::testAnOutsiderCanUseAnIdOfTheOwnerForSomethingOfTheirOwn`).
- Every entity in the API names its `wardrobe`. **A client keys what it
  stores by wardrobe and id.** Honest clients never collide (UUIDs), so
  this only matters against someone who copies ids on purpose.
- Where a path names an entity by id alone and more than one visible
  entity has it, the viewer's own wardrobe wins, then the others in a
  fixed order. Received grants, where there is no "own", are addressed
  by wardrobe and id: `/received-grants/{wardrobe}/{id}`.
- The wardrobe's own id is made by the server and is unique.

### Writes: `If-Match` is optional, and the same again is no change

`PUT` creates (201) or replaces (200). `If-Match` makes the replace
conditional and `If-None-Match: *` the create; a failed condition is 412
`etag_mismatch` with `current`, the entity as it is, so the client can
merge. Without a condition the last write wins: an offline client that
retries a create must not be refused because its first try arrived.
Sending what is already there changes nothing, not even the `etag`.

### The log of changes starts now

`wdr_changes` and `ChangeLog` exist from this milestone, and every
service that writes records there, so that the change feed of milestone 6
has the history of everything made before it. One row per entity: its
last change or its tombstone.

### Deleting the wardrobe

"Deleting the wardrobe" is named in §9 as something only the owner does.
`DELETE /wardrobe` does it, with every grant on it; the next request
makes a new one. The API tests reset their users with it, so they need
no path into the database. Deleting a Nextcloud user deletes their
wardrobe and the grants to them; deleting a group deletes the grants to
it.

## Consequences

- Tables of entities have a unique index on (`wardrobe_id`, `uuid`) and
  are listed in `Tables::OF_A_WARDROBE`, which the deletion of a wardrobe
  walks.
- The Android app keys its local store by wardrobe and id.
- An existence check that a grantee exists (`There is no such user.`)
  tells the owner which user ids exist. Nextcloud's own sharing does the
  same for logged-in users.

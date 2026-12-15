<!--
SPDX-FileCopyrightText: Copyright 2026  Heinz Wiesinger, Amsterdam, The Netherlands
SPDX-License-Identifier: AGPL-3.0-or-later
-->

# 0003. The user-defined lists and the seed

Milestone 2, December 2026.

## Context

`docs/spec.md` §4 names five lists a user defines: categories, attribute
definitions, layers, storage places and kinds of care. It gives their
members and three rules (no cycles, no deleting what is in use, typed
attributes), and leaves the rest open.

## Decisions

### One service for the five kinds

All five belong to one wardrobe and are seen by whoever may see that
wardrobe. `EntityService` holds what they share: the list, the lookup by
id through the `Viewer` (decision 0002), `PUT` with its conditions,
deleting with the check for uses, the log of changes. A kind adds its
table, its validation and how a row is shown. The alternative, five
services written out, would have been five places to get the access check
right; this way a new kind can't forget it.

What refers to what is data too: `Tables::USED_BY` lists, per table, the
columns of other tables that point at it. A later milestone adds a line
there and the check for uses covers it.

### What "in use" means

The specification refuses deleting a category that items use and a layer
in use. Beyond that:

- A category with subcategories can't be deleted, and a storage place
  with places below it can't either. The alternatives were to delete the
  subtree (too much to lose by one request) or to move the children up
  (a surprise). The user empties it first.
- A kind of care that care events use can't be deleted (from milestone 5).
- Deleting a category deletes its attribute definitions: they have no
  meaning without it. Values that items hold for them become orphaned
  (§4), as for any deleted definition.

The answer is 409 `in_use` with `count`, the number of uses of all kinds
together.

### `PUT` replaces, but keeps the position

A member that a body leaves out is null or its default. The exception is
`position`: without it a new entity goes after the last, and an existing
one stays where it is, so that a client that doesn't order things can't
shuffle them. Members beyond those of the input (`etag`, `created_at`)
are ignored, so an entity can be sent back as it was read.

### Options are `{value, label}`

A choice stores the `value` of an option in the item, and shows the
`label`. With plain strings, renaming an option would orphan every value
or need a rewrite of all items. The value is restricted to lower-case
letters, digits, hyphens and underscores, so it is safe in a query.

### A category has a body zone

The picture of an outfit (§6) has to know roughly where a thing is worn.
`AGENTS.md` forbids naming a category in code, so the knowledge is a
member of the category: `body_zone`, one of `head`, `top`, `bottom`,
`feet`, `whole`, `hand`, `other`, or null. This is an addition to §4; the
seed sets it, and a user can set it for their own categories. Nothing is
inherited from the parent: the layout falls back to the nearest ancestor
that has one when it needs to (milestone 8).

### Units

A `measurement` has one of `mm`, `cm`, `m`, `in`, `g`, `kg`, `oz`, `lb`.
Values are stored as given and never converted; a `number` may have any
short unit, which is only shown. The key and the type of a definition
can't be changed, because the values of items are stored by key and
validated by type.

### The seed is code that is data

`lib/Seed/SeedData.php` is the only place that names a category, a layer
or a kind of care. It is PHP and not JSON so that Nextcloud's l10n tools
find the names: a wardrobe is seeded in the language of its owner, in the
transaction that makes it, and never again. Afterwards the entities are
the user's, with ids made at seeding; nothing marks them as seeded, and
the app never looks for one of them.

## Consequences

- A wardrobe costs about a hundred rows when it is made. The API tests
  make several per test and take three times as long as before (70 s
  for 98 tests).
- A change of the seed reaches only new wardrobes.
- The seeded names are in the language the owner had on their first
  request.

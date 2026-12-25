<!--
SPDX-FileCopyrightText: Copyright 2026  Heinz Wiesinger, Amsterdam, The Netherlands
SPDX-License-Identifier: AGPL-3.0-or-later
-->

# 0005. Combos

Milestone 4, December 2026.

## Context

`docs/spec.md` §8 describes combos, §9 what exists for whom when a combo
holds items of several wardrobes. Open were the shape of members in the
API, layers across wardrobes, and what happens to a combo when an item
in it is deleted, retired or no longer visible.

## Decisions

### Members are part of the combo

A combo is sent and returned with its `members`, in order, and a `PUT`
replaces them all. A member has an id made by the client, so that a
placement stays with its member and the flattened list can say by which
members an item was reached (`path`). Members are not entities of their
own: they have no `etag`, and the change feed tells the combo.

A member refers to an item or a combo by id and, where the id alone is
not enough, by wardrobe (`item_wardrobe`, `combo_wardrobe`), because ids
are unique within a wardrobe only (decision 0002).

### What exists for whom

`ComboService::visibility()` computes, once per request, which combos
exist for the viewer: those in a wardrobe they may see whose items they
may all see (`Viewer::item()`), whose slots name a category they may see
and whose nested combos exist for them too. The list, the lookup by id,
the flattened list, the filter by item, and the check of a member that
names a combo all go through it.

The rule has no exception for the author or the owner. If alice builds
an outfit with an item of carol's and carol removes her grant, the
outfit doesn't exist for alice until she can see the item again. Showing
it with a gap would tell her that the item is still there; showing it
without the item would change what the outfit is. The outfit is not
deleted, and comes back with the item.

One thing can't be hidden: an id is taken once per wardrobe. Someone who
may edit a wardrobe and uses the id of a combo there that is hidden from
them gets 403 instead of a new combo. To try that they need the id,
which they only have if they saw the combo before. It is listed under
"Open" in `progress.md`.

### Layers and categories are the combo's wardrobe's

A member's `layer` and a slot's `category` must be of the combo's own
wardrobe. Otherwise a layer or a category of carol's would be "in use"
by a combo of alice's, and carol could not delete it, or would learn
from the refusal that someone built on it.

Without a `layer`, an item is worn in the default layer of its category,
which for an item of another wardrobe is a layer of that wardrobe. The
flattened list therefore returns a layer with its wardrobe, name and
position, not only its id: a client groups by position.

A nested combo keeps the layers of its members (`keep_layers`, the
default), or is put as a block into `layer`, or without one into the
layer most of its items are in (of several, the innermost). A block
stays a block when the combo around it is nested again.

### A combo holds at most 1000 things

Counted through the combos in it, one that is nested twice counted twice.
Without a limit, combos that each hold the one before twice double the
work with every level: 22 of them kept the list busy for 5 seconds, 30
would for 20 minutes, for everybody the wardrobe is shared with. The items
of a combo are now worked out once per request, however often it is
nested, and the flattened list, which has an entry for every way to an
item, needs the limit.

A combo above the limit is refused when it is written. One that grows
because a combo in it does is not: it may be in a wardrobe the writer
knows nothing of. It stays in the lists, and its flattened list answers
409 `combo_too_large`.

### When an item goes

- **Deleted:** the item leaves every combo it is in, in any wardrobe,
  and those combos change. Refusing would let alice's outfit keep carol
  from deleting her own item, and tell carol about the outfit.
- **Retired:** the item stays. The combo says how many of its items are
  retired (`unavailable_items`), the flattened list gives each item's
  state, and the combo's `etag` changes when the state of an item in it
  does. The user decides what to do with the outfit.
- A combo that is deleted leaves the combos it is nested in.

### Placements

Stored as given: `x` and `y` as parts of the picture's width and height,
`scale`, `rotation` in degrees, `z`. What the picture does without them
is specified with the web UI (milestone 8, `docs/outfit-layout.md`).

## Consequences

- Visibility of combos is computed from all combos and members of the
  visible wardrobes on each request that touches combos. Milestone 10
  measures that with a large wardrobe.
- A client must be ready for an outfit to vanish and come back when
  grants change; the change feed answers `reset` for that (milestone 6).

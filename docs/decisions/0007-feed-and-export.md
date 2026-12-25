<!--
SPDX-FileCopyrightText: Copyright 2026  Heinz Wiesinger, Amsterdam, The Netherlands
SPDX-License-Identifier: AGPL-3.0-or-later
-->

# 0007. The change feed, export and import

Milestone 6, December 2026.

## Context

`docs/spec.md` §10 asks for a feed from which a client that follows it
has the same as one that fetches everything, with deletions, across
every wardrobe a user may see; §11 for an export that can be imported
again. Open were how the order of the feed is kept under concurrent
writes, what a cursor is, what happens when what a user may see changes,
how the feed deals with things that exist for some viewers of a wardrobe
and not for others (combos, decision 0005; wear events, decision 0006),
how long deletions are remembered, and what an archive holds.

## Decisions

### One row per entity, with a position given under a lock

`wdr_changes` holds one row per entity: the last time it changed, or
that it is gone. A row has no content; the feed presents the entity as
the reader may see it at the time of reading.

The order is `pos`, taken from a counter row (`wdr_counters`) that is
updated inside the writing transaction. The row lock makes writers take
their positions one after the other and holds until commit, so no change
becomes visible with a lower position than one that a reader has already
seen. An auto-increment id (what `seq` was) doesn't give that: ids are
handed out before commit. The price is that writes to different
wardrobes wait for each other for the length of a transaction; for an
app of households that is the simple and safe choice.

### The cursor follows what the user is told, and nothing else

A cursor is opaque to clients: the position of the last change the user
was *told*, a fingerprint of what they may see, and the time they were
last up to date. It is not the position of the last row looked at, and
never the counter: the first version did that, and the wall tests showed
that a user could then watch the activity of others in the numbers of
their own cursor. Rows a user is not told are looked at again on the
next read; they are few (one per entity that is hidden from them).

### `reset` instead of working out what a grant changed

The fingerprint covers the wardrobes a user sees, with permission and
`merged`. When it differs from the cursor's, the answer is `reset`: the
client drops what it has and fetches the lists again. Working out the
difference a grant makes (everything of a wardrobe appears or goes,
combos and wear events of *other* wardrobes change with it) would be a
second implementation of the access check; fetching again uses the one
there is. Grants change rarely.

The same answer is given to a cursor that was last up to date longer ago
than deletions are remembered (400 days; a daily job forgets older
ones).

### Who is told that a hidden thing is gone

An entity the reader can't see comes as `deleted`, whether it was
deleted or is hidden from them now: a client that has it removes it, and
one that doesn't ignores it. That is only right for someone who may have
seen it. A combo exists for those who see everything in it, so a row of
a combo keeps every set of other wardrobes that was ever enough to see
it (`needs`), and who never had one of those sets is told nothing: not
the id, and not that anything happened. The owner of the combo's
wardrobe always sees it, so they are always told. `ComboNeeds` states the rule of
`ComboService::visibility()` without a viewer; the wall's survey reads
the whole feed and the export, so the two can't drift apart unnoticed.

A wear event is told to the viewers of its own wardrobe by its row, and
to those who see only an item of it by a row in that item's wardrobe
that names the event's wardrobe (`home`); they get the partial event or
that it is gone for them. Of a planned event only the owner of the item
is told (decision 0006), so that row also keeps who may have seen the
event: the others learn that it is gone only if it was worn once.

### What changes in a combo because of something hidden

A combo is shown with the state of the items in it, at any depth, and its
owner may have a gap where an item was (decision 0005). When such an item
changes, the row of the combo is not touched: its owner would be told
that something happened to a thing they can't see. The change is told by
a row in the wardrobe where it happened, with the combo's wardrobe as
`home`, and that is read only by who sees both. The same goes for a
combo that is nested in one of another wardrobe. Nothing is written to
the combos above either; their `etag` is derived for each viewer from
what they see.

Deleting an item takes it out of every combo, also where it is a gap,
and that is told to the owner of the combo: their combo is another one
then.

### The archive is of one wardrobe and stands alone

`docs/export-format.md` is the format. It holds the entities as the API
gives them without what is derived, and nothing of other wardrobes:
references into them are left out, since an archive has to be readable
where those wardrobes are not. Grants are not exported.

Import goes through the same services as the API, as the importing user,
into their own wardrobe only, in one transaction. So an archive can do
nothing a series of requests couldn't, and whatever it says about
wardrobes is ignored. Into an empty wardrobe the seeded lists make way,
which is what makes "export, import, export" give the same archive; into
one with content the user chooses `skip` or `replace` per id, and
nothing is deleted.

## Consequences

- A change to who sees a combo has to keep `ComboNeeds` and
  `ComboService::visibility()` the same; the wall tests fail otherwise.
- A new kind of entity that exists only for some viewers of its
  wardrobe needs its own `needs`.
- `logged_by` of an imported event is the importer; an archive can't
  speak for other users.
- An import touches no file that was there before until its transaction
  is committed: what replaces one is written under another name first.
  The server's index of files is in the same database, so a file that is
  deleted or moved within the transaction can't be put back when it
  fails; the first version lost photos that way. What a failed import
  wrote is removed. While it runs, old and new files count to the quota.
- The contract is tagged `contract-1` after this milestone.

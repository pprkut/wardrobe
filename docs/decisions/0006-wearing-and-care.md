<!--
SPDX-FileCopyrightText: Copyright 2026  Heinz Wiesinger, Amsterdam, The Netherlands
SPDX-License-Identifier: AGPL-3.0-or-later
-->

# 0006. Wearing, care, and moving an item

Milestone 5, December 2026.

## Context

`docs/spec.md` §8 describes wear events and care events, §5 the values
derived from them, §9 how a wear event is shown across wardrobes and
that an item can be moved. Open were where an event belongs, what
exactly someone sees who may see one item of an event, who may log
wearing an item of someone else, when a wear counts as "since the last
care", and what "its history stays attached" means for each kind of
history when an item moves.

> Changed by [decision 0014](0014-borrowers-and-co-owners.md): only who
> may edit sees what others logged, and by whom.

## Decisions

### A wear event belongs to a wardrobe and is shown in two ways

A wear event is made in a wardrobe (the writer's own unless the body
names another they may edit) and holds items of any wardrobe. Two kinds
of users see it:

- **Who may see its wardrobe** sees the whole event, with those of its
  items they may see. The outfit is shown only if it exists for them
  (decision 0005).
- **Who may see only an item of it** gets the event with `partial` set:
  the items they may see, the date, the time, the status and
  `logged_by`. Note, rating, occasion, layers and outfit are null. That
  is the "worn, when, and by whom" of §9.

Both are decided in `WearService::show()`. There is no count of hidden
items in either view.

A partial event carries the id of its wardrobe, which the user can't
see otherwise. The id is opaque, the event tells that someone logged it
somewhere anyway, and clients key what they store by wardrobe and id.
The wardrobe stays nothing for the user everywhere else.

### Writing an event doesn't touch what the writer can't see

Someone who may edit the event's wardrobe but not see all of its items
sends back the items they see. The others stay in the event, in their
place, and so does an outfit that is hidden from the writer. Otherwise
editing a note would silently take wears away from items of a third
user.

### Who may see an item may log wearing it

A wear of something borrowed is the wearer's event, in their wardrobe, and
counts for the item too: `wear_count` and `cost_per_wear` are about the
item's life, and `last_worn` and `care_due` tell the next one who wants to
wear it whether they can.

At first this needed the permission to edit the item's wardrobe, because a
wear changes what its owner sees of the item. The maintainer decided in the
review that borrowing without that permission is an ordinary case. A viewer
can so change the counters of an item, and nothing else of it.

The same goes for care: who borrows a shirt and washes it before giving it
back logs that, or it would stay due for the next one. A care event is of
the item's wardrobe, so this is the one thing someone makes in a wardrobe
they may only see (`CareService::needWrite()`). They may change and delete
what they logged themselves; for the rest it needs the permission to edit.

### Plans are shown to the owner of the item only

That an item was worn, when and by whom is told to everyone who may see
it: an owner who reads "last worn two weeks ago" wants to know by whom, if
it wasn't them. A planned event is partial only for the owner of the item,
who may want to know that something of theirs is planned to be worn, and
by whom. To others who see the item it would tell what someone is going to
do on a day, which §9 doesn't promise them.

### Layers of an event are of the event's wardrobe

As for combos (decision 0005), so that a layer in use is one that its
own wardrobe uses, and deleting it is refused for a reason its owner can
see. An item of the event's wardrobe gets the default layer of its
category when the entry names none; an item of another wardrobe has no
layer unless the entry names one.

A client that wears an outfit takes `/combos/{id}/items` and sends the
layers that are of the event's wardrobe. The layers of borrowed items
come from another wardrobe there and are left out.

### Wearing an outfit is done by the client

The client flattens the outfit, fills the slots, swaps what it likes and
sends the resulting items with `outfit` as where they came from. The
server stores the items and never looks at the outfit again: the list of
items is the truth. An item twice in a body is refused.

### What counts

- `wear_count` and `last_worn` count every event with the status `worn`
  that holds the item, in whoever's wardrobe it was logged. So the
  values are the same for everyone who sees the item, and an item has
  one `etag`.
- `wears_since_care` counts the wears after the last care of a kind that
  resets the counter: those on a later day, and those of the same day
  that were said to have been worn after the care was logged (the event
  remembers when it became `worn`). A day has no order of its own, and
  both orders happen: worn and then washed in the evening, washed and
  then worn.
- `care_due` uses the item's own `wears_before_care`, and without one that
  of its category; nothing is inherited from the categories above, as the
  seed says. First only the category had one, but how often something is
  cleaned depends on what it is made of, too: a jumper of wool is worn
  longer than one of cotton. The materials themselves would be a poor
  rule, as they are free text with percentages.
- `cost_per_wear` is the price divided by `wear_count`, rounded to whole
  minor units, in the currency of the purchase.
- An item's `etag` changes when one of these does, so that the change
  feed tells clients to fetch it again.

A `worn` event needs an item; a `planned` one may be empty. An item in
the state `wanted` can be planned, not worn.

### A care event is of one wardrobe

Its items and its kind are of the wardrobe it is in, which is that of
its items. Who may see the item logs care there. Setting an item
back from `in_care` to `active` is an ordinary write of the item; the
care event has no side effect.

### Moving an item

`POST /items/{id}/move` with the wardrobe and the category the item
gets there. It is not a `PUT` because ids are unique within a wardrobe:
a `PUT` with another `wardrobe` makes a second item. Sent again after
it was done, it answers with the item where it is, so it can be
repeated.

- The files of the photos are copied into the new owner's files first,
  then the database changes in one transaction, then the old files are
  deleted. If the transaction fails the copies are deleted. A file that
  is gone already doesn't stop the move; one that is there and can't be
  read (it is locked, its storage is away) does, or it would be lost.
- States, conditions and photos change their wardrobe.
- Wear events stay in their wardrobe and go on referring to the item.
  The former owner sees it in them only while they may see it.
- Care events come along: an event for this item alone moves, one it
  shared with other items is split. The kind of care is the one of the
  same name in the new wardrobe, made there if there is none.
- Combos keep the item as a member; whether they exist for someone
  follows decision 0005.
- Attribute values that don't fit the new category become `orphaned`,
  as when the category changes (decision 0004).

## Consequences

- The change feed (milestone 6) has to tell a user about partial
  events: they are in wardrobes the user can't see, so the feed can't
  go by wardrobe alone for wear events.
- Statistics (milestone 10) count from `wdr_wear_items`, which carries
  the date and whether the event was worn.

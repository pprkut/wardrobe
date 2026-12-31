<!--
SPDX-FileCopyrightText: Copyright 2026  Heinz Wiesinger, Amsterdam, The Netherlands
SPDX-License-Identifier: AGPL-3.0-or-later
-->

# 0015. Where an item is: in the closet, worn, or in storage

After the milestones, December 2026. Built in milestone 12.

## Context

The states `active` ("In use") and `stored` ("Stored") didn't say what the
maintainer wanted to know. "In use" reads as "being worn, or worn and not
due for care yet", "Stored" as put away for long. What was missing is the
ordinary case, an item that hangs in the closet.

## Decisions

### One new state, two new names

- `wearing`, "Wearing": out of the closet, worn and not in need of care
  yet.
- `active` is shown as "In my closet", the state an item starts in.
- `stored` is shown as "In long-term storage".

The two old values keep their names in the API: within `v1` changes only
add, and exports hold them. A client that knows the states has to learn
the new one.

### A wear logged for today puts the item in "Wearing"

The maintainer's rule: today only. A plan for the future doesn't do it,
nor does a wear logged for a day that is past, as neither says where the
item is now. In detail:

- It happens when an item becomes worn today: an event is stored as
  `worn` with today's date and holds an item it didn't hold as worn today
  before. So marking a plan for today as worn does it, and correcting the
  note of an event doesn't do it again.
- Only from `active` and `stored`. An item that is in care, at repair,
  lent, wanted or retired got that state from someone on purpose.
- Only for who may edit the item's wardrobe. Who may only look can wear
  an item, which counts for it, and changes nothing else of it (decisions
  0006 and 0014).
- The change is recorded in the item's history, as every change of state.

### The server does it, in the user's time zone

So every client gets the same, without a second write that can fail by
itself. "Today" is the day in the time zone Nextcloud has for the user
(`IDateTimeZone`), or the server's default without one. In UTC, a wear
logged shortly after midnight would be one of tomorrow or yesterday.

A phone that was offline and sends a wear a day later doesn't change the
state: by then it is a wear of the past.

### The way back is by hand

Nothing puts an item back into the closet by itself. The app can't know,
and care keeps having no side effects (decision 0006). Putting back is one
click on the item, and one for several; logging care offers it, as it does
for `in_care`. Deleting a wear doesn't change the state either: it may have
been changed for another reason since.

## Consequences

- An item worn often has many entries in its history of states.
- The flattened list of a combo has the new state of its items. The combo
  itself doesn't change: it only says which items can't be worn any more.
- An older version of the app can't import an export that holds `wearing`.
  No version was released before it.

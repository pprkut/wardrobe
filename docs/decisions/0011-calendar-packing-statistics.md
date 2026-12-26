<!--
SPDX-FileCopyrightText: Copyright 2026  Heinz Wiesinger, Amsterdam, The Netherlands
SPDX-License-Identifier: AGPL-3.0-or-later
-->

# 0011: The calendar, packing lists and statistics

Milestone 10. The specification gives each of the three a few lines
(§8, §12); this is what was decided where it says nothing.

## The calendar is a view, not an entity

Wear events have had a date, a `status` (`planned` or `worn`) and the
filters `from`, `to` and `status` since milestone 5. The calendar adds
nothing to the API: the web UI asks for the events of the weeks it
shows and draws them by day. Planning is a `PUT` of an event with
`planned`, "worn" is the same event sent with `worn`, and both go
through the form that also changes an event. So the Android client can
draw a calendar from what it has synchronised, without a path of its
own.

A month is a table of whole weeks, a week a list of its days (a table
of seven columns is of little use on a narrow screen, and a list reads
well aloud). Weeks begin on the day the user's locale says. The day
and the view are in the address (`#/calendar?view=week&day=2026-12-16`),
so that going back from an event returns to where one was.

A new entry for a day after today starts as `planned`, any other as
`worn`; the form's status says which, and can be changed.

## Packing lists hold things of their own wardrobe

A combo may hold items of any wardrobe its author sees, and pays for
it: it exists only for those who see everything in it (decision 0005).
A packing list could have been built the same way. It is not:

- A list is about what one person takes along. Their own things, or
  the things of the wardrobe they pack for (a child's), cover that.
- A list that disappears for a grantee because one sock on it belongs
  to a third person is worse than a combo that does: the list is the
  thing being worked on together.

So `members` name items and combos **of the list's wardrobe**; one of
another wardrobe is refused like an id nobody used. A list is seen by
whoever sees its wardrobe.

One case of hidden content is left: a combo of the list's wardrobe
that holds an item of a third wardrobe doesn't exist for a grantee.
Such a member is left out of what the grantee is shown, and **kept
when they write the list**, where it was — as a wear event keeps items
its writer can't see (decision 0006). When the combo changes so that
it exists for them, the feed sends them the list again. Nothing is
written to the list for that: a reader who doesn't see all of it has an
etag of their own, and what happens to something hidden is told only to
those who see where it happened (decision 0007), as for wear events.

An item or a combo is on a list once. An item that is deleted, or
moved to another wardrobe, leaves the lists it is on, and so does a
combo that is deleted; the list's etag changes. Deleting a list
deletes nothing else.

`packed` is a member of the list, written with it (`PUT` with
`If-Match`), not a path of its own: two people ticking at the same
time get `412` and the list as it is now. If that turns out to be in
the way, a `PATCH` for one member can be added without changing what
exists.

The archive of an export gets the list `packing_lists` without a new
version of the format: a missing list was always read as an empty one.

## Statistics are counted from the items a user sees

`GET /statistics` starts from `ItemService::visibleRows()`, the same
rows `/items` lists, and counts only what hangs on those items: their
entries in wear events, and the care events of their wardrobes. There
is no query that counts first and is narrowed afterwards. What follows
from that:

- Wears are counted per item, whoever's event they were logged in, as
  an item's `wear_count` is.
- A layer belongs to the wardrobe of the event. It is named only to
  those who see that wardrobe; otherwise the wear counts under the
  last entry of `by_layer`, with `null` for the layer, together with
  wears without a layer.
- `events` is the number of wear events with at least one item the
  user sees.

The wall tests ask `/statistics` in their survey, with and without a
period; `StatisticsTest` shows the numbers of a grantee, of an owner
whose item was worn in someone else's event, and that they are what
they were once a grant is removed.

### What a period means

`from` and `to` narrow what is **counted**: wears, events, cost per
wear, the categories, the layers and care. They don't narrow which
items are looked at, and not when an item was last worn: `not_worn`
asks "what haven't I worn for 180 days", which is about today, not
about the period. So `not_worn` uses `today` and `not_worn_for`, and
ignores the period.

`today` is a parameter because a calendar date is the user's local one
(§3) and the server can't know it; without it the server's date in UTC
is used.

Cost per wear in a period is the price divided by the wears in that
period. Without a period that is the item's own `cost_per_wear`.

Which items are in which list:

| | wanted | retired |
|---|---|---|
| `totals.items`, `cost_per_wear` | no | yes |
| `most_worn` | yes (it can't have been worn) | yes |
| `least_worn`, `not_worn` | no | no |

Retired items stay in the statistics (§5), but an item that is gone is
not one to be reminded of.

### Shape

The lists of items carry the item as `/items` shows it, so that a
client can draw it without asking again; `limit` (at most 100) bounds
each of them. Everything is computed in PHP from a handful of selects, like
the list of items (decision 0004).

Measured on the test server (SQLite, PHP's built-in server), a
wardrobe of 300 items and 1000 wear events of three items each:
62 ms for `/statistics` (42 kB), 57 ms for one month of it, 135 ms
with `limit=100` (334 kB, most of it the items); `/items?limit=100`
takes 71 ms there.

## Consequences

- The web UI shows the statistics as tables, with a bar for a share.
  No charting library was added.
- Layers have no names in the web UI (decision 0008), so it neither
  shows `by_layer` nor asks for a layer when a wear is logged; what an
  outfit says about its layers is kept in the event. The API has both.
- The calendar shows the events of every wardrobe the user sees, and
  says who logged those that aren't the user's own.
- A packing list across wardrobes, if it is wanted, needs the rules of
  combos and a new record.
- Statistics per user ("what did I wear" in a wardrobe several people
  log into) are not there: `logged_by` is on the event, and a filter
  could be added.

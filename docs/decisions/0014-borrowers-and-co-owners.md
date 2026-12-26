<!--
SPDX-FileCopyrightText: Copyright 2026  Heinz Wiesinger, Amsterdam, The Netherlands
SPDX-License-Identifier: AGPL-3.0-or-later
-->

# 0014: Who may look borrows, who may edit co-owns

December 2026, after the review of the milestones.

## Context

Everyone who saw an item saw every wear and care of it, when and by whom
(decision 0006). The maintainer uses two accounts that share their
wardrobes with each other for editing, and shares with family to look at
only. The family must not learn of the second account, and did, from
`logged_by`. The suggestions for occasions gave away the events of others,
too.

What the two permissions are for, in the maintainer's words: who may only
look wants to know whether something is available, to borrow it and give it
back, washed or not. Who may edit owns the things together with the owner.

## Decision

- **Who may edit** sees everything that was logged about the items of the
  wardrobe, with who logged it.
- **Who may only look** sees what they logged themselves, and of what
  others did only what the item says: `wear_count`, `last_worn`,
  `wears_since_care`, `care_due`, `cost_per_wear`. The events of others
  don't exist for them: not in lists, not by id, not in suggestions, and
  the change feed doesn't say that there was one, or that it is gone.
- They may still log that they wore or cared for an item, and correct that.
- Plans stay as they were: through an item, only its owner sees them.

It is one method of the access check, `Viewer::history()`.

Not done: hiding `logged_by` alone, or from everyone but the owner. The
second would have hidden it from the co-owner; both would have shown that
there is someone else, by the id of a wardrobe nobody shared.

## Consequences

- The row of an event in the change log keeps who logged it, to tell them
  when it is gone (`ChangeLog::loggedBy()`).
- The fingerprint in the cursors has a number for the rules. It was
  raised, so that every client starts over once and drops what it may no
  longer have. It is raised again when who sees what changes.
- Statistics still count the wears of everybody for the items a user sees,
  without saying whose they are. For a single day that tells what was worn
  on it, as `last_worn` does.
- Who is given the permission to edit learns who else uses the wardrobe.
  The sharing view says so.
- This replaces "who may see an item sees by whom it was worn" of decision
  0006, and what 0007 says of who is told of a wear event through an item.

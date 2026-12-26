<!--
SPDX-FileCopyrightText: Copyright 2026  Heinz Wiesinger, Amsterdam, The Netherlands
SPDX-License-Identifier: AGPL-3.0-or-later
-->

# 0013: The administrator's restrictions of sharing

December 2026, after the review of the milestones.

## Context

An administrator can restrict sharing: switch it off, exclude users by
group, allow it only within one's own groups, or not with groups. Grants
are the app's own (decision 0002) and ignored all of it.

## Considered

- **Reading the settings** through `OCP\Share\IManager` and applying them
  here. Works on every version, but copies rules that change: which
  groups don't count was added in version 27, disabled accounts later.
- **`OCP\Interaction\RestrictInteractionEvent`**, read in the source of
  stable34 and stable35. The server's own shares go through it since
  34.0.2, it is marked for use by apps, `core` answers it from the
  settings above, and other apps can add restrictions. It gives a message
  in the user's language.

## Decision

The event, asked in one place (`SharingRules`). The app therefore needs
34.0.2 instead of 34.0.0.

- **Asked when a grant gives more than before:** a new one, one to someone
  else, and `view` that becomes `edit`. Lowering, removing and sending
  the same again always work: who may no longer share must be able to
  take back what they shared.
- **Refused** with 403 and `sharing_restricted`, with the server's message.
- **What was granted before a restriction stays,** as the server's shares
  do. The owner sees and can remove it.
- **Within one's own groups only,** a grant between two users ends when
  one leaves the last group they had in common, in both directions. The
  server does that with its shares (`DefaultShareProvider::userDeletedFromGroup`).
  This rule isn't part of the event, so the settings are read for it.

## Consequences

- The access check is unchanged: a grant that exists applies.
- Two users who lose their last common group because the group itself is
  deleted keep their grants, as they keep the server's shares.
- A new way to make a grant has to go through `SharingRules::require()`.

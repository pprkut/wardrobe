<!--
SPDX-FileCopyrightText: Copyright 2026  Heinz Wiesinger, Amsterdam, The Netherlands
SPDX-License-Identifier: AGPL-3.0-or-later
-->

# 0016. One editor for outfits, and layers that decide what is in front

After the milestones, January 2027. Built in milestone 14. Replaces "What
is moved is in front", "Each move is stored at once" and the consequence
of "The server says what an outfit is made of" in decision 0009.

## Context

An outfit was put together in a form of lists, without its picture, and
its picture was arranged on another page, where every move was stored.
What was moved last came to the front of everything. So the layers, listed
beside the picture, said one thing and the picture another: a shirt that
was nudged lay over its coat.

## Decisions

### Layers decide what is in front, always

The `z` of a placement orders only what is in the same layer. That is rule
7 of `docs/outfit-layout.md`, and it goes for the pieces of a nested combo
as well: everything is arranged first, blocks included, and then sorted by
layer. So a jumper can be worn between the shirt and the coat of a combo
that keeps its layers. Sorting within each block instead would have been
simpler, and wrong for exactly that.

Placements that are stored already keep their `z`. It now has less to say:
a piece that was in front of everything is in its layer again.

Moving a piece changes nothing about what is in front. The order within a
layer is the order of the members, and the editor writes the place in the
list as the `z` of what has a placement.

Before, a member's own place in the order came from its layer, where a
nested combo counted as the one most of it was in. Kept at first, that made
orders that couldn't be drawn: with a combo mostly in an outer layer,
nothing could be put over the piece it had further in. Now that layers
decide at the end, the list alone is enough.

<!--
SPDX-FileCopyrightText: Copyright 2026  Heinz Wiesinger, Amsterdam, The Netherlands
SPDX-License-Identifier: AGPL-3.0-or-later
-->

# How an outfit's picture arranges itself

An outfit is shown as one picture of its items (`docs/spec.md` §8).
Members may carry a placement; those that don't are arranged by the
rules below. The web UI and the Android app implement the same rules and
pass the same examples: `api/fixtures/layout/*.json`, each with an
outfit's members as `input` and what to draw as `output`.

The reference is `src/outfit/layout.ts`.

## The picture

The picture is 3 wide and 4 high. Positions and sizes are parts of it:
`x` and `width` of its width, `y` and `height` of its height, from the
top left. So a square image is higher in these numbers than it is wide.

## The input

The members of the combo, in their order. Each is one of:

| | |
|---|---|
| an item | `zone`: the `body_zone` of its category, or null. `layer`: the `position` of the layer it is worn in (as `GET /combos/{id}/items` gives it), or null. `aspect`: width by height of the image it is displayed with, or null if it has none. `placement` or null. |
| a slot | as an item, with the zone of its category and no image. |
| a combo | its own `members`, and a `placement` or null. |
| a gap | what isn't drawn: a member that is `missing`, or an item that was there before. Only its place in the list counts. |

## The rules

1. **Order.** The place of a member in the list, counted from 0, is its
   *own z*. Gaps count, so the order of the others is the same whether or
   not something is shared at the time. (What the API leaves out of
   someone else's combo altogether can't be counted.) Where items and slots share a zone they are sorted by layer,
   lowest first, those without a layer last, and those of the same layer
   stay in the order they are listed.

2. **Zones.** Each zone has a centre and a box:

   | zone | x | y | width | height | several items |
   |---|---|---|---|---|---|
   | `head` | 0.5 | 0.10 | 0.24 | 0.16 | side by side |
   | `top` | 0.5 | 0.34 | 0.48 | 0.34 | side by side |
   | `bottom` | 0.5 | 0.68 | 0.42 | 0.38 | side by side |
   | `feet` | 0.5 | 0.92 | 0.32 | 0.14 | side by side |
   | `whole` | 0.5 | 0.52 | 0.52 | 0.72 | side by side |
   | `hand` | 0.87 | 0.56 | 0.22 | 0.20 | stacked |
   | `other` | 0.13 | 0.30 | 0.22 | 0.20 | stacked |

   A member without a zone is in `other`.

3. **Items and slots without a placement** share their zone with the
   others of this combo that have none (not with what is inside nested
   combos). For the `n` of a zone, in the order of rule 1, the `i`-th
   counted from 0:

   - `shrink = max(0.6, 1 − 0.15 · (n − 1))`.
   - The image is fitted into the box `width · shrink` by
     `height · shrink`, keeping its proportions: with `a` its aspect
     (0.75 if unknown),
     `w = min(box width, box height · a / 0.75)` and `h = w · 0.75 / a`.
   - Side by side: `y` is the zone's, and
     `x = zone x + (i − (n − 1) / 2) · step` with
     `step = min(0.45 · zone width, (0.9 − zone width · shrink) / (n − 1))`.
     So inner layers are to the left and behind.
   - Stacked: `x` is the zone's, and
     `y = zone y + i · zone height · shrink · 1.05`.
   - No rotation.

4. **An item or slot with a placement** is at the placement's `x` and
   `y`, turned by its `rotation` (degrees, clockwise). Its size is the
   one it would have alone in its zone (`shrink = 1`), multiplied by
   `scale`. It doesn't count among the `n` of its zone.

5. **A nested combo** is arranged by these rules in a picture of its
   own. That picture is then put into the outer one as a block, by the
   combo's placement, or unchanged without one (`x = 0.5`, `y = 0.5`,
   `scale = 1`, `rotation = 0`). For each thing in it:

   - `dx = (x − 0.5) · scale · 0.75`, `dy = (y − 0.5) · scale`: the
     offset from the block's centre, in the picture's real proportions;
   - turned clockwise by the block's rotation `r`:
     `dx' = dx · cos r − dy · sin r`, `dy' = dx · sin r + dy · cos r`;
   - `x = placement x + dx' / 0.75`, `y = placement y + dy'`;
   - width and height are multiplied by `scale`, and `r` is added to its
     rotation.

   What is in a block stays in the block's order, and comes together at
   the block's place in the order of the outer combo.

6. **The order of the members.** A member with a placement has the
   placement's `z` instead of its own z. Members come by z, lowest first,
   and those with the same z by their own z.

7. **The final order: layers decide what is in front.** When everything
   is arranged, all items and slots, also those in blocks, are sorted by
   the layer they are in, lowest first, those without a layer last. What
   is in the same layer stays in the order of rules 5 and 6. So a `z`
   only says what is in front within a layer, and something may be drawn
   between two pieces of a nested combo. This is done once, for the
   picture that is shown, and not for each block.

The output lists what to draw from the back to the front: for each item
or slot the ids of the members that lead to it (`path`, the outermost
first), the centre `x`, `y`, the size `width`, `height`, and `rotation`.

## What is not part of the arrangement

- **Layers switched off** in the view are not drawn; everything else
  stays where it is.
- **Dragging** sets a placement: `x` and `y` of where the member is
  dropped, and `scale` and `rotation` as they were. At first that is the
  size it was drawn at, the `shrink` of rule 3, and no rotation; for a
  nested combo 1 and 0.
  It changes nothing about what is in front: `z` is the one the placement
  had, or at first the member's own z.
- **The order within a layer** is the order of the members. Who changes it
  lists them in the new order, and gives each that has a placement its
  place in the list as `z`, gaps included.
- **A retired item** is arranged like any other; a client may mark it.

## The examples

Numbers are rounded to four decimals; an implementation passes if it is
within 0.0001 of each and has the same paths in the same order.

| File | What it shows |
|---|---|
| `01-basic` | one item per zone |
| `02-layers` | two layers in one zone: the order follows the layers, not the list |
| `03-full` | an outfit of seed categories from hat to shoes with accessories |
| `04-dress` | a dress in `whole`, a cardigan over it |
| `05-crowded` | five items in one zone: the smallest size and the shrinking step |
| `06-slot` | open slots, and an item without an image |
| `07-placement` | placements with scale and rotation, what is left in the zone, and a `z` that is higher than a layer further out but not in front of it |
| `08-nested` | a nested combo without a placement |
| `09-nested-placed` | a nested combo moved, shrunk and turned, with a combo and a placement inside |
| `10-accessories` | the stacked zones at the sides |
| `11-between` | something worn between two pieces of a nested combo, and `z` within one layer |
| `12-gap` | members that aren't drawn, which count in the order |

A new rule comes with a new example; a changed rule changes the examples
in the same commit, and the Android app follows.

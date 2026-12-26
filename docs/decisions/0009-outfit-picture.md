<!--
SPDX-FileCopyrightText: Copyright 2026  Heinz Wiesinger, Amsterdam, The Netherlands
SPDX-License-Identifier: AGPL-3.0-or-later
-->

# 0009. The picture of an outfit, and the mask editor

Milestone 8, December 2026.

## Context

`docs/spec.md` §6 and §8 ask for a picture of an outfit that arranges
itself from the body zones and layers of what is in it, that can be
arranged by hand, with nested combos moving as blocks; and for an
editor of a photo's mask. The Android app draws the same pictures. The
contract has a `placement` per member (`x`, `y`, `scale`, `rotation`,
`z`) and nothing about what a picture without placements looks like.

## Decisions

### The arrangement is a function, written down once, with examples

`docs/outfit-layout.md` says where a member without a placement goes and
how large it is; `src/outfit/layout.ts` is that function, with no access
to the page or the API. Its examples are data, in `api/fixtures/layout/`:
members in, rectangles out, as parts of the picture. The tests run
them, and `WARDROBE_WRITE_LAYOUT=1` writes the outputs anew when the
rules change, so a change of the rules is a diff of the examples. They
are next to the contract because another client has to pass them.

Tried first: zones as bands that everything of a zone shares equally.
Two tops next to each other became too narrow to recognise, so pieces
that share a zone overlap in a fan and shrink only a little, and the
layers decide which is in front.

### The server says what an outfit is made of

The picture needs the items of the combos nested in an outfit and the
layer of each. `GET /combos/{id}/items` answers that already (each item
once, with the layer after `keep_layers`), so the client reads the tree
of combos for the blocks and takes the layers from the server instead of
working them out a second time. A consequence: the editor of an
outfit's members shows no picture of what isn't stored yet. Arranging
is done on the outfit's page, on what is stored.

### A nested combo is a block; only the outfit's own members are placed

A placement belongs to a member of the combo that is shown. A piece of
a nested combo moves that member, so the block keeps the arrangement it
has in its own picture. To move a piece inside the block, one arranges
the block's combo.

### What is moved is in front

A member that is placed gets a `z` above everything in the picture. So
the order by layers holds for what the picture arranged, and what the
user put somewhere is where they see it. "Arrange automatically" (one
member, or all) sets the placement to null.

### Each move is stored at once

A drag or a key stores the combo with `If-Match`. There is no "save"
for the picture, and a change by someone else in the meantime is said
instead of overwritten. A drag stores once, when the pointer is let go.

### Moving with the keyboard

In arranging, each piece is a button: arrow keys move it by 2 % of the
picture (10 % with Shift), `+` and `-` scale it, `R` turns it by 15°,
Delete gives it back to the arrangement. The same goes for the mask
editor's brush: arrow keys move it, the space bar paints.

### The mask is a list of strokes

The editor keeps the strokes, in parts of the photo's size, and paints
them again after each change. Undo takes the last one off, and saving
paints them in the photo's full size on the stored mask, however small
the image on the screen is. The image on the screen is at most 1024
pixels; the mask that is sent has the size of the photo, as the API
asks.

Painting goes through a canvas that holds what is kept as opacity
(`destination-out` hides, `source-over` brings back), because that is
what a canvas can compose without touching pixels. A stored mask is
turned into that form once, when it is loaded.

### Wearing an outfit is a form, not a copy of the outfit

"Wear this" lists the pieces with a choice each: the piece, another of
its category, or nothing; a slot offers the items of its category and
those below. The event is written to the wardrobe of the user, who is the
one wearing it, also if they may edit the outfit's (decision 0006). At
first it went to the outfit's then, so that the same outfit was logged in
one place or another depending on a permission. A layer is sent only where
it is one of the event's wardrobe.

### A new address is a new view

The app shell gives the view the address's path as its key. A view
reads what it shows when it is put up, and going from one outfit to
another showed the first (found by `web-smoke`). Views don't have to
watch their props.

## Consequences

- The Android app implements `docs/outfit-layout.md` and runs the same
  examples.
- A change of the arrangement changes every picture without placements;
  the examples show how.
- The outfit list reads each outfit with its nested combos and items:
  several requests per card. With many outfits this wants a rendition
  of the picture kept by the server or the client (milestone 10
  measures a large wardrobe).

<!--
SPDX-FileCopyrightText: Copyright 2026  Heinz Wiesinger, Amsterdam, The Netherlands
SPDX-License-Identifier: AGPL-3.0-or-later
-->

# 0009. The picture of an outfit, and the mask editor

Milestone 8, December 2026.

> Partly replaced by [decision 0016](0016-outfit-editor.md): what is in
> front, when a move is stored, and the picture in the editor.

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

### Layers are made by dropping something between two

The editor first had a select per piece with the names of the wardrobe's
layers. Nobody names layers any more (decision 0008), and a select says
nothing about what is over what. Now the pieces are listed layer by layer,
from the body outwards, each in its usual one, and dragged. Dropped between
two layers, a piece gets a layer of its own; a layer that nothing is in is
gone. A nested combo keeps its own layers until it is dropped into one.

`src/outfit/layers.ts` turns that into what the server has, on saving:

- A member names a layer only where it isn't its usual one.
- A new layer takes one of the wardrobe that lies there and that no
  category uses, so one made for another outfit. If there is none, it is
  made, and those further out move by one, which changes the order of
  nothing. One that a category uses isn't taken: the next hat would land
  beside what was put over the coat.
- Layers are matched by position, so borrowed things, whose usual layers
  are of another wardrobe, share a level with own ones.

Layers that no outfit uses any more stay in the wardrobe, to be taken
again. What is a gap (decision 0005) is shown as one, and is kept, moved or
taken out.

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

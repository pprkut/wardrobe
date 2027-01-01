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

What isn't drawn keeps its place in that order: if an item that was shared
is gone, saving the outfit must not change what is in front once it is back.

The layers of another wardrobe don't make room for a new one. Between two
of them that are next to each other there is none, so a piece dropped there
goes into one of the two, at the side of the other one. That looks the
same, and no layer is made.

The list also decides something else: an item that is in an outfit twice,
by itself and in a combo, is drawn once, where it comes first. So listing
the members in the order they are drawn in could make another copy the one
that is drawn. The editor remembers which copy it is, lists that one
first, and where the two orders differ lets the `z` say what is in front.
Only between members without a placement this can't be done. Then a piece
that is moved goes where it was put, and the editor says that it is shown
in the combo.

### What is edited is a plan, and the picture shows what it would become

The editor holds an arrangement (`src/outfit/layers.ts`, decision 0009).
For the picture it makes the same plan that saving would carry out, takes
the result apart as the server would, and draws that (`src/outfit/draft.ts`).
So there is no second idea of what an unsaved outfit looks like, and new
layers, layers that move, and borrowed things are right without cases of
their own.

It does need the server's flattening in the client (`src/outfit/flat.ts`).
An endpoint that flattens what is sent to it would have kept the rules in
one place, at the price of a request for each drag and none without a
connection, which the Android app needs. The examples in
`api/fixtures/combo-items.json` are run against the server and the client,
and against the fake the tests of the web UI use.

### A nested combo is listed by itself and in the layers it reaches

A combo that keeps its layers has a line of its own, which is what is moved
or taken out. Its pieces are also shown in the layers they are in, without a
handle, as the list would otherwise not say what is over what. Other pieces
can be put before and after them.

### The list reads from the front to the back

The outermost layer is first, and within a layer what is in front. What is
in no layer is drawn over everything, so it is at the top. The outfit's page
lists its layers the same way.

### An outfit needs no name

The API asks for one, and an outfit made of pictures has none yet. Without
one it is called after the first three things in it, which the empty field
shows. Only things of the outfit's own wardrobe count: whoever may see the
outfit reads its name, and may not see what is borrowed from others. If
nothing else is in it, it needs a name.

### Nothing is stored before "Save"

Layers of the wardrobe included: they are written when the outfit is. A new
outfit keeps its id over several tries, so an answer that got lost doesn't
leave it twice. Leaving the page without saving drops everything, without a
question: trying things out is what the page is for.

## Consequences

- The Android app has to follow rule 7, and can use both sets of examples.
- The editor reads every item and combo the user may see when it is opened,
  as it did before. A large wardrobe makes that slow before anything else.
- Opening an outfit and saving it may write other `z` than it had, which
  say the same.

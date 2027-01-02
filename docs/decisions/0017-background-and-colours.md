<!--
SPDX-FileCopyrightText: Copyright 2026  Heinz Wiesinger, Amsterdam, The Netherlands
SPDX-License-Identifier: AGPL-3.0-or-later
-->

# 0017: A plain background by its colour, and true colours by white paper

Milestone 15. Many photos of clothes, shop photos above all, have a plain
background. Photos taken at home have light of the wrong colour. Both can
be dealt with without a service and without a model.

## The background is filled from the edges, in the browser

The colour is the middle one of the photo's outermost pixels. A pixel is
hidden if it can be reached from the edge through pixels that differ from
that colour by no more than the tolerance (the largest difference of red,
green and blue). So white inside a garment stays.

One pass computes for each pixel the tolerance from which on it is
reached. Moving the slider is then only a comparison.

**The tolerance is proposed.** With a growing tolerance the fill takes the
background, then for a while next to nothing, then the item. The proposal
is in that while.

**Two colours close to each other,** like checks or stripes, are one
background. A fill of the first one comes to rest, too, before it reaches
the second. It is told by the edge: what it leaves there is in many
stretches, where an item that reaches over the edge leaves a few. Then the
search goes on. Colours more than 40 of 255 apart are not one background.

**It is refused** when less than 60 % of the edge has about the background's
colour, when there is no such while, when next to nothing is left, or when
what is left is in shreds or has a long outline that barely differs from
what is hidden. These are the signs of a fill that broke into the item.

**Tried** on 244 pictures that were at hand, most of them shop photos, at
1024 pixels (they are not in the repository). 13 were refused: 7 album
covers and 1 photo without a plain background, and 5 items too close to
theirs, such as a white shirt on light grey. 231 got a proposal; looked at
as small overviews, none of them had lost a large part of the item, and one
dress with thin straps had kept scraps of background. Two that had lost
theirs led to the rule about the outline. Shadows and gaps stay and take a
click. It took about 150 ms a picture, 0.6 s at most.

**It works on at most 1024 pixels** and is scaled up to the photo's size
for the stored mask. A cut-out has at most 1600, and a fill of 50 million
pixels would stop the browser. The pixels next to what is hidden are
hidden by half, as item and background are mixed in them.

A fill is a step like a stroke: undone, redone, painted over, stored with
"Save". The slider changes a fill that was just made, as a step of its own.
After another tool was chosen or a step was taken back it is set for the
next fill.

Rejected: doing it on the server. Each move of the slider would be a
request, and the mask is the client's anyway.

## The correction is one colour, not a set of factors

Kept is what the white thing looks like in the original, not what to
multiply by. It can be shown, is checked easily, and a better formula later
needs no new data. The formula works in linear light, where the colour of a
lamp is a factor.

Paper becomes 240 and not 255, and a correction also makes a dark photo
lighter. White that is clipped in one part is refused, as its colour isn't
known.

The server applies it when it makes a file, so that clients need not. In
the tests, a cast put on a drawn picture is gone to within 4 of 255 in
the cut-out. What light does to a real fabric is more than that: two lamps
of different colours in one photo can't be corrected with one paper.

**The original is served as it was taken,** also as a thumbnail: the
editor needs it, and `displayed` is what clients show.

**The cut-out is made after what it is made from is stored.** A mask and a
correction sent at the same time each made a cut-out without the other, in
the same file. Now each stores its part only on top of what it has read
(`cutout_rev`), and who writes the file looks afterwards whether it still
belongs to what is stored, and else makes it again. Until then the photo has
no cut-out file, and whoever asks for it has it made.

Making it can fail, and then the change stays stored. If the cut-out can't be
written, as when the owner's quota is used up, it is served as it was made,
each time anew until there is room; who only looks can't make room. If the
mask or the original is in use, the answer is 423 and not 404: the
prettifier gives an attempt up for a photo that is gone, and waits for one
that is locked.

**Each mask has a file of its own,** and the one it replaces is deleted once
the photo has the new one. With one name for all of them, who removed the mask
could delete the one someone else had just saved. So a mask that is gone may
only have been replaced since the photo was read: the app looks again before
it says that there is none, and moving an item answers 423 if a photo changed
while its files were copied. Masks that were replaced are in the owner's bin,
where the server kept them as versions of one file before, and a new mask
needs room beside the old one.

**A cut-out has one name, and is also deleted by it.** While it is out of date
the photo doesn't know its file, but it is a picture all the same: it goes
with the mask, the photo, the item and the wardrobe, and doesn't stay with who
gave an item away.

## White and shadow are drawn, not stored

The client puts white and a shadow behind a cut-out. A file with them would
be of no use in an outfit, and another look would mean making every file
again. The numbers are in `docs/item-pictures.md`.

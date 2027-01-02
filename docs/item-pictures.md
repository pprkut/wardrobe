<!--
SPDX-FileCopyrightText: Copyright 2026  Heinz Wiesinger, Amsterdam, The Netherlands
SPDX-License-Identifier: AGPL-3.0-or-later
-->

# The picture of an item

What every client does the same when it shows one item: the correction of a
photo's colours, and the white and the shadow behind a cut-out. For
pictures of outfits see `outfit-layout.md`.

## The correction of the colours

A photo's `white` is the colour that something white, like a sheet of
paper, has in the original: `#rrggbb`, in sRGB. The server applies the
correction to the cut-out, and to what `/photos/{id}/displayed` answers for
a photo without one. A client needs the formula only to show a correction
before it is stored.

1. `light(v)`, for a value `v` from 0 to 255: `p = v / 255`, then
   `p / 12.92` if `p <= 0.04045`, else `((p + 0.055) / 1.055) ^ 2.4`.
   `value(l)` is its inverse, rounded to the nearest whole number, halves
   up.
2. `goal = light(max(240, red, green, blue))` of `white`. Paper becomes
   240, not 255, so that what is brighter than paper keeps its detail;
   paper that is brighter already keeps its brightness.
3. Each of red, green and blue of each pixel, by itself:
   `value(min(1, light(v) * goal / light(w)))`, where `w` is that part of
   `white`. Transparency stays.

Not everything can be white. In this order:

| `reason` | When |
|---|---|
| `too_dark` | the strongest part is below 64 |
| `too_bright` | the strongest part is 253 or more, and the weakest is below 253: the camera couldn't tell how much brighter it was |
| `coloured` | the weakest part is below 35 % of the strongest |

The web UI takes the colour from a small square around the click, the
middle value of each part. `api/fixtures/white.json` has examples.

## White and shadow

A photo whose `displayed` is `cutout` (for an item's `photo`: `has_mask`
and not `has_pretty`) is drawn in lists and on the item's page like this.
All lengths are parts of the width of the frame, whose sides are 3 : 4.

| What | How much |
|---|---|
| Background | `#ffffff`, also in a dark theme |
| Margin inside the frame, on each side | 6 % |
| The cut-out | as large as fits in what is left, in the middle |
| Shadow: its shape | the cut-out's transparency, in black |
| Shadow: how dark | 28 % |
| Shadow: to the side, and down | 0, and 1 % |
| Shadow: how soft | a Gaussian blur with a standard deviation of 0.75 % (CSS `drop-shadow()` takes the standard deviation itself; `box-shadow` would take twice that) |

The shadow is drawn by the client and is in no file. The picture of an
outfit has neither white nor shadow, and nor has a photo as it was taken
or a pretty image.

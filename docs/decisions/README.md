<!--
SPDX-FileCopyrightText: Copyright 2026  Heinz Wiesinger, Amsterdam, The Netherlands
SPDX-License-Identifier: AGPL-3.0-or-later
-->

# Decisions

Why things are as they are. One record per decision: a choice between
alternatives, a pivot, or something decided where the specification was
silent and that later work builds on. Read the relevant record before
changing a decision; a changed decision gets a new record that names the
one it replaces.

| No. | Decision |
|---|---|
| [0001](0001-stack-and-layout.md) | The stack, the layout of the repository, and how the checks run |
| [0002](0002-access-and-ids.md) | The access check, scopes that are not implemented, ids unique within a wardrobe, conditional writes |
| [0003](0003-lists-and-seed.md) | The user-defined lists: one service for five kinds, what "in use" means, options, body zones, units, and the seed |
| [0004](0004-items-and-photos.md) | Items and photos: orphaned values, the list in PHP, photos as record and files, the mask's orientation, the cut-out, `missing` |
| [0005](0005-combos.md) | Combos: members, layers, what exists for whom across wardrobes, and what happens when an item goes |
| [0006](0006-wearing-and-care.md) | Wear events shown per item, who may log a wear, what counts since the last care, care events, and moving an item |
| [0007](0007-feed-and-export.md) | The change feed: positions under a lock, a cursor that follows only what a user is told, `reset`, who is told that a hidden thing is gone; the export format and what an import does |
| [0008](0008-web-ui.md) | The web UI: addresses after the `#`, plain form controls, one store, the API behind a transport with a fake, changes in bulk, photos in image elements |
| [0009](0009-outfit-picture.md) | The picture of an outfit: the arrangement as a function with examples, blocks, what is moved is in front, each move stored at once; the mask as strokes; "wear this"; a new address is a new view |
| [0010](0010-prettifier.md) | The prettifier: the provider interface, Gemini's `generateContent` as the first provider and what is not confirmed about it, the fake behind a switch, attempts as their own resource, who may ask, what the limit counts, work after the answer and a job, the key |
| [0011](0011-calendar-packing-statistics.md) | The calendar as a view of the wear events; packing lists that hold things of their own wardrobe; statistics counted from the items a user sees, what a period means for each number, and `today` |
| [0012](0012-sharing-view-and-release.md) | Sharing in the web UI: one mark, one choice of what is shown, `mine` everywhere, Nextcloud's own search for whom to share with; export and import in the browser; German and the check that keeps translations true; what a release package holds and what is checked before and after packing |
| [0013](0013-sharing-restrictions.md) | The administrator's restrictions of sharing hold for grants, asked through the server's own event; what is asked, what stays, and when a grant ends |
| [0014](0014-borrowers-and-co-owners.md) | Who may only look sees of wearing and care what they logged themselves; who may edit sees everything, with who it was; how the change feed keeps that |
| [0015](0015-wearing-state.md) | "In my closet", "Wearing" and "In long-term storage": the new state, when logging a wear sets it and for whom, whose today it is, and the way back |
| [0016](0016-outfit-editor.md) | One editor for outfits: layers decide what is in front and `z` only within one, the picture of what isn't stored yet, the client's own flattening and the examples that hold it, how a nested combo is listed, a name from what is in it |
| [0017](0017-background-and-colours.md) | A plain background hidden by its colour in the browser, when that is refused, and what it was tried on; colours corrected with something white, kept as that colour; white and shadow drawn by the client |

<!--
SPDX-FileCopyrightText: Copyright 2026  Heinz Wiesinger, Amsterdam, The Netherlands
SPDX-License-Identifier: AGPL-3.0-or-later
-->

# 0008. How the web UI is built

Milestone 7, December 2026.

## Context

`docs/spec.md` §12 asks for a web UI built with Nextcloud's own
components that uses the same API as every other client, and the
milestone for views that are tested with a fake API and usable with a
keyboard and a screen reader. Decision 0001 chose Vue 3, TypeScript and
Vite. Open was how the app is put together.

## Decisions

### The address of a view is after the `#`

`vue-router` with hash history: `…/apps/wardrobe/#/items/<wardrobe>/<id>`.
The server keeps one page and one route, and a reload or a bookmark
works without the server knowing the views. History in the path would
need a catch-all route and nothing would be gained. The filters of the
items are part of the address too, so going back from an item finds the
list as it was.

### The API behind a transport, and a fake for the tests

`src/api/api.ts` is what views call: lists, entities, writes. Below it
is a `Transport` with two implementations: `HttpTransport`
(`@nextcloud/axios`, which adds the request token) and
`testing/FakeServer.ts`, which keeps everything in memory and answers
as the server would, as far as the UI depends on it. The fake doesn't
repeat the server's rules: an error is what a test tells it to answer.
What keeps the fake honest is `just web-smoke`, which runs the built app
against the real server.

### Every write names the version it changes

A view sends `If-Match` with the `etag` it read, or `If-None-Match: *`
for something new. A conflict is told to the user; nothing is
overwritten or merged silently. After a write that failed a view keeps
both what was typed and the version it was typed for: reading the new
version behind the user's back would let the second try overwrite it.

### Dragging is a second way, never the only one

Categories and attributes are ordered by dragging, with pointer events and no library.
The browser's own drag and drop was tried first: it knows no touch, and
Firefox doesn't start it on a button, which is what a category's name is.
A keyboard can't drag: there, Alt with the arrow up or down moves an entry
by one, and "Below" puts a category elsewhere in the tree. Buttons for it
in the form were tried and dropped: they took room next to a drag that
does the same.

An attribute is a form, so only its handle drags. `src/drag.ts` is the
dragging and `src/moves.ts` the writing, for every list that is ordered.

The line starts at the level the category lands at. Lines of one length
left that open, and "after" a category with others below it was marked
above those, though it landed behind them. There is one line between two
rows, whichever of them the pointer is over. The end of a branch is the end
of the ones around it too: there, how far to the side the pointer is
chooses the level.

`src/order.ts` says which entries change. Moving renumbers the siblings,
so one move can write several categories. The tree shows the move at once
and the writes follow one after the other; waiting for them took seconds
on a slow server. If one fails, the tree goes back to what was written.

### Layers are not something to manage

The first version had a list of layers to name and order, and a field for
the usual layer of a category. The maintainer found neither useful: when
an outfit is put together it is enough to see what goes over what, and to
add a layer when there is one more. So the web UI has no list of layers
and no such field. The server keeps both: the arrangement of the outfit's
picture, the flattened list and the Android app use them, and a coat
starts further out than a shirt because of them. A category made here
takes the layer of the one above it. The editor of outfits makes
layers when they are needed (decision 0009).

### One store for the lists, no state library

The wardrobes and the user-defined lists are needed by every view and
change rarely: a reactive `Store` loads them once and again after a
view changed one. Everything else a view reads when it is shown. Pinia
would add a dependency for one object.

### Nextcloud's components for the page, HTML's controls for the forms

The page, the navigation, buttons, notes, empty and loading states are
`@nextcloud/vue`. Inputs, selects, checkboxes and dates are HTML's own,
which Nextcloud's stylesheet styles, each with a `<label>`, errors next
to the field and `aria-invalid`. The reasons: a native select and date
input are fully usable with keyboard and screen reader without more
work, they can be tested without knowing a component's inside, and the
forms here are long and plain. It is the part most likely to be changed
after the maintainer has looked at it; the forms are written so that a
control can be swapped without touching the logic.

A test per view asserts that every control has a label, every button
and link a name, every image an alternative, and that no id is used
twice.

### A change in bulk is one request per item

The API has no bulk write, and doesn't need one: each selected item is
written as the version that was shown. The first failure stops the run,
the view says how many were changed, and the list is read again.

### Photos are shown by image elements

An image element can't send the request token or a header, so the four
GETs of a photo's files don't require it (`NoCSRFRequired`). They change
nothing, the answer can't be read by another site, and the access check
is the same. Loading the files with the API client and object URLs
would have kept the rule without an exception, at the price of the
browser's cache and of lazy loading.

## Consequences

- A new view is a route, a component and a test file against the fake.
- A new entity needs its defaults in `FakeServer`.
- Text is English in the source and goes through `t()` and `n()`;
  translations come with milestone 11.

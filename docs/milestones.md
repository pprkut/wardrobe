<!--
SPDX-FileCopyrightText: Copyright 2026  Heinz Wiesinger, Amsterdam, The Netherlands
SPDX-License-Identifier: AGPL-3.0-or-later
-->

# Milestones

Each milestone is a branch, stacked on the one before (see `AGENTS.md`).
A milestone is done when everything under "Done when" holds, `just check`
passes, and `progress.md` says so. Section numbers refer to `spec.md`.

The API milestones (1 to 6) each extend `api/openapi.yaml` for what they
add, with examples, and `api/CHANGELOG.md`.

## 0. Scaffold — `m00-scaffold`

The app skeleton and the checks, nothing of the model yet.

- `appinfo/info.xml` (id `wardrobe`, AGPL, the Nextcloud versions
  supported: the newest released major and the one before it, found from
  the server's stable branches; record which in `progress.md`).
- PHP side with Composer, the frontend with Vue 3, TypeScript, Vite and
  Nextcloud's component library.
- The `justfile` with `setup`, `check-light` and `check`; formatting,
  lint and static analysis for PHP and the frontend; PHPUnit for unit
  tests and for API tests against the installed server; a frontend test
  runner; `reuse lint`.
- The contract check: a test helper that validates a response against
  `api/openapi.yaml`, used by every API test from now on.
- `scripts/setup-nextcloud.sh` and `scripts/cloud-session-start.sh` made
  to work in the session's environment. They were written without being
  run; fix what doesn't hold.
- CI on GitHub Actions, as `AGENTS.md` describes it: workflows that run
  the `justfile`'s recipes, and dependabot for the actions, Composer and
  npm.
- `docs/decisions/` with its `README.md` as the index, and the first
  record: the stack and the layout chosen in this milestone.

**Done when:** the app can be enabled on the installed server and shows
an empty page; `GET /api/v1/capabilities` answers and is checked against
the contract; `just check` passes from a fresh clone after `just setup`, and
CI is green on the branch's pull request.

## 1. Wardrobes and grants — `m01-wardrobes-grants`

The part to get right before anything is built on it (§3, §9).

- Migrations for wardrobes and grants, with all three scopes in the
  schema.
- The access service: for a user, which wardrobes, with which permission,
  marked or merged. Everything later asks this service and nothing else.
- API: the user's own wardrobe (made on first use), the wardrobes shared
  with them, grants made and received, the `merged` switch.
- Scopes `category` and `item` are refused with their own error code.
- The harness for the wall tests: fixtures with several users, groups and
  grants, and a helper that asserts "this user gets exactly what they
  would get if this didn't exist". Later milestones add their entities and
  paths to it.

**Done when:** grants to users and to groups work, for `view` and `edit`;
removing a grant or leaving a group takes effect at once; the wall tests
cover wardrobes and grants themselves.

## 2. The user-defined lists — `m02-categories`

Categories with their tree and attributes, layers, storage places, kinds
of care, and the seed (§4).

**Done when:** all of §4 is in the API with validation (cycles, deleting
what is in use, attribute types); a new wardrobe is seeded once; the wall
tests cover these entities.

## 3. Items and photos — `m03-items-photos`

Items with fixed fields, attribute values, states and their history,
conditions (§5); photos with original, mask, cut-out, thumbnails, stored
in the owner's files and served through the access check (§6).

**Done when:** the item list filters and pages as §10 says; orphaned
attribute values are kept; a new mask makes a new cut-out; a file deleted
outside the app gives a `missing` photo; derived files carry no metadata
(tested); a grantee can load an owner's photos and nobody else can; the
wall tests cover items, photos and thumbnails.

## 4. Combos and outfits — `m04-combos`

Combos with items, nested combos and open slots, layers per member,
placements, the `listed` flag (§8).

**Done when:** cycles are refused at any depth; the flattened list of an
outfit's items with their layers can be asked for; a combo with an item
the viewer can't see doesn't exist for that viewer, at any depth, on any
path (wall tests); deleting or retiring an item that combos use is
handled and tested.

## 5. Wearing and care — `m05-wear-care`

Wear events, planned and worn, with the items actually worn; care events;
the derived values of an item; moving an item to another wardrobe (§5,
§8, §9).

**Done when:** wearing an outfit with slots filled and members swapped
changes no outfit and counts each item once; planned events don't count;
`wears_since_care` and `care_due` follow the kinds of care; a wear event
across wardrobes shows each viewer only what §9 allows (wall tests); a
moved item keeps its history and its photos.

## 6. Change feed, export and import — `m06-sync-export`

The change feed with tombstones and `reset` (§10); export and import with
a documented, versioned format (§11).

**Done when:** a client that replays the feed from the start ends with
the same state as one that fetches everything (tested for a long random
sequence of operations); making, changing and removing a grant gives
`reset` and never leaks an entity; an export imported into an empty
wardrobe and exported again gives the same archive apart from timestamps;
`docs/export-format.md` exists.

After this milestone the contract is complete enough for the Android app
to be built against it. Tag the commit `contract-1`.

## 7. Web: items and lists — `m07-web-items`

The item grid and list with filters, the item page, editing, bulk
changes; categories with attributes, layers, storage places, kinds of
care; uploading and ordering photos (§12).

**Done when:** every field of §4 and §5 can be entered and changed in the
browser; the views are tested with a fake API; keyboard and screen-reader
labels are in place.

## 8. Web: outfits and the mask editor — `m08-web-outfits`

The outfit picture with automatic arrangement and layer switches, the
outfit editor with dragging, "wear this" with slots and swaps; the mask
editor (§6, §8, §12).

The automatic arrangement is written down in `docs/outfit-layout.md`,
with examples as data (`api/fixtures/layout/`: an outfit's flattened
members in, their placements out), because the Android app implements
the same rules and must pass the same examples.

**Done when:** an outfit of seed categories arranges itself acceptably
without placements (the tests run the examples of
`api/fixtures/layout/`, and `progress.md` has pictures for the maintainer
to judge); nested combos
move as blocks; the mask editor paints, undoes and saves.

## 9. The prettifier — `m09-prettifier`

The provider interface, the fake, one real provider, the administrator's
settings, limits, attempts and their review in the web UI (§7).

**Done when:** everything is tested against the fake, including limits,
failures and stale images; the real provider is implemented from its
current documentation and listed under "Needs the maintainer" for a trial
with a real key; the key never appears in a response or a log (tested).

## 10. Calendar, packing lists, statistics — `m10-calendar-stats`

API and web for the calendar of worn and planned events, packing lists
and statistics (§8, §12).

**Done when:** statistics follow the wall (tests); the calendar plans,
changes and marks events as worn.

## 11. Sharing and finishing — `m11-sharing-release`

The sharing view (grants made and received, `merged`, the marking and
filtering of shared things everywhere), settings, export and import in
the browser; German as a second language to prove that translation works;
what the app store asks for (description, changelog, screenshots made
from invented data); a `README` for users and administrators.

**Done when:** a second user sees shared things marked and filterable in
every view, and merged when they choose; the app passes Nextcloud's own
checks for a store release as far as they can be run locally; the package
for a release can be built with one `just` recipe. Publishing is the
maintainer's step.

<!--
SPDX-FileCopyrightText: Copyright 2026  Heinz Wiesinger, Amsterdam, The Netherlands
SPDX-License-Identifier: AGPL-3.0-or-later
-->

# Progress

Kept current by whoever works on the repository, in the same commit as
the work. A new session starts here.

## State

All milestones, 0 to 11, are done: the scaffold with its checks,
wardrobes and grants with the access service and the harness of the
wall tests, the user-defined lists with the seed, items with their
conditions and photos, combos, wear and care events with what is
counted from them, the change feed with export and import, the web UI
for items, the lists, outfits and the mask of a photo, the prettifier
with its fake, one real provider that was not tried with a key, and its
views, the calendar, packing lists and statistics, and sharing,
settings, export and import in the web UI, German, the app store's
metadata and the package of a release.

The maintainer reviewed and merged them in December 2026. Nothing was
tried on a real instance yet.

Next: the rework of the web UI, milestones 12 to 14 in `milestones.md`,
one branch at a time from `master`. All three are built and merged. Next
the app is installed on the maintainer's server.

After them, in the same way: milestones 15 to 19, on pictures. Milestone
15, cutting out and true colours without a service, is built and waits for
review. Planned are photos of outfits, a picture for the shelf and one for
outfits, services for images, and an outfit on one's own photo. The installation doesn't wait for them, nor they
for it. Reading colour, brand or type from a photo is still parked.

## Needs the maintainer

Things only the maintainer can do or give. Work goes on without them.

- A look at the web UI: `just serve` builds it, starts the installed
  server and prints an address and a user to log in as. To look for:
  whether the item grid, the item page, the item form and the lists
  look and behave like the rest of Nextcloud, in light and dark, and
  whether the forms (plain selects and inputs with Nextcloud's styles,
  decision 0008) are acceptable or should become Nextcloud's own select
  and date components. `just web-smoke` walks through the same views in
  a headless browser and leaves screenshots in `build/screenshots/`.
- A judgement of the pictures of outfits in section 8 below: whether
  an outfit of seed categories arranges itself acceptably. They are
  what `just web-smoke` draws (into `build/screenshots/outfit-*.png`);
  `just serve` is the same with real photos to try, and
  `docs/outfit-layout.md` has the numbers to change.
- A trial of the prettifier with a real key. The provider is Google's
  Gemini API, written from its documentation and never called
  (decision 0010). With a key of that API: `just serve`, log in as the
  user it prints (an administrator), open "Pretty images
  (administration)", choose "Google Gemini API", enter the key, save.
  Then, in another terminal, `just prettifier-trial <a picture of a garment>`
  sends that picture once and writes the answer to
  `build/prettifier-trial.png`. To look for: that there is an image at
  all (Google's documentation says that the default model answers the
  method used here; if the trial says `provider_failed: status 404` or
  `400`, try the name of another image model in the settings and say
  which worked); that
  the image shows the same garment; and how long it took. After that,
  in the app: a photo's "Pretty image" page, for the whole path.
  Without the key, everything but the call itself is tested against
  the fake. Mind that `just check` and `just web-smoke` use the same
  installed server and leave its prettifier switched off, without a
  key: enter the key again after them.
- For milestone 18, not before: accounts and keys of the services to be
  tried, and about seven photos of real things: a plain top, an open
  jacket, trousers, something with a print or lettering, something white
  or very dark, a bag with a strap, something small and shiny. The
  clothes creased, all with a sheet of white paper beside them, each
  once in daylight and once under lamps. They also show whether the
  correction of colours in milestone 15 works. They stay out of the
  repository.
- A look at the calendar, a packing list and the statistics
  (`just serve`, or the pictures `just web-smoke` leaves in
  `build/screenshots/calendar-*.png`, `packing-list.png` and
  `statistics.png`). To look for: whether a month as a table and a week
  as a list are what is wanted, and whether the statistics as plain
  tables are enough or should become charts (decision 0011 added no
  charting library).
- A decision on packing lists across wardrobes: a list holds items and
  combos of its own wardrobe only (decision 0011). If a list should
  hold things of several wardrobes, it needs the rules of combos.
- A look at sharing and at the app in German: `just serve` prints a
  second user whose language is German; share the first user's wardrobe
  with them and log in as them in a private window.
  `just web-smoke` does the same walk and leaves
  `build/screenshots/sharing.png`, `shared-items-de.png`,
  `sharing-received-de.png` and `settings-import-de.png`. To look for:
  whether the mark ("Shared by …") is clear enough in the grid and the
  lists, whether one choice in the navigation is the right place for
  leaving shared things out, and the German itself, which nobody read
  but its author: 535 texts in `l10n/de.json`, informal.
- Formal German (`de_DE`): users with that language get English, since
  the server doesn't fall back to `de` for an app (decision 0012). If
  wanted, it is a second file, `l10n/de_DE.json`.
- Publishing. `just release` builds and checks
  `build/release/wardrobe-0.1.0.tar.gz`. Before it: the date in
  `CHANGELOG.md` (now "Unreleased"). After it, with the app's
  certificate from the app store: the signatures and the upload, as
  `README.md` says under "Releasing". The app store's own validation on
  upload was not run; what was run is its schema for `info.xml` as the
  server ships it.
- The screenshots named in `appinfo/info.xml` are files of this
  repository (`docs/pictures/`), addressed on its default branch at
  `raw.githubusercontent.com`. They load only once the repository is
  public and the branches are merged; until then the app store would
  show none. They are pictures of the walk of `just web-smoke`, with
  drawn shapes for garments: real photos of invented things would look
  better in a store, and are the maintainer's to make.
- The README's part for administrators states requirements (GD, Zip,
  cron) and where data lives from reading the code, not from an
  installation on a real server with a web server and cron.

## Milestones

One section per milestone, added when it is started:

```
### N. Name — branch

Built:
Decided (where the specification was silent):
Left out, and why:
Measured:
```

### 0. Scaffold — `m00-scaffold`

Built:

- The app: `appinfo/info.xml` (Nextcloud 34 and 35, PHP 8.3 and newer),
  the bootstrap, a page that loads the frontend, and
  `GET /api/v1/capabilities`.
- The frame of the API: `ApiController`, `ApiException`, `ApiMiddleware`
  (every error as JSON with a code), `ApiResponse`.
- The frontend: Vue 3, TypeScript, Vite, `@nextcloud/vue`; an empty page.
- The checks: the `justfile` with `setup`, `check-light`, `check` and a
  recipe per check; `scripts/install-tools.sh` for the tools a
  distribution doesn't carry; the contract check
  (`tests/Support/Contract.php`) and the client of the API tests
  (`tests/Support/Client.php`), which checks every response and every
  accepted request body against `api/openapi.yaml`.
- CI: three workflows and dependabot.
- `scripts/setup-nextcloud.sh` and `scripts/cloud-session-start.sh` hold
  now. What didn't: the server branch defaulted to the newest (now
  `stable35`); Composer needs `COMPOSER_ALLOW_SUPERUSER` as root and, in
  a cloud session, `preferred-install source` (the proxy refuses the
  archives of other repositories; the first installation took 17 minutes
  of timeouts before that); `reuse` from Ubuntu 24.04 is 2.1 and can't
  read `REUSE.toml`; the test server needs `127.0.0.1` as a trusted
  domain and no brute-force delays.

Decided (where the specification was silent), see
[decision 0001](decisions/0001-stack-and-layout.md):

- Clients other than the web UI send the header `OCS-APIRequest: true`;
  without it the answer is 412. It is in the contract.
- The 401 for wrong credentials comes from the server itself and has no
  `code`; the contract describes it so.
- API tests use real HTTP; the contract check is stricter than the
  contract (no undescribed fields).
- The licence check covers what is shipped, not the build tools.

Left out, and why:

- MariaDB/MySQL in CI: one database beside SQLite is enough (`AGENTS.md`),
  and that is PostgreSQL.
- Nothing of the model; that starts with milestone 1.

Measured:

- `just check` on the cloud session: 8.5 s.
- A request to the API takes about 20 ms on the test server (PHP's
  built-in web server, SQLite, an app password).
- The frontend bundle of the empty page: 166 kB (60 kB gzipped).

### 1. Wardrobes and grants — `m01-wardrobes-grants`

Built:

- Migrations for wardrobes, grants (all three scopes in the schema), the
  grantees' choices (`merged`) and the log of changes.
- The access service (`lib/Access`): `AccessService` loads a `Viewer`,
  the user's own wardrobe and the grants that apply to them, once per
  request; the rules are in `Viewer` and unit-tested without a database.
- The API: `GET`/`DELETE /wardrobe`, `GET /wardrobes`, `/wardrobes/{id}`,
  `/grants` and `/grants/{id}` for the owner, `/received-grants` and
  `/received-grants/{wardrobe}/{id}` with `PATCH {merged}` for the
  grantee. Lists are paged with `limit` and `cursor`.
- Conditional writes (`If-Match`, `If-None-Match: *`) with the current
  state in the answer, and `ChangeLog`, which every write records in.
- The harness of the wall tests: `tests/Support/Wall.php` (the survey and
  the by-id comparison) and `tests/Api/Wall/WallTestCase.php` (the
  world: an owner, a viewer by a grant to a user, an editor by a grant
  to a group, an outsider, a former grantee).
- Clean-up when a Nextcloud user or group is deleted, recorded in the log
  of changes for the owners of the grants that go.

Decided (where the specification was silent), see
[decision 0002](decisions/0002-access-and-ids.md):

- Ids are unique within a wardrobe, not on the server, so that using
  someone else's id tells nothing. Clients key by wardrobe and id.
- `If-Match` is optional; without it the last write wins. Sending the
  same again changes nothing, not even the `etag`.
- A grant of a scope that is not implemented is refused with 422
  `scope_not_implemented`; if a row existed anyway it would open nothing.
- Of several grants the strongest permission counts, and a wardrobe is
  merged for a user if they merged any grant that covers it.
- A second grant for the same grantee and scope is refused (409
  `grant_exists`), and a wardrobe can't be granted to its owner.
- `DELETE /wardrobe` deletes the own wardrobe; the next request makes a
  new one.
- An id in a write that is not a lower-case UUID is 400.
- A grantee is stored with the id as Nextcloud writes it, whatever case
  the client sent.

Left out, and why:

- Grants on a category or an item: not in the first version (§13).
- What a grant means for anything but the wardrobe itself: each later
  milestone adds its entities to the access check and to the wall.

Measured:

- 50 API tests in 23 s, of which the tests with groups take most (a
  change of a group's members goes through `occ`, about 0.3 s each).
- The wall tests fail when the access check is broken on purpose
  (every grant applied to every user: 4 of 7 fail).

Open:

- Grants ignored the administrator's settings for sharing. Done after the
  review; see "After the milestones".

### 2. Categories and the other lists — `m02-categories`

Built:

- Migrations for layers, storage places, kinds of care, categories and
  attribute definitions.
- `EntityService` and `EntityController`: what the five have in common
  (list, read, `PUT`, delete, the wardrobe they are in, conditional
  writes, the log of changes), each with its own validation. `Input`
  collects every mistake of a body by its member.
- Validation: cycles in the trees of categories and storage places,
  references that must be in the same wardrobe, deleting what is in use
  (409 `in_use` with `count`), the types of attributes with their options
  and units, the key and type of a definition that can't change.
- `AttributeTypes::checkValue`, which milestone 3 validates the values
  of items with.
- The seed (`lib/Seed`): layers, kinds of care, a tree of categories and
  attribute definitions, given to a wardrobe in the transaction that
  makes it, in the language of its owner.
- The wall tests cover the five kinds: seeded and made, by id with and
  without `?wardrobe=`, writes that name the wardrobe or refer to
  something in it, lists narrowed to it.
- `scripts/api-tests.sh` disables and enables the app before a run, so
  that new migrations are applied to a server that is already installed.

Decided (where the specification was silent), see
[decision 0003](decisions/0003-lists-and-seed.md):

- A category with subcategories and a storage place with places below it
  are in use too, and can't be deleted.
- Deleting a category deletes its attribute definitions.
- Options of a choice are `{value, label}`; items store the value.
- A category has a `body_zone` (optional), so that the picture of an
  outfit can arrange items without the code naming a category.
- A measurement has one of a fixed list of units; values are not
  converted.
- `PUT` replaces: a member that is left out is null or its default,
  except `position`, which stays.
- The seed is PHP, so that it is translated with the app.

Left out, and why:

- Counting items in "in use": the items come with milestone 3, which
  adds their columns to `Tables::USED_BY`.
- Orphaned values: they are a matter of items (milestone 3).
- Reordering several entities in one request: a client sends the ones
  whose position changed.

Measured:

- 98 API tests in 70 s (50 in 23 s before): every test starts with new
  wardrobes, and making one now writes about 50 rows of seed and as many
  of the log of changes.
- The wall tests fail when the lists are read without their wardrobe on
  purpose: 8 of 8.

### 3. Items and photos — `m03-items-photos`

Built:

- Migrations for items, the history of their states, conditions and
  photos.
- Items (`ItemService`): the fixed fields of §5, the values of
  attributes checked against the category and those above it, orphaned
  values kept, the state with its history (`/items/{id}/states`), and the
  list with its filters (category with subcategories, state, tag, colour,
  brand, storage place with the places in it, attribute value, open
  condition, owner, `mine`, free text), `sort` and the cursor.
  `/suggestions` gives earlier values of a field.
- Conditions (`/conditions`), which an item is shown with as
  `open_conditions`.
- Photos: the record (`/photos`), then the original and the mask as
  uploads, the cut-out made by the server (`lib/Photo/Images.php`, GD),
  thumbnails in four sizes kept in the app's data, and every file served
  by `/photos/{id}/{original|mask|cutout|displayed}` after the access
  check. The files are in the owner's files (`lib/Photo/PhotoFiles.php`),
  in a folder the user chooses (`/settings`), referred to by file id.
- `Viewer::item()`: the one place that says whether a viewer sees an
  item. Conditions and photos ask it about their item.
- The wall tests cover items, conditions, photos, every file of a photo
  and its thumbnails, the filters that name something of the owner's,
  and `/suggestions`.
- A fix for milestone 2: `EntityService` got hooks (`sees`, `afterPut`,
  `beforeDelete`, `refine`, `wardrobeFor`) instead of a second base
  class.

Decided (where the specification was silent), see
[decision 0004](decisions/0004-items-and-photos.md):

- A photo is a record first and gets its files by separate requests, so
  that the record syncs like everything else and an upload can be
  repeated.
- The mask has the size of the photo as it is looked at, after the
  orientation in its metadata.
- The cut-out is at most 1600 pixels on its longer side, a PNG; what the
  mask hides is transparent black, so nothing of it is in the file.
- `missing` is found when a photo is asked for by id, for its item or
  for a file, and remembered; other lists say what was last seen.
- Deleting a photo, an item or the wardrobe deletes the files the app
  wrote (they are in the owner's bin).
- The list of items is one list in one order across wardrobes; it is
  filtered and sorted in PHP after the rows of the visible wardrobes
  were read.
- A value of an attribute that the body leaves out is cleared if it
  could still be one; what can't be a value any more is an orphan and
  stays until the body's `orphaned` leaves it out.

Left out, and why:

- `wear_count`, `last_worn`, `wears_since_care`, `care_due` and
  `cost_per_wear`, and the filter `care_due`: they come with the events
  they are computed from (milestone 5).
- The pretty image and `stale`: milestone 9. `displayed` already has the
  value `pretty` in the contract.
- Moving an item to another wardrobe (§9): milestone 11, with the rest
  of sharing.
- HEIC and AVIF originals: GD can't read them. A client converts first.
- Imagick: not used, so that the server needs nothing but GD.

Measured:

- 127 API tests in about 100 s, 80 unit tests in 0.7 s.
- The cut-out, on the cloud session, with PHP's loop over the pixels of
  the scaled image: 0.13 s for a photo of 1600×1200, 0.53 s for
  4000×3000, 1.36 s for 8000×6000; most of it is decoding. A thumbnail
  of 256 pixels from an original: 0.03 s, 0.17 s and 0.60 s. GD holds a
  decoded image at four bytes a pixel outside PHP's memory limit: about
  200 MB for the largest photo that is accepted (50 megapixels).
- The wall tests fail when the files of a photo are served without the
  access check on purpose: 3 of 8.

### 4. Combos and outfits — `m04-combos`

Built:

- Migrations for combos and their members.
- `ComboService`: a combo with its members (items, nested combos, open
  slots), each with a layer and a placement; `listed` for outfits; the
  list with `listed`, `tag`, `item` (at any depth), `mine`, `owner`, `q`
  and `sort`.
- Cycles are refused at any depth.
- `GET /combos/{id}/items`: the combo flattened, each item once with the
  layer it is worn in and the path of members that leads to it, and the
  open slots.
- Across wardrobes: a member may be an item or a combo of any wardrobe
  the author sees. `ComboService::visibility()` decides which combos
  exist for a viewer: their own, and those of others whose items, slots
  and nested combos they may all see. Every path asks it. In the
  viewer's own combos, what they may not see is a gap (`missing`).
- `ComboMembers`: an item that is deleted leaves the combos it is in, a
  combo that is deleted the combos it is nested in, a wardrobe that is
  deleted the combos of other wardrobes. A retired item stays and is
  counted in `unavailable_items`; the combos' `etag` changes with it.
- The wall tests: combos in the survey and by id, and a test in which
  the owner's grantees are outsiders to combos that hold a third
  user's item, directly and two levels down.

Decided (where the specification was silent), see
[decision 0005](decisions/0005-combos.md):

- Deleting an item is never refused because of a combo; it leaves them.
- A retired item stays in its combos.
- A slot's category and a member's layer are of the combo's own
  wardrobe.
- An item that the owner of a combo can no longer see is a gap in it,
  without anything of the item, and comes back with the grant. For
  everyone else the combo doesn't exist (decided in the review; at first
  it was hidden from its owner too).
- The default layer of an item is that of its category; a nested combo
  keeps its layers unless `keep_layers` is false.
- Members are part of the combo and replaced with it.

Left out, and why:

- The picture itself: placements are stored and returned; the automatic
  arrangement is specified and built with the web UI (milestone 8).
- Filling slots: that happens when an outfit is worn (milestone 5).

Measured:

- 137 API tests in about 125 s.
- The wall tests fail when hidden items are ignored on purpose: the
  test for combos with a hidden item fails.

Open:

- An id of a combo that is hidden from someone who may edit its
  wardrobe can't be used by them for a new combo: the answer is 403,
  which tells that the id is taken. It needs the id, which only someone
  who saw the combo earlier has. See decision 0005.
- For milestone 8: the views have to show gaps, and send them back.

### 5. Wearing and care — `m05-wear-care`

Built:

- Migrations for wear events and care events with their items.
- `WearService`: an event with a date, an optional time, a status
  (`planned` or `worn`), the outfit it started from, note, rating,
  occasion, who logged it, and the items that were worn with their
  layers. The list with `status`, `from`, `to`, `item`, `outfit`,
  `mine` and `sort`; earlier occasions through `/suggestions`.
- Shown per item (§9): who may see the event's wardrobe sees it with
  the items they may see; who may see only an item of it gets it
  `partial`, with nothing but that, when and by whom.
- `CareService`: an event with items of one wardrobe, a kind and a
  date.
- The derived values of an item: `wear_count`, `last_worn`,
  `wears_since_care`, `care_due`, `cost_per_wear`; the item list
  filters by `care_due` and sorts by `wear_count` and `last_worn`.
- `POST /items/{id}/move`: an item of one's own to a wardrobe one may
  edit, with its photos (into the new owner's files), states,
  conditions and care events; wear events and combos go on referring
  to it.
- `ItemEvents`: what happens to events when an item, an outfit or a
  wardrobe goes, and which items are told to have changed.
- The wall tests: wear and care events in the survey and by id, and a
  test in which an event holds items of two wardrobes and each viewer
  sees only what they may.

Decided (where the specification was silent), see
[decision 0006](decisions/0006-wearing-and-care.md):

- A wear event belongs to a wardrobe; a partial event carries only its
  visible items, date, time, status and `logged_by`, and a planned one
  is partial only for the owner of the item (decided in the review).
- Items and an outfit the writer can't see stay in an event they edit.
- Who may see an item may log wearing it and caring for it, and change
  what they logged (decided in the review; at first it needed the
  permission to edit the item's wardrobe).
- Layers of an event are of the event's wardrobe.
- The client fills an outfit's slots and sends the items; the server
  never changes or makes an outfit.
- A wear counts since a care if it was on a later day, or on the same
  day and marked worn after the care was logged.
- A care event has no side effect on the state of its items.
- Moving is a `POST` that can be repeated.

Left out, and why:

- A server-side "wear this outfit" that fills slots: the client has the
  flattened list and the choice is the user's.
- Statistics and the calendar: milestone 10.

Measured:

- 148 API tests in about 150 s on SQLite.
- The wall tests fail when a wear event shows items the viewer may not
  see on purpose: the per-item test of the wall and the one of the wear
  tests fail.

Open:

- For milestones 7 and 10: the views must offer wearing and care to who
  may only see an item.
- The `api-test` recipe passes its arguments unquoted, so a filter with
  `|` in it has to be run one name at a time. The attribute of `just`
  that would fix it needs a newer version than the one installed here
  and in CI.

### 6. Sync, export and import — `m06-sync-export`

Built:

- `GET /changes`: the change feed over every wardrobe a user may see,
  with `cursor`, `has_more` and `reset`, deletions, and wear events of
  other wardrobes as they are shown per item.
- Positions of changes given under a lock, so the feed's order is the
  order of commits; a daily job that forgets deletions after 400 days.
- `GET /export` and `POST /import`: a ZIP archive of one's own wardrobe
  with the originals and masks of its photos
  ([`docs/export-format.md`](export-format.md)).
- A combo's `etag` changes when a combo nested in it changes, and wear
  events that name an outfit are told again when the outfit changes.
- The wall's survey reads the whole feed and the export of each user.

Decided (where the specification was silent), see
[decision 0007](decisions/0007-feed-and-export.md):

- A cursor is the position of the last change the user was told; it
  doesn't move with what others do.
- A changed grant, or a cursor older than deletions are kept, gives
  `reset`: the client fetches everything again.
- What is hidden from a reader comes as deleted, but only to who may
  have seen it before.
- An archive holds nothing of other wardrobes and no grants; an import
  writes only into the importer's own wardrobe, whole or not at all.
- Into an empty wardrobe an archive is read as it is; into one with
  content, `mode=skip` or `mode=replace` decides per id.

Left out, and why:

- Importing the exports of other apps: no format was named.
- A stream for large archives: the archive is built in a temporary file
  and sent from there; its size was not measured against a large
  wardrobe (milestone 10 builds one).

Measured:

- A client that follows the feed through four histories of 80 random
  changes by three users, with grants made and removed in between, has
  what a client has that fetches everything. The seed is another one in
  each run, and is printed when it fails (`WARDROBE_FEED_SEED`).
- An export imported into an empty wardrobe and exported again is the
  same apart from `exported_at` and `updated_at`.
- The wall found two leaks in the first version of the feed, both
  fixed: a cursor that carried the server-wide position, and
  deletions told for combos the reader never could see.

Fixed in the maintainer's review:

- The feed follows the rules for gaps and plans (decisions 0005, 0006):
  who only sees an item is not told of plans for it, and the owner of a
  combo is not told what happens to an item that is a gap to them.
- Combos around a combo with a changed item are told, too.
- An import with `replace` that failed had already deleted the photos it
  was to replace. Files are now touched only after everything is in.
- A photo's file that is there and can't be read makes an export fail
  instead of being left out of the archive without a word.
- Gaps are left out of an export.
- `zip` is among the requirements of the app.

Fixes to earlier milestones:

- `EntityService::put` records the change after the entity's parts are
  stored (it was before), so the log sees a combo with its members.
- The migration of milestone 5 failed on Nextcloud 34 (a native type
  for the schema's table, which 34 gives as Doctrine's). Fixed on
  `m05-wear-care`, whose pull request was still a draft, and merged
  into this branch.

### 7. Web: items and lists — `m07-web-items`

Built:

- The web UI as a Vue app in Nextcloud's page: a navigation, and views
  for the items, an item, the item form, the categories with their
  attributes, and the layers, storage places and kinds of care.
- Items: a grid of pictures and a table, with the filters of the API
  (search, category, state, storage place, tag, colour, brand, open
  remarks, due for care) and its orders; selection of several for a
  change of state, storage place or tag, or to delete them.
- The item page: photos (upload, order, role, the remark a photo of
  damage belongs to), every field with a value, remarks (add, change,
  resolve, delete), and the history of states, wears, care and outfits.
- The item form: every field of §5 and, by type, the attributes the
  category and those above it define; orphaned values can be removed.
- The lists: the tree of categories with every field of §4 and the
  definitions of attributes with options and units; layers, storage
  places and kinds of care.
- `src/api`: the API behind a transport, with one over HTTP and an
  in-memory fake for the tests of the views (`src/testing/`).
- `just web-smoke` and `just serve` (`scripts/web-smoke.sh`).
- The files of a photo are served without the request token, so that
  an image element can load them (tested, with the wall).

Decided (where the specification was silent), see
[decision 0008](decisions/0008-web-ui.md):

- The address of a view is after the `#`; the server knows one page.
- Form controls are HTML's own with Nextcloud's styles, each with a
  label; Nextcloud's components for the page, navigation, buttons,
  notes and empty states.
- No state library: one store for the lists, views read what they show.
- A change in bulk is one request per item, each for the version that
  was shown; it stops at the first failure and says how far it got.
- A write names the version it changes; a conflict is said, never
  overwritten.

Left out, and why:

- Icons: a category's `icon` is entered as a name and not drawn. An
  icon set with all names is some megabytes; which names the app ships
  is decided with the outfit views (milestone 8).
- The filter by an attribute's value (`attr[key]`): the API has it, the
  view doesn't yet.
- Moving an item to another wardrobe, and marking what is shared:
  milestone 11, with the sharing view.
- Logging a wear or a care from the item page: milestones 8 and 10,
  with the outfit and calendar views. The page shows the history.
- `web-smoke` in CI: it needs a browser there; it runs locally and is
  not part of `just check`.

Measured:

- 44 tests of the views against the fake API, among them one per view
  that every control has a label, every button a name and every image
  an alternative.
- `just web-smoke` in a headless Chromium against Nextcloud 35 on
  SQLite: an item made with the form, a photo uploaded and shown, a
  remark added, every view opened, without an error of the page or the
  API. I looked at its screenshots: the views are laid out and
  readable; whether they look right is the maintainer's to say.
- The built app: 452 kB of JavaScript (148 kB gzipped), 43 kB of CSS.

Fixed in the maintainer's review:

- Another state in the item form or for several items kept the date and
  the note of the last one, so the history was wrong. It begins today.
- Today is the user's day, not that in UTC.
- Of several photos uploaded to an item without one, only the first is
  the main one; a file that is refused leaves no empty photo behind.
- The page of an item says who wore it or cared for it, if it was
  someone else.
- A failed save keeps what was typed. In the categories, trying again
  after a conflict no longer overwrites the other change.
- Nothing was said when the server couldn't be reached.
- New entries can be made on a server without HTTPS.
- The filters are part of the address; deleting several items is asked
  twice; an answer that comes late doesn't replace a newer one.
- The form of a category opens beside the tree and takes the focus; long
  labels on the page of an item no longer run over the values.
- `web-smoke` keeps its sessions in a folder of its own, can use another
  Chromium (`WARDROBE_SMOKE_BROWSER`), and its pictures show whole pages.
- The filters are folded away behind a button that says how many are set,
  with the search and the order always in sight; the pages use the width
  of the window, and labels and controls of a row line up.
- Categories are ordered by dragging them, next to another one or into
  it, and attributes by their handle; Alt with the arrow keys does it on
  the keyboard. No position is typed any more. Kinds of care stay in the
  order they were made in.
- The number of wears of a category is labelled as what it is: the usual
  one, for items without their own.
- The line of such a drag starts at the level the category lands at, and
  is where it lands; at the end of a branch, dragging to the side says how
  far out it goes.
- Photos, remarks, categories, attributes, storage places and kinds of
  care are deleted only after a second yes, as items were.
- Names with an apostrophe or an ampersand are shown as they were typed.
  Nextcloud's `t()` escapes for HTML what it fills in, and Vue does so
  again; `src/l10n.ts` leaves it to Vue, and eslint refuses the other one.
- An item can say itself after how many wears it wants care; the number of
  its category is for those that don't (decision 0006). The Android app
  works out `care_due` by itself and has to follow.
- Layers are no longer listed and named, and a category's usual layer is
  not shown (decision 0008). The editor of outfits, in milestone 8, shows
  them without names and adds them on demand.

Open:

- Keyboard use was checked by construction (links, buttons, labelled
  controls, no handler on anything else), not by walking through the
  views with a screen reader.

### 8. Web: outfits and the mask editor — `m08-web-outfits`

Built:

- The arrangement of an outfit's picture: `docs/outfit-layout.md`, the
  function `src/outfit/layout.ts`, and ten examples as data in
  `api/fixtures/layout/` that the tests run.
- `OutfitPicture`: the pieces of an outfit where the arrangement or
  their placement puts them, layers that can be switched off, and, when
  arranging, pieces that are dragged or moved with the keyboard. A
  nested combo moves as a block.
- The outfits as a list of pictures (with search, tags, and the
  building blocks on request), the page of an outfit with its layer
  switches and what it is made of, and the editor of its name, tags,
  note and members: items, combos and slots, by layer from the body
  outwards. Layers have no names; one is made by dropping a piece between
  two others (review, decision 0009).
- A piece that isn't shared with the user any more is a gap: said on the
  page, kept, moved or taken out in the editor, left out when worn.
- "Wear this": every piece can be swapped for another of its category
  or left out, slots are filled, other items added; day, time, status,
  occasion, rating and note. It is logged in the wardrobe of who wears it.
- The mask editor: a brush that hides or brings back, in a size, with
  undo and redo, "hide everything" and "show everything"; saving sends
  the mask in the photo's size, and the mask can be removed. Reached
  from each photo of an item.
- `just web-smoke` makes garments with drawn pictures and their masks,
  cuts a photo out in the editor, makes an outfit with the editor,
  switches a layer, drags and moves pieces, wears the outfit, and moves
  a nested block, against the real server.

Decided: [decision 0009](decisions/0009-outfit-picture.md).

Left out, and why:

- A picture in the editor of an outfit's members: the layers come from
  the server, for what is stored (decision 0009). The outfit is
  arranged on its page.
- Scaling and turning with the pointer: there are keys for it (`+`,
  `-`, `R`), and no handles on the pieces.
- Zooming in the mask editor, and a soft brush. The image is at most
  640 pixels wide on the screen, so fine edges are the prettifier's
  (milestone 9).
- The outfit list reads every outfit in full; nothing is kept.

Measured:

- 70 tests of the web UI (25 before): the twelve of the arrangement
  with its ten examples, the loader, the picture, the four views and
  the mask editor, each view with the check that every control has a
  label.
- `just web-smoke` twice in a row without an error of the page or the
  API. It found two faults that the tests with the fake didn't: going
  from one outfit to another showed the first, and Nextcloud's style
  for buttons painted a background behind a piece that was taken hold
  of. Both are fixed, the first with a test.
- The built app: 490 kB of JavaScript (157 kB gzipped), 45 kB of CSS.

Pictures, drawn by `just web-smoke` in a headless Chromium against
Nextcloud 35, of garments that are outlines in one colour. Whether the
arrangement is acceptable is the maintainer's to say:

| | |
|---|---|
| ![A T-shirt, a jacket beside it, jeans, a cap and an open slot for shoes](pictures/outfit-rainy-day.png) | ![The same without the jacket](pictures/outfit-rainy-day-without-outerwear.png) |
| "Rainy day", nothing placed: T-shirt and jacket share the upper body, the slot for shoes is open | The same with the layer "Outerwear" switched off |
| ![The jacket dragged to the right, smaller and turned, and the jeans moved](pictures/outfit-rainy-day-arranged.png) | ![A dress, sneakers, a cap and a bag](pictures/outfit-summer.png) |
| The jacket dragged aside, scaled and turned, the jeans moved with the keyboard (since milestone 14) | "Summer": a dress takes the whole body (from the list, smaller) |
| ![A block of T-shirt and jeans under a jacket, with sneakers, a cap, a bag and a scarf](pictures/outfit-weekend.png) | ![The block of T-shirt and jeans moved to the left, under the jacket](pictures/outfit-weekend-block-moved.png) |
| "Weekend": the block "Basics" (T-shirt, jeans) is arranged by itself, so the jacket covers the T-shirt | The block moved to the left with the keyboard: both pieces move, and stay in their layers (since milestone 14) |

The mask editor, after painting around the block that stands for a
garment and a dab in the corner:

![The mask editor with the background of a photo hidden](pictures/mask-editor.png)

Open:

- In "Weekend" the jacket covers the T-shirt of the nested block
  completely. That follows from the rule that a block is arranged by
  itself; a rule that fans pieces across blocks would be a change of
  `docs/outfit-layout.md` and its examples.
- The keyboard paths were walked by `web-smoke` and the tests, not
  with a screen reader.

### 9. The prettifier — `m09-prettifier`

Built:

- The provider interface (`lib/Prettifier/Provider.php`), a fake that
  calls nobody and is offered only where the server's `config.php` has
  `'wardrobe.prettifier_fake' => true`, and Google's Gemini API as the
  real one.
- The administrator's settings (`/admin/prettifier`): provider, model,
  key, attempts per user and month. The key is a sensitive value of
  the server's configuration and is in no answer.
- Attempts (`/pretty-attempts`): asked for with an id of the client,
  `pending` until `done` or `failed` with a code, kept until discarded,
  accepted to become the photo's pretty image. Worked on after the
  answer where PHP runs under FPM, and by the background job
  `WorkPrettyAttempts` otherwise.
- The photo: the file `pretty`, `has_pretty`, `pretty_stale` (set by a
  new mask, dismissed or replaced by the user), `displayed: pretty`.
  The pretty image is in the export and read by the import.
- The web UI: a photo's "Pretty image" page (what is sent, the hint,
  what is left this month, the attempts next to the cut-out, each to
  use or discard, the reason of a failure in words, asking again every
  three seconds while one is pending), and the administrator's page.
- The picture of an outfit draws cut-outs, not pretty images (an
  item's `photo.has_mask`).
- `just prettifier-trial <picture>`: one call to the real provider with
  the stored key, for the maintainer.
- `just web-smoke` walks through it with the fake: an administrator
  switches it on in the settings page, an attempt is asked for, made
  by the background job and used, and one is refused.

Decided: [decision 0010](decisions/0010-prettifier.md).

Left out, and why:

- A second real provider: the interface is there, the need is not.
- Retrying when the provider is busy: the attempt fails at no cost and
  the user asks again.
- A count of attempts that survives `DELETE /wardrobe` (decision 0010).
- Translations of the new texts: with all others, in milestone 11.

Measured:

- 166 API tests (156 before). The ten of `PrettyTest` run against the
  fake through the administrator's API and the background job (run
  with `occ background-job:execute`): the settings and who may change
  them, an attempt from request to image, accepting and discarding,
  stale images, each failure with its code, the limit, who sees
  attempts, export and import, and the key. The key test sets an
  invented key, makes the fake throw an exception that contains the key
  and the hint, and then looks for both in every answer, in the whole
  `nextcloud.log` and in `occ config:list`: they are in none, and the
  log has the attempt's id, `provider_failed` and the exception's class.
- The wall: the paths of the pretty image and of the attempts are in
  `Wall::BY_ID`, `/prettifier` and `/capabilities` in the survey, and
  the world has an accepted attempt and a pending one of a grantee. An
  outsider who asks for an attempt of the owner's photo gets what they
  get for a photo that doesn't exist.
- 99 unit tests (80 before): the Gemini provider with a client that
  answers what the test says (what is sent, and the kind of every
  answer without an image, with and without the client's exception),
  the fake, and that the fake is offered only with the switch.
- 81 tests of the web UI (70 before).
- After the review: an item that moves to another wardrobe takes its
  pretty images and attempts along (they were left behind), with a
  test. Pretty images stay for who may edit (decision 0010).
- `just web-smoke` with the prettifier in it, without an error of the
  page or the API.
- The built app: 504 kB of JavaScript (161 kB gzipped), 45 kB of CSS.
- No call to a real provider was made, and no real key was used.

The attempts of a photo after the walk of `just web-smoke` (the fake
answers with the cut-out on white, so there is nothing pretty to see),
and the administrator's page:

| | |
|---|---|
| ![Two attempts, one in use and one that the service refused](pictures/pretty-attempts.png) | ![The settings: service, model, attempts per user and month](pictures/prettifier-settings.png) |

Open:

- The real provider was never called. See "Needs the maintainer".
- Work after the answer (`fastcgi_finish_request`) is not exercised by
  the tests: they run on PHP's built-in server, where the job does the
  work. The path is twelve lines (`lib/Prettifier/AfterResponse.php`)
  around the same `PrettyService::work()` the job calls.
- That a claim older than five minutes is taken over, and that an
  attempt fails after three tries, is not tested: the tests can't move
  the server's clock.

### 10. Calendar, packing lists, statistics — `m10-calendar-stats`

Built:

- Packing lists: `/packing-lists` (migration `Version000800`,
  `PackingService`, `PackingMembers`), with members that are items and
  combos of the list's wardrobe and a `packed` mark each. In the change
  feed (`packing_list`), the export and the import (`packing_lists`).
  An item that is deleted or moved and a combo that is deleted leave
  the lists.
- Statistics: `GET /statistics` (`StatisticsService`) for the wardrobes
  a user sees or one of them, and a period: totals, most and least
  worn, not worn for a number of days, cost per wear, wears by category
  and by layer, care by kind.
- The web UI: the calendar by month (a table of weeks) and by week (a
  list of days) with what was worn and what is planned, a way to log or
  plan for each day, "worn" on what is planned; a form for a wear event
  (day, time, status, an outfit whose items can be taken over, items
  with occasion, rating, note; delete); the packing lists
  and a list (tick, add an item or an outfit, take off, name, days,
  note, delete); the statistics as tables. After the review: layers
  are not shown in the form and the statistics, the calendar says who
  logged what isn't the user's own, and a packing list is told of a
  hidden combo only to those who see it (it got a new etag for
  everyone). The web UI took the owner of a wardrobe for a text, while the
  API gives an id and a name, so an item's history named the user on
  their own entries since milestone 7; the fake server answers as the
  API does now, and `just web-smoke` looks for it in the calendar.
- `just web-smoke` plans a day with an outfit, marks it as worn in the
  week view, opens it, makes and packs a list, and opens the statistics.

Decided: [decision 0011](decisions/0011-calendar-packing-statistics.md).
The calendar needed nothing new in the API: wear events had `planned`,
`from` and `to` since milestone 5.

Left out, and why:

- Charts: tables with a bar for a share say the same, and need no
  dependency.
- A calendar by day, and dragging an event to another day: the form
  changes the day.
- Statistics by who logged a wear.
- Care events in the calendar: the item page has them.
- Translations of the new texts: with all others, in milestone 11.

Measured:

- 174 API tests (166 before) in 6 min 10 s: five of `PackingTest`,
  three of `StatisticsTest`. The feed's random test now also writes and
  deletes packing lists, and the transfer test carries one through
  export and import.
- The wall: `/packing-lists` and two forms of `/statistics` are in the
  survey, packing lists in `Wall::ENTITIES` and `BY_ID`, and the world
  has a list with an item and a combo. An outsider can't put an item or
  a combo of the owner on a list of their own, and is answered as for an
  id nobody used. With the statistics reading every item on purpose
  (not only those the access check gives), 12 of the 13 tests of
  `WallTest` and `StatisticsTest` fail.
- `/statistics` on the test server, for a wardrobe of 300 items and
  1000 wear events of three items: 62 ms (42 kB); one month of it
  57 ms; with `limit=100` 135 ms (334 kB). `/items?limit=100` takes
  71 ms there.
- 92 tests of the web UI (81 before).
- `just web-smoke` with the calendar, a packing list and the statistics
  in it, without an error of the page or the API.

A month of the calendar, a packing list and the statistics after the
walk of `just web-smoke`:

| | | |
|---|---|---|
| ![December with one outfit worn and one planned](pictures/calendar-month.png) | ![A list with an item packed and an outfit to pack](pictures/packing-list.png) | ![The statistics: totals and the most worn items](pictures/statistics.png) |

Open:

- Two people who tick the same list at the same moment: the second
  gets "someone else changed this" and has to reload (decision 0011).
- The calendar shows a week beginning on the day Nextcloud says for
  the user's locale; that was only tried with the default (Sunday).

### 11. Sharing and finishing — `m11-sharing-release`

Built:

- The sharing view: the grants made on the own wardrobe (share with a
  user or a group, to look or to look and change; change that; stop
  sharing) and the grants received, with who they came through and the
  switch "Among my own" (`merged`). Users and groups are looked up
  through Nextcloud's own search.
- Shared things marked and filtered everywhere: a mark with the owner's
  name in the grid and list of items, an item's page, the outfits and
  an outfit's page, the calendar, the packing lists and a list's page,
  and the statistics; the owner in the name where things are picked
  from a list; "Everything I can see" or "Only my own" in the
  navigation, for every list; nothing of either for a merged wardrobe.
- `mine` on `GET /packing-lists` and `GET /statistics` (the contract
  and its changelog say so), as items, combos and wear events had it.
- The settings view: the folder for photos, the export as a download,
  the import with the choice for what is there already and a table of
  what was read.
- German: `l10n/de.json` and `de.js`, all 535 texts of the web UI and
  the seed, and `scripts/l10n.mjs` (`just l10n`, in the static checks)
  that fails on a text without a translation.
- For the app store: name, summary and description in English and
  German, documentation links, six screenshots (`docs/pictures/`, from
  the walk's invented data), `CHANGELOG.md`.
- `README.md` for users and for administrators, and how to release.
- `just release`: `scripts/check-appinfo.php` (also `just appinfo`),
  then `build/release/wardrobe-<version>.tar.gz` with
  `THIRD-PARTY-NOTICES.txt`, then a check of what is in it. CI builds it
  in the tests' job, in place of the bare build of the web UI.
- `just web-smoke` and `just serve` make a second user whose language
  is German. The walk shares the first user's wardrobe with them,
  exports it, and as the second user sees it marked in German in every
  list, leaves it out, merges it and takes that back, and reads the
  export into their own, empty wardrobe.

Fixed in the maintainer's review:

- The German of the texts the review changed or added in milestones 4 to
  10 (549 texts now), and the texts it removed. German is nice to have:
  a text without it is named by `just l10n` and no failure any more.
- Names in the sharing view, the marks and the pickers are shown as they
  were typed, and sharing works on plain http (`newId`).
- The table of an import has no row for layers, which the web UI doesn't
  show as things; the README no longer says they can be renamed, and
  names the Exif extension as a requirement.
- The calendar doesn't say who logged an entry twice, by name and by the
  mark.
- Still open: the pictures in `docs/pictures/` show the web UI before
  the review. They are made anew after its rework.

Fixed on the way, from earlier milestones:

- The web UI took a wardrobe's `owner` for a string; the contract has
  had an object with `display_name` since milestone 1. Only the
  statistics view (milestone 10) showed it, and would have shown it
  wrongly on a real server. The type and the fake are corrected.
- A stray, empty JSDoc block in `scripts/web-smoke.cjs` (milestone 10).

Decided: [decision 0012](decisions/0012-sharing-view-and-release.md).

Left out, and why:

- Grants on a category or an item: not in the first version (§13); the
  sharing view shares a whole wardrobe and shows a received grant's
  scope as that.
- Deleting the own wardrobe from the settings (`DELETE /wardrobe`
  exists): not asked for by the milestone, and not something to offer
  next to "Import" without thought.
- The categories and the other lists of a shared wardrobe as views of
  their own: the list views show the user's own; an item's form uses
  the lists of the item's wardrobe.
- Formal German, and translators' tooling (see decision 0012).
- Signing and publishing: the maintainer's.

Measured:

- 175 API tests (174 before) in 6 min 0 s: one more in `SeedTest`, for
  a user whose language is German (the starting set, and the page
  loading `l10n/de.js`); `PackingTest` and `StatisticsTest` ask with
  `mine` before and after a wardrobe is merged; the wall's survey has
  `/packing-lists?mine=true` and `/statistics?…&mine=true`.
- 98 tests of the web UI (92 before): the sharing view (two), the
  settings view (three), and one in `App.test.ts` that walks eight views
  as a user with a shared wardrobe: marked in each, left out of each
  list with "Only my own", unmarked in each once merged.
- 535 texts, all translated; `just l10n` fails on one that is not
  (tried by changing a text: the run named it as not translated).
- `just release`: `wardrobe-0.1.0.tar.gz`, 507 kB, 107 files, the same
  checksum from two runs on one commit. `info.xml` is valid against the
  schema of stable35's server; with `nonsense` as its category the check
  fails and names the line.
- The package instead of the checkout linked into the test server:
  `PageTest`, `SeedTest`, `GrantTest` and `TransferTest` (36 tests)
  pass. So what is packed is enough to run.
- `just web-smoke` with two users, without an error of the page or the
  API: the search finds the second user by a part of the name; the
  second user's page is in German; the export of nine items with their
  photos is read into the second user's wardrobe, who then sees each
  item twice, once marked, and only their own with "Only my own".
- The web UI's script is 553 kB (172 kB compressed), its style sheet
  47 kB.

The first user's sharing view, and the second user's items, in German,
after the walk of `just web-smoke`:

| | |
|---|---|
| ![The sharing view with one grant and the form to share](pictures/sharing.png) | ![The items of another user, each marked "Geteilt von", in a German page](pictures/shared-items-de.png) |

Open:

- The export in the browser is held in memory before it is saved
  (decision 0012); how large a wardrobe that carries was not measured.
- The choice of what is shown is per browser, not per user: a second
  device starts with everything.
- A grant to a group the user is in and a grant to the user on the same
  wardrobe are two rows in "Shared with you", each with its own switch;
  the wardrobe counts as merged if one of them is.

## After the milestones

Reviewed by the maintainer and merged in December 2026. What comes after
is a branch from `master` each.

### The administrator's restrictions of sharing — `sharing-restrictions`

- A grant is refused where the server would refuse a share (403,
  `sharing_restricted`): sharing switched off, users who may not share,
  only within one's own groups, not with groups. Lowering and removing
  always work, and what was granted before stays.
- Within one's own groups only, a grant ends when two users have no group
  in common any more.
- The app needs Nextcloud 34.0.2 now, where the event it asks was added.

Decided: [decision 0013](decisions/0013-sharing-restrictions.md).

### Borrowers and co-owners — `borrowers-history`

- Who may only look at a wardrobe sees the wears and the care they logged
  themselves; who may edit sees all of it, with who it was. Before, who
  could only look learned who else used a wardrobe, also from the
  suggestions for occasions.
- The change feed tells a borrower nothing of the events of others, and
  every client starts over once.
- The sharing view says what the two permissions are for, and the page of
  an item doesn't claim that nothing was logged when the user just may not
  see it.
- Known: who may edit learns of everyone else who logs something.

Decided: [decision 0014](decisions/0014-borrowers-and-co-owners.md).

### 12. States and categories — `m12-states`

Built:

- The state `wearing`, and the names "In my closet", "Wearing" and "In
  long-term storage" in the web UI. The grid marks what is being worn as
  every other state, and the filter has it.
- Logging a wear for today sets it, in `WearService::putOn()` and
  `ItemService::wornToday()`.
- "Put back in the closet" on the page of an item that is being worn or in
  care, and for the selected items of the grid that are.
- "Log care" on the page of an item: the kind, the day and a note, and
  whether to put the item back. The web UI could show care until now, not
  log it. Who may only look can log it, too, as the API allows.
- The seed with one category per kind of thing.

Decided: [decision 0015](decisions/0015-wearing-state.md). Found while
building it:

- An import reads the wear events after the items. One of today would have
  taken items out of the closet that the archive says are in it, so what
  an archive restores changes no state.

Found in the review: logging care on the page of an item put it back in the
closet even if it had been retired or lent while the form was open. Now the
state is looked at again first, and a newer one stays.

Left out, and why:

- Logging care for several items at once: the API has it, the grid
  doesn't. It wasn't asked for.
- Changing or deleting a care event in the web UI.

Measured:

- 220 API tests and 143 tests of the web UI, all passing. `just web-smoke`
  walks through it: an outfit is worn, its four items are marked, one goes
  back with a click and one with its care.

For the Android app: the new state is in the contract, and its copy of
`api/` has to follow.

### 13. Adding an item — `m13-add-item`

Built:

- "Add item" (`ItemAdd.vue`): a photo that is chosen, dropped anywhere in
  the window or taken with the camera, and is shown at once; beside it the
  category, a name and a brand with suggestions. Only the category is
  required. The camera's button is shown where the pointer is a finger.
- The category begins as that of the newest item in the user's own
  wardrobe. The server knows it, so it holds on every device and nothing
  new is stored.
- "Save" shows the item; "Save and add another" keeps the category and
  begins again.
- A photo that fails leaves the item, and the page says why. Saving again
  uses the same item, also if it was the answer to the item that got lost.
- The full form is only "Edit" now.
- Adding a photo, with what happens if it is refused, is in `photos.ts`,
  for this page and the item's page.

Found in the review, and changed:

- Leaving during a save lost the photo, or was undone when the save ended.
  Now going elsewhere waits for the save; if it fails, the page stays and
  says why. What is being saved can't be edited or cancelled meanwhile.
- A retry after a lost answer could leave the same photo twice, or an
  empty one. A photo that is tried again keeps its id, and what is on the
  server is looked at before a failure is one (`photos.ts`).
- The form doesn't wait for the last category and the brands, and does
  without them if they can't be read.
- A photo may be dropped anywhere in the window, not only as far down as
  the form goes.
- Changing "Show" put every page up anew and lost what was entered, here
  and in all other forms. Now only the routes of the five views that list
  by that choice do so (`followsScope`).
- After a photo failed, a retry keeps what was changed on the item
  elsewhere, and makes the item anew if it was deleted there.
- Every save that worked leaves an empty form, also for who was leaving
  and came back: the next item can't end up in the one before.
- A category that was made elsewhere since the app was opened was chosen
  without being shown. Now the user chooses one.

Left out, and why:

- Several photos at once while adding: the first is taken, the others are
  added on the item's page.
- Adding to a wardrobe of someone else with edit rights: a new item goes
  into the user's own, as before.

Measured:

- 170 tests of the web UI, all passing. `just web-smoke` adds its first
  item from a photo, a category and one click.

Needs the maintainer: taking a photo with a real phone's camera. The tests
only show that the browser is asked for it.

### 14. Making an outfit from pictures — `m14-outfit-editor`

Built:

- Layers decide what is in front, always; a `z` only orders what is in the
  same layer. Rule 7 of `docs/outfit-layout.md`, with a changed and a new
  example (`07-placement`, `11-between`) for the Android app.
- The client takes a combo apart as the server does (`flat.ts`). Eleven
  combos in `api/fixtures/combo-items.json`, with nested and borrowed
  things, are run against the server, the client and the tests' fake.
- One editor (`OutfitEdit.vue`), with the picture in the middle:
  - Beside it a grid of pictures (`OutfitPicker.vue`), with the search and
    a filter by category: items, combos by their picture, and categories for
    an open slot. A click puts one in, a second takes it out.
  - On the other side the layers, the outermost first, each with small
    pictures of what is in it, to drag or move with Alt and the arrows, and
    to hide while looking.
  - In the picture pieces are dragged, and the selected one is scaled and
    turned by its grips, or with the keys as before.
- "Arrange the picture" is gone from the outfit's page, which now lists the
  layers from the outermost in, too.
- An outfit without a name is called after what is in it.
- Nothing is stored before "Save". Leaving during a save waits for it, and a
  new outfit whose answer got lost is not made twice.

Decided: [decision 0016](decisions/0016-outfit-editor.md).

![The editor: pictures to choose from, the outfit, and its layers](pictures/outfit-editor.png)

Left out, and why:

- Dragging a picture from the grid into a layer: a click puts it where
  things like it go, and the list moves it from there.
- Selecting several pieces at once.
- A question before unsaved changes are dropped (decision 0016).
- Keeping hidden layers: hiding is for looking, in the editor and on the
  page.

Measured:

- 253 tests of the web UI (170 before) and 221 of the API (220 before), all
  passing. Eight of them move the pieces of an outfit about at random, with a
  nested combo and a borrowed thing, and compare the editor with the page.
  Run once with 80 instead of 8, the order was right in all of them.
- Eight outfits stored at random, with items that are in them several times:
  opening and saving them changes nothing in the picture. Run once with
  2000, none changed.
- `just web-smoke` makes an outfit from nothing by pictures, one of them
  with the keyboard, scales and turns a piece with the pointer, and compares
  the picture before saving with the outfit's page after it, as the browser
  has them. It found that a grip couldn't be reached where a piece went over
  the picture's edge, which the tests didn't.

The review found, and it is fixed on the branch: the pieces of a nested combo
were listed by its list and not as drawn; a piece dropped between two
neighbouring layers of a borrowed combo ended in front of both; what is
missing didn't count in the order; the grips jumped where they are held
inside the picture, and turning could change the size; a combo could be
added to hidden layers; and the keyboard didn't get past a nested combo's
pieces in no layer. A second one found that a click which shakes a little
moved a piece, and that opening an outfit could draw another copy of an item
that is in it twice. A third one: a save that failed moved borrowed layers,
layers made elsewhere since the app was loaded were lost, the name made of
what is in an outfit could tell of borrowed things, and a finger couldn't
scroll the page on the picture. A fourth one: a piece that shares its zone
grew when it was first moved, a drag didn't end when its piece was taken
out, and combos nested in each other many times froze the editor. A fifth
one: combos that several others hold were asked for again and again, a piece
could be moved so far out that the outfit couldn't be saved, and Enter on a
layer's checkbox saved it.

Open: an item that is also in a combo of the outfit can't always be moved in
front of it. Where neither has a placement the copy in the combo is drawn
instead, which the editor says. `numbered()` in `layers.ts` wants one order
over all layers, though it only matters within one; comparing only pieces
that share a layer would leave fewer such cases.

Open: on a narrow screen the picture is below the grid, so a click there may
change something out of sight; it is said to a screen reader, and the tile
is marked. Whether the picture should stay in sight is for someone with a
phone to say.

Needs the maintainer: a look at the editor with real photos, and on a phone
(`just serve`): whether scaling and turning with a finger works well, and
whether the page scrolls as expected around the pieces. `just web-smoke`
swipes on an empty part of the picture, in an emulated window only.

### Limits of the server — `server-limits`

Two things the review of the web UI found:

- `GET /combos/{id}/items` took combos apart that hold nothing but each other,
  which the limit of 1000 things doesn't count, in twice the time for each
  level. So did a block in a block in a block around something without a
  layer, as each was walked twice. Both are fast now, in the web UI, too.
- Where Nextcloud had files locked, an import or an upload of a photo answered
  with an error 500. Now it is 423 `files_locked`, and the web UI says to try
  again. An import whose files can't be stored says so, and no longer that
  the archive isn't valid. The log has a warning with the place.
- The lock that `just web-smoke` ran into once in several runs was its own: it
  stops its server while photos may still be loading, and Nextcloud kept the
  folder of the second user locked for the next run, for up to an hour. Each
  run has its own users now.
- The review found that a locked file was still taken for gone where it is
  read: 404 for a photo, "no original" for a mask. That is 423, too. An
  attempt at a pretty image whose cut-out is locked waits for the next run
  of the background job; it ended as `photo_gone` before.

The tests lock files and folders from another process, and nest combos 40 levels deep.

### 15. Cutting out and true colours — `m15-cut-out`

Built (decision 0017, `docs/item-pictures.md`):

- The mask editor hides a plain background with one click, worked out in the
  browser from the colour at the photo's edges. A slider changes how much may
  differ. A click also hides one patch of one colour: a gap, or a shadow. Each
  is a step that can be undone and painted over. Where the background isn't
  plain, or is too much like the item, it says so and hides nothing.
- Colours are corrected with something white in the photo, by a click on it.
  Kept is the colour it has in the original (`white` of a photo, with its own
  routes). The server applies it to the cut-out and to what is displayed of a
  photo without one; the original stays. It is exported and imported. A changed
  correction makes a new cut-out and marks a pretty image as stale.
- A cut-out is shown on white with a soft shadow, in the grid of items and on
  the item's page. An outfit's picture has neither.

Decided: the button on the item's page is now "Cut out or correct", as the
colours are in the same editor. An item's `photo` says whether it has a pretty
image, as the grid has to know what it shows.

Left out, and why:

- Nothing is hidden before the user clicks, also for a new photo: a mask is
  the user's.
- The pictures to choose from in the outfit's editor have no white behind
  them; they are what the outfit's picture is made of.

Measured: 244 pictures at hand, most of them shop photos, which are not in
the repository: 231 got a proposal, 13 were refused, 8 of them without a
plain background. About 150 ms a picture. A cast put on a drawn picture is
gone to within 4 of 255 in the cut-out.

The review found eight things, all fixed: the app's version wasn't raised, so
a server that had the app would not have got the new column (0.1.1 now; each
branch with a migration has to raise it); a mask and a correction at the same
time could leave a cut-out of only one of them; checks and stripes were hidden
by half; a refused mask left the new colours stored; the slider changed an
earlier fill, which couldn't be undone; an old error hid what the editor said;
"Show the photo as it is" kept the correction (it takes both away now, and is
called "as it was taken"); and the shadow was twice as soft as documented.

A second look found three more, fixed too: where the photo or its mask didn't
load, the editor's "Save" took the correction away or replaced the mask (now
nothing can be changed there); with the owner's quota used up, a cut-out that
couldn't be stored wasn't served either; and one whose mask was locked was
said to be gone, which ended an attempt of the prettifier. Replacing a file
with the quota used up also answered 500 instead of 507 `storage_failed`.

A third found two: a cut-out that was out of date stayed in the owner's files
when its photo was deleted or its item moved to someone else; and a mask saved
while another request removed the one before could be deleted with it. A mask
has a file name of its own now (decision 0017).

Needs the maintainer: whether the colours of real photos come out true, with
white paper in daylight and with the lamps one has; and whether the shadow
looks right. Both with `just serve`; the numbers to change are in
`docs/item-pictures.md` and in `src/components/ItemPicture.vue`.

<!--
SPDX-FileCopyrightText: Copyright 2026  Heinz Wiesinger, Amsterdam, The Netherlands
SPDX-License-Identifier: AGPL-3.0-or-later
-->

# Wardrobe, for coding agents

A Nextcloud app: an inventory of clothes and other personal items, outfits
made of layers and reusable combos, a record of wearing and care, shared
between Nextcloud users by grants. The Android client lives in
`wardrobe-android`.

The name users see is "Wardrobe"; `wardrobe` is the app id, and
`OCA\Wardrobe` the PHP namespace.

Read first, in this order:

1. `docs/spec.md`: what to build.
2. `docs/milestones.md`: in which order, and when a milestone is done.
3. `docs/progress.md`: what has been done and left open so far.
4. `docs/decisions/` (indexed in its `README.md`): why things are as they
   are. Read the relevant record before changing a decision.

## Working unattended

The maintainer wants all milestones built in one run, and reviews
afterwards. So:

- **Don't stop for review between milestones.** When a milestone is done,
  record it and start the next.
- **One branch per milestone, stacked.** `m00-scaffold` branches from the
  default branch, `m01-…` from `m00-scaffold`, and so on, with the names
  given in `docs/milestones.md`. Open a draft pull request with the first
  push of each branch, based on the branch before it, so CI runs on it.
  When the milestone is done and CI is green, summarise the result in the
  pull request (including measurements and open issues) and mark it ready
  for review. Then go on; merging is the maintainer's.
- Never push to the default branch, never force-push, never rewrite a
  pushed branch: a fix for an earlier milestone is a new commit on the
  current branch, noted in `progress.md`.
- **Keep `docs/progress.md` current,** in the same commit as the work: per
  milestone, what was built, what was left out and why, and what was
  measured. A later session starts from that file.
- **A decision worth keeping gets a decision record** in
  `docs/decisions/`: a choice between alternatives, a pivot, anything
  decided where the specification was silent and that later work builds
  on. The next number, `NNNN-<topic>.md`, with context, what was tried,
  measurements, the decision and its consequences, and a line in the
  `README.md` there.
- **A missing thing only the maintainer has is not a reason to stop.** A
  provider key, a real Nextcloud instance, a browser to look at the
  result: build against the fake, write what is needed under "Needs the
  maintainer" in `progress.md`, and go on.
- **What needs the maintainer's eyes or instance is prepared as a single
  `just` command,** with exactly what to run and what to look for. Don't
  invent numbers or claim that something looks right.
- **A failing check is a reason to stop going forward.** Fix it before the
  next milestone. If it can't be fixed, say so in `progress.md`, with the
  output, and go on only with milestones that don't depend on it.
- **Don't guess Nextcloud's APIs.** They change between major versions.
  Read the developer manual and the server's source for the version in
  use (the setup script checks the server out) before using an API.

## Checks

Tasks go into the `justfile`; scripts too long for a recipe live in
`scripts/` and are run from one. No Makefiles; Composer and npm scripts
only where the tools expect them.

- `just setup`: once per machine. Checks out a Nextcloud server, installs
  it on SQLite and links this app into it (`scripts/setup-nextcloud.sh`).
  A cloud session does this by itself (`scripts/cloud-session-start.sh`).
- `just check-light`: before each commit. `reuse lint`, typos,
  EditorConfig, shellcheck, formatting, lint, static analysis and the unit
  tests of PHP and the frontend. Tools that aren't installed are skipped
  locally.
- `just check`: before a milestone is done. Everything CI runs: the
  above, the API tests against the installed server, the contract check,
  the frontend build, the licences and advisories of the dependencies. A
  missing tool is a failure.

Tests are mandatory and come with the change.

## CI

GitHub Actions, set up in the first milestone. The workflows run the
`justfile`'s recipes, so `just check` runs what CI runs, and a new check
gets a recipe of its own. Split by when they run: the checks that need no
build on every push, the code's tests on every push, the dependencies'
licences and advisories on every push and weekly. Actions are pinned by
commit (dependabot updates them), jobs ask for their permissions, and
zizmor must pass. Keep it green.

The repository is private, so CI minutes are limited: cancel a branch's
running jobs when a new push arrives, cache Composer's, npm's and the
server checkout's files, and don't add a matrix without need (the
supported Nextcloud versions and one database beside SQLite are enough).

## Commits

- Keep semantically different changes in separate commits. Subjects are
  `area: what changed` (for instance `grants: refuse a scope that isn't
  implemented`), with a body that says why.
- Commit messages and pull request descriptions must not link to agent
  sessions (no `Claude-Session:` trailer, no session URLs): the links are
  useless to anyone else.

## Design

- **The access check is one service, and every query goes through it**
  (`docs/spec.md` §9). No controller, mapper or job decides visibility on
  its own. A change there needs a test that shows the wall still holds.
- **The contract comes first.** `api/openapi.yaml` is changed before or
  with the code, and `api/CHANGELOG.md` says what changed for clients.
  Within `v1`, changes only add.
- **Controllers are thin.** Logic lives in services that are tested
  without HTTP, with seams where a second implementation exists (the
  prettifier's provider, the clock). The web UI uses the same API as
  every other client.
- **Categories are data.** No category, layer or kind of care is named in
  code outside the seed.
- **Database:** Nextcloud's migrations and query builder only, so the app
  runs on SQLite, MariaDB/MySQL and PostgreSQL. Migrations only add;
  removing or changing something is a migration of its own, once no
  released version relies on it. A branch with a migration raises
  the version (`appinfo/info.xml`, `package.json`, `CHANGELOG.md`):
  Nextcloud runs new migrations only then.
- **Dependencies are few,** small and well maintained, and a heavy one
  needs its reason in the commit message.
- **Text is translatable from the start** (Nextcloud's l10n), English
  first. Accessibility is part of "done" for a view: keyboard, labels,
  contrast.

## Privacy

- **Nothing personal in the repository:** test data, seed data, examples
  and screenshots are invented and neutral.
- **Logs and error messages carry ids and kinds,** never names, notes or
  other content of an item.
- **Photos are served only through the access check,** and derived files
  carry no metadata.
- **The prettifier is the only outbound call,** and sends only a cut-out
  (`docs/spec.md` §7). Tests run against a fake; no test calls a real
  provider, and no real key is ever used in a test or committed.

## Licensing

Wardrobe is licensed under **AGPL-3.0-or-later**, trivial files under
**CC0-1.0**, and follows the [REUSE specification](https://reuse.software/).

- Every file carries SPDX headers in this form, in the file type's comment
  syntax (copy them from an existing file, or `reuse annotate`):

  ```
  # SPDX-FileCopyrightText: Copyright 2026  Heinz Wiesinger, Amsterdam, The Netherlands
  # SPDX-License-Identifier: AGPL-3.0-or-later
  ```

  Trivial files (build and tool configuration, `.gitignore`, the
  `justfile`, CI workflows, lock files) use `CC0-1.0`. Files that can't
  carry a header (generated files, binary assets, JSON) are annotated in
  `REUSE.toml`. Third-party assets keep their licence; its text goes to
  `LICENSES/`.
- `reuse lint` must pass before each commit.
- Dependencies must be compatible with AGPL-3.0-or-later. Acceptable: MIT,
  Apache-2.0, BSD-2-Clause, BSD-3-Clause, ISC, Zlib, BSL-1.0, Unicode-3.0,
  CC0-1.0, MPL-2.0 (unless marked "Incompatible With Secondary Licenses"),
  LGPL-2.1-or-later, LGPL-3.0, GPL-3.0, AGPL-3.0. Not acceptable:
  GPL-2.0-only, proprietary or non-commercial licences, and anything
  unclear. A `just` recipe checks Composer's and npm's dependencies
  against the list; exceptions are decided one package at a time and
  listed there with their reason.

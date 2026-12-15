<!--
SPDX-FileCopyrightText: Copyright 2026  Heinz Wiesinger, Amsterdam, The Netherlands
SPDX-License-Identifier: AGPL-3.0-or-later
-->

# Progress

Kept current by whoever works on the repository, in the same commit as
the work. A new session starts here.

## State

Milestone 0 is done: the app can be enabled and shows an empty page, the
contract is checked, and the checks run locally and in CI.

Next: milestone 1, `m01-wardrobes-grants`.

## Needs the maintainer

Things only the maintainer can do or give. Work goes on without them.

- A provider and a key for a trial of the prettifier (milestone 9).
- A look at the licence exceptions: `sax`, `minimatch` and
  `@isaacs/nonrecursive-glob-match` are under the Blue Oak Model License
  1.0.0 and come with `@nextcloud/vue` (through `@nextcloud/sharing` and
  `@nextcloud/files`). The licence is permissive, but not on the list in
  `AGENTS.md`, so the three are listed as exceptions in
  `scripts/check-licences.php`. Confirm them, or say that they should be
  treated differently.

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

- `just check` on the cloud session: see the pull request.
- A request to the API takes about 20 ms on the test server (PHP's
  built-in web server, SQLite, an app password).
- The frontend bundle of the empty page: 166 kB (60 kB gzipped).

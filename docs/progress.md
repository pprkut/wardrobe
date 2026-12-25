<!--
SPDX-FileCopyrightText: Copyright 2026  Heinz Wiesinger, Amsterdam, The Netherlands
SPDX-License-Identifier: AGPL-3.0-or-later
-->

# Progress

Kept current by whoever works on the repository, in the same commit as
the work. A new session starts here.

## State

Milestones 0 and 1 are done: the scaffold with its checks, and wardrobes
and grants with the access service and the harness of the wall tests.

Next: milestone 2, `m02-categories`.

## Needs the maintainer

Things only the maintainer can do or give. Work goes on without them.

- A provider and a key for a trial of the prettifier (milestone 9).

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

- **To be done before the app is installed on a real server:** grants
  ignore the administrator's settings for sharing (sharing only with
  members of one's own groups, sharing with groups switched off, users
  who may not share at all). Anyone can grant their wardrobe to any user
  or group. The maintainer decided to do it after the review of the
  milestones.

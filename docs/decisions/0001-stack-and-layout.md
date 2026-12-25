<!--
SPDX-FileCopyrightText: Copyright 2026  Heinz Wiesinger, Amsterdam, The Netherlands
SPDX-License-Identifier: AGPL-3.0-or-later
-->

# 0001: The stack, the layout and the checks

Milestone 0, December 2026.

## Context

The specification fixes the outline: a Nextcloud app, PHP with Composer,
Vue 3 with TypeScript, Vite and Nextcloud's component library, a contract
in `api/openapi.yaml` that every API test checks, and checks that run the
same way locally and in CI. The rest was open.

## Decisions

### Routes: frontpage routes by attribute, with Nextcloud's forgery check kept

The API is at `/apps/wardrobe/api/v1/` (specification §10), so its routes
are `#[FrontpageRoute]` attributes on the controllers, not OCS routes
(which would live under `/ocs/v2.php/apps/…` and wrap every body in an
envelope) and not `appinfo/routes.php`.

A frontpage route is protected against forged requests: a request needs
the session's request token, or the header `OCS-APIRequest: true`
(`lib/private/AppFramework/Http/Request.php`, `passesCSRFCheck`, in the
server's source for 35). The alternative, `#[NoCSRFRequired]` on every
API method, would let any web page a logged-in user visits write to their
wardrobe. So the check stays, the web UI passes it as every Nextcloud app
does, and **other clients send `OCS-APIRequest: true`**; the contract says
so. Only the paths a browser loads without a header (images, the page)
are exempt, and those only read.

### Errors: one middleware

`ApiException` carries status, code and message; `ApiMiddleware` turns it
into the contract's error body, logs anything unexpected and answers with
a fixed text, and gives the errors of the server's own middleware (not
logged in, forgery check failed) a `code`. One answer is out of reach:
wrong credentials are refused by the server's `index.php` before any app
runs, with `{"message": …}` and no code. The contract describes the 401
as it is.

### Tests: three suites, and the API tests use real HTTP

- `unit`: PHPUnit, no server and no database. Nextcloud's public
  interfaces come from the package `nextcloud/ocp` (the server's
  `lib/public` as a Composer package), autoloaded for the tests only.
  Its classes that reach into the server (`Response::getHeaders()` does)
  can't be used here.
- `contract`: `api/openapi.yaml` itself: references resolve, operation
  ids are unique, every example fits its schema.
- `api`: over HTTP against the server that `just setup` installed, behind
  PHP's built-in web server, as users with app passwords made through
  `occ`. This was preferred over calling controllers inside a server
  bootstrap because it tests what a client meets: routing, the server's
  authentication and middleware, headers, status codes. A request takes
  about 20 ms, so a large matrix of wall tests stays affordable.

### The contract check: Opis JSON Schema on the parsed YAML

OpenAPI 3.1 schemas are JSON Schema 2020-12. `league/openapi-psr7-validator`,
the usual choice, reads OpenAPI 3.0 only and wants PSR-7 messages.
`tests/Support/Contract.php` instead parses the YAML (`symfony/yaml`),
finds the operation and the response, and validates with
`opis/json-schema`, which implements 2020-12. Both are development
dependencies.

The check is **stricter than the contract**: object schemas that name
their properties are closed for the check, so the server can't send a
field the contract doesn't describe, while clients are still told to
ignore fields they don't know. Consequence: the contract doesn't compose
objects with `allOf`. Request bodies the server accepted are checked as
well.

### Static analysis and formatting

PHP: `nextcloud/coding-standard` (PHP-CS-Fixer) and PHPStan at level 8
with `nextcloud/ocp` as the definition of the server's API. PHPStan was
chosen over Psalm for its speed and because it needs no dependencies; it
is installed by `scripts/install-tools.sh` as a pinned phar, not by
Composer, because its Composer package can only be downloaded as an
archive and the cloud sessions' proxy refuses those.

Frontend: ESLint with `@nextcloud/eslint-config` (which also formats),
`vue-tsc` for types, Vitest with happy-dom and `@vue/test-utils`.

### The frontend build

Plain Vite with one entry, `src/main.ts`, written to
`js/wardrobe-main.mjs` and `css/wardrobe-main.css`, where Nextcloud's
script and style loaders look (`Util::addScript` loads an `.mjs` file as
a module). `@nextcloud/vite-config` was not used: it wants Vite 7 while
the current Vite is 8, and the app needs none of what it adds. Both
directories are build output and not committed.

No state library: Vue's composables are enough for now.

### Licences of dependencies

`scripts/check-licences.php` checks what is **shipped**: Composer's
packages without the development tools, and npm's without
`devDependencies` (what Vite can bundle). Tools that are run but not
distributed are not checked; their licences don't bind the app, and
their trees contain documentation and data licences (CC-BY and the like)
that would only produce exceptions.

Three exceptions so far, all under the Blue Oak Model License 1.0.0
(permissive) and all brought in by `@nextcloud/vue`: `sax`, `minimatch`
and `@isaacs/nonrecursive-glob-match`. The maintainer confirmed them
in the review of this milestone.

`@nextcloud/files` is a peer dependency of `@nextcloud/vue` and is named
in `package.json` so that npm resolves the version the library asks for;
the override of `minimatch` below `webdav` replaces a pinned version with
known advisories.

### Tools and CI

`scripts/install-tools.sh` installs typos, editorconfig-checker, zizmor,
reuse and PHPStan, pinned by version and checksum; CI and the cloud
session both use it. Three workflows run `just` recipes: `static` (needs
no build), `tests` (unit tests, frontend build, API tests on Nextcloud 35
and 34 with SQLite and on 35 with PostgreSQL) and `dependencies`
(licences and advisories, also weekly). They run on push only, not on
pull requests as well, so nothing runs twice.

## Consequences

- A client must send `OCS-APIRequest: true`. The Android app does so from
  its first request.
- Logic that needs the database is tested through the API. Services are
  still written so that their rules (validation, cycles, layout) are in
  classes without a database, which the unit suite tests.
- A new tool of the checks is added to `scripts/install-tools.sh` and to
  the `justfile`, and CI follows by itself.

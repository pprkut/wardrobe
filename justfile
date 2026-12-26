# SPDX-FileCopyrightText: Copyright 2026  Heinz Wiesinger, Amsterdam, The Netherlands
# SPDX-License-Identifier: CC0-1.0

# The tasks of this repository. CI runs these recipes and nothing else, so
# `just check` is what CI checks. See AGENTS.md.

export COMPOSER_ALLOW_SUPERUSER := "1"

# In `check`, a tool that isn't installed is a failure; in `check-light`
# it is skipped (scripts/tool.sh).
strict := env_var_or_default("WARDROBE_STRICT", "0")
tool := "WARDROBE_STRICT=" + strict + " scripts/tool.sh"

_default:
    @just --list

# Once per machine: a Nextcloud server on SQLite with this app linked in.
setup:
    scripts/setup-nextcloud.sh

# Before each commit. Tools that aren't installed are skipped.
check-light: static php-unit web-unit

# Before a milestone is done: everything CI runs. A missing tool fails.
check:
    WARDROBE_STRICT=1 just static php-unit web-unit release dependencies api-test

# What needs neither a build nor a server.
static: reuse typos editorconfig shellcheck zizmor php-format php-lint php-analyse contract web-lint web-types l10n

# Every file says whose it is and under which licence.
reuse:
    {{ tool }} reuse lint

typos:
    {{ tool }} typos

editorconfig:
    {{ tool }} editorconfig-checker

shellcheck:
    {{ tool }} shellcheck scripts/*.sh

# The workflows of GitHub Actions.
zizmor:
    {{ tool }} zizmor --offline .github

php-format:
    vendor/bin/php-cs-fixer fix --dry-run --diff

php-lint:
    find appinfo lib templates tests -name '*.php' -print0 | xargs -0 -n 1 -P 4 php -l > /dev/null

php-analyse:
    {{ tool }} phpstan analyse --no-progress --memory-limit=1G

# The unit tests of PHP: no server, no database.
php-unit:
    vendor/bin/phpunit --testsuite unit

# api/openapi.yaml itself: well-formed, and its examples fit its schemas.
contract:
    vendor/bin/phpunit --testsuite contract

# The API tests, over HTTP against the server `just setup` installed.
# Every response is checked against api/openapi.yaml.
api-test *args:
    scripts/api-tests.sh {{ args }}

web-lint:
    npx eslint .

web-types:
    npx vue-tsc --noEmit

web-unit:
    npx vitest run

# The translations in l10n/: placeholders are kept and the built files are
# current. Texts without a translation are named, and are no failure.
l10n:
    node scripts/l10n.mjs check

# After a change to l10n/<language>.json: writes the .js file Nextcloud loads.
l10n-write:
    node scripts/l10n.mjs write

web-build:
    npx vite build

# The built web UI in a headless browser against the installed server:
# fails on an error of the page or the API, leaves screenshots in
# build/screenshots/. Skipped where Playwright isn't installed.
web-smoke: web-build
    scripts/web-smoke.sh

# The app in the installed server, with a user to log in as, to look at.
serve: web-build
    scripts/web-smoke.sh serve

# Sends one picture to the prettifier's provider as it is set up in the
# installed server (with the stored key: this costs an attempt's price)
# and writes the answer to build/prettifier-trial.png. For a person.
prettifier-trial picture hint="":
    mkdir -p build
    php scripts/prettifier-trial.php "{{ picture }}" build/prettifier-trial.png "{{ hint }}"

# What the app store reads: info.xml against the store's schema (which the
# server of `just setup` ships), the version, the changelog, the screenshots.
appinfo:
    php scripts/check-appinfo.php

# The package of a release, checked: build/release/wardrobe-<version>.tar.gz.
# Signing and uploading it are the maintainer's (README.md, "Releasing").
release: web-build
    scripts/release.sh

# The dependencies' licences and known vulnerabilities.
dependencies: licences audit

licences:
    php scripts/check-licences.php

audit:
    composer audit --locked
    npm audit --omit=dev

# Formats what can be formatted.
fmt:
    vendor/bin/php-cs-fixer fix
    npx eslint . --fix

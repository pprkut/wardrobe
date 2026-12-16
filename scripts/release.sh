#!/bin/sh
# SPDX-FileCopyrightText: Copyright 2026  Heinz Wiesinger, Amsterdam, The Netherlands
# SPDX-License-Identifier: AGPL-3.0-or-later
#
# Builds the package of a release: build/release/wardrobe-<version>.tar.gz
# with the folder `wardrobe` in it, as the app store and a server's apps
# folder want it. Checks what the app store reads (scripts/check-appinfo.php)
# before, and what is in the archive after. Signing and uploading are the
# maintainer's (README.md, "Releasing").
#
# Needs the built web UI (`just release` builds it) and, for the schema
# of info.xml, the server `just setup` checked out.

set -eu

app_dir=$(CDPATH='' cd -- "$(dirname -- "$0")/.." && pwd)
cd "$app_dir"

php scripts/check-appinfo.php
node scripts/l10n.mjs check >/dev/null

version=$(php -r 'echo simplexml_load_file("appinfo/info.xml")->version;')
out=build/release
stage=$out/wardrobe
archive=$out/wardrobe-$version.tar.gz

for built in js/wardrobe-main.mjs css/wardrobe-main.css; do
    if [ ! -f "$built" ]; then
        echo "release: $built is not built; run \`just web-build\` first" >&2
        exit 1
    fi
done

rm -rf "$out"
mkdir -p "$stage"
# What the app needs to run, and what its licences ask to come with it.
# Not in it: the sources of the web UI, the tests, the tools.
for path in appinfo lib templates img js css l10n LICENSES README.md CHANGELOG.md; do
    cp -R "$path" "$stage/"
done
mkdir "$stage/api"
cp api/openapi.yaml api/CHANGELOG.md "$stage/api/"
node scripts/third-party.mjs >"$stage/THIRD-PARTY-NOTICES.txt" 2>/dev/null

# The same commit gives the same archive: sorted, without the builder's
# name, with the commit's time.
stamp=$(git log -1 --format=%ct 2>/dev/null || date +%s)
if tar --version 2>/dev/null | grep -q GNU; then
    tar --sort=name --owner=0 --group=0 --numeric-owner --mtime="@$stamp" -C "$out" -cf - wardrobe | gzip -n >"$archive"
else
    tar -C "$out" -cf - wardrobe | gzip -n >"$archive"
fi

# What is in it.
listing=$(tar -tzf "$archive")
problems=0
for needed in appinfo/info.xml lib/AppInfo/Application.php templates/main.php img/app.svg js/wardrobe-main.mjs css/wardrobe-main.css l10n/de.js l10n/de.json LICENSES/AGPL-3.0-or-later.txt README.md CHANGELOG.md THIRD-PARTY-NOTICES.txt; do
    if ! printf '%s\n' "$listing" | grep -qx "wardrobe/$needed"; then
        echo "release: the archive lacks $needed" >&2
        problems=1
    fi
done
if printf '%s\n' "$listing" | grep -qv '^wardrobe/'; then
    echo "release: the archive has something beside the folder wardrobe" >&2
    problems=1
fi
if printf '%s\n' "$listing" | grep -qE '(^|/)(node_modules|vendor|tests|src|scripts|docs|build|\.git|\.github|\.claude)(/|$)|\.map$|(^|/)\.[^/]+$'; then
    echo "release: the archive has files that don't belong in a release:" >&2
    printf '%s\n' "$listing" | grep -E '(^|/)(node_modules|vendor|tests|src|scripts|docs|build|\.git|\.github|\.claude)(/|$)|\.map$|(^|/)\.[^/]+$' >&2
    problems=1
fi
# The PHP in it is what runs: it must at least parse.
if ! find "$stage" -name '*.php' -exec php -l {} + >/dev/null; then
    problems=1
fi
if [ "$problems" -ne 0 ]; then
    exit 1
fi

size=$(wc -c <"$archive" | tr -d ' ')
echo "release: $archive ($size bytes, $(printf '%s\n' "$listing" | grep -vc '/$') files), sha256 $(sha256sum "$archive" | cut -d' ' -f1)"

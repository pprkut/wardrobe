#!/bin/bash
# SPDX-FileCopyrightText: Copyright 2026  Heinz Wiesinger, Amsterdam, The Netherlands
# SPDX-License-Identifier: AGPL-3.0-or-later

# The SessionStart hook (.claude/settings.json): sets up a cloud session
# for `just check`. Does nothing in local sessions, where the tools are
# system packages and `just setup` is run by hand.
#
# Written without being run: milestone 0 makes it hold, and moves what CI
# needs as well into a script both use.

set -euo pipefail

if [ "${CLAUDE_CODE_REMOTE:-}" != true ]; then
    exit 0
fi

cd "$CLAUDE_PROJECT_DIR"

# Skip the installation while nothing it depends on changed since the
# last successful one (the session resumed, or the container was cached).
state="$HOME/.cache/wardrobe-setup"
hashes="$state/setup.sha256"
inputs=(scripts/cloud-session-start.sh scripts/setup-nextcloud.sh)
for file in composer.lock package-lock.json; do
    [ -f "$file" ] && inputs+=("$file")
done
if sha256sum --check --status "$hashes" 2>/dev/null; then
    exit 0
fi
rm -f "$hashes"

# The container is Ubuntu. Only what is missing is installed.
packages=()
command -v php >/dev/null || packages+=(php-cli)
modules=$(php -m 2>/dev/null || true)
for ext in curl gd intl mbstring sqlite3 xml zip; do
    grep -qi "^${ext/sqlite3/pdo_sqlite}\$" <<<"$modules" || packages+=("php-$ext")
done
command -v composer >/dev/null || packages+=(composer)
command -v just >/dev/null || packages+=(just)
command -v reuse >/dev/null || packages+=(reuse)
command -v shellcheck >/dev/null || packages+=(shellcheck)
if [ ${#packages[@]} -gt 0 ]; then
    sudo=()
    [ "$(id -u)" -eq 0 ] || sudo=(sudo)
    "${sudo[@]}" apt-get update -qq
    "${sudo[@]}" apt-get install -y -qq "${packages[@]}"
fi

scripts/setup-nextcloud.sh

mkdir -p "$state"
sha256sum "${inputs[@]}" > "$hashes"

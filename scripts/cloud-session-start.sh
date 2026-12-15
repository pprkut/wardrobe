#!/bin/bash
# SPDX-FileCopyrightText: Copyright 2026  Heinz Wiesinger, Amsterdam, The Netherlands
# SPDX-License-Identifier: AGPL-3.0-or-later

# The SessionStart hook (.claude/settings.json): sets up a cloud session
# for `just check`. Does nothing in local sessions, where the tools are
# system packages and `just setup` is run by hand.
#
# What CI needs as well is in scripts/install-tools.sh and
# scripts/setup-nextcloud.sh, which both use.

set -euo pipefail

if [ "${CLAUDE_CODE_REMOTE:-}" != true ]; then
    exit 0
fi

cd "$CLAUDE_PROJECT_DIR"

# Skip the installation while nothing it depends on changed since the
# last successful one (the session resumed, or the container was cached).
state="$HOME/.cache/wardrobe-setup"
hashes="$state/setup.sha256"
inputs=(scripts/cloud-session-start.sh scripts/setup-nextcloud.sh scripts/install-tools.sh)
for file in composer.lock package-lock.json; do
    [ -f "$file" ] && inputs+=("$file")
done
if sha256sum --check --status "$hashes" 2>/dev/null \
    && [ -d vendor ] && [ -d node_modules ] && [ -f "$HOME/nextcloud-server/config/config.php" ]; then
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
python3 -c 'import venv, ensurepip' 2>/dev/null || packages+=(python3-venv)
command -v shellcheck >/dev/null || packages+=(shellcheck)
if [ ${#packages[@]} -gt 0 ]; then
    sudo=()
    [ "$(id -u)" -eq 0 ] || sudo=(sudo)
    "${sudo[@]}" apt-get update -qq
    "${sudo[@]}" apt-get install -y -qq "${packages[@]}"
fi

# The session's proxy lets git fetch any public repository but refuses
# the archives Composer downloads by default, so Composer clones instead.
COMPOSER_ALLOW_SUPERUSER=1 composer config --global preferred-install source

scripts/install-tools.sh
scripts/setup-nextcloud.sh

# What `just check` needs beyond the installation.
npx vite build >/dev/null

mkdir -p "$state"
sha256sum "${inputs[@]}" > "$hashes"

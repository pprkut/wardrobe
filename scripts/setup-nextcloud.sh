#!/bin/sh
# SPDX-FileCopyrightText: Copyright 2026  Heinz Wiesinger, Amsterdam, The Netherlands
# SPDX-License-Identifier: AGPL-3.0-or-later

# Prepares a machine or a cloud session for the checks: checks out a
# Nextcloud server, installs it on SQLite and links this app into it.
# Run through `just setup`, and by scripts/cloud-session-start.sh. Safe to
# run again.
#
# NEXTCLOUD_DIR     where the server goes (default: ~/nextcloud-server)
# NEXTCLOUD_BRANCH  the server branch (default: the newest stableNN; the
#                   maintainer's instance runs 35)
#
# Written without being run: milestone 0 makes it hold in the environment
# it is used in.

set -eu

app_dir=$(CDPATH='' cd -- "$(dirname -- "$0")/.." && pwd)
server_dir=${NEXTCLOUD_DIR:-"$HOME/nextcloud-server"}
server_repo=https://github.com/nextcloud/server

missing=
for tool in git php composer node npm just reuse; do
    command -v "$tool" >/dev/null 2>&1 || missing="$missing $tool"
done
if [ -n "$missing" ]; then
    echo "setup: missing tools:$missing" >&2
    exit 1
fi

missing=
for ext in ctype curl dom gd intl mbstring pdo_sqlite simplexml xmlwriter zip; do
    php -m | grep -qix "$ext" || missing="$missing $ext"
done
if [ -n "$missing" ]; then
    echo "setup: missing PHP extensions:$missing" >&2
    exit 1
fi

if [ -z "${NEXTCLOUD_BRANCH:-}" ]; then
    NEXTCLOUD_BRANCH=$(git ls-remote --heads "$server_repo" 'refs/heads/stable[0-9]*' \
        | sed 's|.*refs/heads/||' | sort -V | tail -n 1)
fi
if [ -z "$NEXTCLOUD_BRANCH" ]; then
    echo "setup: could not find a stable branch of the server" >&2
    exit 1
fi

if [ ! -d "$server_dir/.git" ]; then
    echo "setup: checking out the server, $NEXTCLOUD_BRANCH, into $server_dir"
    git clone --depth 1 --branch "$NEXTCLOUD_BRANCH" \
        --recurse-submodules --shallow-submodules \
        "$server_repo" "$server_dir"
fi

if [ ! -f "$server_dir/config/config.php" ]; then
    echo "setup: installing the server on SQLite"
    php "$server_dir/occ" maintenance:install \
        --database sqlite \
        --admin-user admin \
        --admin-pass admin
fi

if [ ! -e "$server_dir/apps/wardrobe" ]; then
    ln -s "$app_dir" "$server_dir/apps/wardrobe"
fi

if [ -f "$app_dir/composer.json" ]; then
    (cd "$app_dir" && composer install --no-interaction)
fi
if [ -f "$app_dir/package.json" ]; then
    (cd "$app_dir" && npm ci)
fi

if [ -f "$app_dir/appinfo/info.xml" ]; then
    php "$server_dir/occ" app:enable wardrobe
fi

echo "setup: done. Server in $server_dir ($NEXTCLOUD_BRANCH), admin/admin, for tests only."

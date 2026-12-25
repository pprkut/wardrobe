#!/bin/sh
# SPDX-FileCopyrightText: Copyright 2026  Heinz Wiesinger, Amsterdam, The Netherlands
# SPDX-License-Identifier: AGPL-3.0-or-later

# Prepares a machine or a cloud session for the checks: checks out a
# Nextcloud server, installs it on SQLite and links this app into it.
# Run through `just setup`, and by scripts/cloud-session-start.sh. Safe to
# run again.
#
# NEXTCLOUD_DIR     where the server goes (default: ~/nextcloud-server)
# NEXTCLOUD_BRANCH  the server branch (default: stable35, which the
#                   maintainer's instance runs)
# NEXTCLOUD_DB      sqlite (default) or pgsql; for pgsql the database
#                   "nextcloud" of the user "nextcloud" with the password
#                   "nextcloud" on NEXTCLOUD_DB_HOST (default: 127.0.0.1)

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
for ext in ctype curl dom exif gd intl mbstring pdo_sqlite simplexml xmlwriter zip; do
    php -m | grep -qix "$ext" || missing="$missing $ext"
done
if [ -n "$missing" ]; then
    echo "setup: missing PHP extensions:$missing" >&2
    exit 1
fi

NEXTCLOUD_BRANCH=${NEXTCLOUD_BRANCH:-stable35}

if [ ! -d "$server_dir/.git" ]; then
    echo "setup: checking out the server, $NEXTCLOUD_BRANCH, into $server_dir"
    git clone --depth 1 --branch "$NEXTCLOUD_BRANCH" \
        --recurse-submodules --shallow-submodules \
        "$server_repo" "$server_dir"
fi

if [ ! -f "$server_dir/config/config.php" ]; then
    case ${NEXTCLOUD_DB:-sqlite} in
    sqlite)
        set -- --database sqlite
        ;;
    pgsql)
        set -- --database pgsql --database-name nextcloud \
            --database-host "${NEXTCLOUD_DB_HOST:-127.0.0.1}" \
            --database-user nextcloud --database-pass nextcloud
        ;;
    *)
        echo "setup: NEXTCLOUD_DB must be sqlite or pgsql" >&2
        exit 1
        ;;
    esac
    echo "setup: installing the server on ${NEXTCLOUD_DB:-sqlite}"
    php "$server_dir/occ" maintenance:install "$@" \
        --admin-user admin \
        --admin-pass admin
fi

# A server for tests: reachable as the API tests reach it, and without the
# delays that failed logins earn, which the tests cause on purpose.
php "$server_dir/occ" config:system:set trusted_domains 1 --value=127.0.0.1 >/dev/null
php "$server_dir/occ" config:system:set auth.bruteforce.protection.enabled --type=boolean --value=false >/dev/null

if [ ! -e "$server_dir/apps/wardrobe" ]; then
    ln -s "$app_dir" "$server_dir/apps/wardrobe"
fi

if [ -f "$app_dir/composer.json" ]; then
    (cd "$app_dir" && COMPOSER_ALLOW_SUPERUSER=1 composer install --no-interaction --no-progress)
fi
if [ -f "$app_dir/package.json" ]; then
    (cd "$app_dir" && npm ci)
fi

if [ -f "$app_dir/appinfo/info.xml" ]; then
    php "$server_dir/occ" app:enable wardrobe
fi

echo "setup: done. Server in $server_dir ($NEXTCLOUD_BRANCH), admin/admin, for tests only."

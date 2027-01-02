#!/bin/sh
# SPDX-FileCopyrightText: Copyright 2026  Heinz Wiesinger, Amsterdam, The Netherlands
# SPDX-License-Identifier: AGPL-3.0-or-later
#
# The built web UI in a browser, against the installed server.
#
#   web-smoke.sh         walks through the views in a headless browser,
#                        fails on any error of the page or the API, and
#                        leaves screenshots in build/screenshots/
#   web-smoke.sh serve   only starts the server with a user to log in as,
#                        for someone to look at the app
#
# Needs `just setup` and `just web-build` first, and for the walk
# Playwright with a browser (not a dependency of the app: where it is
# missing, the walk is skipped, or fails with WARDROBE_STRICT=1).
# WARDROBE_SMOKE_BROWSER names a Chromium to use instead of Playwright's.

set -eu

app_dir=$(CDPATH='' cd -- "$(dirname -- "$0")/.." && pwd)
NEXTCLOUD_DIR=${NEXTCLOUD_DIR:-"$HOME/nextcloud-server"}
port=${WARDROBE_SMOKE_PORT:-8767}
mode=${1:-walk}
# Other users each time: the server is stopped while it may still be sending
# photos, and Nextcloud then keeps their folder locked for up to an hour.
user=wardrobe-smoke-$(date +%s)
# A second user, whose language is German: the first one's wardrobe is
# shared with them.
friend=$user-friend

if [ ! -f "$NEXTCLOUD_DIR/config/config.php" ]; then
    echo "web-smoke: no server in $NEXTCLOUD_DIR; run \`just setup\` first" >&2
    exit 1
fi
if [ ! -f "$app_dir/js/wardrobe-main.mjs" ]; then
    echo "web-smoke: the web UI is not built; run \`just web-build\` first" >&2
    exit 1
fi
if [ "$mode" = walk ] && ! node -e 'require("playwright")' 2>/dev/null; then
    if [ "${WARDROBE_STRICT:-0}" = 1 ]; then
        echo "web-smoke: Playwright is not installed" >&2
        exit 1
    fi
    echo "web-smoke: Playwright is not installed, skipped" >&2
    exit 0
fi

# A user for this run only, with a password nobody else knows.
OC_PASS=$(head -c 18 /dev/urandom | base64 | tr '/+' 'ab')
export OC_PASS
php "$NEXTCLOUD_DIR/occ" user:add --password-from-env "$user" >/dev/null
FRIEND_PASS=$(head -c 18 /dev/urandom | base64 | tr '/+' 'ab')
OC_PASS=$FRIEND_PASS php "$NEXTCLOUD_DIR/occ" user:add --password-from-env "$friend" >/dev/null
php "$NEXTCLOUD_DIR/occ" user:setting "$friend" core lang de >/dev/null
# Enabled again, as in api-tests.sh, so that new migrations are applied.
php "$NEXTCLOUD_DIR/occ" app:disable wardrobe >/dev/null
php "$NEXTCLOUD_DIR/occ" app:enable wardrobe >/dev/null
# An administrator, so that the settings of the prettifier are there to
# look at.
php "$NEXTCLOUD_DIR/occ" group:adduser admin "$user" >/dev/null
if [ "$mode" = walk ]; then
    # The walk uses the fake provider, which calls nobody.
    php "$NEXTCLOUD_DIR/occ" config:system:set wardrobe.prettifier_fake --value=true --type=boolean >/dev/null
fi

log=$(mktemp)
# PHP's own folder for sessions may be the web server's, and closed to us.
sessions=$(mktemp -d)
PHP_CLI_SERVER_WORKERS=4 php -d memory_limit=512M -d session.save_path="$sessions" -S "127.0.0.1:$port" -t "$NEXTCLOUD_DIR" >"$log" 2>&1 &
server=$!
cleanup() {
    kill "$server" 2>/dev/null || true
    rm -rf "$log" "$sessions"
    php "$NEXTCLOUD_DIR/occ" user:delete "$user" >/dev/null 2>&1 || true
    php "$NEXTCLOUD_DIR/occ" user:delete "$friend" >/dev/null 2>&1 || true
    if [ "$mode" = walk ]; then
        # The walk chose the fake: nothing of it is left behind.
        php "$NEXTCLOUD_DIR/occ" config:system:delete wardrobe.prettifier_fake >/dev/null 2>&1 || true
        for key in prettifier_provider prettifier_model prettifier_monthly_limit; do
            php "$NEXTCLOUD_DIR/occ" config:app:delete wardrobe "$key" >/dev/null 2>&1 || true
        done
    fi
}
trap cleanup EXIT INT TERM

tries=0
until curl --silent --noproxy '*' --output /dev/null "http://127.0.0.1:$port/status.php"; do
    tries=$((tries + 1))
    if [ "$tries" -gt 50 ]; then
        echo "web-smoke: the server didn't start:" >&2
        cat "$log" >&2
        exit 1
    fi
    sleep 0.2
done

if [ "$mode" = serve ]; then
    echo "Wardrobe is at http://127.0.0.1:$port/index.php/apps/wardrobe/"
    echo "Log in as $user with the password $OC_PASS"
    echo "To look at sharing, and at the app in German: share the wardrobe with"
    echo "$friend and log in as them (in a private window) with the password $FRIEND_PASS"
    echo "Both users are deleted when this is stopped (Ctrl-C)."
    wait "$server"
    exit 0
fi

mkdir -p "$app_dir/build/screenshots"
NEXTCLOUD_DIR="$NEXTCLOUD_DIR" WARDROBE_SMOKE_URL="http://127.0.0.1:$port" WARDROBE_SMOKE_USER="$user" WARDROBE_SMOKE_FRIEND="$friend" WARDROBE_SMOKE_FRIEND_PASS="$FRIEND_PASS" WARDROBE_SMOKE_OUT="$app_dir/build/screenshots" \
    node "$app_dir/scripts/web-smoke.cjs"

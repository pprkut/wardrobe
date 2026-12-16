#!/bin/sh
# SPDX-FileCopyrightText: Copyright 2026  Heinz Wiesinger, Amsterdam, The Netherlands
# SPDX-License-Identifier: AGPL-3.0-or-later

# Runs the API tests: starts PHP's own web server in front of the
# Nextcloud server that `just setup` installed, runs PHPUnit's "api" suite
# against it over HTTP, and stops the web server again. Arguments go to
# PHPUnit. Run through `just api-test`.
#
# NEXTCLOUD_DIR       where the server is (default: ~/nextcloud-server)
# WARDROBE_TEST_PORT  the port to listen on (default: 8765)

set -eu

app_dir=$(CDPATH='' cd -- "$(dirname -- "$0")/.." && pwd)
NEXTCLOUD_DIR=${NEXTCLOUD_DIR:-"$HOME/nextcloud-server"}
port=${WARDROBE_TEST_PORT:-8765}
export NEXTCLOUD_DIR
export WARDROBE_TEST_URL="http://127.0.0.1:$port"

if [ ! -f "$NEXTCLOUD_DIR/config/config.php" ]; then
    echo "api-tests: no server in $NEXTCLOUD_DIR; run \`just setup\` first" >&2
    exit 1
fi

# The app's tables follow its migrations: enabling the app again runs
# those that were added since it was last enabled.
php "$NEXTCLOUD_DIR/occ" app:disable wardrobe >/dev/null
php "$NEXTCLOUD_DIR/occ" app:enable wardrobe >/dev/null

log=$(mktemp)
# Without a proxy: the server answers on this machine. Several workers,
# because a request of the app may ask the server something itself.
PHP_CLI_SERVER_WORKERS=4 php -d opcache.enable=1 -d memory_limit=512M \
    -S "127.0.0.1:$port" -t "$NEXTCLOUD_DIR" >"$log" 2>&1 &
server=$!
# The tests start from a prettifier that nobody set up, set it up with
# the fake provider, and leave it switched off. So a
# key that was entered into this server for a trial is gone afterwards.
forget_prettifier() {
    php "$NEXTCLOUD_DIR/occ" config:system:delete wardrobe.prettifier_fake >/dev/null 2>&1 || true
    for key in prettifier_provider prettifier_model prettifier_monthly_limit prettifier_key; do
        php "$NEXTCLOUD_DIR/occ" config:app:delete wardrobe "$key" >/dev/null 2>&1 || true
    done
}
forget_prettifier
trap 'kill "$server" 2>/dev/null || true; rm -f "$log"; forget_prettifier' EXIT INT TERM

tries=0
until curl --silent --noproxy '*' --output /dev/null "$WARDROBE_TEST_URL/status.php"; do
    tries=$((tries + 1))
    if [ "$tries" -gt 50 ]; then
        echo "api-tests: the server didn't start:" >&2
        cat "$log" >&2
        exit 1
    fi
    sleep 0.2
done

cd "$app_dir"
# What the app logged during the run is shown if a test fails.
log_from=$(wc -l <"$NEXTCLOUD_DIR/data/nextcloud.log" 2>/dev/null || echo 0)
status=0
vendor/bin/phpunit --testsuite api "$@" || status=$?
if [ "$status" -ne 0 ]; then
    echo "api-tests: what the app logged:" >&2
    tail -n "+$((log_from + 1))" "$NEXTCLOUD_DIR/data/nextcloud.log" 2>/dev/null \
        | grep '"app":"wardrobe"' | cut -c 1-3000 | tail -n 5 >&2 || true
fi
exit "$status"

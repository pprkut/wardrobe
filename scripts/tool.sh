#!/bin/sh
# SPDX-FileCopyrightText: Copyright 2026  Heinz Wiesinger, Amsterdam, The Netherlands
# SPDX-License-Identifier: AGPL-3.0-or-later

# Runs a tool of the checks. If it isn't installed, that is a failure with
# WARDROBE_STRICT=1 (`just check`, CI) and a skipped check otherwise
# (`just check-light` on a machine that doesn't have everything).

set -eu

if ! command -v "$1" >/dev/null 2>&1; then
    if [ "${WARDROBE_STRICT:-0}" = 1 ]; then
        echo "check: $1 is not installed (scripts/install-tools.sh installs it)" >&2
        exit 1
    fi
    echo "check: $1 is not installed, skipped" >&2
    exit 0
fi

exec "$@"

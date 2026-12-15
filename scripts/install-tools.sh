#!/bin/sh
# SPDX-FileCopyrightText: Copyright 2026  Heinz Wiesinger, Amsterdam, The Netherlands
# SPDX-License-Identifier: AGPL-3.0-or-later

# Installs the tools of `just check` that a distribution doesn't carry, or
# only in a version too old: typos, editorconfig-checker, zizmor, reuse
# and PHPStan (which Composer can't fetch in every environment). Used by CI and by scripts/cloud-session-start.sh, so both run the
# same versions. On a developer's machine, install them as you like.
#
# The binaries are pinned by version and checksum, for Linux on x86-64.
# TOOLS_DIR  where they go (default: ~/.local/bin; must be on the PATH)

set -eu

tools_dir=${TOOLS_DIR:-"$HOME/.local/bin"}
venv_dir=${TOOLS_VENV:-"$HOME/.local/share/wardrobe-tools"}

typos_version=1.53.0
typos_sha256=e9f7ad767336661a22b4977e929bdb8fef3d3d1ddb630e0cace651058e762681
ec_version=4.0.2
ec_sha256=44efaef3ed14c6ab52eb87481d78e5e5c204796dccf26e2f4598a61ba17f8003
zizmor_version=1.33.1
zizmor_sha256=3e6a301c7a820a2501915f5a9de8c0486da82bdec7965f068477538a98743d43
reuse_version=6.3.0
phpstan_version=2.4.0
phpstan_sha256=1c11abdb3f030d51decea6c533be6d1f7145c672a06bb1213e466857c2a57b76

mkdir -p "$tools_dir"
tmp=$(mktemp -d)
trap 'rm -rf "$tmp"' EXIT

# fetch <url> <sha256> <member of the archive> <name of the tool>
fetch() {
    archive="$tmp/$4.tar.gz"
    curl --fail --silent --show-error --location --retry 3 --output "$archive" "$1"
    echo "$2  $archive" | sha256sum --check --status || {
        echo "install-tools: wrong checksum for $4" >&2
        exit 1
    }
    mkdir -p "$tmp/$4"
    tar -xzf "$archive" -C "$tmp/$4"
    install -m 0755 "$tmp/$4/$3" "$tools_dir/$4"
}

has_version() {
    command -v "$1" >/dev/null 2>&1 && "$1" --version 2>/dev/null | grep -qF "$2"
}

has_version typos "$typos_version" || fetch \
    "https://github.com/crate-ci/typos/releases/download/v$typos_version/typos-v$typos_version-x86_64-unknown-linux-musl.tar.gz" \
    "$typos_sha256" typos typos

has_version editorconfig-checker "$ec_version" || fetch \
    "https://github.com/editorconfig-checker/editorconfig-checker/releases/download/v$ec_version/editorconfig-checker-linux-amd64.tar.gz" \
    "$ec_sha256" editorconfig-checker editorconfig-checker

has_version zizmor "$zizmor_version" || fetch \
    "https://github.com/zizmorcore/zizmor/releases/download/v$zizmor_version/zizmor-x86_64-unknown-linux-gnu.tar.gz" \
    "$zizmor_sha256" zizmor zizmor

# REUSE.toml needs reuse 3.1 or newer; Ubuntu 24.04 has 2.1.
if ! has_version reuse "$reuse_version"; then
    python3 -m venv "$venv_dir"
    "$venv_dir/bin/pip" install --quiet "reuse==$reuse_version"
    ln -sf "$venv_dir/bin/reuse" "$tools_dir/reuse"
fi

if ! has_version phpstan "$phpstan_version"; then
    curl --fail --silent --show-error --location --retry 3 --output "$tmp/phpstan.phar" \
        "https://github.com/phpstan/phpstan/releases/download/$phpstan_version/phpstan.phar"
    echo "$phpstan_sha256  $tmp/phpstan.phar" | sha256sum --check --status || {
        echo "install-tools: wrong checksum for phpstan" >&2
        exit 1
    }
    install -m 0755 "$tmp/phpstan.phar" "$tools_dir/phpstan"
fi

echo "install-tools: typos, editorconfig-checker, zizmor, reuse and phpstan are in $tools_dir"

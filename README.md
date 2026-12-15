<!--
SPDX-FileCopyrightText: Copyright 2026  Heinz Wiesinger, Amsterdam, The Netherlands
SPDX-License-Identifier: AGPL-3.0-or-later
-->

# Wardrobe

A Nextcloud app for what you own and wear.

- **Items** with photos, in categories you define, with the fields you
  define for them.
- **Outfits made of layers and reusable combos:** define what you usually
  wear together once, combine the combinations, and swap a part for a day
  without making a new outfit.
- **A record** of what was worn and washed, what is damaged or no longer
  fits, where things are and what they cost per wear.
- **Photos that stay yours:** the original is never changed, the mask can
  always be corrected, and everything is an ordinary file in your
  Nextcloud.
- **Sharing by grants** between Nextcloud users and groups.
- **An API and a full export,** so nothing is locked in.

There is an Android app in a repository of its own, `wardrobe-android`.

## State

Being built, milestone by milestone. See
[the specification](docs/spec.md), [the milestones](docs/milestones.md)
and [the progress](docs/progress.md). Coding agents start with
[AGENTS.md](AGENTS.md).

## Development

`just setup` once (checks out a Nextcloud server next to your home
directory, installs it on SQLite and links the app into it), then
`just check-light` before a commit and `just check` for everything CI
runs. `just` alone lists the recipes.

## Licence

AGPL-3.0-or-later; see `LICENSES/`.

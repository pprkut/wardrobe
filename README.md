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

In English and German.

## For users

Wardrobe is in the app menu once an administrator has enabled it. The
first time you open it, your wardrobe is made with a starting set of
categories and kinds of care, in your language. All of it is
yours to rename, extend or delete.

- **Items.** "Add item" starts from a photo and asks for little more than
  a category; "Edit" has room for whatever else you want to record. Add
  more photos on the item's page; "Cut out" opens the mask
  editor, where you paint over what should not be in the picture. The
  photo you uploaded is never changed.
- **Outfits.** An outfit is made of items, of other combinations (a
  "building block" is a combination that is not in the list of outfits)
  and of open slots, such as "any shoes", that are filled when you wear
  it. Click the pictures of what belongs to it, drag the pieces to where
  you want them, and put them over and under each other in the list of
  layers; nothing is kept until you save. "Wear this" records it for a day, with swaps for that day only.
- **Calendar, packing lists, statistics.** What was worn and what is
  planned by month and week; lists to pack for a trip; and what is worn
  most, least, not at all, and what a wear costs.
- **Sharing.** Under "Sharing" you give other users or groups of your
  Nextcloud access to your whole wardrobe, to look at or to change. What
  others share with you is marked with its owner in every list, and
  "Only my own" in the navigation leaves it out. If you would rather see
  someone's things among your own, tick "Among my own" for their
  wardrobe: only you see that choice.
  Whom you let look can borrow: they see your things and whether they need
  care, and can log that they wore or washed something. Whom you let
  change things owns them with you: they also see who wore what, and when.
- **Your data.** Photos are ordinary files in your Nextcloud, in the
  folder named under "Settings" (`Wardrobe` unless you change it), one
  folder per item. "Export my wardrobe" gives you one ZIP archive with
  everything in your own wardrobe, in a
  [documented format](docs/export-format.md); "Import" reads such an
  archive back, into the same or another account.

Every view works with the keyboard; the mask editor and the picture of
an outfit say on the page which keys they use.

## For administrators

### Requirements

- Nextcloud 34 (from 34.0.2) or 35, PHP 8.3 or newer with the extensions GD (JPEG,
  PNG and WebP), Exif and Zip.
- SQLite, MariaDB/MySQL or PostgreSQL. The tests run on SQLite and
  PostgreSQL.
- Background jobs run by cron. Wardrobe has two: one prunes the record of
  changes that clients synchronise from, once a day; one finishes
  requests for pretty images that were interrupted.

### Installation

From the app store, or by unpacking a release into the server's `apps`
folder and enabling it:

```
occ app:enable wardrobe
```

There is nothing to configure. Every user has one wardrobe, made when
they first open the app.

### Where the data is

- Everything but the photos is in the database, in tables that start
  with `wdr_`.
- Photos, masks and accepted pretty images are files in each user's own
  Nextcloud files and count towards their quota. Thumbnails and cut-outs
  are derived, live in the app's data folder and can be made again. A
  photo is limited to 32 MB and 50 megapixels.
- Photos are only served through the app's access check, and derived
  images carry no metadata of the original (no location, no camera).
- When a user is deleted, their wardrobe and every grant to them are
  deleted with them; their files go the way Nextcloud deletes a user's
  files. When a group is deleted, the grants to it are deleted.
- Logs name ids and kinds of things, never names, notes or other content.

### Sharing

Users share their wardrobe with users and groups of the same server. To
find someone, the sharing view uses Nextcloud's own search, so your
settings for who may be found when sharing apply; a full account name can
always be typed. Your restrictions of sharing hold for wardrobes, too:
whether users may share, who is excluded, only within their own groups,
and not with groups. What was shared before a restriction stays until its
owner removes it. There are no public links and no sharing with other
servers.

### Pretty images (optional, off by default)

An administrator finds "Pretty images (administration)" in the app's
navigation. With a service chosen there and a key entered, users can ask
for an image in the style of a shop photo, made from the cut-out of one of
their photos.

- This is the only outbound connection the app ever makes. It sends the
  cut-out and a short hint the user typed, nothing else: no name, no
  other photo, no account.
- The key is stored encrypted in the server's configuration and is never
  shown again. Each request is paid for with it, so the number of
  attempts per user and month is limited (the limit is set on the same
  page).
- Without a service chosen, the feature does not exist for users.

### The API

Other clients, such as the Android app, use the API in
[api/openapi.yaml](api/openapi.yaml) with a Nextcloud app password. What
changes for them is in [api/CHANGELOG.md](api/CHANGELOG.md).

## State

Built milestone by milestone; all of them are done and wait for the
maintainer's review. See [the specification](docs/spec.md),
[the milestones](docs/milestones.md) and
[the progress](docs/progress.md), which also lists what has not been
tried on a real instance yet. Coding agents start with
[AGENTS.md](AGENTS.md).

## Development

`just setup` once (checks out a Nextcloud server next to your home
directory, installs it on SQLite and links the app into it), then
`just check-light` before a commit and `just check` for everything CI
runs. `just` alone lists the recipes. `just serve` starts the app with a
user to log in as.

Texts are translated in `l10n/<language>.json`, in Nextcloud's format.
`just l10n` says what is missing; after a change, `just l10n-write`
writes the script the browser loads.

### Releasing

1. Set the version in `appinfo/info.xml` and `package.json`, and give
   `CHANGELOG.md` an entry for it with its date.
2. `just release` checks what the app store reads and builds
   `build/release/wardrobe-<version>.tar.gz`.
3. Signing and publishing need the app's certificate from the app
   store, and are done by hand: sign the archive's content with
   `occ integrity:sign-app` before packing if the server should verify
   it, sign the archive itself with
   `openssl dgst -sha512 -sign wardrobe.key build/release/wardrobe-<version>.tar.gz | openssl base64`,
   and register the release with that signature in the app store.

## Licence

AGPL-3.0-or-later; see `LICENSES/`. A release names the packages its web
UI is built from, with their licences, in `THIRD-PARTY-NOTICES.txt`.

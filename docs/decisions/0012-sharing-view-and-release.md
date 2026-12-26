<!--
SPDX-FileCopyrightText: Copyright 2026  Heinz Wiesinger, Amsterdam, The Netherlands
SPDX-License-Identifier: AGPL-3.0-or-later
-->

# 0012: Sharing in the web UI, translation, and the package of a release

Milestone 11. Grants, received grants and `merged` have been in the API
since milestone 1 (decision 0002); this is what the web UI makes of
them, and what was decided for the last things before a release.

## Marked, left out, merged

The specification (§9) says that shared things are marked, can be
filtered out of every list, and are among the grantee's own once they
set `merged`.

- **The mark** is one component, `SharedMark`, that every list and every
  page of a thing uses: "Shared by" and the owner's display name. It
  asks the store, which knows the wardrobes; a thing of a merged
  wardrobe gets none. Where there is no room for a mark, in a list to
  choose from, the owner is in the name (`Store.named`).
- **Leaving out** is one choice for the whole app, not a filter per
  view: "Everything I can see" or "Only my own", in the navigation, and
  only there when something is shared with the user and not merged. It
  is kept in the browser's storage, since it is a matter of how this
  screen shows things, and nothing a second device has to follow.
  Changing it puts every view up again, like a new address does.
- The lists pass it to the API as `mine`, which items, combos and wear
  events have had. Packing lists and statistics got it in this
  milestone, so that a client asks every list the same way and the
  statistics can be those of "my own and what I merged", which no
  choice of one wardrobe says. A thing reached by its address is shown
  whatever the choice is.
- **Merged** is the switch on a received grant, in the sharing view.
  After it the store reads the wardrobes again, and that is all: marks
  and the choice follow from `merged` on the wardrobe.

Pickers (the items to add to an outfit, an entry of the calendar or a
packing list) show everything the user may use, whatever was chosen to
be shown: there the user picks on purpose.

## Finding whom to share with

A grant names a user or group by id. The sharing view has a text field
for it and offers what Nextcloud's own search finds
(`core/autocomplete/get`, the endpoint the server's share dialogs use,
read in `core/Controller/AutoCompleteController.php` of stable35). That
search obeys the administrator's settings for who may be found when
sharing, which an endpoint of the app would have to copy, and could get
wrong. It is not part of the app's API: other clients ask the server
the same way. Where the search finds nobody (it may be switched off),
the full name can be typed, and the API says if there is no such user.

Not used: Nextcloud's select component with avatars. The forms use
plain controls (decision 0008), and a text field with a datalist works
with a keyboard without more of the page's machinery. It was not built
and compared; if the maintainer prefers it, it replaces one field.

## Export and import in the browser

The export needs the request token like every other request, so a plain
link can't fetch it. The web UI reads it as a file in memory and hands
it to the browser to save. That limits an export in the browser to what
fits in memory; a wardrobe with many photos is exported with any HTTP
client and an app password. The alternative, a link with the token in
its address, would put the token into the browser's history.

The import always sends a `mode`: the user chooses what happens to what
is there already before they know whether the server counts the
wardrobe as empty.

## German, and how translations are kept true

`l10n/de.json` in Nextcloud's format, informal ("du"), as Nextcloud's
own `de` is. `scripts/l10n.mjs` reads the texts out of the code (`t()`
and `n()` in the web UI, `$l->t()` in the seed) and fails if a
translation has other placeholders, or `de.js` (which the browser loads)
is not what `de.json` says. It runs with the static checks. A text
without a translation and a left-over one are named, but pass: at first
they failed, but the German is nice to have (the maintainer,
2026-12-26), and must not hold up a change. Such a text is shown in
English. There is no `.pot` file and no Transifex setup: when translators
join, their tool reads the same files.

Not translated: messages the server writes into an error (`message` of
the API's errors). The web UI has its own words for every error code it
expects, and shows the server's English text only for one it doesn't.

A user whose language is formal German (`de_DE`) gets
English: the server looks for `de_DE` and does not fall back to `de`
for an app (`lib/private/L10N/Factory.php`). A formal translation is a
second file with other texts, not a copy.

## The package

`just release` builds `build/release/wardrobe-<version>.tar.gz`:
`appinfo`, `lib`, `templates`, `img`, the built `js` and `css`, `l10n`,
`LICENSES`, the README, the changelog, the contract, and
`THIRD-PARTY-NOTICES.txt`. No `vendor`: the app has no PHP dependency at
run time, and the server loads its classes. Sorted, without the
builder's name and with the commit's time, so the same commit gives the
same archive.

- `THIRD-PARTY-NOTICES.txt` lists every package of `package-lock.json`
  that is not a development tool, with its licence text. That is more
  than Vite bundles, and that is the safe side: the MIT and BSD licences
  of what is bundled ask for their notice to be kept, and working out
  exactly which packages survive tree-shaking is not worth being wrong.
- Before packing, `scripts/check-appinfo.php` validates `info.xml`
  against `resources/app-info.xsd` of the checked-out server (the app
  store's schema as the server ships it), and checks that the version
  is the same in `package.json` and has an entry in `CHANGELOG.md`, that
  name, summary and description exist in every language the app is
  translated into, and that the screenshots are PNG files of this
  repository.
- After packing, the script checks what is in the archive and that
  nothing else is.

What Nextcloud checks beyond that needs the app's certificate: the
signature of the content (`occ integrity:sign-app`) and of the archive.
Those are the maintainer's, with publishing.

## Consequences

- A view that lists things of several wardrobes uses `SharedMark` and
  passes `store.mine`; the test `what is shared with a user is marked in
  every view …` in `src/App.test.ts` walks the views and is where a new
  one is added.
- A new text needs no German; `just l10n` says which have none.
- The screenshots in `info.xml` point at the default branch of the
  repository on GitHub. They load only once the repository is public
  and this branch is merged.

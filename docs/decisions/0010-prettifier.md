<!--
SPDX-FileCopyrightText: Copyright 2026  Heinz Wiesinger, Amsterdam, The Netherlands
SPDX-License-Identifier: AGPL-3.0-or-later
-->

# 0010. The prettifier

Milestone 9, December 2026.

## Context

`docs/spec.md` §7: on request, a generative image model turns the
cut-out of a photo into something like a shop photo. It is a paid
service of a third party, so it is off until an administrator sets it
up, attempts are limited per user and month, only the cut-out is sent,
and the key shows nowhere. The specification leaves open which provider
comes first, what an attempt is in the API, who may ask and see, and
how the work gets done without the user waiting for cron.

## Decisions

### The provider is an interface of one method

`Provider::prettify(key, model, cutout, instruction)` returns the bytes
of an image or throws a `ProviderException` with one of four kinds:
refused, key rejected, busy, failed. A provider is given nothing else,
so it cannot send anything else: no item, no user, no address of the
server. `Providers` lists the classes; the setting names one by its id.
A second provider is a class and a line there.

What a provider's exception says is written by the provider class and
contains a status at most. Anything else that is thrown on the way (a
library's exception, which may quote the request with its key) is
turned into `provider_failed`, and of it only the class name is logged.
The fake has a marker (`fake:leak`) that throws such an exception with
the key and the instruction in it, and a test reads the server's log
afterwards.

### The first real provider: Google's Gemini API, `generateContent`

Chosen because its description of itself can be read without an account
and its image models take an image and a text and answer with an image
in one request.

Written from what was read on 2026-12-15, not from memory:

- The API's discovery document
  (`generativelanguage.googleapis.com/$discovery/rest?version=v1beta`,
  revision 20261214): the method `models.generateContent`, a request of
  `contents[].parts[]` that are `text` or `inlineData` (`mimeType`,
  base64 `data`), `generationConfig.responseModalities`, and an answer of
  `candidates[].content.parts[].inlineData`, `finishReason` and
  `promptFeedback.blockReason`.
- Google's client library (googleapis/python-genai, `_api_client.py`):
  the key goes into the header `x-goog-api-key`. The API also takes it
  as `?key=` in the address; that is not used, because addresses end up
  in logs.
- Google's examples (google-gemini/cookbook): the name of the current
  image model, which is the default here. The administrator can name
  another.

Google's examples for that model mostly use a newer interface (the
"Interactions API"). The model's own page
(ai.google.dev/gemini-api/docs/models/gemini-nano-banana-3, read on
2026-12-26) says that it answers `generateContent` as well. The call
itself was not tried, for want of a key: `just prettifier-trial` is the
trial; it is under "Needs the maintainer".

Refusals (`blockReason`, and the `finishReason`s that mean "no image
for this") are `provider_refused`; 401 and 403 are
`provider_rejected_key`; 429 is `provider_busy`; everything else is
`provider_failed`. The client is Nextcloud's `IClientService`, so the
server's proxy and its rules for outbound requests apply.

### The fake is a provider, offered only where `config.php` says so

`'wardrobe.prettifier_fake' => true` in the server's configuration adds
the fake to the list. It needs no key and calls nobody: it paints the
cut-out on white, as a JPEG with a comment in it, so that the tests see
that what comes back is re-encoded. Hints name its failures. The API
tests set the switch and choose the fake through the administrator's
API, so they run the same path as a real provider from the request to
the stored image. On a server without the switch the fake does not
exist, so nobody can choose it by mistake.

### An attempt is its own small resource, not an entity of the feed

`PUT /pretty-attempts/{id}` with an id the client makes, like every
other write: sent again, it answers with the attempt that is there and
asks for nothing. `GET` to poll, `DELETE` to discard, `POST …/accept`,
`GET …/image`. Attempts are not in the change feed and not in the
export: they are working material of one user at one device, they
change by themselves, and a client that did not ask has no use for
them. What a client that follows the feed sees is the photo, which
changes when an attempt is accepted.

The id of a discarded attempt is not free again: its row stays (see
below), and a second meaning for the same id would make "sent again"
ambiguous.

### Who may ask, and who sees attempts

The owner of the photo's wardrobe, and nobody else, also not who may
edit it. The maintainer decided this in the review (2026-12-26; before,
who may edit could ask as well): how an item looks is its owner's
choice, and each attempt is paid for. An attempt is found through its
photo, and the photo through `PhotoService`, so the access check
decides; for everyone else an attempt does not exist (404), and asking
for one, listing those of a photo they may see, taking the pretty image
away or dismissing its mark is refused (403).

The accepted pretty image is a file of the photo like the others, in
the owner's files (`<photo>.pretty.png`), served through the same
route, to whoever may see the item.

An item that moves to another wardrobe takes its photos' pretty images
and attempts along: the image becomes a file of the new owner, and the
attempts are found where the photo is, by the new owner. They still
count for whoever asked. One that was not worked on yet fails as
`photo_gone`, at no cost: who asked is not the owner any more.

### The limit counts what was sent, per user and UTC month

Every attempt that did not fail counts, from the moment it is asked
for, whether it was discarded since or its photo deleted: the provider
was paid. So a discarded attempt is not deleted but marked
(`deleted_at`), and its image is removed. Rows of earlier months that
are marked are deleted by the job. A failed attempt gives its place
back. The month is the calendar month in UTC; a limit of 0 switches the
prettifier off.

Deleting one's whole wardrobe (`DELETE /wardrobe`) deletes the rows and
so the count. That is a way around the limit for someone willing to
lose everything; the limit protects the administrator's bill against
habit, not against intent. A count that survived would need a table
outside the wardrobe.

### Work after the answer, and a job for the rest

Where PHP runs under FPM, the request that made an attempt goes on
after its answer was sent (`fastcgi_finish_request`) and works on it.
Everywhere else, and for whatever that left behind, the background job
`WorkPrettyAttempts` runs with every run of cron, takes up to five
pending attempts, and tidies up. Whoever works on an attempt claims it
by raising its count of tries in one conditional update; a claim older
than five minutes is taken to have died, and after three tries the
attempt fails.

The work acts as the user who asked, through the same services as a
request: if the photo went or moved in the meantime, nothing
is sent and the attempt fails as `photo_gone`. It sends the cut-out as
it is at that moment, and records that, so an attempt is `stale` only
if the mask changed after its image was made.

### Stale is a mark, not a removal

A new mask (or none) marks an accepted pretty image `pretty_stale`; it
stays the displayed file (spec §6). The user accepts a new attempt,
takes the image away (`DELETE /photos/{id}/pretty`), or says it still
fits (`DELETE /photos/{id}/pretty/stale`). The photo counts its
cut-outs (`cutout_rev`), and an attempt remembers which one it was made
from.

### The key

Stored with `IAppConfig` as a sensitive value: the server encrypts it
and leaves it out of `occ config:list`. The administrator's API takes a
key and answers `has_key`; no answer contains it. In the web UI it is a
password field that is emptied after saving.

The settings are under the app's API (`/admin/prettifier`) and its own
page, shown to administrators, not in Nextcloud's settings: the web UI
uses the same API as every other client (AGENTS.md), and a second kind
of page with its own script would be another build entry for four
fields. The API checks the administrator itself and answers 403 in its
own shape.

### An outfit's picture keeps the cut-out

A pretty image has a background; in the picture of an outfit it would
cover what is behind it. An item's `photo` now says `has_mask`, and the
picture draws the cut-out when there is one. Lists and the item's page
show the displayed file, which is the pretty image.

## Consequences

- A second provider: a class, a line in `Providers`. If it needs more
  than one secret, the settings grow.
- The attempt's work is bounded by PHP's time limit after the answer
  (set to 180 seconds there) and by the HTTP timeout of 110 seconds.
- Nothing retries a `provider_busy`; the user asks again, at no cost.
- The Android client needs the paths of this milestone and nothing
  else; `capabilities.prettifier` says whether to offer them.

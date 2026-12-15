<!--
SPDX-FileCopyrightText: Copyright 2026  Heinz Wiesinger, Amsterdam, The Netherlands
SPDX-License-Identifier: AGPL-3.0-or-later
-->

# Changes to the contract

What changed in `openapi.yaml`, for those who write clients. Newest first.
Within `v1`, changes only add.

## Unreleased

- Every request of a client other than the web UI carries the header
  `OCS-APIRequest: true`; without it the answer is 412
  (`precondition_failed`).
- The 401 for wrong credentials comes from the Nextcloud server itself and
  has no `code`.
- The skeleton: `GET /capabilities`, the error shape, the id type.

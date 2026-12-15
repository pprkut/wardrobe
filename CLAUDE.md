<!--
SPDX-FileCopyrightText: Copyright 2026  Heinz Wiesinger, Amsterdam, The Netherlands
SPDX-License-Identifier: AGPL-3.0-or-later
-->

@AGENTS.md

## Claude Code

- No `Claude-Session:` trailer and no `https://claude.ai/code/session_…`
  URLs in commit messages or pull request descriptions (see AGENTS.md).
  The `Co-Authored-By:` trailer stays.
- A cloud session is set up by the SessionStart hook
  (`.claude/settings.json`, `scripts/cloud-session-start.sh`). It has no
  browser to look at and no real Nextcloud instance: stick to work the
  tests cover, and leave what needs eyes to "Needs the maintainer" in
  `docs/progress.md`.

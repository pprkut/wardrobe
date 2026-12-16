#!/usr/bin/env node
// SPDX-FileCopyrightText: Copyright 2026  Heinz Wiesinger, Amsterdam, The Netherlands
// SPDX-License-Identifier: AGPL-3.0-or-later

// Prints the notices of what the built web UI may contain: every package
// of package-lock.json that is not a development tool, with its version,
// its licence and the licence text it ships. A release carries this file,
// because the licences of the bundled packages ask for their notices to
// be kept. Run by scripts/release.sh.

import { existsSync, readdirSync, readFileSync } from 'node:fs'
import { join } from 'node:path'
import process from 'node:process'

const root = new URL('..', import.meta.url).pathname
const lock = JSON.parse(readFileSync(join(root, 'package-lock.json'), 'utf8'))
const out = ['Wardrobe contains, in js/, code of the following packages.', '']
let missing = 0

for (const [path, entry] of Object.entries(lock.packages).sort(([a], [b]) => a.localeCompare(b))) {
	if (path === '' || entry.dev === true || entry.link === true) {
		continue
	}
	const name = entry.name ?? path.slice(path.lastIndexOf('node_modules/') + 'node_modules/'.length)
	out.push('='.repeat(72), `${name} ${entry.version}`, `Licence: ${entry.license ?? 'see below'}`, '')
	const folder = join(root, path)
	const file = existsSync(folder)
		? readdirSync(folder).find((candidate) => /^(licen[cs]e|copying)(\.|-|$)/i.test(candidate))
		: undefined
	if (file === undefined) {
		// An optional package of another platform is not installed, and not in the build.
		if (entry.optional !== true) {
			missing++
			process.stderr.write(`third-party: ${name} ships no licence text\n`)
		}
		out.push('(The package ships no licence text of its own.)', '')
		continue
	}
	out.push(readFileSync(join(folder, file), 'utf8').trim(), '')
}

process.stdout.write(out.join('\n'))
if (missing > 0) {
	process.stderr.write(`third-party: ${missing} packages without a licence text; their licence is named above\n`)
}

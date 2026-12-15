// SPDX-FileCopyrightText: Copyright 2026  Heinz Wiesinger, Amsterdam, The Netherlands
// SPDX-License-Identifier: AGPL-3.0-or-later

import type { Member, Placed } from './layout.ts'

import { readdirSync, readFileSync, writeFileSync } from 'node:fs'
import { join } from 'node:path'
import { expect, test } from 'vitest'
import { layout } from './layout.ts'

interface Example {
	name: string
	description: string
	input: { members: Member[] }
	output: Placed[]
}

// The tests run in the repository's root.
const directory = join(process.cwd(), 'api/fixtures/layout')
const files = readdirSync(directory).filter((file) => file.endsWith('.json')).sort()

/**
 * A number as the examples write it.
 *
 * @param value the number
 */
function rounded(value: number): number {
	return Math.round(value * 10000) / 10000 + 0
}

test('there are examples', () => {
	expect(files.length).toBeGreaterThanOrEqual(8)
})

test.each(files)('the example %s is arranged as it says', (file) => {
	const path = join(directory, file)
	const example = JSON.parse(readFileSync(path, 'utf8')) as Example
	const output = layout(example.input.members).map((placed) => ({
		path: placed.path,
		x: rounded(placed.x),
		y: rounded(placed.y),
		width: rounded(placed.width),
		height: rounded(placed.height),
		rotation: rounded(placed.rotation),
	}))
	if (process.env.WARDROBE_WRITE_LAYOUT === '1') {
		// Only to make an example's output the first time; what it says
		// is then checked by hand against docs/outfit-layout.md.
		writeFileSync(path, JSON.stringify({ ...example, output }, null, 2) + '\n')
	}
	expect(output.map((placed) => placed.path)).toEqual(example.output.map((placed) => placed.path))
	for (const [index, placed] of output.entries()) {
		const expected = example.output[index]!
		for (const key of ['x', 'y', 'width', 'height', 'rotation'] as const) {
			expect(Math.abs(placed[key] - expected[key]), `${file}: ${key} of ${placed.path.join('/')}`).toBeLessThanOrEqual(0.0001)
		}
	}
})

test('everything of the examples without placements is inside the picture, and nothing is hidden completely', () => {
	for (const file of files) {
		const example = JSON.parse(readFileSync(join(directory, file), 'utf8')) as Example
		const placed = (members: Member[]): boolean => members.some((member) => member.placement !== null || (member.type === 'combo' && placed(member.members)))
		if (placed(example.input.members)) {
			continue
		}
		const output = layout(example.input.members)
		for (const one of output) {
			expect(one.x - one.width / 2, `${file}: ${one.path.join('/')} left`).toBeGreaterThanOrEqual(0)
			expect(one.x + one.width / 2, `${file}: ${one.path.join('/')} right`).toBeLessThanOrEqual(1)
			expect(one.y - one.height / 2, `${file}: ${one.path.join('/')} top`).toBeGreaterThanOrEqual(0)
			expect(one.y + one.height / 2, `${file}: ${one.path.join('/')} bottom`).toBeLessThanOrEqual(1)
		}
		// Within one combo, no two members have the same centre.
		const top = output.filter((one) => one.path.length === 1)
		for (const [index, one] of top.entries()) {
			for (const other of top.slice(index + 1)) {
				expect(one.x !== other.x || one.y !== other.y, `${file}: ${one.path.join('/')} and ${other.path.join('/')}`).toBe(true)
			}
		}
	}
})

// SPDX-FileCopyrightText: Copyright 2026  Heinz Wiesinger, Amsterdam, The Netherlands
// SPDX-License-Identifier: AGPL-3.0-or-later

import type { Member, Placed } from './layout.ts'

import { readdirSync, readFileSync, writeFileSync } from 'node:fs'
import { join } from 'node:path'
import { expect, test } from 'vitest'
import { drawnOrder, layout, zInOrder } from './layout.ts'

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

const item = (id: string, layer: number | null, z: number | null = null): Member => ({
	id, type: 'item', zone: 'top', layer, aspect: null, placement: z === null ? null : { x: 0.5, y: 0.5, scale: 1, rotation: 0, z },
})
/**
 * The members with the z for the order they are listed in, as drawn.
 *
 * @param members the members
 */
function listed(members: Member[]): string[] {
	const z = zInOrder(members)
	return layout(members.map((member) => (member.placement === null ? member : { ...member, placement: { ...member.placement, z: z.get(member.id)! } })))
		.map((placed) => placed.path.join('/'))
}

test('the z for an order keeps that order in every layer, and what is stored is read in the order it is drawn', () => {
	const members = [item('d', null, 4), item('a', 1, 9), item('b', 2, 0), item('c', 1), item('e', 1, -3), item('f', 2)]
	expect(listed(members)).toEqual(['a', 'c', 'e', 'b', 'f', 'd'])
	// As stored: the z decides in a layer, not the list.
	const drawn = layout(members).map((placed) => placed.path[0])
	expect(drawn).toEqual(['e', 'c', 'a', 'b', 'f', 'd'])
	expect(listed(drawnOrder(members))).toEqual(drawn)
})

test('a z goes under and over a nested combo that is in several layers', () => {
	const set: Member = { id: 'set', type: 'combo', placement: null, members: [item('shirt', 1), item('coat', 3)] }
	const moved: Member = { ...set, placement: { x: 0.5, y: 0.5, scale: 1, rotation: 0, z: 0 } }
	expect(listed([item('scarf', 3, 7), set])).toEqual(['set/shirt', 'scarf', 'set/coat'])
	expect(listed([set, item('scarf', 3, -7)])).toEqual(['set/shirt', 'set/coat', 'scarf'])
	expect(listed([item('scarf', 3), moved])).toEqual(['set/shirt', 'scarf', 'set/coat'])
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

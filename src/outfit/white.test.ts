// SPDX-FileCopyrightText: Copyright 2026  Heinz Wiesinger, Amsterdam, The Netherlands
// SPDX-License-Identifier: AGPL-3.0-or-later

import type { Colour } from './white.ts'

import { readFileSync } from 'node:fs'
import { join } from 'node:path'
import { expect, test } from 'vitest'
import { colourAround, correct, formatWhite, parseWhite, whiteProblem } from './white.ts'

interface Example {
	name: string
	white: string
	problem: string | null
	colours?: Array<[string, string]>
}

const examples = JSON.parse(readFileSync(join(process.cwd(), 'api/fixtures/white.json'), 'utf8')) as Example[]

test.each(examples)('the example: $name', ({ white, problem, colours = [] }) => {
	const colour = parseWhite(white)
	expect(formatWhite(colour)).toBe(white)
	expect(whiteProblem(colour)).toBe(problem)
	for (const [before, after] of colours) {
		const pixel = new Uint8ClampedArray([...parseWhite(before), 200])
		correct(pixel, colour)
		expect([...pixel]).toEqual([...parseWhite(after), 200])
	}
})

test('a colour is taken from around the place, so that a speck doesn\'t count', () => {
	const data = new Uint8ClampedArray(20 * 20 * 4).fill(200)
	const middle = (10 * 20 + 10) * 4
	data.set([0, 0, 0], middle)
	expect(colourAround({ width: 20, height: 20, data }, 0.5, 0.5)).toEqual([200, 200, 200] satisfies Colour)
	expect(colourAround({ width: 20, height: 20, data }, 1, 1)).toEqual([200, 200, 200])
	expect(colourAround({ width: 20, height: 20, data }, 0, 0)).toEqual([200, 200, 200])
})

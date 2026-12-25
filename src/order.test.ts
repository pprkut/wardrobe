// SPDX-FileCopyrightText: Copyright 2026  Heinz Wiesinger, Amsterdam, The Netherlands
// SPDX-License-Identifier: AGPL-3.0-or-later

import { expect, test } from 'vitest'
import { arrange } from './order.ts'

const nodes = [
	{ id: 'a', parent: null, position: 0 },
	{ id: 'a1', parent: 'a', position: 3 },
	{ id: 'a2', parent: 'a', position: 7 },
	{ id: 'a21', parent: 'a2', position: 0 },
	{ id: 'b', parent: null, position: 1 },
	{ id: 'c', parent: null, position: 2 },
]

test('an entry is put before, after or into another, and only what changes is written', () => {
	expect(arrange(nodes, 'c', 'a', 'before')).toEqual([
		{ id: 'c', parent: null, position: 0 },
		{ id: 'a', parent: null, position: 1 },
		{ id: 'b', parent: null, position: 2 },
	])
	expect(arrange(nodes, 'a', 'b', 'after')).toEqual([
		{ id: 'b', parent: null, position: 0 },
		{ id: 'a', parent: null, position: 1 },
	])
	expect(arrange(nodes, 'b', 'a', 'inside')).toEqual([
		{ id: 'a1', parent: 'a', position: 0 },
		{ id: 'a2', parent: 'a', position: 1 },
		{ id: 'b', parent: 'a', position: 2 },
	])
	expect(arrange(nodes, 'a21', 'b', 'before')).toEqual([
		{ id: 'a21', parent: null, position: 1 },
		{ id: 'b', parent: null, position: 2 },
		{ id: 'c', parent: null, position: 3 },
	])
	// Where it is already.
	expect(arrange(nodes, 'b', 'a', 'after')).toEqual([])
})

test('nothing is put into itself', () => {
	expect(arrange(nodes, 'a', 'a', 'inside')).toBeNull()
	expect(arrange(nodes, 'a', 'a21', 'inside')).toBeNull()
	expect(arrange(nodes, 'a', 'a21', 'before')).toBeNull()
	expect(arrange(nodes, 'a', 'gone', 'before')).toBeNull()
})

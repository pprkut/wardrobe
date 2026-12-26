// SPDX-FileCopyrightText: Copyright 2026  Heinz Wiesinger, Amsterdam, The Netherlands
// SPDX-License-Identifier: AGPL-3.0-or-later

import { expect, test } from 'vitest'
import { arrange, landing } from './order.ts'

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

test('what is dragged lands where its line is', () => {
	const depths = { a: 0, a1: 1, a2: 1, a21: 2, b: 0, c: 0 }
	const rows = Object.entries(depths).map(([id, depth]) => ({ entity: nodes.find((node) => node.id === id)!, depth }))
	const land = (moved: string, target: string, part: number, level = 9, shown = rows) => {
		const to = landing(shown, moved, target, part, level)
		return to && `${to.where} ${to.id}, ${to.side} ${to.row} at ${to.depth}`
	}
	expect(land('c', 'a2', 0.1)).toBe('before a2, before a2 at 1')
	expect(land('c', 'a2', 0.5)).toBe('inside a2, inside a2 at 1')
	expect(land('c', 'a1', 0.9, 0)).toBe('after a1, after a1 at 1')
	// Below one that has others below it is before the first of those.
	expect(land('c', 'a', 0.9)).toBe('before a1, before a1 at 1')
	// At the end of several branches, the pointer says of which.
	expect(land('c', 'a21', 0.9)).toBe('after a21, after a21 at 2')
	expect(land('c', 'a21', 0.9, 1)).toBe('after a2, after a21 at 1')
	expect(land('c', 'a21', 0.9, 0)).toBe('after a, after a21 at 0')
	expect(land('c', 'a21', 0.9, -1)).toBe('after a, after a21 at 0')
	// Not further out than what comes next.
	expect(land('c', 'a21', 0.9, 0, [rows[0]!, rows[1]!, rows[3]!, { entity: { id: 'a3', parent: 'a', position: 9 }, depth: 1 }, rows[5]!])).toBe('after a1, after a21 at 1')
	// The last of a branch goes further out where it is, but not into itself.
	expect(land('a21', 'a21', 0.5)).toBeNull()
	expect(land('a21', 'a21', 0.5, 0)).toBe('after a, after a21 at 0')
	expect(land('a2', 'a21', 0.5, 1)).toBeNull()
	expect(land('a2', 'a21', 0.5, 0)).toBe('after a, after a21 at 0')
	expect(land('a1', 'a1', 0.5, 0)).toBeNull()
	// What is dragged is not in the way of its own place.
	expect(land('a2', 'a1', 0.9, 0)).toBe('after a, after a1 at 0')
	expect(land('c', 'gone', 0.5)).toBeNull()
})

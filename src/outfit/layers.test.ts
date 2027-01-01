// SPDX-FileCopyrightText: Copyright 2026  Heinz Wiesinger, Amsterdam, The Netherlands
// SPDX-License-Identifier: AGPL-3.0-or-later

import type { ComboMember, Layer } from '../api/types.ts'
import type { Arrangement } from './layers.ts'

import { expect, test } from 'vitest'
import { add, BLOCKS, hold, LOOSE, piecesIn, plan, put, putNew, refresh, step, take } from './layers.ts'

const layer = (id: string, position: number): Layer => ({ id, wardrobe: 'mine', name: id, position, created_at: '', updated_at: '', etag: '' })
const LAYERS = [layer('under', 0), layer('main', 1), layer('outer', 2), layer('extra', 3)]
const USED = new Set(['under', 'main', 'outer', 'extra'])

function member(id: string, fields: Partial<ComboMember> = {}): ComboMember {
	return {
		id,
		type: 'item',
		missing: false,
		item: id,
		item_wardrobe: 'mine',
		combo: null,
		combo_wardrobe: null,
		category: null,
		layer: null,
		keep_layers: true,
		placement: null,
		...fields,
	}
}
const usual = (id: string, wardrobe = 'mine', position = LAYERS.find((candidate) => candidate.id === id)?.position ?? 0) => ({ layer: id, wardrobe, position })

/**
 * A vest, a shirt, trousers and a coat.
 */
function dressed(): Arrangement {
	const all: Arrangement = { levels: [], pieces: [] }
	add(all, member('coat'), usual('outer'))
	add(all, member('shirt'), usual('main'))
	add(all, member('vest'), usual('main'))
	return all
}

function shown(all: Arrangement) {
	return [...all.levels.map((level) => level.key), BLOCKS, LOOSE]
		.map((place) => piecesIn(all, place).map((piece) => piece.member.id).join(' ')).filter((text) => text !== '')
}
function ids() {
	let count = 0
	return () => `new-${++count}`
}
function layersOf(all: Arrangement, layers = LAYERS) {
	const { shift, create, members } = plan(all, layers, ids())
	return {
		shift: shift.map((moved) => `${moved.layer.id} ${moved.position}`),
		create: create.map((made) => `${made.id} ${made.position}`),
		members: members.map((entry) => `${entry.id} ${entry.layer}`),
	}
}

test('things go to their usual layer, from the body outwards, and nothing is written for that', () => {
	const all = dressed()
	expect(shown(all)).toEqual(['shirt vest', 'coat'])
	expect(layersOf(all)).toEqual({ shift: [], create: [], members: ['coat null', 'shirt null', 'vest null'] })
})

test('something is put into another layer, next to what is there, and back', () => {
	const all = dressed()
	const [inner, outer] = all.levels.map((level) => level.key)
	put(all, 'vest', outer!, 'coat')
	expect(shown(all)).toEqual(['shirt', 'vest coat'])
	expect(layersOf(all).members).toEqual(['vest outer', 'coat null', 'shirt null'])
	put(all, 'vest', inner!)
	expect(layersOf(all).members).toEqual(['coat null', 'shirt null', 'vest null'])
	// A layer that nothing is in is gone.
	put(all, 'coat', inner!)
	expect(shown(all)).toEqual(['shirt vest coat'])
	take(all, 'shirt')
	take(all, 'vest')
	take(all, 'coat')
	expect(all.levels).toEqual([])
})

test('a new layer between two moves the outer ones, and is taken again by the next outfit', () => {
	const all = dressed()
	putNew(all, 'vest', 1, LAYERS, USED)
	expect(shown(all)).toEqual(['shirt', 'vest', 'coat'])
	expect(layersOf(all)).toEqual({ shift: ['extra 4', 'outer 3'], create: ['new-1 2'], members: ['coat null', 'shirt null', 'vest new-1'] })

	const layers = [layer('under', 0), layer('main', 1), layer('new', 2), layer('outer', 3), layer('extra', 4)]
	const second: Arrangement = { levels: [], pieces: [] }
	add(second, member('coat'), usual('outer', 'mine', 3))
	add(second, member('shirt'), usual('main'))
	add(second, member('vest'), usual('main'))
	putNew(second, 'vest', 1, layers, USED)
	expect(layersOf(second, layers)).toEqual({ shift: [], create: [], members: ['coat null', 'shirt null', 'vest new'] })
})

test('a new layer goes under and over everything, too', () => {
	const inner = dressed()
	putNew(inner, 'vest', 0, LAYERS, USED)
	expect(shown(inner)).toEqual(['vest', 'shirt', 'coat'])
	expect(layersOf(inner)).toEqual({ shift: ['extra 4', 'outer 3', 'main 2'], create: ['new-1 1'], members: ['coat null', 'shirt null', 'vest new-1'] })
	const over = dressed()
	putNew(over, 'vest', 2, LAYERS, USED)
	expect(shown(over)).toEqual(['shirt', 'coat', 'vest'])
	// Not into the layer of hats, or the next hat would be beside it.
	expect(layersOf(over)).toEqual({ shift: ['extra 4'], create: ['new-1 3'], members: ['coat null', 'shirt null', 'vest new-1'] })
	// Alone in its layer, it has nowhere new to go.
	putNew(over, 'vest', 3, LAYERS, USED)
	putNew(over, 'vest', 2, LAYERS, USED)
	expect(shown(over)).toEqual(['shirt', 'coat', 'vest'])

	// The first layer of a wardrobe that has none.
	const bare: Arrangement = { levels: [], pieces: [] }
	add(bare, member('hat'), null)
	putNew(bare, 'hat', 0, [], new Set())
	expect(layersOf(bare, [])).toEqual({ shift: [], create: ['new-1 1'], members: ['hat new-1'] })
})

test('what is borrowed shares a level with own things of that height', () => {
	const all = dressed()
	add(all, member('theirs', { item_wardrobe: 'hers' }), usual('her-main', 'hers', 1))
	add(all, member('hat', { item_wardrobe: 'hers' }), usual('her-top', 'hers', 7))
	expect(shown(all)).toEqual(['shirt vest theirs', 'coat', 'hat'])
	// Their usual layers are the other wardrobe's: nothing to write.
	expect(layersOf(all)).toEqual({ shift: [], create: [], members: ['coat null', 'shirt null', 'vest null', 'theirs null', 'hat null'] })
	put(all, 'vest', all.levels[2]!.key)
	expect(layersOf(all)).toMatchObject({ create: ['new-1 7'], members: ['coat null', 'shirt null', 'theirs null', 'hat null', 'vest new-1'] })
	// Where own layers move, what doesn't move with them is held in place.
	const between = dressed()
	add(between, member('scarf', { item_wardrobe: 'hers' }), usual('her-outer', 'hers', 2))
	putNew(between, 'vest', 1, LAYERS, USED)
	expect(shown(between)).toEqual(['shirt', 'vest', 'coat scarf'])
	expect(layersOf(between).members).toEqual(['coat null', 'shirt null', 'scarf outer', 'vest new-1'])
})

test('a combo keeps its layers until it is put into one, and only it can go back to that', () => {
	const all = dressed()
	add(all, member('basics', { type: 'combo', item: null, combo: 'c' }), null)
	expect(shown(all)).toEqual(['shirt vest', 'coat', 'basics'])
	put(all, 'basics', all.levels[1]!.key)
	expect(plan(all, LAYERS, ids()).members.at(-1)).toMatchObject({ id: 'basics', keep_layers: false, layer: 'outer' })
	put(all, 'vest', BLOCKS)
	put(all, 'vest', LOOSE)
	expect(shown(all)).toEqual(['shirt vest', 'coat basics'])
	put(all, 'basics', BLOCKS)
	expect(plan(all, LAYERS, ids()).members.at(-1)).toMatchObject({ id: 'basics', keep_layers: true, layer: null })
})

test('the keyboard goes everywhere a drag does', () => {
	const all = dressed()
	const seen: string[][] = []
	for (let i = 0; i < 4; i++) {
		step(all, 'shirt', 1, LAYERS, USED)
		seen.push(shown(all))
	}
	expect(seen).toEqual([['vest shirt', 'coat'], ['vest', 'shirt', 'coat'], ['vest', 'shirt coat'], ['vest', 'coat shirt']])
	step(all, 'shirt', 1, LAYERS, USED)
	expect(shown(all)).toEqual(['vest', 'coat', 'shirt'])
	// At the end: nothing further out for an item with a usual layer.
	step(all, 'shirt', 1, LAYERS, USED)
	expect(shown(all)).toEqual(['vest', 'coat', 'shirt'])
	step(all, 'shirt', -1, LAYERS, USED)
	expect(shown(all)).toEqual(['vest', 'coat shirt'])

	add(all, member('basics', { type: 'combo', item: null, combo: 'c' }), null)
	step(all, 'basics', 1, LAYERS, USED)
	expect(shown(all).at(-1)).toBe('basics')
	step(all, 'basics', -1, LAYERS, USED)
	expect(shown(all)).toEqual(['vest', 'coat shirt basics'])
	step(all, 'basics', 1, LAYERS, USED)
	step(all, 'basics', 1, LAYERS, USED)
	expect(piecesIn(all, BLOCKS)).toHaveLength(1)
})

test('after a failure halfway, trying again does the rest', () => {
	const all = dressed()
	putNew(all, 'vest', 1, LAYERS, USED)
	putNew(all, 'shirt', 0, LAYERS, USED)
	add(all, member('shoes'), usual('main'))
	// The shirt is alone in the usual layer again, so the shoes join it.
	expect(shown(all)).toEqual(['shirt shoes', 'vest', 'coat'])
	const levels = shown(all)
	const own = new Map(all.levels.map((level) => [level.key, LAYERS.find((candidate) => candidate.position === level.position)?.id]).filter((entry): entry is [string, string] => entry[1] !== undefined))
	const first = plan(all, LAYERS, ids())
	// Only the first layer was moved.
	const moved = LAYERS.map((candidate) => (candidate.id === first.shift[0]!.layer.id ? { ...candidate, position: first.shift[0]!.position } : candidate))
	refresh(all, own, moved)
	expect(shown(all)).toEqual(levels)
	const again = plan(all, moved, ids())
	expect(again.members.map((entry) => entry.layer)).toEqual(first.members.map((entry) => entry.layer))
	const after = [...moved.map((candidate) => again.shift.find((entry) => entry.layer.id === candidate.id) ?? { layer: candidate, position: candidate.position })].map((entry) => [entry.layer.id, entry.position])
	expect(new Set([...after.map((entry) => entry[1]), ...again.create.map((entry) => entry.position)]).size).toBe(after.length + again.create.length)
})

test('a combo that keeps its layers has levels of its own, which others can go into and past', () => {
	const all = dressed()
	add(all, member('basics', { type: 'combo', item: null, combo: 'c' }), null)
	hold(all, new Map([['basics', [0, 2]]]))
	// Something of it is under everything, and something with the coat.
	expect(all.levels.map((level) => level.position)).toEqual([0, 1, 2])
	expect(layersOf(all)).toMatchObject({ shift: [], create: [] })
	// The coat isn't alone, so it can go under what the combo has there.
	const coat = () => all.levels.find((level) => level.key === all.pieces.find((piece) => piece.member.id === 'coat')!.place)!.position
	step(all, 'coat', 1, LAYERS, USED)
	expect(all.pieces.map((piece) => piece.member.id)).toEqual(['shirt', 'vest', 'basics', 'coat'])
	expect(coat()).toBe(2)
	step(all, 'coat', 1, LAYERS, USED)
	expect(coat()).toBe(2.5)
	// Where only the combo is, a piece is put into that layer.
	put(all, 'vest', all.levels[0]!.key)
	expect(layersOf(all).members).toContain('vest under')
	// The levels go with the combo.
	put(all, 'vest', all.levels[1]!.key)
	take(all, 'basics')
	expect(all.levels.map((level) => level.position)).toEqual([1, 2.5])
})

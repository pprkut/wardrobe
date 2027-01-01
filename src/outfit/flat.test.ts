// SPDX-FileCopyrightText: Copyright 2026  Heinz Wiesinger, Amsterdam, The Netherlands
// SPDX-License-Identifier: AGPL-3.0-or-later

import type { Category, Combo, ComboMember, FlatCombo, Item, LayerRef } from '../api/types.ts'
import type { Known } from './flat.ts'

import { readFileSync } from 'node:fs'
import { join } from 'node:path'
import { expect, test } from 'vitest'
import { FakeServer } from '../testing/FakeServer.ts'
import { flatten, tooLarge } from './flat.ts'

type Named = { id: string, wardrobe: string }
type Line = [path: string, thing: string, layer: string | null]

interface World {
	layers: LayerRef[]
	categories: Category[]
	items: Item[]
	combos: Array<Named & { members: Array<Partial<ComboMember>> }>
	expected: Record<string, { items: Line[], slots: Line[] }>
}

// The server is held to the same examples by tests/Api/ComboTest.php.
const world = JSON.parse(readFileSync(join(process.cwd(), 'api/fixtures/combo-items.json'), 'utf8')) as World
const homes = new Map([...world.items, ...world.combos].map((thing) => [thing.id, thing.wardrobe]))
const combos = world.combos.map((combo) => ({
	...combo,
	name: combo.id,
	members: combo.members.map((member) => ({
		missing: false,
		item: null,
		item_wardrobe: homes.get(member.item ?? '') ?? null,
		combo: null,
		combo_wardrobe: homes.get(member.combo ?? '') ?? null,
		category: null,
		layer: null,
		keep_layers: true,
		placement: null,
		...member,
	})),
})) as unknown as Combo[]

const find = <T extends Named>(list: T[]) => (wardrobe: string, id: string) => list.find((one) => one.id === id && one.wardrobe === wardrobe)
const known: Known = { item: find(world.items), combo: find(combos), category: find(world.categories), layer: find(world.layers) }

function lines(flat: FlatCombo): { items: Line[], slots: Line[] } {
	return {
		items: flat.items.map((entry) => [entry.path.join('/'), entry.item, entry.layer?.id ?? null]),
		slots: flat.slots.map((entry) => [entry.path.join('/'), entry.category, entry.layer?.id ?? null]),
	}
}

test.each(Object.entries(world.expected))('the combo "%s" is taken apart as the server does it', (id, expected) => {
	expect(lines(flatten(combos.find((combo) => combo.id === id)!, known))).toEqual(expected)
})

test.each(Object.entries(world.expected))('the fake of the tests answers the same for "%s"', async (id, expected) => {
	const server = new FakeServer()
	for (const [list, rows] of [['layers', world.layers], ['categories', world.categories], ['items', world.items], ['combos', combos]] as const) {
		for (const row of rows) {
			server.seed(list, { ...row })
		}
	}
	expect(lines((await server.request('GET', `/combos/${id}/items`)).data as FlatCombo)).toEqual(expected)
})

/**
 * Combos that each hold the one before twice, so that the last one holds
 * what is in the first more than a thousand million times.
 *
 * @param members what is in the first
 */
function doubled(members: Combo['members']): Map<string, Combo> {
	const blank = combos[0]!.members[0]!
	const result = new Map([['d0', { ...combos[0]!, id: 'd0', members }]])
	for (let i = 1; i <= 30; i++) {
		result.set(`d${i}`, { ...combos[0]!, id: `d${i}`, members: ['a', 'b'].map((id) => ({ ...blank, id, type: 'combo', item: null, item_wardrobe: null, combo: `d${i - 1}`, combo_wardrobe: 'mine' })) })
	}
	return result
}

test('a combo that is larger than the server allows is not taken apart, nor one that holds nothing very often', () => {
	const blank = combos[0]!.members[0]!
	for (const members of [[blank], []]) {
		const all = doubled(members)
		const wide: Known = { ...known, combo: (_, id) => all.get(id) }
		expect(flatten(all.get('d30')!, wide)).toEqual({ items: [], slots: [], missing: [] })
		expect(tooLarge(all.get('d30')!, wide)).toBe(members.length > 0)
		expect(tooLarge(all.get('d9')!, wide)).toBe(false)
		expect(tooLarge(all.get('d10')!, wide)).toBe(members.length > 0)
	}
	// Up to the limit it is.
	const all = doubled([blank])
	expect(flatten(all.get('d9')!, { ...known, combo: (_, id) => all.get(id) }).items).toHaveLength(1)
})

test('a block in a block in a block is taken apart as fast, also where nothing in it has a layer', () => {
	const category = { ...world.categories[0]!, default_layer: null }
	const blank = combos[0]!.members[0]!
	const all = new Map<string, Combo>()
	for (let i = 0; i <= 40; i++) {
		all.set(`b${i}`, {
			...combos[0]!,
			id: `b${i}`,
			members: [i === 0 ? { ...blank, layer: null } : { ...blank, id: `m${i}`, type: 'combo', item: null, combo: `b${i - 1}`, layer: null, keep_layers: false }],
		})
	}
	const { items } = flatten(all.get('b40')!, { ...known, category: () => category, combo: (_, id) => all.get(id) })
	expect(items).toHaveLength(1)
	expect(items[0]).toMatchObject({ layer: null })
	expect(items[0]!.path).toHaveLength(41)
}, 5000)

test('a gap says only the layer that the combo names, and a combo inside itself ends', () => {
	const gap = { ...combos[0]!.members[0]!, id: 'g1', missing: true, item: null, item_wardrobe: null }
	const loop = { ...combos[0]!, id: 'loop', members: [gap, { ...gap, id: 'g2', layer: 'outer' }, { ...gap, id: 'l', type: 'combo', missing: false, combo: 'loop', combo_wardrobe: 'mine' }] } as Combo
	const flat = flatten(loop, { ...known, combo: (wardrobe, id) => (id === 'loop' ? loop : known.combo(wardrobe, id)) })
	expect(flat).toEqual({ items: [], slots: [], missing: [{ layer: null, path: ['g1'] }, { layer: world.layers[2], path: ['g2'] }] })
})

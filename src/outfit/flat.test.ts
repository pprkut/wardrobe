// SPDX-FileCopyrightText: Copyright 2026  Heinz Wiesinger, Amsterdam, The Netherlands
// SPDX-License-Identifier: AGPL-3.0-or-later

import type { Category, Combo, ComboMember, FlatCombo, Item, LayerRef } from '../api/types.ts'
import type { Known } from './flat.ts'

import { readFileSync } from 'node:fs'
import { join } from 'node:path'
import { expect, test } from 'vitest'
import { FakeServer } from '../testing/FakeServer.ts'
import { flatten } from './flat.ts'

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

test('a gap says only the layer that the combo names, and a combo inside itself ends', () => {
	const gap = { ...combos[0]!.members[0]!, id: 'g1', missing: true, item: null, item_wardrobe: null }
	const loop = { ...combos[0]!, id: 'loop', members: [gap, { ...gap, id: 'g2', layer: 'outer' }, { ...gap, id: 'l', type: 'combo', missing: false, combo: 'loop', combo_wardrobe: 'mine' }] } as Combo
	const flat = flatten(loop, { ...known, combo: (wardrobe, id) => (id === 'loop' ? loop : known.combo(wardrobe, id)) })
	expect(flat).toEqual({ items: [], slots: [], missing: [{ layer: null, path: ['g1'] }, { layer: world.layers[2], path: ['g2'] }] })
})

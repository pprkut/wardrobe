// SPDX-FileCopyrightText: Copyright 2026  Heinz Wiesinger, Amsterdam, The Netherlands
// SPDX-License-Identifier: AGPL-3.0-or-later

import { expect, test } from 'vitest'
import { Api } from '../api/api.ts'
import { createStore } from '../store.ts'
import { id } from '../testing/FakeServer.ts'
import { dressed } from '../testing/mount.ts'
import { loadOutfit, withAspects, zoneOf } from './load.ts'

/**
 * An outfit of the fake server, read as the views read it.
 *
 * @param w the world
 * @param combo the outfit
 */
async function read(w: ReturnType<typeof dressed>, combo: string) {
	const store = createStore(new Api(w.server))
	await store.load()
	return { store, outfit: await loadOutfit(store.api, store, w.outfit.wardrobe, combo) }
}

test('an outfit is read with its nested combos, each piece with its name, zone and layer', async () => {
	const w = dressed()
	const { outfit } = await read(w, w.outfit.id)
	const [shirt, block, slot] = w.outfit.members as Array<{ id: string }>
	const [trousers, jacket] = w.block.members as Array<{ id: string }>

	expect(outfit.members).toEqual([
		{ id: shirt!.id, type: 'item', zone: 'top', layer: 0, aspect: null, placement: null },
		{
			id: block!.id,
			type: 'combo',
			placement: null,
			members: [
				{ id: trousers!.id, type: 'item', zone: 'bottom', layer: 0, aspect: null, placement: null },
				{ id: jacket!.id, type: 'item', zone: 'top', layer: 1, aspect: null, placement: null },
			],
		},
		{ id: slot!.id, type: 'slot', zone: 'feet', layer: null, aspect: null, placement: null },
	])
	expect(Object.fromEntries(Object.entries(outfit.leaves).map(([path, leaf]) => [path, [leaf.type, leaf.name, leaf.layer?.name ?? null]]))).toEqual({
		[shirt!.id]: ['item', 'Striped shirt', 'Main'],
		[`${block!.id}/${trousers!.id}`]: ['item', 'Grey trousers', 'Main'],
		[`${block!.id}/${jacket!.id}`]: ['item', 'Rain jacket', 'Outerwear'],
		[slot!.id]: ['slot', 'Shoes', null],
	})
	// Only the layers that something is in, the innermost first.
	expect(outfit.layers).toEqual([w.main.position, w.outer.position])
})

test('an item that is in an outfit twice is drawn once, and a combo inside itself ends', async () => {
	const w = dressed()
	const twice = w.server.seed('combos', {
		name: 'Twice',
		members: [
			{ id: id(), type: 'combo', combo: w.block.id },
			{ id: id(), type: 'item', item: w.trousers.id },
		],
	})
	const { outfit } = await read(w, twice.id)
	expect(Object.values(outfit.leaves).map((leaf) => leaf.name)).toEqual(['Grey trousers', 'Rain jacket'])
	// The second one only has its place in the order.
	expect(outfit.members.map((member) => member.type)).toEqual(['combo', 'gap'])

	// The server refuses a combo inside itself; if one is there all the
	// same, reading it must not go on for ever.
	const loop = w.server.seed('combos', { name: 'Loop', members: [] })
	;(loop as { members: unknown[] }).members = [{ id: id(), type: 'combo', combo: loop.id, combo_wardrobe: null, placement: null }]
	expect((await read(w, loop.id)).outfit.members.map((member) => member.type)).toEqual(['gap'])
})

test('a combo that is in several others is asked for once', async () => {
	const w = dressed()
	let last = [w.block.id as string, w.block.id as string]
	// In each level two combos, which both hold the two below them.
	for (let i = 1; i <= 5; i++) {
		last = ['a', 'b'].map((name) => w.server.seed('combos', { name: `${name}${i}`, members: last.map((combo) => ({ id: id(), type: 'combo', combo })) }).id)
	}
	const top = w.server.seed('combos', { name: 'Top', members: last.map((combo) => ({ id: id(), type: 'combo', combo })) })
	const { outfit } = await read(w, top.id)
	expect(Object.keys(outfit.leaves)).toHaveLength(2)
	const asked = w.server.requests.filter(({ method, path }) => method === 'GET' && /^\/combos\/[^/]+$/.test(path)).map(({ path }) => path)
	expect(asked).toHaveLength(12)
	expect(new Set(asked).size).toBe(12)
})

test('a category without a body zone has the one of the category above it', async () => {
	const w = dressed()
	const { store } = await read(w, w.outfit.id)
	expect(zoneOf(store, store.category(w.boots.wardrobe, w.boots.id) ?? null)).toBe('feet')
	expect(zoneOf(store, store.category(w.clothing.wardrobe, w.clothing.id) ?? null)).toBeNull()
	expect(zoneOf(store, null)).toBeNull()
})

test('the proportions of the images go to the members by their path', async () => {
	const w = dressed()
	const { outfit } = await read(w, w.outfit.id)
	const [shirt, block] = outfit.members
	const inner = block!.type === 'combo' ? block!.members[1]! : null
	const sized = withAspects(outfit.members, { [shirt!.id]: 0.5, [`${block!.id}/${inner!.id}`]: 2 })
	expect(sized[0]).toMatchObject({ aspect: 0.5 })
	expect(sized[1]).toMatchObject({ members: [{ aspect: null }, { aspect: 2 }] })
})

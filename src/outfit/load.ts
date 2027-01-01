// SPDX-FileCopyrightText: Copyright 2026  Heinz Wiesinger, Amsterdam, The Netherlands
// SPDX-License-Identifier: AGPL-3.0-or-later

import type { Api } from '../api/api.ts'
import type { Category, Combo, FlatCombo, Item, LayerRef } from '../api/types.ts'
import type { Store } from '../store.ts'
import type { Known } from './flat.ts'
import type { Member, Zone } from './layout.ts'

import { itemName } from '../text.ts'

/** What is drawn for one item or slot of an outfit. */
export interface Leaf {
	path: string[]
	type: 'item' | 'slot'
	/** What it is called: the item's name, or the category of a slot. */
	name: string
	item: Item | null
	category: Category | null
	/** The layer it is worn in, as the server works it out. */
	layer: LayerRef | null
}

export interface Outfit {
	combo: Combo
	/** The members as the arrangement wants them; aspects are not known yet. */
	members: Member[]
	/** By path, joined with `/`. */
	leaves: Record<string, Leaf>
	/**
	 * Where the layers are that anything of the outfit is in, innermost
	 * first. Layers of two wardrobes in the same place are one.
	 */
	layers: number[]
	flat: FlatCombo
}

/**
 * Reads an outfit with everything that is needed to draw it: the combo,
 * the combos nested in it, its items, and the layer of each as the server
 * works it out.
 *
 * @param api the API
 * @param store the lists, for the categories
 * @param wardrobe the wardrobe of the combo
 * @param id the combo
 */
export async function loadOutfit(api: Api, store: Store, wardrobe: string, id: string): Promise<Outfit> {
	const [combo, flat] = await Promise.all([
		api.get<Combo>(`/combos/${id}`, { wardrobe }),
		api.get<FlatCombo>(`/combos/${id}/items`, { wardrobe }),
	])
	const combos = new Map<string, Combo>([[`${combo.wardrobe}/${combo.id}`, combo]])
	const items = new Map<string, Item>()
	// Each is asked for once, also where several hold it: whoever asks first
	// waits for it, and for what is in it.
	const asked = new Set(combos.keys())
	const read = async (outer: Combo): Promise<void> => {
		const inner = new Map(outer.members.flatMap((member) => (member.type === 'combo' && member.combo !== null
			? [[`${member.combo_wardrobe ?? outer.wardrobe}/${member.combo}`, { id: member.combo, wardrobe: member.combo_wardrobe ?? outer.wardrobe }]]
			: [])))
		await Promise.all([...inner].filter(([key]) => !asked.has(key)).map(async ([key, { id, wardrobe }]) => {
			asked.add(key)
			const nested = await api.get<Combo>(`/combos/${id}`, { wardrobe })
			combos.set(key, nested)
			await read(nested)
		}))
	}
	await Promise.all([
		read(combo),
		...flat.items.map(async ({ item, wardrobe }) => {
			items.set(`${wardrobe}/${item}`, await api.get<Item>(`/items/${item}`, { wardrobe }))
		}),
	])
	return assemble(store, combo, flat, {
		item: (wardrobe, id) => items.get(`${wardrobe}/${id}`),
		combo: (wardrobe, id) => combos.get(`${wardrobe}/${id}`),
	})
}

/**
 * Puts together what is needed to draw an outfit from what is known.
 *
 * @param store the lists, for the categories
 * @param combo the combo
 * @param flat the combo taken apart
 * @param known the items and combos in it
 */
export function assemble(store: Store, combo: Combo, flat: FlatCombo, known: Pick<Known, 'item' | 'combo'>): Outfit {
	const flatItems = new Map(flat.items.map((entry) => [entry.path.join('/'), entry]))
	const flatSlots = new Map(flat.slots.map((entry) => [entry.path.join('/'), entry]))
	const leaves: Record<string, Leaf> = {}
	// The combos that anything is in, so that no others are looked into: of
	// a combo that is too large there is nothing.
	const filled = new Set([...flat.items, ...flat.slots, ...flat.missing].flatMap(({ path }) => path.slice(1).map((_, index) => path.slice(0, index + 1).join('/'))))

	const walk = (outer: Combo, prefix: string[], seen: string[]): Member[] => outer.members.map((member): Member => {
		const path = [...prefix, member.id]
		const key = path.join('/')
		// Where nothing is drawn, the place in the order still counts.
		const gap: Member = { id: member.id, type: 'gap', placement: null }
		if (member.type === 'combo') {
			const nested = member.combo === null || !filled.has(key) ? undefined : known.combo(member.combo_wardrobe ?? outer.wardrobe, member.combo)
			const nestedKey = `${nested?.wardrobe}/${nested?.id}`
			return nested === undefined || seen.includes(nestedKey)
				? gap
				: { id: member.id, type: 'combo', placement: member.placement, members: walk(nested, path, [...seen, nestedKey]) }
		}
		// An item is in the flattened list once; where it is a second
		// time, it is not drawn again.
		const entry = flatItems.get(key)
		const item = entry === undefined ? undefined : known.item(entry.wardrobe, entry.item)
		if (entry !== undefined && item !== undefined) {
			const category = store.category(item.wardrobe, item.category) ?? null
			leaves[key] = { path, type: 'item', name: itemName(item, category ?? undefined), item, category, layer: entry.layer }
			return { id: member.id, type: 'item', zone: zoneOf(store, category), layer: entry.layer?.position ?? null, aspect: null, placement: member.placement }
		}
		const slot = flatSlots.get(key)
		if (slot === undefined) {
			return gap
		}
		const category = store.category(slot.wardrobe, slot.category) ?? null
		leaves[key] = { path, type: 'slot', name: category?.name ?? '', item: null, category, layer: slot.layer }
		return { id: member.id, type: 'slot', zone: zoneOf(store, category), layer: slot.layer?.position ?? null, aspect: null, placement: member.placement }
	})

	const members = walk(combo, [], [`${combo.wardrobe}/${combo.id}`])
	const layers = new Set(Object.values(leaves).flatMap((leaf) => (leaf.layer === null ? [] : [leaf.layer.position])))
	return { combo, members, leaves, layers: [...layers].sort((a, b) => a - b), flat }
}

/**
 * The body zone of a category, or of the nearest one above it that has
 * one.
 *
 * @param store the lists
 * @param category the category
 */
export function zoneOf(store: Store, category: Category | null): Zone | null {
	const seen: string[] = []
	for (let current = category ?? undefined; current !== undefined && !seen.includes(current.id); current = store.category(current.wardrobe, current.parent)) {
		if (current.body_zone !== null) {
			return current.body_zone
		}
		seen.push(current.id)
	}
	return null
}

/**
 * The members with the proportions of the images that are known by now.
 *
 * @param members the members of an outfit
 * @param aspects width by height, by path
 * @param prefix the path so far
 */
export function withAspects(members: Member[], aspects: Record<string, number>, prefix: string[] = []): Member[] {
	return members.map((member) => {
		if (member.type === 'combo') {
			return { ...member, members: withAspects(member.members, aspects, [...prefix, member.id]) }
		}
		return member.type === 'gap' ? member : { ...member, aspect: aspects[[...prefix, member.id].join('/')] ?? null }
	})
}

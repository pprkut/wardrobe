// SPDX-FileCopyrightText: Copyright 2026  Heinz Wiesinger, Amsterdam, The Netherlands
// SPDX-License-Identifier: AGPL-3.0-or-later

import type { Api } from '../api/api.ts'
import type { Category, Combo, ComboMember, FlatCombo, Item, LayerRef } from '../api/types.ts'
import type { Store } from '../store.ts'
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
	/** The layers that anything of the outfit is in, innermost first. */
	layers: LayerRef[]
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
	return buildOutfit(api, store, combo, flat)
}

/**
 * The same for a combo that is already read, or not stored yet.
 *
 * @param api the API
 * @param store the lists
 * @param combo the combo
 * @param flat the combo taken apart, as the server gives it
 */
export async function buildOutfit(api: Api, store: Store, combo: Combo, flat: FlatCombo): Promise<Outfit> {
	const flatItems = new Map(flat.items.map((entry) => [entry.path.join('/'), entry]))
	const flatSlots = new Map(flat.slots.map((entry) => [entry.path.join('/'), entry]))
	const items = new Map<string, Promise<Item>>()
	const combos = new Map<string, Promise<Combo>>()
	const found: Record<string, Leaf> = {}

	const walk = async (members: ComboMember[], home: string, prefix: string[], seen: string[]): Promise<Member[]> => {
		const built = await Promise.all(members.map(async (member): Promise<Member | null> => {
			const path = [...prefix, member.id]
			const key = path.join('/')
			if (member.type === 'combo' && member.combo !== null) {
				const inner = member.combo_wardrobe ?? home
				const innerKey = `${inner}/${member.combo}`
				if (seen.includes(innerKey)) {
					return null
				}
				if (!combos.has(innerKey)) {
					combos.set(innerKey, api.get<Combo>(`/combos/${member.combo}`, { wardrobe: inner }))
				}
				const nested = await combos.get(innerKey)!
				return { id: member.id, type: 'combo', placement: member.placement, members: await walk(nested.members, nested.wardrobe, path, [...seen, innerKey]) }
			}
			if (member.type === 'item') {
				// An item is in the flattened list once; where it is a
				// second time, it is not drawn again.
				const entry = flatItems.get(key)
				if (entry === undefined) {
					return null
				}
				const itemKey = `${entry.wardrobe}/${entry.item}`
				if (!items.has(itemKey)) {
					items.set(itemKey, api.get<Item>(`/items/${entry.item}`, { wardrobe: entry.wardrobe }))
				}
				const item = await items.get(itemKey)!
				const category = store.category(item.wardrobe, item.category) ?? null
				found[key] = { path, type: 'item', name: itemName(item, category ?? undefined), item, category, layer: entry.layer }
				return { id: member.id, type: 'item', zone: zoneOf(store, category), layer: entry.layer?.position ?? null, aspect: null, placement: member.placement }
			}
			const entry = flatSlots.get(key)
			if (entry === undefined) {
				return null
			}
			const category = store.category(entry.wardrobe, entry.category) ?? null
			found[key] = { path, type: 'slot', name: category?.name ?? '', item: null, category, layer: entry.layer }
			return { id: member.id, type: 'slot', zone: zoneOf(store, category), layer: entry.layer?.position ?? null, aspect: null, placement: member.placement }
		}))
		return built.filter((member): member is Member => member !== null)
	}

	const members = await walk(combo.members, combo.wardrobe, [], [`${combo.wardrobe}/${combo.id}`])
	// In the order of the members, whichever was read first.
	const leaves: Record<string, Leaf> = {}
	const order = (list: Member[], prefix: string[]): void => {
		for (const member of list) {
			const path = [...prefix, member.id]
			if (member.type === 'combo') {
				order(member.members, path)
			} else {
				leaves[path.join('/')] = found[path.join('/')]!
			}
		}
	}
	order(members, [])
	const layers = new Map<string, LayerRef>()
	for (const leaf of Object.values(leaves)) {
		if (leaf.layer !== null) {
			layers.set(leaf.layer.id, leaf.layer)
		}
	}
	return { combo, members, leaves, layers: [...layers.values()].sort((a, b) => a.position - b.position), flat }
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
	return members.map((member) => (member.type === 'combo'
		? { ...member, members: withAspects(member.members, aspects, [...prefix, member.id]) }
		: { ...member, aspect: aspects[[...prefix, member.id].join('/')] ?? null }))
}

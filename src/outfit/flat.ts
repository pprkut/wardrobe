// SPDX-FileCopyrightText: Copyright 2026  Heinz Wiesinger, Amsterdam, The Netherlands
// SPDX-License-Identifier: AGPL-3.0-or-later

import type { Category, Combo, ComboMember, FlatCombo, Item, LayerRef } from '../api/types.ts'

/** What is looked up to take a combo apart: everything the user may see. */
export interface Known {
	item(wardrobe: string, id: string): Item | undefined
	combo(wardrobe: string, id: string): Combo | undefined
	category(wardrobe: string, id: string): Category | undefined
	layer(wardrobe: string, id: string): LayerRef | undefined
}

interface Entry {
	item: Item | null
	category: Category | null
	layer: LayerRef | null
	path: string[]
}

/** The most things the server lets a combo hold, counted through those in it. */
export const MAX_ENTRIES = 1000

type Members = Pick<Combo, 'id' | 'wardrobe' | 'members'>

/**
 * How many items and slots a combo holds, one that is nested twice counted
 * twice, as the server counts. Counting stops a little above the limit, and
 * each combo is counted once, as a few that hold each other twice would
 * take for ever.
 *
 * @param combo the combo
 * @param known what there is
 * @param sizes what was counted already, by `wardrobe/id`
 */
function size(combo: Members, known: Known, sizes: Map<string, number>): number {
	const key = `${combo.wardrobe}/${combo.id}`
	const counted = sizes.get(key)
	if (counted !== undefined) {
		return counted
	}
	sizes.set(key, 0)
	let all = 0
	for (const member of combo.members) {
		const nested = member.type === 'combo' && !member.missing ? known.combo(member.combo_wardrobe ?? combo.wardrobe, member.combo ?? '') : undefined
		all += nested === undefined ? 1 : size(nested, known, sizes)
	}
	sizes.set(key, Math.min(all, MAX_ENTRIES + 1))
	return sizes.get(key)!
}

/**
 * Whether a combo holds more than the server allows. It was within the limit
 * when it was written, but a combo in it may have grown since.
 *
 * @param combo the combo
 * @param known what there is
 */
export function tooLarge(combo: Members, known: Known): boolean {
	return size(combo, known, new Map()) > MAX_ENTRIES
}

/**
 * A combo taken apart, with the layer of each piece: what the server's
 * `GET /combos/{id}/items` answers, for a combo that isn't stored yet.
 * The examples in `api/fixtures/combo-items.json` hold the two together.
 * Of one that is too large nothing is said, where the server refuses.
 *
 * @param combo the combo; its id may be one that doesn't exist yet
 * @param combo.id its id
 * @param combo.wardrobe its wardrobe
 * @param combo.members its members
 * @param known what there is
 */
export function flatten(combo: Members, known: Known): FlatCombo {
	const flat: FlatCombo = { items: [], slots: [], missing: [] }
	const sizes = new Map<string, number>()
	if (size(combo, known, sizes) > MAX_ENTRIES) {
		return flat
	}
	const seen = new Set<string>()
	for (const { item, category, layer, path } of walk(combo, null, [], [], known, sizes)) {
		if (item !== null) {
			// An item is there once, where it comes first.
			const key = `${item.wardrobe}/${item.id}`
			if (!seen.has(key)) {
				seen.add(key)
				flat.items.push({ item: item.id, wardrobe: item.wardrobe, state: item.state, layer, path })
			}
		} else if (category !== null) {
			flat.slots.push({ category: category.id, wardrobe: category.wardrobe, layer, path })
		} else {
			flat.missing.push({ layer, path })
		}
	}
	return flat
}

/**
 * Every piece of a combo, in order.
 *
 * @param combo the combo
 * @param into the layer a combo further up puts everything in
 * @param path the ids of the members that lead here
 * @param above the combos this one is in
 * @param known what there is
 * @param sizes how much the combos hold
 */
function walk(combo: Members, into: LayerRef | null, path: string[], above: string[], known: Known, sizes: Map<string, number>): Entry[] {
	const key = `${combo.wardrobe}/${combo.id}`
	if (above.includes(key)) {
		return []
	}
	const within = [...above, key]
	return combo.members.flatMap((member): Entry[] => {
		const here = [...path, member.id]
		const own = member.layer === null ? null : known.layer(combo.wardrobe, member.layer) ?? null
		if (member.missing) {
			return [{ item: null, category: null, layer: into ?? own, path: here }]
		}
		if (member.type === 'combo') {
			const nested = known.combo(member.combo_wardrobe ?? combo.wardrobe, member.combo ?? '')
			// Nothing, however often it is there, would still take time.
			if (nested === undefined || size(nested, known, sizes) === 0) {
				return []
			}
			// As a block it is in the layer that was chosen, or else in the
			// one most of its items are in. That is found in what was walked
			// already: walking twice would double with each level.
			const target = into ?? (member.keep_layers ? null : own)
			const entries = walk(nested, target, here, within, known, sizes)
			const most = target === null && !member.keep_layers ? common(entries) : null
			return most === null ? entries : entries.map((entry) => ({ ...entry, layer: most }))
		}
		const item = member.type === 'item' ? known.item(member.item_wardrobe ?? combo.wardrobe, member.item ?? '') : null
		const category = item === undefined ? undefined : categoryOf(member, item, combo.wardrobe, known)
		if (item === undefined || category === undefined) {
			return []
		}
		// Where the combo says, else where things of the category usually go.
		const usual = category.default_layer === null ? null : known.layer(category.wardrobe, category.default_layer) ?? null
		return [{ item, category, layer: into ?? own ?? usual, path: here }]
	})
}

/**
 * @param member an item or a slot
 * @param item the item, or null for a slot
 * @param home the wardrobe of the combo it is in
 * @param known what there is
 */
function categoryOf(member: ComboMember, item: Item | null, home: string, known: Known): Category | undefined {
	return item === null ? known.category(home, member.category ?? '') : known.category(item.wardrobe, item.category)
}

/**
 * The layer most items are in; of several, the innermost.
 *
 * @param entries the pieces of a combo
 */
function common(entries: Entry[]): LayerRef | null {
	const counts = new Map<string, { layer: LayerRef, count: number }>()
	for (const { item, layer } of entries) {
		if (item !== null && layer !== null) {
			const key = `${layer.wardrobe}/${layer.id}`
			counts.set(key, { layer, count: (counts.get(key)?.count ?? 0) + 1 })
		}
	}
	return [...counts.values()].reduce<{ layer: LayerRef, count: number } | null>((best, entry) => (
		best === null || entry.count > best.count || (entry.count === best.count && entry.layer.position < best.layer.position) ? entry : best), null)?.layer ?? null
}

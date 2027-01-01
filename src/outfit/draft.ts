// SPDX-FileCopyrightText: Copyright 2026  Heinz Wiesinger, Amsterdam, The Netherlands
// SPDX-License-Identifier: AGPL-3.0-or-later

import type { Combo, ComboMember, Item, LayerRef } from '../api/types.ts'
import type { Store } from '../store.ts'
import type { Known } from './flat.ts'
import type { Arrangement } from './layers.ts'
import type { Member } from './layout.ts'
import type { Outfit } from './load.ts'

import { flatten } from './flat.ts'
import { BLOCKS, plan } from './layers.ts'
import { drawnOrder, layout } from './layout.ts'
import { assemble } from './load.ts'

/** An outfit as it would be if it were saved now. */
export interface Draft {
	outfit: Outfit
	/**
	 * For each piece of a combo that keeps its layers, by its path: where
	 * that layer is among the levels of the arrangement; null for none.
	 */
	spots: Record<string, number | null>
}

/**
 * Everything the user may see, to be looked up.
 *
 * @param store the lists
 * @param items the items
 * @param combos the combos
 */
export function everything(store: Store, items: Item[], combos: Combo[]): Known {
	const key = (wardrobe: string, id: string) => `${wardrobe}/${id}`
	const byKey = <T extends { id: string, wardrobe: string }>(list: T[]) => new Map(list.map((one) => [key(one.wardrobe, one.id), one]))
	const [itemMap, comboMap] = [byKey(items), byKey(combos)]
	return {
		item: (wardrobe, id) => itemMap.get(key(wardrobe, id)),
		combo: (wardrobe, id) => comboMap.get(key(wardrobe, id)),
		category: (wardrobe, id) => store.category(wardrobe, id),
		layer: (wardrobe, id) => store.layers.find((layer) => layer.wardrobe === wardrobe && layer.id === id),
	}
}

/**
 * A combo that is stored, ready to be drawn, without asking the server.
 *
 * @param store the lists
 * @param combo the combo
 * @param known what there is
 */
export function drawable(store: Store, combo: Combo, known: Known): Outfit {
	return assemble(store, combo, flatten(combo, known), known)
}

/**
 * What saving would make of an arrangement: the same plan, and then what
 * the server would answer and the outfit's page would draw.
 *
 * @param store the lists
 * @param combo the outfit without its members
 * @param all the arrangement
 * @param known what there is
 */
export function draft(store: Store, combo: Combo, all: Arrangement, known: Known): Draft {
	const own = store.layers.filter((layer) => layer.wardrobe === combo.wardrobe)
	let count = 0
	const { shift, create, members } = plan(all, own, () => `new-${++count}`)
	/** The layers of the wardrobe then, and where each is among the levels now. */
	const layers = new Map<string, LayerRef>()
	const places: Array<{ now: number, then: number }> = []
	for (const layer of own) {
		const position = shift.find((moved) => moved.layer.id === layer.id)?.position ?? layer.position
		layers.set(layer.id, { id: layer.id, wardrobe: layer.wardrobe, name: layer.name, position })
		places.push({ now: layer.position, then: position })
	}
	for (const { id, position, level } of create) {
		layers.set(id, { id, wardrobe: combo.wardrobe, name: '', position })
		places.push({ now: all.levels.find((candidate) => candidate.key === level)!.position, then: position })
	}
	const saved: Combo = { ...combo, members }
	const then: Known = { ...known, layer: (wardrobe, id) => (wardrobe === combo.wardrobe ? layers.get(id) : known.layer(wardrobe, id)) }
	const outfit = assemble(store, saved, flatten(saved, then), known)

	// The order of the list is what is in front within a layer. What isn't
	// drawn counts, so that nothing changes when it is there again.
	const z = new Map(members.map((member, index) => [member.id, index]))
	const spots: Draft['spots'] = {}
	const blocks = new Set(all.pieces.filter((piece) => piece.place === BLOCKS).map((piece) => piece.member.id))
	for (const [path, leaf] of Object.entries(outfit.leaves)) {
		if (blocks.has(leaf.path[0]!)) {
			spots[path] = leaf.layer === null ? null : before(leaf.layer.position, places)
		}
	}
	return {
		outfit: { ...outfit, combo: { ...saved, members: withOrder(members, z) }, members: withOrder(outfit.members, z) },
		spots,
	}
}

/**
 * The members with another order of those that have a placement.
 *
 * @param members the members
 * @param z the z of each, by id
 */
function withOrder<T extends Pick<ComboMember, 'id' | 'placement'>>(members: T[], z: Map<string, number>): T[] {
	return members.map((member) => (member.placement === null || !z.has(member.id)
		? member
		: { ...member, placement: { ...member.placement, z: z.get(member.id)! } }))
}

/**
 * Where a layer is now that is at a position then. One of another wardrobe
 * doesn't move with the own ones, so it may come between two of them.
 *
 * @param position where it is then
 * @param places the own layers, now and then
 */
function before(position: number, places: Array<{ now: number, then: number }>): number {
	const same = places.find((place) => place.then === position)
	if (same !== undefined) {
		return same.now
	}
	const below = Math.max(...places.filter((place) => place.then < position).map((place) => place.now))
	const above = Math.min(...places.filter((place) => place.then > position).map((place) => place.now))
	if (position > below && position < above) {
		return position
	}
	return Number.isFinite(below) && Number.isFinite(above) ? (below + above) / 2 : (Number.isFinite(below) ? below + 1 : above - 1)
}

/**
 * The members of a stored combo in an order that says what is in front in
 * each layer: as they are listed if that does, or else by their z. What
 * isn't drawn has its place among them, as it may be again: which layer it
 * is in isn't known, so its z counts against all others.
 *
 * @param outfit the outfit
 */
export function inDrawnOrder(outfit: Outfit): ComboMember[] {
	const listed = withOrder(outfit.members, new Map(outfit.members.map((member, index) => [member.id, index])))
	return !outfit.members.some((member) => member.type === 'gap') && paths(outfit.members) === paths(listed)
		? outfit.combo.members
		: drawnOrder(outfit.combo.members)
}

/**
 * The paths of what is drawn, from the back to the front.
 *
 * @param members the members
 */
function paths(members: Member[]): string {
	return layout(members).map((placed) => placed.path.join('/')).join(' ')
}

// SPDX-FileCopyrightText: Copyright 2026  Heinz Wiesinger, Amsterdam, The Netherlands
// SPDX-License-Identifier: AGPL-3.0-or-later

import type { Combo, ComboMember, Item, Layer, LayerRef } from '../api/types.ts'
import type { Store } from '../store.ts'
import type { Known } from './flat.ts'
import type { Arrangement, Level, Piece } from './layers.ts'
import type { Member } from './layout.ts'
import type { Outfit } from './load.ts'

import { flatten } from './flat.ts'
import { BLOCKS, hold, numbered, plan, put, putNew, splits, within } from './layers.ts'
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
	const { shift, create, members: pieces } = plan(all, own, () => `new-${++count}`)
	// What isn't drawn counts in the order, so that nothing changes when it
	// is there again.
	const { order, z } = numbered(all)
	const members = order.map((id) => pieces.find((member) => member.id === id)!)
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

/**
 * Says to the arrangement which of its pieces have to be listed before
 * which others: where an item is in several, it is drawn for the first one,
 * and that has to stay so wherever they are moved.
 *
 * @param all the arrangement
 * @param combo the outfit
 * @param known what there is
 * @param order the ids of its members as they are listed
 */
export function keepFirst(all: Arrangement, combo: Pick<Combo, 'id' | 'wardrobe'>, known: Known, order = numbered(all).order): void {
	const owners = new Map<string, Piece>()
	const pieces = new Map(all.pieces.map((piece) => [piece.member.id, piece]))
	const first = new Map<Piece, Set<string>>()
	for (const id of order) {
		const piece = pieces.get(id)!
		for (const { wardrobe, item } of flatten({ ...combo, members: [piece.member] }, known).items) {
			const owner = owners.get(`${wardrobe}/${item}`)
			if (owner === undefined) {
				owners.set(`${wardrobe}/${item}`, piece)
			} else {
				first.set(owner, (first.get(owner) ?? new Set()).add(id))
			}
		}
	}
	for (const piece of all.pieces) {
		piece.listed = order.indexOf(piece.member.id)
		piece.first = [...first.get(piece) ?? []]
	}
}

/**
 * Says to the arrangement in which layers the pieces are of the combos that
 * keep their own.
 *
 * @param all the arrangement
 * @param spots where they are, from its draft
 */
export function settle(all: Arrangement, spots: Draft['spots']): void {
	const inner = new Map<string, Array<number | null>>()
	for (const [path, position] of Object.entries(spots)) {
		const id = path.split('/')[0]!
		inner.set(id, [...new Set([...inner.get(id) ?? [], position])])
	}
	hold(all, inner)
}

/**
 * Puts a piece into a new layer between two others. The layers of other
 * wardrobes don't make room for it, so between two of those there may be
 * none. Then it goes into one of the two, at the side of the other one,
 * which looks the same and needs no layer.
 *
 * @param all the arrangement
 * @param id the member
 * @param index how many levels are further in than the new one
 * @param by the way it goes on the keyboard: -1 towards the body, 1 away from it
 * @param layers the layers of the wardrobe
 * @param used the layers that some category uses
 * @param now makes the draft of the arrangement as it is
 */
export function putBetween(all: Arrangement, id: string, index: number, by: -1 | 1 | null, layers: Layer[], used: Set<string>, now: () => Draft): void {
	const piece = all.pieces.find((candidate) => candidate.member.id === id)
	if (piece === undefined || !splits(all, id, index)) {
		return
	}
	const order = () => layout(now().outfit.members).map((placed) => placed.path)
	const [below, above] = [all.levels[index - 1], all.levels[index]]
	const mine = (path: string[]) => path[0] === id
	// What is drawn now, and what of it has to be behind the piece.
	const first = now()
	const others = order().filter((path) => !mine(path)).map((path) => path.join('/'))
	const behind = new Set(others.filter((key) => {
		const place = all.pieces.find((candidate) => candidate.member.id === key.split('/')[0])!.place
		const position = key in first.spots ? first.spots[key]! : all.levels.find((level) => level.key === place)?.position ?? null
		return position !== null && below !== undefined && position <= below.position
	}))
	const before = { levels: [...all.levels], pieces: all.pieces.map((candidate) => ({ ...candidate })) }

	putNew(all, id, index, layers, used)
	settle(all, now().spots)
	const drawn = order()
	const rest = drawn.filter((path) => !mine(path)).map((path) => path.join('/'))
	const there = new Set(rest)
	const level = all.levels.find((candidate) => candidate.key === all.pieces.find((one) => one.member.id === id)!.place)
	if (level !== undefined && within(all, level).length === 1
		&& rest.join(' ') === others.filter((key) => there.has(key)).join(' ')
		&& drawn.every((path, at) => mine(path) || drawn.every((own, mineAt) => !mine(own) || (at < mineAt) === behind.has(path.join('/'))))) {
		return
	}

	// There is no room.
	all.levels = before.levels
	all.pieces = before.pieces
	const has = (candidate: Level | undefined) => candidate !== undefined
		&& (piece.usual?.position === candidate.position || layers.some((layer) => layer.position === candidate.position))
	const outwards = by === null ? has(above) || !has(below) : by === 1
	if (above !== undefined && (outwards || below === undefined)) {
		put(all, id, above.key, within(all, above).find((candidate) => candidate.member.id !== id)?.member.id ?? null)
	} else if (below !== undefined) {
		put(all, id, below.key)
	}
	settle(all, now().spots)
}

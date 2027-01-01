// SPDX-FileCopyrightText: Copyright 2026  Heinz Wiesinger, Amsterdam, The Netherlands
// SPDX-License-Identifier: AGPL-3.0-or-later

import type { ComboMember, Layer } from '../api/types.ts'

/**
 * The layers of an outfit as they are put together: levels from the body
 * outwards, without names, made when something is put there and gone when
 * nothing is. What the server keeps are the layers of the wardrobe, with
 * names and positions; `plan()` says which of those an outfit needs.
 */

/** A level that something of the outfit is in. */
export interface Level {
	key: string
	/** Where it is among the wardrobe's layers; between two if it is new. */
	position: number
}

/** Not in a level: a combo whose pieces are where they are in that combo. */
export const BLOCKS = 'blocks'
/** Not in a level: what has no usual one and was put into none. */
export const LOOSE = 'loose'

/** Where something goes without being put anywhere. */
export interface Usual {
	/** The layer, and whose it is: of another wardrobe for borrowed things. */
	layer: string
	wardrobe: string
	position: number
}

export interface Piece {
	member: ComboMember
	/** The key of its level, or `BLOCKS` or `LOOSE`. */
	place: string
	usual: Usual | null
	/** For a combo that keeps its layers: the positions its pieces are at; null for what is in no layer. */
	inner?: Array<number | null>
	/**
	 * The members that hold something this one has, too. It is drawn once,
	 * where it comes first in the list, so the combo has to list these
	 * later, also where they are behind this one.
	 */
	first?: string[]
	/** Its place in the list of the combo when that was last worked out. */
	listed?: number
}

export interface Arrangement {
	/** The levels, the innermost first. */
	levels: Level[]
	/** The pieces, in the order of the combo. */
	pieces: Piece[]
}

let made = 0

/**
 * @param all the arrangement
 * @param place the key of a level, or `BLOCKS` or `LOOSE`
 */
export function piecesIn(all: Arrangement, place: string): Piece[] {
	return all.pieces.filter((piece) => piece.place === place)
}

/**
 * What is in a level: the pieces put there, and the combos that keep their
 * own layers and have something in it.
 *
 * @param all the arrangement
 * @param level the level
 */
export function within(all: Arrangement, level: Level): Piece[] {
	return all.pieces.filter((piece) => piece.place === level.key || (piece.place === BLOCKS && piece.inner?.includes(level.position)))
}

/**
 * What is in no level: the pieces put there, and the combos that keep their
 * own layers and have something in none.
 *
 * @param all the arrangement
 */
function outside(all: Arrangement): Piece[] {
	return all.pieces.filter((piece) => piece.place === LOOSE || (piece.place === BLOCKS && piece.inner?.includes(null)))
}

/**
 * Says where the pieces of the combos are that keep their own layers, so
 * that there is a level for each.
 *
 * @param all the arrangement
 * @param inner the positions, by the member
 */
export function hold(all: Arrangement, inner: Map<string, Array<number | null>>): void {
	for (const piece of all.pieces.filter((candidate) => candidate.place === BLOCKS)) {
		piece.inner = inner.get(piece.member.id) ?? []
		for (const position of piece.inner) {
			if (position !== null) {
				levelAt(all, position)
			}
		}
	}
	tidy(all)
}

/**
 * The level at a position, which is made if there is none.
 *
 * @param all the arrangement
 * @param position the position
 */
function levelAt(all: Arrangement, position: number): string {
	const found = all.levels.find((level) => level.position === position)
	if (found !== undefined) {
		return found.key
	}
	const level = { key: `level-${++made}`, position }
	all.levels.push(level)
	all.levels.sort((a, b) => a.position - b.position)
	return level.key
}

/**
 * Adds a piece where it belongs.
 *
 * @param all the arrangement
 * @param member the member of the combo
 * @param usual where it goes by itself
 * @param position the position of the layer it is in, if the combo names one
 */
export function add(all: Arrangement, member: ComboMember, usual: Usual | null, position: number | null = null): void {
	const at = position ?? usual?.position ?? null
	let place = LOOSE
	if (member.type === 'combo' && member.keep_layers) {
		place = BLOCKS
	} else if (at !== null) {
		place = levelAt(all, at)
	}
	all.pieces.push({ member, place, usual })
}

/**
 * Whether a piece can be put somewhere that is no level: only a combo has
 * layers of its own, and a piece that has a usual layer goes there when
 * the combo names none.
 *
 * @param piece the piece
 * @param place the key of a level, or `BLOCKS` or `LOOSE`
 */
export function fits(piece: Piece, place: string): boolean {
	if (place === BLOCKS) {
		return piece.member.type === 'combo'
	}
	return place !== LOOSE || (piece.member.type !== 'combo' && piece.usual === null)
}

/**
 * Puts a piece into a place, at its end or next to another piece.
 *
 * @param all the arrangement
 * @param id the member
 * @param place where to
 * @param next the member it is put next to
 * @param after whether it goes after that one
 */
export function put(all: Arrangement, id: string, place: string, next: string | null = null, after = false): void {
	const piece = all.pieces.find((candidate) => candidate.member.id === id)
	if (piece === undefined || id === next || !fits(piece, place)) {
		return
	}
	const others = all.pieces.filter((candidate) => candidate !== piece)
	const at = others.findIndex((candidate) => candidate.member.id === next)
	piece.place = place
	others.splice(at === -1 ? others.length : at + (after ? 1 : 0), 0, piece)
	all.pieces = others
	tidy(all)
}

/**
 * The pieces in the order the combo lists them, and the z that puts each at
 * its place in the arrangement. Mostly the two orders are the same, and the
 * z is the place in the list. Where something comes first in the list that
 * isn't furthest back, the z of what has a placement makes up for it. That
 * can't always be done, as what has none goes by the list.
 *
 * @param all the arrangement
 * @return z is null if it can't be done
 */
function listed(all: Arrangement): { list: Piece[], z: Map<string, number> | null } {
	const rest = [...all.pieces]
	const list: Piece[] = []
	const held = (piece: Piece) => rest.some((other) => other !== piece && other.first?.includes(piece.member.id))
	while (rest.length > 0) {
		// Those without a placement stay in their order if possible.
		const loose = rest.findIndex((piece) => piece.member.placement === null)
		let next = rest.findIndex((piece, index) => (piece.member.placement !== null || index === loose) && !held(piece))
		if (next === -1) {
			next = Math.max(0, rest.findIndex((piece) => !held(piece)))
		}
		list.push(...rest.splice(next, 1))
	}
	const z = heights(all, list)
	if (z === null) {
		// As it was listed before, which can do it if nothing was moved.
		const before = [...all.pieces].sort((a, b) => (a.listed ?? Infinity) - (b.listed ?? Infinity) || 0)
		const then = heights(all, before)
		if (then !== null) {
			return { list: before, z: then }
		}
	}
	return { list, z }
}

/**
 * The z that puts each piece at its place in the arrangement, if the combo
 * lists them in an order; null if there is none.
 *
 * @param all the arrangement
 * @param list the pieces as they are listed
 */
function heights(all: Arrangement, list: Piece[]): Map<string, number> | null {
	const at = new Map(list.map((piece, index) => [piece.member.id, index]))
	if (list.every((piece, index) => piece === all.pieces[index])) {
		return at
	}
	const z = new Map<string, number>()
	let last = { z: -list.length, at: Infinity }
	for (const { member } of all.pieces) {
		const index = at.get(member.id)!
		const lowest = index > last.at ? last.z : last.z + 1
		if (member.placement === null && index < lowest) {
			return null
		}
		last = { z: member.placement === null ? index : lowest, at: index }
		z.set(member.id, last.z)
	}
	return z
}

/**
 * The order of the members in the combo, and the z for those that have a
 * placement.
 *
 * @param all the arrangement
 */
export function numbered(all: Arrangement): { order: string[], z: Map<string, number> } {
	const { list, z } = listed(all)
	// If it can't be done, what was moved goes before what is drawn.
	const order = (z === null ? all.pieces : list).map((piece) => piece.member.id)
	return { order, z: z ?? new Map(order.map((id, index) => [id, index])) }
}

/**
 * After a placement is gone: a piece that is still to be drawn where it is
 * may have to go further back for it.
 *
 * @param all the arrangement
 */
export function agree(all: Arrangement): void {
	const { list, z } = listed(all)
	if (z === null) {
		all.pieces = list
	}
}

/**
 * Takes a piece out.
 *
 * @param all the arrangement
 * @param id the member
 */
export function take(all: Arrangement, id: string): void {
	all.pieces = all.pieces.filter((piece) => piece.member.id !== id)
	tidy(all)
}

/**
 * A level that nothing is in is gone.
 *
 * @param all the arrangement
 */
function tidy(all: Arrangement): void {
	all.levels = all.levels.filter((level) => within(all, level).length > 0)
}

/**
 * Whether putting a piece into a new level changes anything: not if it is
 * alone in the one before or after it.
 *
 * @param all the arrangement
 * @param id the member
 * @param index how many levels are further in than the new one
 */
export function splits(all: Arrangement, id: string, index: number): boolean {
	return ![all.levels[index - 1], all.levels[index]].some((level) => {
		const inside = level === undefined ? [] : within(all, level)
		return inside.length === 1 && inside[0]!.member.id === id
	})
}

/**
 * Puts a piece into a new level between two others, or at an end.
 *
 * @param all the arrangement
 * @param id the member
 * @param index how many levels are further in than the new one
 * @param layers the layers of the wardrobe
 * @param used the layers that some category uses
 */
export function putNew(all: Arrangement, id: string, index: number, layers: Layer[], used: Set<string>): void {
	if (!splits(all, id, index)) {
		return
	}
	const below = all.levels[index - 1]?.position
	const above = all.levels[index]?.position
	const own = layers.filter((layer) => layer.position > (below ?? -Infinity) && layer.position < (above ?? Infinity))
		.sort((a, b) => a.position - b.position)
	let position: number
	if (below === undefined) {
		position = (above ?? 1) - 0.5
	} else {
		// One that was made for another outfit is taken again. A layer
		// that things usually go to is not: they would join it.
		const next = own.find((layer) => used.has(layer.id))
		const spare = own.find((layer) => !used.has(layer.id) && layer.position < (next?.position ?? Infinity))
		position = spare?.position ?? (below + Math.min(own[0]?.position ?? below + 1, above ?? Infinity)) / 2
	}
	put(all, id, levelAt(all, position))
}

/**
 * Moves a piece by one: past the next one in its level, then into a level
 * of its own, then into the next level. What dragging does, on the
 * keyboard.
 *
 * @param all the arrangement
 * @param id the member
 * @param by -1 towards the body, 1 away from it
 * @param layers the layers of the wardrobe
 * @param used the layers that some category uses
 * @param between puts it into a new level, by how many are further in
 */
export function step(all: Arrangement, id: string, by: -1 | 1, layers: Layer[], used: Set<string>, between = (index: number) => putNew(all, id, index, layers, used)): void {
	const piece = all.pieces.find((candidate) => candidate.member.id === id)
	if (piece === undefined) {
		return
	}
	const level = all.levels.findIndex((candidate) => candidate.key === piece.place)
	let beside = piece.place === LOOSE ? outside(all) : piecesIn(all, piece.place)
	if (level !== -1) {
		beside = within(all, all.levels[level]!)
	}
	const next = beside[beside.indexOf(piece) + by]
	if (next !== undefined) {
		put(all, id, piece.place, next.member.id, by === 1)
		return
	}
	if (level === -1) {
		// Outside of all levels, which is shown below them.
		if (by === -1) {
			const last = all.levels.at(-1)
			if (last === undefined) {
				between(0)
			} else {
				put(all, id, last.key)
			}
		}
		return
	}
	if (beside.length > 1) {
		between(by === 1 ? level + 1 : level)
		return
	}
	const target = all.levels[level + by]
	if (target !== undefined) {
		put(all, id, target.key, by === 1 ? within(all, target)[0]!.member.id : null)
	} else if (by === 1 && piece.member.type === 'combo') {
		put(all, id, BLOCKS)
	} else if (by === 1) {
		put(all, id, LOOSE, outside(all)[0]?.member.id ?? null)
	}
}

export interface Plan {
	/** Layers of the wardrobe that move, the outermost first. */
	shift: Array<{ layer: Layer, position: number }>
	/** Layers the wardrobe needs. */
	create: Array<{ id: string, position: number, level: string }>
	members: ComboMember[]
}

/**
 * What has to be written so that the outfit has its levels: a member
 * names a layer only where that isn't its usual one. A new layer between
 * two of the wardrobe moves those further out by one, which changes the
 * order of nothing.
 *
 * @param all the arrangement
 * @param layers the layers of the combo's wardrobe
 * @param newId makes an id
 */
export function plan(all: Arrangement, layers: Layer[], newId: () => string): Plan {
	const own = [...layers].sort((a, b) => a.position - b.position)
	const ownAt = (position: number) => own.find((layer) => layer.position === position)
	// Where only pieces of a combo are that keeps its layers, nothing is
	// needed: those layers are there.
	const filled = all.levels.filter((level) => piecesIn(all, level.key).length > 0)
	const between = filled.some((level) => !Number.isInteger(level.position))
	const needed = filled.filter((level) => ownAt(level.position) === undefined
		// A level of borrowed things only is no layer of this wardrobe,
		// unless something else is put there, or the others move.
		&& (between || piecesIn(all, level.key).some((piece) => piece.usual?.position !== level.position)))

	const shift: Plan['shift'] = []
	const create: Plan['create'] = []
	/** The layer for each position there was, and where it is then. */
	const then = new Map<number, { id: string, position: number }>()
	let last = -1
	for (const place of [...own.map((layer) => ({ layer, at: layer.position, level: '' })), ...needed.map((level) => ({ layer: null, at: level.position, level: level.key }))]
		.sort((a, b) => a.at - b.at)) {
		const same = then.get(place.at)
		const position = same?.position ?? Math.max(Math.ceil(place.at), last + 1)
		last = position
		if (place.layer === null) {
			const id = newId()
			create.push({ id, position, level: place.level })
			then.set(place.at, { id, position })
			continue
		}
		if (place.layer.position !== position) {
			shift.unshift({ layer: place.layer, position })
		}
		if (same === undefined) {
			then.set(place.at, { id: place.layer.id, position })
		}
	}

	const members = all.pieces.map(({ member, place, usual }): ComboMember => {
		if (place === BLOCKS) {
			return { ...member, keep_layers: true, layer: null }
		}
		const level = all.levels.find((candidate) => candidate.key === place)
		if (level === undefined) {
			return { ...member, layer: null }
		}
		const layer = then.get(level.position)
		const usually = usual === null ? null : shift.find((moved) => moved.layer.id === usual.layer)?.position ?? usual.position
		return {
			...member,
			keep_layers: member.type !== 'combo',
			layer: layer === undefined || usually === layer.position ? null : layer.id,
		}
	})
	return { shift, create, members }
}

/**
 * The levels again after some layers were written and then something
 * failed: where they are now, so that trying again goes on from there. A
 * level that is no layer of the wardrobe stays where it is if it can: for
 * borrowed things that is where their layer is, which didn't move.
 *
 * @param all the arrangement
 * @param ids the layer each level had or got, by the level's key
 * @param layers the layers of the wardrobe as they are now
 */
export function refresh(all: Arrangement, ids: Map<string, string>, layers: Layer[]): void {
	const position = (id: string | undefined) => layers.find((layer) => layer.id === id)?.position
	const own = all.levels.map((level) => position(ids.get(level.key)))
	for (const [index, level] of all.levels.entries()) {
		const below = all.levels[index - 1]?.position
		const next = own.findIndex((at, other) => other > index && at !== undefined)
		const fits = (at: number) => at > (below ?? -Infinity) && at < (own[next] ?? Infinity)
		if (own[index] !== undefined) {
			level.position = own[index]
		} else if (!fits(level.position)) {
			const above = all.levels.slice(index + 1, next === -1 ? undefined : next).map((other) => other.position).find(fits) ?? own[next]
			level.position = below === undefined ? (above ?? 1) - 0.5 : (below + (above ?? below + 1)) / 2
		}
	}
	for (const { usual } of all.pieces) {
		if (usual !== null) {
			usual.position = position(usual.layer) ?? usual.position
		}
	}
}

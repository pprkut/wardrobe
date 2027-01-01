// SPDX-FileCopyrightText: Copyright 2026  Heinz Wiesinger, Amsterdam, The Netherlands
// SPDX-License-Identifier: AGPL-3.0-or-later

// The automatic arrangement of an outfit's picture, as written down in
// docs/outfit-layout.md. The examples in api/fixtures/layout/ are the
// test: every client that draws outfits passes the same ones.

export type Zone = 'head' | 'top' | 'bottom' | 'feet' | 'whole' | 'hand' | 'other'

export interface Placement {
	x: number
	y: number
	scale: number
	rotation: number
	z: number
}

export interface LeafMember {
	id: string
	type: 'item' | 'slot'
	/** The body zone of the category; without one it is `other`. */
	zone: Zone | null
	/** The position of the layer it is worn in; null without a layer. */
	layer: number | null
	/** Width by height of its image; null if unknown. */
	aspect: number | null
	placement: Placement | null
}

export interface ComboMember {
	id: string
	type: 'combo'
	placement: Placement | null
	members: Member[]
}

export type Member = LeafMember | ComboMember

export interface Placed {
	/** The ids of the members that lead to it, the outermost first. */
	path: string[]
	/** The centre, as parts of the picture's width and height. */
	x: number
	y: number
	/** The size, as parts of the picture's width and height. */
	width: number
	height: number
	/** In degrees, clockwise. */
	rotation: number
	/** The layer it is in, which decides what it is in front of. */
	layer: number | null
}

/** Width by height of the picture. */
export const PICTURE_ASPECT = 3 / 4
/** Width by height of an image whose size is not known, and of a slot. */
export const DEFAULT_ASPECT = 3 / 4

/** Where each zone is: its centre and the box an item is fitted into. */
export const ZONES: Record<Zone, { x: number, y: number, width: number, height: number, stacked: boolean }> = {
	head: { x: 0.5, y: 0.1, width: 0.24, height: 0.16, stacked: false },
	top: { x: 0.5, y: 0.34, width: 0.48, height: 0.34, stacked: false },
	bottom: { x: 0.5, y: 0.68, width: 0.42, height: 0.38, stacked: false },
	feet: { x: 0.5, y: 0.92, width: 0.32, height: 0.14, stacked: false },
	whole: { x: 0.5, y: 0.52, width: 0.52, height: 0.72, stacked: false },
	hand: { x: 0.87, y: 0.56, width: 0.22, height: 0.2, stacked: true },
	other: { x: 0.13, y: 0.3, width: 0.22, height: 0.2, stacked: true },
}

/**
 * The layer a member counts as when members are put in order: its own,
 * or for a combo the one most of its items are in (the lowest of several).
 *
 * @param member the member
 */
function rank(member: Member): number | null {
	if (member.type !== 'combo') {
		return member.layer
	}
	const counts = new Map<number, number>()
	const count = (members: Member[]) => {
		for (const inner of members) {
			if (inner.type === 'combo') {
				count(inner.members)
			} else if (inner.layer !== null) {
				counts.set(inner.layer, (counts.get(inner.layer) ?? 0) + 1)
			}
		}
	}
	count(member.members)
	let best: number | null = null
	for (const [layer, times] of counts) {
		if (best === null || times > (counts.get(best) ?? 0) || (times === counts.get(best) && layer < best)) {
			best = layer
		}
	}
	return best
}

/**
 * The size of an image fitted into a box, as parts of the picture.
 *
 * @param aspect width by height of the image
 * @param width the width of the box
 * @param height the height of the box
 */
function fit(aspect: number | null, width: number, height: number): { width: number, height: number } {
	const a = aspect !== null && aspect > 0 ? aspect : DEFAULT_ASPECT
	const fitted = Math.min(width, height * a / PICTURE_ASPECT)
	return { width: fitted, height: fitted * PICTURE_ASPECT / a }
}

/**
 * The members in their own order, which counts where no placement says
 * otherwise: by layer, those without one last, and within a layer as they
 * are listed.
 *
 * @param members the members of a combo
 */
function inOrder(members: Member[]): Member[] {
	return members
		.map((member, index) => ({ member, index, rank: rank(member) ?? Infinity }))
		.sort((a, b) => (a.rank === b.rank ? a.index - b.index : a.rank - b.rank))
		.map(({ member }) => member)
}

/**
 * Arranges the members of a combo in its picture.
 *
 * @param members the members, in their order
 * @return what to draw, from the back to the front
 */
export function layout(members: Member[]): Placed[] {
	// Layers decide what is in front, also of the pieces of nested combos.
	// In one layer everything stays in the order it was arranged in.
	return arrange(members)
		.map((placed, index) => ({ placed, index, layer: placed.layer ?? Infinity }))
		.sort((a, b) => (a.layer === b.layer ? a.index - b.index : a.layer - b.layer))
		.map(({ placed }) => placed)
}

/**
 * The same before the layers decide: by z, and a nested combo together.
 *
 * @param members the members, in their order
 */
function arrange(members: Member[]): Placed[] {
	// 1. The own order of the members.
	const ranked = inOrder(members)

	// 2. Items and slots without a placement share their zone.
	const zones = new Map<Zone, LeafMember[]>()
	for (const member of ranked) {
		if (member.type !== 'combo' && member.placement === null) {
			const zone = member.zone ?? 'other'
			zones.set(zone, [...(zones.get(zone) ?? []), member])
		}
	}

	const drawn = ranked.map((member, auto) => {
		let placed: Placed[]
		if (member.type === 'combo') {
			placed = block(member)
		} else if (member.placement !== null) {
			const zone = ZONES[member.zone ?? 'other']
			const size = fit(member.aspect, zone.width, zone.height)
			placed = [{
				path: [member.id],
				x: member.placement.x,
				y: member.placement.y,
				width: size.width * member.placement.scale,
				height: size.height * member.placement.scale,
				rotation: member.placement.rotation,
				layer: member.layer,
			}]
		} else {
			const zone = ZONES[member.zone ?? 'other']
			const group = zones.get(member.zone ?? 'other') ?? []
			const i = group.indexOf(member)
			const n = group.length
			const shrink = Math.max(0.6, 1 - 0.15 * (n - 1))
			const size = fit(member.aspect, zone.width * shrink, zone.height * shrink)
			let x = zone.x
			let y = zone.y
			if (zone.stacked) {
				y += i * zone.height * shrink * 1.05
			} else if (n > 1) {
				const step = Math.min(0.45 * zone.width, (0.9 - zone.width * shrink) / (n - 1))
				x += (i - (n - 1) / 2) * step
			}
			placed = [{ path: [member.id], x, y, ...size, rotation: 0, layer: member.layer }]
		}
		return { placed, z: member.placement?.z ?? auto, auto }
	})

	// 3. A placement's z takes the place of the member's own in the order.
	drawn.sort((a, b) => a.z - b.z || a.auto - b.auto)
	return drawn.flatMap((entry) => entry.placed)
}

/**
 * A nested combo: arranged in a picture of its own, which is then put
 * into the outer one as a whole.
 *
 * @param combo the member that is a combo
 */
function block(combo: ComboMember): Placed[] {
	const at = combo.placement ?? { x: 0.5, y: 0.5, scale: 1, rotation: 0, z: 0 }
	const angle = at.rotation * Math.PI / 180
	return arrange(combo.members).map((inner) => {
		// Turned in the picture's real proportions, not in parts of it.
		const dx = (inner.x - 0.5) * at.scale * PICTURE_ASPECT
		const dy = (inner.y - 0.5) * at.scale
		return {
			path: [combo.id, ...inner.path],
			x: at.x + (dx * Math.cos(angle) - dy * Math.sin(angle)) / PICTURE_ASPECT,
			y: at.y + dx * Math.sin(angle) + dy * Math.cos(angle),
			width: inner.width * at.scale,
			height: inner.height * at.scale,
			rotation: inner.rotation + at.rotation,
			layer: inner.layer,
		}
	})
}

/**
 * The z each member has by itself, by id.
 *
 * @param members the members of a combo
 */
export function ownOrder(members: Member[]): Map<string, number> {
	return new Map(inOrder(members).map((member, index) => [member.id, index]))
}

/**
 * The z that the placements need so that in each layer the members are
 * drawn in the order they are listed. One without a placement keeps its
 * own z, and the others are put around it. Where every member is in one
 * layer that always works. A nested combo is in several, and can't always
 * be in the right place in all of them at once.
 *
 * @param members the members, in the order they are to be drawn in
 * @return the z of those with a placement, by id
 */
export function zInOrder(members: Member[]): Map<string, number> {
	const own = ownOrder(members)
	const all = members.map((member) => ({
		member,
		own: own.get(member.id)!,
		z: own.get(member.id)!,
		layers: new Set(arrange([member]).map((placed) => placed.layer)),
	}))
	for (const [index, one] of all.entries()) {
		if (one.member.placement === null) {
			continue
		}
		const beside = (others: typeof all) => others.filter((other) => [...other.layers].some((layer) => one.layers.has(layer)))
		// Those with the same z are drawn in their own order.
		for (const after of beside(all.slice(index + 1)).filter((other) => other.member.placement === null)) {
			one.z = Math.min(one.z, after.z - (one.own < after.own ? 0 : 1))
		}
		for (const before of beside(all.slice(0, index))) {
			one.z = Math.max(one.z, before.z + (before.own < one.own ? 0 : 1))
		}
	}
	return new Map(all.filter(({ member }) => member.placement !== null).map(({ member, z }) => [member.id, z]))
}

/**
 * The members in the order they are drawn in where they share a layer:
 * what `zInOrder()` keeps.
 *
 * @param members the members of a combo
 */
export function drawnOrder(members: Member[]): Member[] {
	return inOrder(members)
		.map((member, own) => ({ member, own, z: member.placement?.z ?? own }))
		.sort((a, b) => a.z - b.z || a.own - b.own)
		.map(({ member }) => member)
}

/**
 * The size a member has by itself, before a placement's scale: what a
 * client needs to turn a drag into a placement.
 *
 * @param member an item or a slot
 */
export function ownSize(member: LeafMember): { width: number, height: number } {
	const zone = ZONES[member.zone ?? 'other']
	return fit(member.aspect, zone.width, zone.height)
}

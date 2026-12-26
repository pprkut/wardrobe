// SPDX-FileCopyrightText: Copyright 2026  Heinz Wiesinger, Amsterdam, The Netherlands
// SPDX-License-Identifier: AGPL-3.0-or-later

interface Node {
	id: string
	parent: string | null
	position: number
}

/** Where something is put, seen from what it is dropped on. */
export type Where = 'before' | 'inside' | 'after'

/**
 * Moves an entry of a tree next to another one, or into it.
 *
 * @param nodes the tree, as a list
 * @param moved the id of what is moved
 * @param target the id of what it is dropped on
 * @param where on which side of the target, or inside it, as the last
 * @return the entries that are different then, with their new parent and
 * position; null if it can't be there, as it would be inside itself
 */
export function arrange<T extends Node>(nodes: T[], moved: string, target: string, where: Where): T[] | null {
	const byId = new Map(nodes.map((node) => [node.id, node]))
	const node = byId.get(moved)
	const next = byId.get(target)
	if (node === undefined || next === undefined) {
		return null
	}
	const seen = new Set<string>()
	for (let above: T | undefined = next; above !== undefined && !seen.has(above.id); above = byId.get(above.parent ?? '')) {
		if (above.id === moved) {
			return null
		}
		seen.add(above.id)
	}
	const parent = where === 'inside' ? next.id : next.parent
	const siblings = nodes
		.filter((other) => other.parent === parent && other.id !== moved)
		.sort((a, b) => a.position - b.position)
	const at = where === 'inside' ? siblings.length : siblings.findIndex((other) => other.id === target) + (where === 'after' ? 1 : 0)
	siblings.splice(at, 0, node)
	return siblings
		.map((other, position) => ({ ...other, parent, position }))
		.filter((other) => other.parent !== byId.get(other.id)!.parent || other.position !== byId.get(other.id)!.position)
}

/** Where something that is dragged goes, and where the line for it is. */
export interface Landing {
	id: string
	where: Where
	/** The row that is marked, on which side, and how deep the line starts. */
	row: string
	side: Where
	depth: number
}

/**
 * Says where something lands that is dragged over a row of a tree: on the
 * upper part of a row before it, on the lower part after it, and in the
 * middle into it.
 *
 * The line is always where it lands. So below a row that has others below
 * it, it goes before the first of those; and below the last one of a
 * branch, how far to the side the pointer is says how far out it goes, as
 * that place is the end of several branches at once.
 *
 * @param rows the tree as it is shown
 * @param moved the id of what is dragged
 * @param target the id of the row the pointer is over
 * @param part how far down that row the pointer is, from 0 to 1
 * @param level how deep the pointer is, counted as the rows' depth is
 * @return null if nothing would move there
 */
export function landing<T extends Node>(rows: { entity: T, depth: number }[], moved: string, target: string, part: number, level: number): Landing | null {
	const at = rows.findIndex((row) => row.entity.id === target)
	const from = rows.findIndex((row) => row.entity.id === moved)
	if (at === -1 || from === -1) {
		return null
	}
	// What is dragged takes what is below it along.
	let end = from + 1
	while (end < rows.length && rows[end]!.depth > rows[from]!.depth) {
		end++
	}
	const own = at >= from && at < end
	const nodes = rows.map((row) => row.entity)
	const land = (id: string, where: Where, row: string, side: Where, depth: number) => (arrange(nodes, moved, id, where) === null ? null : { id, where, row, side, depth })

	const depth = rows[at]!.depth
	if (!own && part <= 0.7) {
		const where = part < 0.3 ? 'before' : 'inside'
		return land(target, where, target, where, depth)
	}
	const next = rows.find((_, index) => index > at && (index < from || index >= end))
	if (next !== undefined && next.depth > depth) {
		return land(next.entity.id, 'before', next.entity.id, 'before', next.depth)
	}
	const out = Math.max(next?.depth ?? 0, Math.min(level, depth))
	// The row itself, or the one above it that is that far out.
	const beside = rows.slice(0, at + 1).reverse().find((row) => row.depth <= out)!
	return land(beside.entity.id, 'after', target, 'after', beside.depth)
}

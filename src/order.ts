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

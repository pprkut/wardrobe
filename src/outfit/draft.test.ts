// SPDX-FileCopyrightText: Copyright 2026  Heinz Wiesinger, Amsterdam, The Netherlands
// SPDX-License-Identifier: AGPL-3.0-or-later

import type { Combo, ComboMember, Placement } from '../api/types.ts'

import { expect, test } from 'vitest'
import { Api } from '../api/api.ts'
import { createStore } from '../store.ts'
import { id } from '../testing/FakeServer.ts'
import { dressed } from '../testing/mount.ts'
import { inDrawnOrder } from './draft.ts'
import { loadOutfit } from './load.ts'

const at = (z: number): Placement => ({ x: 0.5, y: 0.5, scale: 1, rotation: 0, z })

test('the members of a stored outfit keep their order unless a z says otherwise', async () => {
	const w = dressed()
	const store = createStore(new Api(w.server))
	await store.load()
	const read = async (jacket: Placement | null, shirt: Placement | null, other: Placement | null, gap = true) => {
		const combo = w.server.seed('combos', {
			name: 'Order',
			members: [
				{ id: id(), type: 'item', item: w.jacket.id, placement: jacket },
				...(gap ? [{ id: id(), type: 'item', missing: true, item: null, placement: null }] : []),
				{ id: id(), type: 'item', item: w.shirt.id, placement: shirt },
				{ id: id(), type: 'item', item: w.other.id, placement: other },
			],
		}) as unknown as Combo
		const ordered = inDrawnOrder(await loadOutfit(store.api, store, combo.wardrobe, combo.id))
		return ordered.map((member: ComboMember) => combo.members.findIndex((candidate) => candidate.id === member.id))
	}
	// The jacket is further out, wherever it is listed.
	expect(await read(null, null, null)).toEqual([0, 1, 2, 3])
	expect(await read(at(3), at(0), at(7), false)).toEqual([0, 1, 2])
	// Which layer the gap is in isn't known, so the z counts for all.
	expect(await read(at(9), at(0), at(7))).toEqual([2, 1, 3, 0])
	// The second shirt is under the first, and the gap stays second.
	expect(await read(null, at(5), at(2))).toEqual([0, 1, 3, 2])
})

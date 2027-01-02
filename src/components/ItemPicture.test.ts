// SPDX-FileCopyrightText: Copyright 2026  Heinz Wiesinger, Amsterdam, The Netherlands
// SPDX-License-Identifier: AGPL-3.0-or-later

import { afterEach, expect, test } from 'vitest'
import ItemsView from '../views/ItemsView.vue'
import ItemView from '../views/ItemView.vue'
import { cleanup, show, world } from '../testing/mount.ts'

afterEach(cleanup)

test.each([
	['a cut-out is on white', { has_mask: true, displayed: 'cutout' }, true],
	['a photo as it was taken is not', { displayed: 'original' }, false],
	['a pretty image has its own background', { has_mask: true, has_pretty: true, displayed: 'pretty' }, false],
])('%s, in the list and on the page', async (_, fields, white) => {
	const w = world()
	const item = w.server.seed('items', { category: w.tops.id, name: 'Striped shirt' })
	w.server.seed('photos', { item: item.id, has_original: true, ...fields })
	const list = await show(ItemsView, w.server)
	expect(list.wrapper.findAll('.wdr-grid img')).toHaveLength(1)
	expect(list.wrapper.find('.wdr-on-white img').exists()).toBe(white)
	const page = await show(ItemView, w.server, { wardrobe: item.wardrobe, id: item.id })
	expect(page.wrapper.findAll('.wdr-photos img')).toHaveLength(1)
	expect(page.wrapper.find('.wdr-photos .wdr-on-white img').exists()).toBe(white)
})

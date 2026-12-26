// SPDX-FileCopyrightText: Copyright 2026  Heinz Wiesinger, Amsterdam, The Netherlands
// SPDX-License-Identifier: AGPL-3.0-or-later

import { flushPromises } from '@vue/test-utils'
import { afterEach, expect, test, vi } from 'vitest'
import WearOutfit from './WearOutfit.vue'
import { OWN } from '../testing/FakeServer.ts'
import { button, cleanup, dressed, field, show, unnamed } from '../testing/mount.ts'

afterEach(() => {
	cleanup()
	vi.useRealTimers()
})

test('wearing an outfit: fill the slot, swap a piece, leave one out, add one', async () => {
	vi.useFakeTimers({ toFake: ['Date'] })
	vi.setSystemTime(new Date(2026, 2, 14, 9, 30))
	const w = dressed()
	const scarf = w.server.seed('items', { category: w.clothing.id, name: 'Wool scarf' })
	const { wrapper, router } = await show(WearOutfit, w.server, { wardrobe: w.outfit.wardrobe, id: w.outfit.id })
	expect(wrapper.find('h2').text()).toBe('Wear Walk in the rain')
	expect(unnamed(wrapper)).toEqual([])
	expect((field(wrapper, 'Day').element as HTMLInputElement).value).toBe('2026-03-14')

	// Each piece is chosen; it can be swapped for another of its
	// category, or left out. The slot is open.
	const shirt = field(wrapper, 'Striped shirt')
	expect((shirt.element as unknown as HTMLSelectElement).value).toBe(`${OWN}/${w.shirt.id}`)
	expect(shirt.findAll('option').map((option) => option.text())).toEqual(['Left out this time', 'Striped shirt', 'Plain shirt'])
	const slot = field(wrapper, 'Any of: Shoes')
	expect((slot.element as unknown as HTMLSelectElement).value).toBe('')
	// Of the category and of those below it.
	expect(slot.findAll('option').map((option) => option.text())).toEqual(['Nothing', 'Walking boots'])

	await shirt.setValue(`${OWN}/${w.other.id}`)
	await field(wrapper, 'Rain jacket').setValue('')
	await slot.setValue(`${OWN}/${w.pair.id}`)
	await field(wrapper, 'Something else to add').setValue(`${OWN}/${scarf.id}`)
	await button(wrapper, 'Add').trigger('click')
	// Adding what is worn already doesn't wear it twice.
	await field(wrapper, 'Something else to add').setValue(`${OWN}/${w.trousers.id}`)
	await button(wrapper, 'Add').trigger('click')
	expect(unnamed(wrapper)).toEqual([])

	await field(wrapper, 'Time (optional)').setValue('18:30')
	await field(wrapper, 'Occasion').setValue(' Walk ')
	await field(wrapper, 'Note').setValue('Dry after all.')
	const rating = field(wrapper, 'Rating')
	;(rating.element as unknown as HTMLSelectElement).selectedIndex = 4
	await rating.trigger('change')
	await wrapper.find('form').trigger('submit')
	await flushPromises()

	const sent = w.server.sent('PUT', /^\/wear-events\//)
	expect(sent.headers['If-None-Match']).toBe('*')
	expect(sent.body).toEqual({
		wardrobe: OWN,
		date: '2026-03-14',
		time: '18:30',
		status: 'worn',
		outfit: w.outfit.id,
		outfit_wardrobe: w.outfit.wardrobe,
		occasion: 'Walk',
		rating: 4,
		note: 'Dry after all.',
		items: [
			// In the layer the outfit has the piece in.
			{ item: w.other.id, item_wardrobe: OWN, layer: w.main.id },
			{ item: w.trousers.id, item_wardrobe: OWN, layer: w.main.id },
			{ item: w.pair.id, item_wardrobe: OWN, layer: null },
			{ item: scarf.id, item_wardrobe: OWN, layer: null },
		],
	})
	expect(router.currentRoute.value).toMatchObject({ name: 'outfit', params: { id: w.outfit.id } })
})

test('a retired piece is left out to begin with, and an outfit can be planned', async () => {
	const w = dressed()
	w.server.rows.items.find((row) => row.id === w.jacket.id)!.state = 'retired'
	const { wrapper } = await show(WearOutfit, w.server, { wardrobe: w.outfit.wardrobe, id: w.outfit.id })
	const jacket = field(wrapper, 'Rain jacket')
	expect((jacket.element as unknown as HTMLSelectElement).value).toBe('')
	expect(jacket.findAll('option').map((option) => option.text())).toEqual(['Left out this time'])

	await field(wrapper, 'Day').setValue('2026-12-24')
	await field(wrapper, 'Status').setValue('planned')
	await wrapper.find('form').trigger('submit')
	await flushPromises()
	const sent = w.server.sent('PUT', /^\/wear-events\//)
	expect(sent.body).toMatchObject({ date: '2026-12-24', status: 'planned', time: null, occasion: null, rating: null, note: null })
	expect((sent.body.items as Array<{ item: string }>).map((worn) => worn.item)).toEqual([w.shirt.id, w.trousers.id])
})

test('what the server refuses is said, and nothing is lost', async () => {
	const w = dressed()
	const { wrapper, router } = await show(WearOutfit, w.server, { wardrobe: w.outfit.wardrobe, id: w.outfit.id })
	w.server.fail('PUT', /^\/wear-events\//, 422, { code: 'validation_failed', message: 'Invalid.', fields: { items: 'A worn event needs an item.' } })
	await field(wrapper, 'Occasion').setValue('Work')
	await wrapper.find('form').trigger('submit')
	await flushPromises()
	expect(wrapper.findAll('.wdr-error').map((error) => error.text()).filter((text) => text !== '')).toEqual(['A worn event needs an item.', 'Some values are not valid.'])
	expect((field(wrapper, 'Occasion').element as HTMLInputElement).value).toBe('Work')
	expect(router.currentRoute.value.name).not.toBe('outfit')
})

test.each(['view', 'edit'] as const)('an outfit of someone else is logged by who wears it, in their own wardrobe (%s)', async (permission) => {
	const w = dressed()
	const theirs = '00000000-0000-4000-8000-000000000002'
	w.server.wardrobes.push({ id: theirs, owner: { id: 'bob', display_name: 'Bob' }, permission, shared: true, merged: false })
	const layer = w.server.seed('layers', { wardrobe: theirs, name: 'Theirs' })
	const category = w.server.seed('categories', { wardrobe: theirs, name: 'Hats', body_zone: 'head', default_layer: layer.id })
	const hat = w.server.seed('items', { wardrobe: theirs, category: category.id, name: 'Sun hat' })
	const outfit = w.server.seed('combos', { wardrobe: theirs, name: 'Beach', listed: true, members: [{ type: 'item', item: hat.id }] })
	const { wrapper } = await show(WearOutfit, w.server, { wardrobe: theirs, id: outfit.id })
	await wrapper.find('form').trigger('submit')
	await flushPromises()
	expect(w.server.sent('PUT', /^\/wear-events\//).body).toMatchObject({
		wardrobe: OWN,
		outfit: outfit.id,
		outfit_wardrobe: theirs,
		items: [{ item: hat.id, item_wardrobe: theirs, layer: null }],
	})
})

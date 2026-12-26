// SPDX-FileCopyrightText: Copyright 2026  Heinz Wiesinger, Amsterdam, The Netherlands
// SPDX-License-Identifier: AGPL-3.0-or-later

import { flushPromises } from '@vue/test-utils'
import { afterEach, expect, test } from 'vitest'
import PackingListsView from './PackingListsView.vue'
import PackingListView from './PackingListView.vue'
import { OWN } from '../testing/FakeServer.ts'
import { button, cleanup, dressed, field, show, unnamed } from '../testing/mount.ts'

afterEach(cleanup)

test('the lists are shown with their days and how much is packed, and a new one is made', async () => {
	const w = dressed()
	const trip = w.server.seed('packing-lists', { name: 'Weekend in the hills', from: '2027-03-12', to: '2027-03-14', members: [{ type: 'item', item: w.shirt.id, packed: true }, { type: 'item', item: w.pair.id }] })
	w.server.seed('packing-lists', { name: 'Gym bag' })
	const { wrapper, router } = await show(PackingListsView, w.server)
	expect(wrapper.find('[role="status"]').text()).toBe('2 lists')
	expect(wrapper.findAll('.wdr-list > li').map((entry) => entry.findAll('a, span').map((part) => part.text()))).toEqual([
		['Gym bag', '0 of 0 packed'],
		['Weekend in the hills', 'Mar 12, 2027 to Mar 14, 2027', '1 of 2 packed'],
	])
	expect(button(wrapper, 'Weekend in the hills').attributes('href')).toBe(`/packing-lists/${OWN}/${trip.id}`)
	expect(unnamed(wrapper)).toEqual([])

	w.server.fail('PUT', /^\/packing-lists\//, 422, { code: 'validation_failed', message: 'Invalid.', fields: { to: 'Can\'t be before the first day.' } })
	await field(wrapper, 'Name').setValue(' A week by the lake ')
	await field(wrapper, 'From (optional)').setValue('2027-07-10')
	await field(wrapper, 'Until (optional)').setValue('2027-07-03')
	await wrapper.find('form').trigger('submit')
	await flushPromises()
	expect(wrapper.findAll('.wdr-error').map((error) => error.text())).toEqual(['Some values are not valid.', 'Can\'t be before the first day.'])
	expect(router.currentRoute.value.name).not.toBe('packing-list')

	await field(wrapper, 'Until (optional)').setValue('2027-07-17')
	await wrapper.find('form').trigger('submit')
	await flushPromises()
	const sent = w.server.sent('PUT', /^\/packing-lists\//)
	expect(sent.headers['If-None-Match']).toBe('*')
	expect(sent.body).toEqual({ name: 'A week by the lake', from: '2027-07-10', to: '2027-07-17', members: [] })
	expect(router.currentRoute.value).toMatchObject({ name: 'packing-list', params: { wardrobe: OWN } })
})

test('a list is packed by ticking, and things are put on it and taken off', async () => {
	const w = dressed()
	const list = w.server.seed('packing-lists', { name: 'Weekend in the hills', from: '2027-03-12', to: '2027-03-14', note: 'One bag.', members: [{ type: 'item', item: w.shirt.id }, { type: 'combo', combo: w.outfit.id }] })
	const { wrapper, router } = await show(PackingListView, w.server, { wardrobe: OWN, id: list.id })
	expect(wrapper.find('h2').text()).toBe('Weekend in the hills')
	expect(wrapper.find('[role="status"]').text()).toBe('0 of 2 packed')
	expect(wrapper.findAll('.wdr-list > li').map((entry) => entry.findAll('label, .wdr-badge, button').map((part) => part.text()))).toEqual([['Striped shirt', 'Take off'], ['Walk in the rain', 'Outfit', 'Take off']])
	expect(unnamed(wrapper)).toEqual([])
	expect(w.server.sent('GET', /^\/items$/).query).toMatchObject({ wardrobe: OWN, state: 'all' })

	const tick = field(wrapper, 'Striped shirt')
	;(tick.element as HTMLInputElement).checked = true
	await tick.trigger('change')
	await flushPromises()
	let sent = w.server.sent('PUT', /^\/packing-lists\//)
	expect(sent.headers['If-Match']).toBe(`"${list.etag}"`)
	expect((sent.body.members as Array<{ packed: boolean }>).map((member) => member.packed)).toEqual([true, false])
	expect(wrapper.find('[role="status"]').text()).toBe('1 of 2 packed')
	expect((field(wrapper, 'Striped shirt').element as HTMLInputElement).checked).toBe(true)

	// What is on the list is not offered again.
	const adding = field(wrapper, 'An item to add')
	expect(adding.findAll('option').map((option) => option.text())).toEqual(['Choose\u00a0…', 'Grey trousers', 'Plain shirt', 'Rain jacket', 'Walking boots'])
	expect(field(wrapper, 'An outfit to add').findAll('option').map((option) => option.text())).toEqual(['Choose\u00a0…', 'Rainy basics'])
	await adding.setValue(w.pair.id)
	await button(wrapper, 'Add the item').trigger('click')
	await flushPromises()
	await field(wrapper, 'An outfit to add').setValue(w.block.id)
	await button(wrapper, 'Add the outfit').trigger('click')
	await flushPromises()
	await button(wrapper, 'Take Walk in the rain off the list').trigger('click')
	await flushPromises()
	sent = w.server.sent('PUT', /^\/packing-lists\//)
	expect((sent.body.members as Array<Record<string, unknown>>).map((member) => [member.type, member.item ?? member.combo, member.packed])).toEqual([
		['item', w.shirt.id, true],
		['item', w.pair.id, false],
		['combo', w.block.id, false],
	])
	expect(wrapper.find('[role="status"]').text()).toBe('1 of 3 packed')
	expect(unnamed(wrapper)).toEqual([])

	// Someone else changed it in the meantime: said, and nothing sent twice.
	w.server.fail('PUT', /^\/packing-lists\//, 412, { code: 'etag_mismatch', message: '' })
	await field(wrapper, 'Name').setValue('Weekend by the sea')
	await wrapper.find('form').trigger('submit')
	await flushPromises()
	expect(wrapper.find('[role="status"]').text()).toBe('Someone else changed this in the meantime. Reload and try again.')
	await field(wrapper, 'Until (optional)').setValue('')
	await field(wrapper, 'Note').setValue(' ')
	await wrapper.find('form').trigger('submit')
	await flushPromises()
	expect(w.server.sent('PUT', /^\/packing-lists\//).body).toMatchObject({ name: 'Weekend by the sea', from: '2027-03-12', to: null, note: null })
	expect(wrapper.find('h2').text()).toBe('Weekend by the sea')

	await button(wrapper, 'Delete').trigger('click')
	await button(wrapper, 'Delete it').trigger('click')
	await flushPromises()
	expect(w.server.rows['packing-lists']).toHaveLength(0)
	expect(router.currentRoute.value.name).toBe('packing-lists')
})

test('a list of a wardrobe that is shared to look at is read, not packed', async () => {
	const w = dressed()
	const theirs = '00000000-0000-4000-8000-000000000002'
	w.server.wardrobes.push({ id: theirs, owner: { id: 'bob', display_name: 'Bob' }, permission: 'view', shared: true, merged: false })
	const hat = w.server.seed('items', { wardrobe: theirs, category: w.tops.id, name: 'Sun hat' })
	const list = w.server.seed('packing-lists', { wardrobe: theirs, name: 'Their trip', from: '2027-05-01', note: 'By bike.', members: [{ type: 'item', item: hat.id, packed: true }] })
	const { wrapper } = await show(PackingListView, w.server, { wardrobe: theirs, id: list.id })
	expect((field(wrapper, 'Sun hat').element as HTMLInputElement).disabled).toBe(true)
	expect(wrapper.find('form').exists()).toBe(false)
	expect(wrapper.findAll('button').map((found) => found.text())).toEqual([])
	expect(wrapper.text()).toContain('May 1, 2027')
	expect(wrapper.text()).toContain('By bike.')
	expect(unnamed(wrapper)).toEqual([])

	const missing = await show(PackingListView, w.server, { wardrobe: OWN, id: '00000000-0000-4000-9000-999999999999' })
	expect(missing.wrapper.find('[role="status"]').text()).toBe('This doesn\'t exist, or is not shared with you.')
})

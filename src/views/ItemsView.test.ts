// SPDX-FileCopyrightText: Copyright 2026  Heinz Wiesinger, Amsterdam, The Netherlands
// SPDX-License-Identifier: AGPL-3.0-or-later

import { flushPromises } from '@vue/test-utils'
import { afterEach, expect, test } from 'vitest'
import ItemsView from './ItemsView.vue'
import { button, cleanup, field, show, unnamed, world } from '../testing/mount.ts'
import { today } from '../text.ts'

afterEach(cleanup)

/**
 * A world with four items that differ in what the filters look at.
 */
function items() {
	const w = world()
	const shirt = w.server.seed('items', { name: 'Blue shirt', category: w.tops.id, brand: 'Northwind', tags: ['work'], colours: [{ name: 'Blue', rgb: '#2040c0' }], storage_place: w.shelf.id })
	const boots = w.server.seed('items', { category: w.shoes.id, brand: 'Harbour', care_due: true, quantity: 2 })
	const scarf = w.server.seed('items', { name: 'Old scarf', category: w.clothing.id, state: 'retired', retired_reason: 'donated' })
	const coat = w.server.seed('items', { name: 'Coat', category: w.clothing.id, state: 'stored' })
	w.server.seed('conditions', { item: coat.id, kind: 'damaged' })
	const photo = w.server.seed('photos', { item: shirt.id, has_original: true, displayed: 'original', version: 3 })
	return { ...w, shirt, boots, scarf, coat, photo }
}

test('items are shown as pictures with their names, and what marks them', async () => {
	const w = items()
	const { wrapper } = await show(ItemsView, w.server)
	const cards = wrapper.findAll('.wdr-card')
	// Everything but what is retired.
	expect(cards.map((card) => card.find('.wdr-card__name').text()).sort()).toEqual(['Blue shirt', 'Coat', 'Harbour Shoes'])
	expect(wrapper.find('img').attributes('src')).toBe(`/fake/photos/${w.photo.id}/displayed?wardrobe=${w.shirt.wardrobe}&size=256&v=3`)
	const marks = (name: string) => cards.find((card) => card.text().includes(name))!.findAll('.wdr-badge').map((badge) => badge.text())
	expect(marks('Harbour Shoes')).toEqual(['Due for care', '× 2'])
	expect(marks('Coat')).toEqual(['In long-term storage', '1 open remark'])
	expect(wrapper.find('[role="status"]').text()).toBe('3 items')
	expect(unnamed(wrapper)).toEqual([])
})

test('each filter is sent to the server and narrows the list', async () => {
	const w = items()
	const { wrapper } = await show(ItemsView, w.server)
	const names = () => wrapper.findAll('.wdr-card__name').map((name) => name.text()).sort()
	const last = () => w.server.requests.filter((request) => request.path === '/items').at(-1)!.query

	await field(wrapper, 'State').setValue('all')
	await flushPromises()
	expect(names()).toEqual(['Blue shirt', 'Coat', 'Harbour Shoes', 'Old scarf'])
	await field(wrapper, 'State').setValue('retired')
	await flushPromises()
	expect(names()).toEqual(['Old scarf'])
	await field(wrapper, 'State').setValue('')

	await field(wrapper, 'Category').setValue(w.clothing.id)
	await flushPromises()
	// With the categories below it.
	expect(names()).toEqual(['Blue shirt', 'Coat'])
	await field(wrapper, 'Category').setValue('')

	await field(wrapper, 'Storage place').setValue(w.hall.id)
	await flushPromises()
	expect(names()).toEqual(['Blue shirt'])
	await field(wrapper, 'Storage place').setValue('')

	for (const [label, value, expected] of [['Tag', 'work', 'tag'], ['Colour', 'Blue', 'colour'], ['Brand', 'Northwind', 'brand']] as const) {
		await field(wrapper, label).setValue(value)
		await flushPromises()
		expect(names()).toEqual(['Blue shirt'])
		expect(last()[expected]).toBe(value)
		await field(wrapper, label).setValue('')
	}

	await field(wrapper, 'Remarks').setValue('open')
	await flushPromises()
	expect(names()).toEqual(['Coat'])
	await field(wrapper, 'Remarks').setValue('')

	await field(wrapper, 'Due for care').setValue(true)
	await flushPromises()
	expect(names()).toEqual(['Harbour Shoes'])
	await field(wrapper, 'Due for care').setValue(false)

	await field(wrapper, 'Search').setValue('coat')
	await flushPromises()
	expect(names()).toEqual(['Coat'])
	await field(wrapper, 'Search').setValue('nothing like it')
	await flushPromises()
	expect(wrapper.text()).toContain('No item matches.')
	await field(wrapper, 'Search').setValue('')

	await field(wrapper, 'Order').setValue('name')
	await flushPromises()
	expect(last().sort).toBe('name')
	expect(wrapper.findAll('.wdr-card__name').map((name) => name.text())).toEqual(['Blue shirt', 'Coat', 'Harbour Shoes'])
})

test('the list view is a table with the same items', async () => {
	const w = items()
	const { wrapper } = await show(ItemsView, w.server)
	await field(wrapper, 'List').setValue(true)
	expect(wrapper.find('.wdr-grid').exists()).toBe(false)
	expect(wrapper.findAll('thead th').map((cell) => cell.text())).toEqual(['Select', 'Name', 'Category', 'Brand', 'Size', 'State', 'Worn', 'Last worn'])
	const row = wrapper.findAll('tbody tr').find((candidate) => candidate.text().includes('Blue shirt'))!
	expect(row.findAll('td').map((cell) => cell.text())).toEqual(['Select Blue shirt', 'Tops', 'Northwind', '', 'In my closet', '0', ''])
	expect(row.find('a').attributes('href')).toBe(`/items/${w.shirt.wardrobe}/${w.shirt.id}`)
	expect(unnamed(wrapper)).toEqual([])
})

test('several items are changed at once, each as the version that was shown', async () => {
	const w = items()
	const { wrapper } = await show(ItemsView, w.server)
	expect(wrapper.find('#wdr-bulk-action').exists()).toBe(false)
	await field(wrapper, 'Select Blue shirt').setValue(true)
	await field(wrapper, 'Select Coat').setValue(true)
	expect(wrapper.find('label[for="wdr-bulk-action"]').text()).toBe('With 2 selected items')

	await wrapper.find('#wdr-bulk-state').setValue('lent')
	await wrapper.find('form[aria-label="Change the selected items"]').trigger('submit')
	await flushPromises()
	expect(w.server.writes.sort()).toEqual([`PUT /items/${w.coat.id}`, `PUT /items/${w.shirt.id}`].sort())
	expect(w.server.rows.items.filter((item) => item.state === 'lent').map((item) => item.name).sort()).toEqual(['Blue shirt', 'Coat'])
	// Nothing else of the items was touched.
	expect(w.server.rows.items.find((item) => item.id === w.shirt.id)).toMatchObject({ brand: 'Northwind', tags: ['work'], storage_place: w.shelf.id })
	expect(wrapper.find('[role="status"]').text()).toBe('2 items changed.')
	// The selection is gone with the change.
	expect(wrapper.find('#wdr-bulk-action').exists()).toBe(false)

	await field(wrapper, 'Select Harbour Shoes').setValue(true)
	await wrapper.find('#wdr-bulk-action').setValue('tag')
	await wrapper.find('#wdr-bulk-tag').setValue('winter')
	await wrapper.find('form[aria-label="Change the selected items"]').trigger('submit')
	await flushPromises()
	expect(w.server.rows.items.find((item) => item.id === w.boots.id)!.tags).toEqual(['winter'])

	await field(wrapper, 'Select Harbour Shoes').setValue(true)
	await wrapper.find('#wdr-bulk-action').setValue('place')
	await wrapper.find('#wdr-bulk-place').setValue(w.hall.id)
	await wrapper.find('form[aria-label="Change the selected items"]').trigger('submit')
	await flushPromises()
	expect(w.server.rows.items.find((item) => item.id === w.boots.id)!.storage_place).toBe(w.hall.id)

	await field(wrapper, 'Select Harbour Shoes').setValue(true)
	await wrapper.find('#wdr-bulk-action').setValue('delete')
	await wrapper.find('form[aria-label="Change the selected items"]').trigger('submit')
	await flushPromises()
	// Only after it was said twice.
	expect(w.server.rows.items.some((item) => item.id === w.boots.id)).toBe(true)
	expect(wrapper.text()).toContain('Delete 1 item with its photos and its history?')
	expect(button(wrapper, 'Delete for good').exists()).toBe(true)
	await wrapper.find('form[aria-label="Change the selected items"]').trigger('submit')
	await flushPromises()
	expect(w.server.rows.items.some((item) => item.id === w.boots.id)).toBe(false)
})

test('a change in bulk that fails says how far it got', async () => {
	const w = items()
	const { wrapper } = await show(ItemsView, w.server)
	await field(wrapper, 'Select Blue shirt').setValue(true)
	await field(wrapper, 'Select Coat').setValue(true)
	// Someone else changed the second one in the meantime.
	const second = wrapper.findAll('.wdr-card__name').map((name) => name.text()).filter((name) => name !== 'Harbour Shoes')[1]!
	const id = second === 'Coat' ? w.coat.id : w.shirt.id
	w.server.fail('PUT', new RegExp(id), 412, { code: 'etag_mismatch', message: '' })
	await wrapper.find('form[aria-label="Change the selected items"]').trigger('submit')
	await flushPromises()
	const status = wrapper.find('[role="status"]')
	expect(status.text()).toBe('1 of 2 changed, then: Someone else changed this in the meantime. Reload and try again.')
	expect(status.classes()).toContain('wdr-error')
})

test('what a user may only look at can\'t be selected', async () => {
	const w = items()
	const theirs = '00000000-0000-4000-8000-000000000002'
	w.server.wardrobes.push({ id: theirs, owner: { id: 'bob', display_name: 'Bob' }, permission: 'view', shared: true, merged: true })
	const category = w.server.seed('categories', { wardrobe: theirs, name: 'Hats' })
	w.server.seed('items', { wardrobe: theirs, name: 'A hat of bob', category: category.id })
	const { wrapper } = await show(ItemsView, w.server)
	expect(wrapper.text()).toContain('A hat of bob')
	expect(wrapper.findAll('label').some((label) => label.text() === 'Select A hat of bob')).toBe(false)
	expect(wrapper.findAll('label').some((label) => label.text() === 'Select Coat')).toBe(true)
})

test('a new state for several begins today, without the note of the last one', async () => {
	const w = items()
	Object.assign(w.coat, { state: 'lent', state_note: 'A friend', state_since: '2025-05-17' })
	Object.assign(w.shirt, { state: 'stored', state_note: 'In the attic', state_since: '2025-05-17' })
	const { wrapper } = await show(ItemsView, w.server)
	await field(wrapper, 'Select Blue shirt').setValue(true)
	await field(wrapper, 'Select Coat').setValue(true)
	await wrapper.find('#wdr-bulk-state').setValue('stored')
	await wrapper.find('form[aria-label="Change the selected items"]').trigger('submit')
	await flushPromises()
	const stored = (id: string) => w.server.rows.items.find((item) => item.id === id)
	expect(stored(w.coat.id)).toMatchObject({ state: 'stored', state_note: null, state_since: today() })
	// It was stored already, and stays as it is.
	expect(stored(w.shirt.id)).toMatchObject({ state: 'stored', state_note: 'In the attic', state_since: '2025-05-17' })
})

test('the filters are part of the address, and the navigation leads back to all', async () => {
	const w = items()
	const first = await show(ItemsView, w.server)
	await field(first.wrapper, 'Brand').setValue('Harbour')
	await field(first.wrapper, 'List').setValue(true)
	await flushPromises()
	expect(first.router.currentRoute.value.fullPath).toBe('/items?view=list&brand=Harbour')
	const names = () => first.wrapper.findAll('tbody th a').map((name) => name.text())
	expect(names()).toEqual(['Harbour Shoes'])
	await first.router.push({ name: 'items' })
	await flushPromises()
	expect(field(first.wrapper, 'Brand').element.value).toBe('')
	expect(first.wrapper.findAll('.wdr-card__name')).toHaveLength(3)
	first.router.back()
	await flushPromises()
	await new Promise((resolve) => setTimeout(resolve, 0))
	await flushPromises()
	expect(names()).toEqual(['Harbour Shoes'])
})

test('an answer that comes late doesn\'t replace a newer one', async () => {
	const w = items()
	const { wrapper } = await show(ItemsView, w.server)
	const request = w.server.request.bind(w.server)
	let late = () => {}
	w.server.request = async (method, path, options) => {
		const answer = await request(method, path, options)
		if (path === '/items' && options?.query?.brand === 'Northwind') {
			await new Promise<void>((resolve) => {
				late = resolve
			})
		}
		return answer
	}
	await field(wrapper, 'Brand').setValue('Northwind')
	await flushPromises()
	await field(wrapper, 'Brand').setValue('Harbour')
	await flushPromises()
	late()
	await flushPromises()
	expect(wrapper.findAll('.wdr-card__name').map((name) => name.text())).toEqual(['Harbour Shoes'])
})

test('the filters are folded away, and the button says how many are set', async () => {
	const w = items()
	const { wrapper } = await show(ItemsView, w.server)
	const more = () => wrapper.find('#wdr-filters-more').element as HTMLElement
	expect(more().style.display).toBe('none')
	expect(button(wrapper, 'Filter').attributes('aria-expanded')).toBe('false')
	await button(wrapper, 'Filter').trigger('click')
	expect(more().style.display).toBe('')

	await field(wrapper, 'Search').setValue('a')
	await field(wrapper, 'State').setValue('active')
	await flushPromises()
	// The search is in sight, so only the state counts.
	const name = wrapper.find('[aria-controls="wdr-filters-more"]').text()
	expect(name).toBe('1 filter')
	await button(wrapper, 'Show everything').trigger('click')
	await flushPromises()
	expect(field(wrapper, 'State').element.value).toBe('')
	expect(field(wrapper, 'Search').element.value).toBe('a')
	expect(button(wrapper, 'Filter').attributes('aria-expanded')).toBe('true')
})

test('what is being worn is marked, and several go back in the closet at once', async () => {
	const w = items()
	Object.assign(w.coat, { state: 'wearing', state_note: null, state_since: '2025-05-17' })
	Object.assign(w.shirt, { state: 'stored', state_note: 'In the attic', state_since: '2025-05-17' })
	const { wrapper } = await show(ItemsView, w.server)
	expect(wrapper.findAll('.wdr-badge').map((badge) => badge.text())).toContain('Wearing')
	await field(wrapper, 'Select Blue shirt').setValue(true)
	// Nothing to put back: a stored item isn't out for a while.
	expect(wrapper.text()).not.toContain('back in the closet')
	await field(wrapper, 'Select Coat').setValue(true)
	await button(wrapper, 'Put 1 back in the closet').trigger('click')
	await flushPromises()
	const stored = (id: string) => w.server.rows.items.find((item) => item.id === id)
	expect(stored(w.coat.id)).toMatchObject({ state: 'active', state_since: today() })
	expect(stored(w.shirt.id)).toMatchObject({ state: 'stored', state_note: 'In the attic' })
	expect(wrapper.text()).toContain('1 item changed.')
})

// SPDX-FileCopyrightText: Copyright 2026  Heinz Wiesinger, Amsterdam, The Netherlands
// SPDX-License-Identifier: AGPL-3.0-or-later

import { flushPromises } from '@vue/test-utils'
import { afterEach, expect, test } from 'vitest'
import ItemEdit from './ItemEdit.vue'
import { button, cleanup, field, show, unnamed, world } from '../testing/mount.ts'
import { today } from '../text.ts'

afterEach(cleanup)

test('every field of an item can be entered, and is sent as the API wants it', async () => {
	const w = world()
	w.server.seed('items', { category: w.shoes.id, brand: 'Harbour', tags: ['rain'], purchase: { shop: 'Corner shop' } })
	const bare = w.server.seed('items', { category: w.shoes.id })
	const { wrapper, router } = await show(ItemEdit, w.server, { wardrobe: bare.wardrobe, id: bare.id })
	expect(unnamed(wrapper)).toEqual([])
	// Only what the category defines is asked.
	expect(wrapper.text()).not.toContain('For this category')

	await field(wrapper, 'Category').setValue(w.tops.id)
	await field(wrapper, 'Name').setValue('Blue shirt')
	await field(wrapper, 'Brand').setValue('Northwind')
	await field(wrapper, 'Size, as on the label').setValue('M')
	await field(wrapper, 'Quantity').setValue('2')

	await button(wrapper, 'Add a colour').trigger('click')
	await button(wrapper, 'Add a colour').trigger('click')
	await field(wrapper, 'Colour 1').setValue('White')
	await field(wrapper, 'Colour 2').setValue('Blue')
	const shade = field(wrapper, 'Shade of colour 2')
	shade.element.value = '#2040c0'
	await shade.trigger('input')
	// The most important first.
	await button(wrapper, 'Move colour 2 up').trigger('click')

	await button(wrapper, 'Add a material').trigger('click')
	await button(wrapper, 'Add a material').trigger('click')
	await field(wrapper, 'Material 1').setValue('Cotton')
	await field(wrapper, 'Percent of material 1').setValue('95')
	await field(wrapper, 'Material 2').setValue('Elastane')

	await field(wrapper, 'Tags, separated by commas').setValue('work, summer , work')
	await field(wrapper, 'Storage place').setValue(w.shelf.id)
	await field(wrapper, 'State').setValue('lent')
	await field(wrapper, 'Since').setValue('2026-03-01')
	await field(wrapper, 'Lent to').setValue('A friend')

	await field(wrapper, 'Bought on').setValue('2025-05-17')
	await field(wrapper, 'Price').setValue('39.9')
	await field(wrapper, 'Currency (three letters)').setValue('eur')
	await field(wrapper, 'Shop').setValue('Corner shop')
	await field(wrapper, 'Second hand').setValue(true)

	// The category's own definitions and those from above, by their type.
	expect(wrapper.find('fieldset legend').exists()).toBe(true)
	await field(wrapper, 'Fit').setValue('slim')
	await field(wrapper, 'Sleeve length (cm)').setValue('61.5')
	await field(wrapper, 'Lined').setValue('false')
	await field(wrapper, 'No dryer').setValue(true)
	await field(wrapper, 'Wash at 30').setValue(true)
	expect(wrapper.text()).toContain('Empty: 2, as its category says.')
	await field(wrapper, 'Wears before care is due').setValue('5')
	await field(wrapper, 'Model').setValue('Oxford')
	await field(wrapper, 'Made on').setValue('2025-01-31')
	await field(wrapper, 'Pockets').setValue('1')
	await field(wrapper, 'Notes').setValue('Shrinks a little.')
	expect(unnamed(wrapper)).toEqual([])

	// Earlier values are offered.
	expect(wrapper.find('#wdr-item-brand-list option').attributes('value')).toBe('Harbour')
	expect(wrapper.find('#wdr-item-shop-list option').attributes('value')).toBe('Corner shop')
	expect(wrapper.text()).toContain('Used before: rain')

	await wrapper.find('form').trigger('submit')
	await flushPromises()

	const made = w.server.rows.items.find((item) => item.name === 'Blue shirt')!
	expect(made).toMatchObject({
		wardrobe: w.tops.wardrobe,
		category: w.tops.id,
		brand: 'Northwind',
		size_label: 'M',
		quantity: 2,
		wears_before_care: 5,
		colours: [{ name: 'Blue', rgb: '#2040c0' }, { name: 'White', rgb: null }],
		materials: [{ material: 'Cotton', percentage: 95 }, { material: 'Elastane', percentage: null }],
		tags: ['work', 'summer'],
		notes: 'Shrinks a little.',
		storage_place: w.shelf.id,
		state: 'lent',
		state_note: 'A friend',
		retired_reason: null,
		state_since: '2026-03-01',
		purchase: { date: '2025-05-17', price: 3990, currency: 'EUR', shop: 'Corner shop', second_hand: true },
		attributes: { fit: 'slim', sleeve: 61.5, lined: false, care: ['no_dryer', 'wash30'], model: 'Oxford', made: '2025-01-31', pockets: 1 },
	})
	expect(made.id).toBe(bare.id)
	expect(w.server.writes).toEqual([`PUT /items/${made.id}`])
	expect(router.currentRoute.value.params).toEqual({ wardrobe: made.wardrobe, id: made.id })
})

test('an item is edited as the version that was read, and empty fields are sent as none', async () => {
	const w = world()
	const item = w.server.seed('items', {
		name: 'Blue shirt',
		category: w.tops.id,
		brand: 'Northwind',
		size_label: 'M',
		colours: [{ name: 'Blue', rgb: '#2040c0' }],
		materials: [{ material: 'Cotton', percentage: 100 }],
		tags: ['work'],
		notes: 'A note.',
		storage_place: w.shelf.id,
		purchase: { date: '2025-05-17', price: 150000, currency: 'JPY', shop: 'Corner shop', second_hand: false },
		attributes: { fit: 'slim', lined: true, care: ['wash30'] },
		orphaned: { old_key: 'kept', other: 3 },
	})
	const { wrapper, router } = await show(ItemEdit, w.server, { wardrobe: item.wardrobe, id: item.id })
	expect(wrapper.find('h2').text()).toBe('Edit item')
	expect(field(wrapper, 'Name').element.value).toBe('Blue shirt')
	expect(field(wrapper, 'Category').element.value).toBe(w.tops.id)
	expect(field(wrapper, 'Colour 1').element.value).toBe('Blue')
	expect(field(wrapper, 'Shade of colour 1').element.value).toBe('#2040c0')
	expect(field(wrapper, 'Percent of material 1').element.value).toBe('100')
	expect(field(wrapper, 'Tags, separated by commas').element.value).toBe('work')
	// Yen have no smaller unit.
	expect(field(wrapper, 'Price').element.value).toBe('150000')
	expect(field(wrapper, 'Fit').element.value).toBe('slim')
	expect(field(wrapper, 'Lined').element.value).toBe('true')
	expect(field(wrapper, 'Wash at 30').element.checked).toBe(true)
	expect(field(wrapper, 'No dryer').element.checked).toBe(false)
	expect(field(wrapper, 'Since').element.value).toBe(item.state_since)
	expect(unnamed(wrapper)).toEqual([])

	await field(wrapper, 'Name').setValue('')
	await field(wrapper, 'Brand').setValue('')
	await field(wrapper, 'Storage place').setValue('')
	await field(wrapper, 'Price').setValue('')
	await field(wrapper, 'Notes').setValue('')
	await field(wrapper, 'Fit').setValue('')
	await field(wrapper, 'Wash at 30').setValue(false)
	await button(wrapper, 'Remove colour 1').trigger('click')
	await button(wrapper, 'Remove material 1').trigger('click')
	await button(wrapper, 'Remove the value of old_key').trigger('click')
	await field(wrapper, 'State').setValue('retired')
	await field(wrapper, 'Why it is gone').setValue('sold')
	await wrapper.find('form').trigger('submit')
	await flushPromises()

	const saved = w.server.rows.items.find((row) => row.id === item.id)!
	expect(saved).toMatchObject({
		name: null,
		brand: null,
		storage_place: null,
		notes: null,
		colours: [],
		materials: [],
		state: 'retired',
		retired_reason: 'sold',
		purchase: { date: '2025-05-17', price: null, currency: 'JPY' },
		attributes: { lined: true },
		orphaned: { other: 3 },
	})
	expect(router.currentRoute.value.name).toBe('item')

	// Changed by someone else in the meantime: nothing is overwritten.
	const stale = await show(ItemEdit, w.server, { wardrobe: item.wardrobe, id: item.id })
	Object.assign(w.server.rows.items.find((row) => row.id === item.id)!, { etag: 'ffff', size_label: 'theirs' })
	await field(stale.wrapper, 'Size, as on the label').setValue('mine')
	await stale.wrapper.find('form').trigger('submit')
	await flushPromises()
	expect(stale.wrapper.find('[role="alert"]').text()).toContain('Someone else changed this')
	expect(w.server.rows.items.find((row) => row.id === item.id)!.size_label).toBe('theirs')
})

test('what the server refuses is said next to the field', async () => {
	const w = world()
	const item = w.server.seed('items', { category: w.tops.id, name: 'Blue shirt' })
	const { wrapper, router } = await show(ItemEdit, w.server, { wardrobe: item.wardrobe, id: item.id })
	await field(wrapper, 'Category').setValue(w.tops.id)
	w.server.fail('PUT', /^\/items\//, 422, {
		code: 'validation_failed',
		message: 'The request is not valid.',
		fields: { quantity: 'Must be at least 1.', 'purchase.currency': 'A price needs a currency.', 'attributes.sleeve': 'Must be a number.' },
	})
	await wrapper.find('form').trigger('submit')
	await flushPromises()
	expect(wrapper.find('[role="alert"]').text()).toBe('Some values are not valid.')
	expect(wrapper.text()).toContain('Must be at least 1.')
	expect(wrapper.text()).toContain('A price needs a currency.')
	expect(wrapper.text()).toContain('Must be a number.')
	expect(field(wrapper, 'Quantity').attributes('aria-invalid')).toBe('true')
	expect(field(wrapper, 'Sleeve length (cm)').attributes('aria-invalid')).toBe('true')
	expect(w.server.writes).toEqual([])
	expect(router.currentRoute.value.name).not.toBe('item')
})

test('a value for another category is not sent when the category changes', async () => {
	const w = world()
	const item = w.server.seed('items', { category: w.tops.id, attributes: { fit: 'loose', model: 'Oxford' } })
	const { wrapper } = await show(ItemEdit, w.server, { wardrobe: item.wardrobe, id: item.id })
	await field(wrapper, 'Category').setValue(w.shoes.id)
	expect(wrapper.text()).not.toContain('For this category')
	await wrapper.find('form').trigger('submit')
	await flushPromises()
	// The server keeps what the item had, as orphaned; the form doesn't decide that.
	expect(w.server.rows.items[0]).toMatchObject({ category: w.shoes.id, attributes: {} })
})

test('another state begins today and without the note of the last one', async () => {
	const w = world()
	const item = w.server.seed('items', { category: w.shoes.id, state: 'lent', state_note: 'A friend', state_since: '2025-05-17' })
	const { wrapper } = await show(ItemEdit, w.server, { wardrobe: item.wardrobe, id: item.id })
	await field(wrapper, 'State').setValue('stored')
	expect(field(wrapper, 'Since').element.value).toBe(today())
	expect(field(wrapper, 'Note on the state').element.value).toBe('')
	// Chosen by mistake: nothing was lost.
	await field(wrapper, 'State').setValue('lent')
	expect(field(wrapper, 'Since').element.value).toBe('2025-05-17')
	expect(field(wrapper, 'Lent to').element.value).toBe('A friend')
	await field(wrapper, 'State').setValue('stored')
	await wrapper.find('form').trigger('submit')
	await flushPromises()
	expect(w.server.rows.items[0]).toMatchObject({ state: 'stored', state_note: null, state_since: today() })
})

test('what is wrong with an entry of a list, or a note, is said there', async () => {
	const w = world()
	const item = w.server.seed('items', { category: w.tops.id })
	const { wrapper } = await show(ItemEdit, w.server, { wardrobe: item.wardrobe, id: item.id })
	w.server.fail('PUT', /^\/items\//, 422, {
		code: 'validation_failed',
		message: '',
		fields: { 'materials.1.percentage': 'At most 100.', 'tags.0': 'Too long.', notes: 'Far too long.' },
	})
	await wrapper.find('form').trigger('submit')
	await flushPromises()
	expect(wrapper.findAll('.wdr-error').map((error) => error.text()).filter((text) => text !== '')).toEqual(['2: At most 100.', '1: Too long.', 'Far too long.', 'Some values are not valid.'])
})

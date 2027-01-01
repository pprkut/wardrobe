// SPDX-FileCopyrightText: Copyright 2026  Heinz Wiesinger, Amsterdam, The Netherlands
// SPDX-License-Identifier: AGPL-3.0-or-later

import { flushPromises } from '@vue/test-utils'
import { afterEach, expect, test } from 'vitest'
import ItemView from './ItemView.vue'
import { button, cleanup, field, show, unnamed, world } from '../testing/mount.ts'
import { today } from '../text.ts'

afterEach(cleanup)

/**
 * A world with an item that has something of everything.
 */
function one() {
	const w = world()
	const item = w.server.seed('items', {
		category: w.tops.id,
		brand: 'Northwind',
		size_label: 'M',
		quantity: 2,
		colours: [{ name: 'Blue', rgb: '#2040c0' }, { name: 'White', rgb: null }],
		materials: [{ material: 'Cotton', percentage: 95 }, { material: 'Elastane', percentage: null }],
		tags: ['work', 'summer'],
		notes: 'Shrinks a little.',
		storage_place: w.shelf.id,
		purchase: { date: '2025-05-17', price: 3990, currency: 'EUR', shop: 'Corner shop', second_hand: true },
		attributes: { fit: 'slim', sleeve: 61.5, lined: false, care: ['wash30', 'no_dryer'], made: '2025-01-31' },
		orphaned: { old_key: 'kept' },
		wear_count: 3,
		last_worn: '2026-02-03',
		wears_since_care: 2,
		care_due: true,
		cost_per_wear: 1330,
		state_since: '2025-05-17',
	})
	const condition = w.server.seed('conditions', { item: item.id, kind: 'damaged', since: '2026-01-05', note: 'A button is loose.' })
	const first = w.server.seed('photos', { item: item.id, role: 'main', position: 0, has_original: true, displayed: 'original' })
	const second = w.server.seed('photos', { item: item.id, role: 'label', position: 1, has_original: true, displayed: 'cutout', version: 2 })
	w.server.seed('wear-events', { items: [item.id], date: '2026-02-03', occasion: 'Work', note: 'Warm day.' })
	w.server.seed('wear-events', { items: [item.id], date: '2026-03-01', status: 'planned' })
	w.server.seed('care-events', { items: [item.id], kind: w.washed.id, date: '2026-01-20', note: 'By hand.' })
	w.server.seed('combos', { item: item.id, name: 'Office' })
	return { ...w, item, condition, first, second }
}

test('the page of an item shows what is known about it, and nothing that is not', async () => {
	const w = one()
	const { wrapper } = await show(ItemView, w.server, { wardrobe: w.item.wardrobe, id: w.item.id })
	// Without a name: brand and category.
	expect(wrapper.find('h2').text()).toBe('Northwind Tops')
	const details = Object.fromEntries(wrapper.findAll('dt').map((term) => [term.text(), term.element.nextElementSibling?.textContent?.replace(/\s+/g, ' ').trim()]))
	expect(details).toEqual({
		Category: 'Clothing › Tops',
		Quantity: '2',
		Brand: 'Northwind',
		Size: 'M',
		Materials: '95 % Cotton, Elastane',
		Tags: 'work, summer',
		'Storage place': 'Hall › Shelf',
		State: 'In my closet (since May 17, 2025)',
		'Bought on': 'May 17, 2025',
		Price: '€39.90',
		Shop: 'Corner shop',
		'Second hand': 'Yes',
		Fit: 'Slim',
		'Sleeve length': '61.5 cm',
		Lined: 'No',
		'Care symbols': 'Wash at 30, No dryer',
		'Made on': 'Jan 31, 2025',
		'old_key (no longer defined)': 'kept',
		Worn: '3 times',
		'Last worn': 'Feb 3, 2026',
		'Worn since the last care': '2 of 2 (due for care)',
		'Cost per wear': '€13.30',
		Notes: 'Shrinks a little.',
		Colours: 'Blue White',
	})
	const history = wrapper.find('section[aria-label="History"]').text().replace(/\s+/g, ' ')
	expect(history).toContain('May 17, 2025: In my closet')
	expect(history).toContain('Feb 3, 2026 , Work : Warm day.')
	expect(history).toContain('Mar 1, 2026 (planned)')
	expect(history).toContain('Jan 20, 2026: Washed , By hand.')
	expect(history).toContain('Office')
	expect(wrapper.findAll('.wdr-photos img').map((image) => image.attributes('alt'))).toEqual(['Photo 1: Main picture', 'Photo 2: Label'])
	expect(wrapper.find('.wdr-photos img').attributes('src')).toContain(`/photos/${w.first.id}/displayed?wardrobe=${w.item.wardrobe}&size=512&v=1`)
	expect(unnamed(wrapper)).toEqual([])
})

test('photos are added, ordered, given a role and deleted', async () => {
	const w = one()
	const { wrapper } = await show(ItemView, w.server, { wardrobe: w.item.wardrobe, id: w.item.id })
	const photos = () => w.server.rows.photos.filter((photo) => photo.item === w.item.id).sort((a, b) => Number(a.position) - Number(b.position))

	const input = field(wrapper, 'Add photos (JPEG, PNG or WebP)')
	expect(input.attributes('accept')).toBe('image/jpeg,image/png,image/webp')
	const file = new File(['not really an image'], 'coat.webp', { type: 'image/webp' })
	Object.defineProperty(input.element, 'files', { value: [file], configurable: true })
	await input.trigger('change')
	await flushPromises()
	const added = photos().at(-1)!
	// The record first, made only if new, then the file as it is.
	expect(w.server.writes).toEqual([`PUT /photos/${added.id}`, `PUT /photos/${added.id}/original`])
	expect(w.server.uploads).toEqual([{ path: `/photos/${added.id}/original`, type: 'image/webp', size: file.size }])
	expect(added).toMatchObject({ item: w.item.id, role: 'detail', has_original: true })
	expect(wrapper.findAll('.wdr-photos img')).toHaveLength(3)

	await button(wrapper, 'Move photo 3 forward').trigger('click')
	await flushPromises()
	expect(photos().map((photo) => photo.id)).toEqual([w.first.id, added.id, w.second.id])
	await button(wrapper, 'Move photo 1 back').trigger('click')
	await flushPromises()
	expect(photos().map((photo) => photo.id)).toEqual([added.id, w.first.id, w.second.id])
	expect(button(wrapper, 'Move photo 1 forward').attributes('disabled')).toBeDefined()
	expect(button(wrapper, 'Move photo 3 back').attributes('disabled')).toBeDefined()

	await field(wrapper, 'What photo 3 shows').setValue('damage')
	await flushPromises()
	expect(photos()[2]).toMatchObject({ role: 'damage', condition: null })
	await field(wrapper, 'Remark that photo 3 belongs to').setValue(w.condition.id)
	await flushPromises()
	expect(photos()[2]!.condition).toBe(w.condition.id)
	// Another role, and it belongs to no remark.
	await field(wrapper, 'What photo 3 shows').setValue('worn')
	await flushPromises()
	expect(photos()[2]).toMatchObject({ role: 'worn', condition: null })

	await button(wrapper, 'Delete photo 2').trigger('click')
	await flushPromises()
	// It asks first, and the keyboard is at the answer that keeps it.
	expect(photos()).toHaveLength(3)
	expect(document.activeElement!.textContent!.trim()).toBe('Keep it')
	await button(wrapper, 'Keep it').trigger('click')
	expect(photos()).toHaveLength(3)
	await button(wrapper, 'Delete photo 2').trigger('click')
	await button(wrapper, 'Delete for good').trigger('click')
	await flushPromises()
	expect(photos().map((photo) => photo.id)).toEqual([added.id, w.second.id])
	expect(unnamed(wrapper)).toEqual([])

	w.server.fail('PUT', /^\/photos\/[^/]+$/, 422, { code: 'validation_failed', message: '', fields: { role: 'No.' } })
	await field(wrapper, 'What photo 1 shows').setValue('label')
	await flushPromises()
	expect(wrapper.find('section[aria-label="Photos"] [role="status"]').text()).toBe('Some values are not valid.')
})

test('of several new photos the first is the main one, and one that is refused leaves nothing', async () => {
	const w = one()
	w.server.rows.photos.splice(0)
	const { wrapper } = await show(ItemView, w.server, { wardrobe: w.item.wardrobe, id: w.item.id })
	const input = field(wrapper, 'Add photos (JPEG, PNG or WebP)')
	const choose = async (...names: string[]) => {
		Object.defineProperty(input.element, 'files', { value: names.map((name) => new File([name], name, { type: 'image/jpeg' })), configurable: true })
		await input.trigger('change')
		await flushPromises()
	}
	await choose('front.jpg', 'back.jpg', 'label.jpg')
	expect(w.server.rows.photos.map((photo) => photo.role)).toEqual(['main', 'detail', 'detail'])

	w.server.fail('PUT', /\/original$/, 422, { code: 'invalid_image', message: 'Not an image we can read.' })
	await choose('odd.heic')
	expect(w.server.rows.photos).toHaveLength(3)
	expect(wrapper.findAll('.wdr-photos li')).toHaveLength(3)
	expect(wrapper.find('section[aria-label="Photos"] [role="status"]').text()).toBe('Not an image we can read.')
})

test('the history says who wore an item or cared for it, if it was someone else', async () => {
	const w = one()
	w.server.seed('wear-events', { items: [w.item.id], date: '2026-02-10', logged_by: 'bob', partial: true })
	w.server.seed('care-events', { items: [w.item.id], kind: w.washed.id, date: '2026-02-11', logged_by: 'bob' })
	const { wrapper } = await show(ItemView, w.server, { wardrobe: w.item.wardrobe, id: w.item.id })
	const entries = wrapper.findAll('section[aria-label="History"] li').map((entry) => entry.text().replace(/\s+/g, ' '))
	expect(entries).toContain('Feb 10, 2026 , by bob')
	expect(entries).toContain('Feb 11, 2026: Washed , by bob')
	expect(entries.filter((entry) => entry.includes('alice'))).toEqual([])
})

test('without an answer of the server the page says so', async () => {
	const w = one()
	const { wrapper } = await show(ItemView, w.server, { wardrobe: w.item.wardrobe, id: w.item.id }, () => {
		w.server.fail('GET', /^\/items\//, 0, {})
	})
	expect(wrapper.find('[role="status"]').text()).toBe('The server can\'t be reached. Check the connection and try again.')
})

test('remarks are added, changed, resolved and deleted', async () => {
	const w = one()
	const { wrapper } = await show(ItemView, w.server, { wardrobe: w.item.wardrobe, id: w.item.id })
	const conditions = () => w.server.rows.conditions

	await field(wrapper, 'What is wrong').setValue('no_longer_fits')
	await wrapper.find('#wdr-condition-new-since').setValue('2026-02-10')
	await wrapper.find('#wdr-condition-new-note').setValue('Too tight.')
	await wrapper.find('form[aria-label="New remark"]').trigger('submit')
	await flushPromises()
	expect(conditions()).toHaveLength(2)
	expect(conditions()[1]).toMatchObject({ item: w.item.id, kind: 'no_longer_fits', since: '2026-02-10', note: 'Too tight.', resolved_at: null })
	expect(wrapper.findAll('form[aria-label^="Remark "]')).toHaveLength(2)

	const first = wrapper.find('form[aria-label="Remark 1"]')
	await first.find('select').setValue('other')
	await first.find('input[type="text"]').setValue('')
	await first.findAll('input[type="date"]')[1]!.setValue('2026-02-01')
	await first.trigger('submit')
	await flushPromises()
	expect(conditions()[0]).toMatchObject({ kind: 'other', note: null, since: '2026-01-05', resolved_at: '2026-02-01' })

	const second = wrapper.find('form[aria-label="Remark 2"]')
	await second.findAll('button').find((candidate) => candidate.text() === 'Resolved today')!.trigger('click')
	await flushPromises()
	expect(conditions()[1]!.resolved_at).toBe(today())
	expect(wrapper.find('form[aria-label="Remark 2"]').findAll('button').some((candidate) => candidate.text() === 'Resolved today')).toBe(false)

	await wrapper.find('form[aria-label="Remark 1"]').findAll('button').find((candidate) => candidate.text() === 'Delete')!.trigger('click')
	await button(wrapper, 'Delete for good').trigger('click')
	await flushPromises()
	expect(conditions().map((condition) => condition.kind)).toEqual(['no_longer_fits'])
	expect(unnamed(wrapper)).toEqual([])
})

test('an item is deleted only after it was said twice', async () => {
	const w = one()
	const { wrapper, router } = await show(ItemView, w.server, { wardrobe: w.item.wardrobe, id: w.item.id })
	await button(wrapper, 'Delete').trigger('click')
	expect(w.server.rows.items).toHaveLength(1)
	expect(wrapper.text()).toContain('To keep it in the statistics, retire it instead.')
	await button(wrapper, 'Keep it').trigger('click')
	expect(wrapper.text()).not.toContain('retire it instead')
	await button(wrapper, 'Delete').trigger('click')
	await button(wrapper, 'Delete for good').trigger('click')
	await flushPromises()
	expect(w.server.rows.items).toHaveLength(0)
	expect(router.currentRoute.value.name).toBe('items')
})

test('who may only look can log care, and gets no way to change anything', async () => {
	const w = one()
	Object.assign(w.item, { state: 'wearing' })
	w.server.wardrobes[0]!.permission = 'view'
	const { wrapper } = await show(ItemView, w.server, { wardrobe: w.item.wardrobe, id: w.item.id })
	const controls = () => wrapper.findAll('button, input, select, textarea')
	expect(controls().map((control) => control.text())).toEqual(['Log care'])
	await button(wrapper, 'Log care').trigger('click')
	expect(wrapper.text()).not.toContain('back in the closet')
	await wrapper.find('form[aria-label="Log care"]').trigger('submit')
	await flushPromises()
	expect(w.server.writes).toEqual([`PUT /care-events/${w.server.rows['care-events'].at(-1)!.id}`])
	expect(wrapper.text()).toContain('A button is loose.')
	expect(wrapper.findAll('.wdr-photos img')).toHaveLength(2)
})

test('an item that doesn\'t exist for the user is said to be missing', async () => {
	const w = one()
	const { wrapper } = await show(ItemView, w.server, { wardrobe: w.item.wardrobe, id: '00000000-0000-4000-8000-00000000dead' })
	expect(wrapper.find('[role="status"]').text()).toBe('This doesn\'t exist, or is not shared with you.')
	expect(wrapper.find('h2').exists()).toBe(false)
})

test('who may only look is not told that nothing was logged, only that they logged nothing', async () => {
	const w = one()
	w.server.rows['wear-events'].length = 0
	w.server.rows['care-events'].length = 0
	const { wrapper, store } = await show(ItemView, w.server, { wardrobe: w.item.wardrobe, id: w.item.id }, () => {
		w.server.wardrobes[0]!.permission = 'view'
	})
	expect(store.canEdit(w.item.wardrobe)).toBe(false)
	const history = wrapper.find('section[aria-label="History"]').text()
	expect(history).toContain('Nothing logged by you.')
	expect(history).not.toContain('Not worn yet.')
	expect(history).not.toContain('No care recorded.')
})

test('an item that is being worn goes back in the closet with one click', async () => {
	const w = one()
	Object.assign(w.item, { state: 'wearing', state_note: 'For the trip', state_since: '2026-02-03' })
	const { wrapper } = await show(ItemView, w.server, { wardrobe: w.item.wardrobe, id: w.item.id })
	expect(wrapper.text()).toContain('Wearing')

	await button(wrapper, 'Put back in the closet').trigger('click')
	await flushPromises()

	expect(w.server.rows.items[0]).toMatchObject({ state: 'active', state_note: null, state_since: today(), brand: 'Northwind' })
	expect(wrapper.text()).toContain('In my closet (since')
	expect(wrapper.text()).not.toContain('Put back in the closet')
})

test('care is logged on the page of an item, and offers to put it back', async () => {
	const w = one()
	Object.assign(w.item, { state: 'in_care' })
	const { wrapper } = await show(ItemView, w.server, { wardrobe: w.item.wardrobe, id: w.item.id })
	await button(wrapper, 'Log care').trigger('click')
	expect(unnamed(wrapper)).toEqual([])
	expect((field(wrapper, 'Day').element as HTMLInputElement).value).toBe(today())
	expect((field(wrapper, 'Put it back in the closet').element as HTMLInputElement).checked).toBe(true)
	await wrapper.find('#wdr-care-note').setValue('With wool soap.')

	await wrapper.find('form[aria-label="Log care"]').trigger('submit')
	await flushPromises()

	expect(w.server.rows['care-events'].at(-1)).toMatchObject({ wardrobe: w.item.wardrobe, items: [w.item.id], kind: w.washed.id, date: today(), note: 'With wool soap.' })
	expect(w.server.rows.items[0]).toMatchObject({ state: 'active', state_since: today() })
	expect(wrapper.find('form[aria-label="Log care"]').exists()).toBe(false)
	expect(wrapper.find('section[aria-label="History"]').text()).toContain('With wool soap.')
})

test('care changes the state only if that is wanted', async () => {
	const w = one()
	Object.assign(w.item, { state: 'wearing' })
	const { wrapper } = await show(ItemView, w.server, { wardrobe: w.item.wardrobe, id: w.item.id })
	await button(wrapper, 'Log care').trigger('click')
	await field(wrapper, 'Put it back in the closet').setValue(false)
	await wrapper.find('form[aria-label="Log care"]').trigger('submit')
	await flushPromises()
	expect(w.server.rows['care-events']).toHaveLength(2)
	expect(w.server.rows.items[0]!.state).toBe('wearing')
})

test('care doesn\'t undo a state that was set while the form was open', async () => {
	const w = one()
	Object.assign(w.item, { state: 'wearing' })
	const { wrapper } = await show(ItemView, w.server, { wardrobe: w.item.wardrobe, id: w.item.id })
	await button(wrapper, 'Log care').trigger('click')
	expect((field(wrapper, 'Put it back in the closet').element as HTMLInputElement).checked).toBe(true)
	// Someone else, or the same person on the phone.
	Object.assign(w.server.rows.items[0]!, { state: 'retired', retired_reason: 'donated', state_note: 'To the charity shop', etag: 'newer' })

	await wrapper.find('form[aria-label="Log care"]').trigger('submit')
	await flushPromises()

	expect(w.server.rows['care-events']).toHaveLength(2)
	expect(w.server.rows.items[0]).toMatchObject({ state: 'retired', retired_reason: 'donated', state_note: 'To the charity shop' })
	expect(w.server.writes).toEqual([`PUT /care-events/${w.server.rows['care-events'].at(-1)!.id}`])
	expect(wrapper.text()).toContain('To the charity shop')
})

test('care that is refused leaves the form and the item as they are', async () => {
	const w = one()
	Object.assign(w.item, { state: 'wearing' })
	const { wrapper } = await show(ItemView, w.server, { wardrobe: w.item.wardrobe, id: w.item.id })
	await button(wrapper, 'Log care').trigger('click')
	await wrapper.find('#wdr-care-note').setValue('By hand.')
	w.server.fail('PUT', /care-events/, 422, { code: 'validation_failed', message: 'Not valid.', fields: { date: 'Must be a date.' } })
	await wrapper.find('form[aria-label="Log care"]').trigger('submit')
	await flushPromises()
	expect(wrapper.find('form[aria-label="Log care"]').text()).toContain('Must be a date.')
	expect((wrapper.find('#wdr-care-note').element as HTMLInputElement).value).toBe('By hand.')
	expect(w.server.rows.items[0]!.state).toBe('wearing')
})

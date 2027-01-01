// SPDX-FileCopyrightText: Copyright 2026  Heinz Wiesinger, Amsterdam, The Netherlands
// SPDX-License-Identifier: AGPL-3.0-or-later

import type { VueWrapper } from '@vue/test-utils'

import { flushPromises } from '@vue/test-utils'
import { afterEach, beforeEach, expect, test, vi } from 'vitest'
import ItemAdd from './ItemAdd.vue'
import { button, cleanup, field, show, unnamed, world } from '../testing/mount.ts'

const shown = vi.fn<(file: File) => string>((file) => `blob:${file.name}`)
const hidden = vi.fn()

beforeEach(() => {
	shown.mockClear()
	hidden.mockClear()
	// What a browser has and the tests' page has not.
	Object.assign(URL, { createObjectURL: shown, revokeObjectURL: hidden })
})
afterEach(cleanup)

const image = (name: string, type = 'image/jpeg') => new File([`not really ${name}`], name, { type })

/**
 * Chooses a file with one of the two inputs.
 *
 * @param wrapper the page
 * @param file the file
 * @param input which input
 */
async function choose(wrapper: VueWrapper, file: File, input = '#wdr-add-file'): Promise<void> {
	const control = wrapper.find(input)
	// Chosen files are read-only in the tests' page, and the page empties
	// the input, so both are taken over.
	Object.defineProperty(control.element, 'files', { value: [file], configurable: true })
	await control.trigger('change')
}

/**
 * @param wrapper the page
 */
async function submit(wrapper: VueWrapper): Promise<void> {
	await wrapper.find('form').trigger('submit')
	await flushPromises()
}

test('an item is added with a photo, a category and one click', async () => {
	const w = world()
	const { wrapper, router } = await show(ItemAdd, w.server)
	expect(unnamed(wrapper)).toEqual([])
	// Nothing was added yet, so there is no last category.
	expect(field(wrapper, 'Category').element.value).toBe('')
	expect(button(wrapper, 'Save').attributes('disabled')).toBeDefined()

	const file = image('shirt.jpg')
	await choose(wrapper, file)
	expect(wrapper.find('.wdr-add__photo img').attributes('src')).toBe('blob:shirt.jpg')
	expect(w.server.writes).toEqual([])
	await field(wrapper, 'Category').setValue(w.tops.id)
	expect(unnamed(wrapper)).toEqual([])
	await submit(wrapper)

	const [item] = w.server.rows.items
	const [photo] = w.server.rows.photos
	expect(item).toMatchObject({ wardrobe: w.tops.wardrobe, category: w.tops.id, name: null, brand: null, state: 'active' })
	expect(photo).toMatchObject({ item: item!.id, role: 'main', has_original: true })
	expect(w.server.writes).toEqual([`PUT /items/${item!.id}`, `PUT /photos/${photo!.id}`, `PUT /photos/${photo!.id}/original`])
	expect(w.server.uploads).toEqual([{ path: `/photos/${photo!.id}/original`, type: 'image/jpeg', size: file.size }])
	expect(router.currentRoute.value).toMatchObject({ name: 'item', params: { wardrobe: item!.wardrobe, id: item!.id } })
})

test('the category begins as the one used last in the own wardrobe, and brands are suggested', async () => {
	const w = world()
	w.server.seed('items', { category: w.tops.id, brand: 'Northwind' })
	w.server.seed('items', { category: w.shoes.id, brand: 'Harbour', state: 'retired' })
	const { wardrobe } = w.server.share({ id: 'bob', display_name: 'Bob' }, 'edit')
	const theirs = w.server.seed('categories', { wardrobe, name: 'Their hats' })
	w.server.seed('items', { wardrobe, category: theirs.id })
	const { wrapper } = await show(ItemAdd, w.server)
	expect(field(wrapper, 'Category').element.value).toBe(w.shoes.id)
	expect(wrapper.text()).not.toContain('Their hats')
	expect(wrapper.findAll('#wdr-add-brand-list option').map((option) => option.attributes('value'))).toContain('Northwind')
})

test('an item without a photo is saved, too', async () => {
	const w = world()
	const { wrapper, router } = await show(ItemAdd, w.server)
	await field(wrapper, 'Category').setValue(w.tops.id)
	await field(wrapper, 'Name').setValue('Blue shirt')
	await field(wrapper, 'Brand').setValue('Northwind')
	await submit(wrapper)
	expect(w.server.rows.items).toHaveLength(1)
	expect(w.server.rows.items[0]).toMatchObject({ name: 'Blue shirt', brand: 'Northwind' })
	expect(w.server.rows.photos).toEqual([])
	expect(router.currentRoute.value.name).toBe('item')
})

test('one after the other is added, and each is an item of its own', async () => {
	const w = world()
	const { wrapper, router } = await show(ItemAdd, w.server)
	await field(wrapper, 'Category').setValue(w.tops.id)
	await field(wrapper, 'Name').setValue('Levi\'s shirt')
	await choose(wrapper, image('first.jpg'))
	await button(wrapper, 'Save and add another').trigger('click')
	await flushPromises()

	expect(router.currentRoute.value.name).not.toBe('item')
	expect(wrapper.find('[role="status"]').text()).toBe('"Levi\'s shirt" is saved. Here is the next one.')
	expect(wrapper.find('.wdr-add__photo img').exists()).toBe(false)
	expect(hidden).toHaveBeenCalledWith('blob:first.jpg')
	expect(field(wrapper, 'Name').element.value).toBe('')
	expect(field(wrapper, 'Category').element.value).toBe(w.tops.id)
	expect(document.activeElement!.textContent!.trim()).toBe('Choose a photo')

	await choose(wrapper, image('second.jpg'))
	await submit(wrapper)
	expect(w.server.rows.items.map((item) => item.name)).toEqual(['Levi\'s shirt', null])
	expect(w.server.rows.photos.map((photo) => photo.item)).toEqual(w.server.rows.items.map((item) => item.id))
	expect(router.currentRoute.value.params.id).toBe(w.server.rows.items[1]!.id)
})

test('a photo that is refused leaves the item, and another is tried without a second item', async () => {
	const w = world()
	const { wrapper, router } = await show(ItemAdd, w.server)
	await field(wrapper, 'Category').setValue(w.tops.id)
	await choose(wrapper, image('odd.jpg'))
	w.server.fail('PUT', /\/original$/, 422, { code: 'invalid_image', message: 'Not an image we can read.' })
	await submit(wrapper)

	expect(w.server.rows.items).toHaveLength(1)
	expect(w.server.rows.photos).toEqual([])
	expect(wrapper.find('.wdr-add__photo [role="alert"]').text()).toBe('The item is saved, but its photo is not: Not an image we can read. You can save again, or choose another photo.')
	expect(router.currentRoute.value.name).not.toBe('item')
	// It is there, so leaving is no longer a way to cancel it.
	const made = w.server.rows.items[0]!
	expect(button(wrapper, 'Go on without a photo').attributes('href')).toContain(made.id)
	expect(wrapper.text()).not.toContain('Cancel')

	// The photo that came and went has changed the item on the server.
	Object.assign(made, { etag: 'touched' })
	await choose(wrapper, image('good.jpg'))
	expect(wrapper.find('.wdr-add__photo [role="alert"]').text()).toBe('')
	await field(wrapper, 'Name').setValue('Blue shirt')
	await submit(wrapper)
	expect(w.server.rows.items).toHaveLength(1)
	expect(w.server.rows.items[0]).toMatchObject({ id: made.id, name: 'Blue shirt', category: w.tops.id })
	expect(w.server.rows.photos).toHaveLength(1)
	expect(w.server.rows.photos[0]).toMatchObject({ item: made.id, role: 'main', has_original: true })
	expect(router.currentRoute.value.params.id).toBe(made.id)
})

test('the same photo is sent again after the connection was gone, or left out', async () => {
	const w = world()
	const { wrapper, router } = await show(ItemAdd, w.server)
	await field(wrapper, 'Category').setValue(w.tops.id)
	await choose(wrapper, image('shirt.jpg'))
	w.server.fail('PUT', /\/original$/, 0, {})
	await submit(wrapper)
	expect(wrapper.find('.wdr-add__photo [role="alert"]').text()).toContain('The server can\'t be reached.')
	w.server.fail('PUT', /\/original$/, 413, { code: 'image_too_large', message: '' })
	await submit(wrapper)
	expect(wrapper.find('.wdr-add__photo [role="alert"]').text()).toContain('An image is too large.')
	expect(wrapper.find('.wdr-add__photo img').exists()).toBe(true)

	await button(wrapper, 'Remove the photo').trigger('click')
	await submit(wrapper)
	expect(w.server.rows.items).toHaveLength(1)
	expect(w.server.rows.photos).toEqual([])
	expect(router.currentRoute.value.name).toBe('item')
})

test('an item whose answer got lost is not made twice', async () => {
	const w = world()
	const { wrapper, router } = await show(ItemAdd, w.server)
	await field(wrapper, 'Category').setValue(w.tops.id)
	const request = w.server.request.bind(w.server)
	const lost = vi.spyOn(w.server, 'request').mockImplementation(async (method, path, options) => {
		const answer = await request(method, path, options)
		return method === 'PUT' ? { status: 0, data: null } : answer
	})
	await submit(wrapper)
	expect(wrapper.find('.wdr-form [role="alert"]').text()).toContain('The server can\'t be reached.')
	lost.mockRestore()
	await field(wrapper, 'Name').setValue('Blue shirt')
	await submit(wrapper)
	expect(w.server.rows.items).toHaveLength(1)
	expect(w.server.rows.items[0]!.name).toBe('Blue shirt')
	expect(router.currentRoute.value.name).toBe('item')
})

test('what the server refuses of the item is said next to the field, and no photo is sent', async () => {
	const w = world()
	const { wrapper } = await show(ItemAdd, w.server)
	await field(wrapper, 'Category').setValue(w.tops.id)
	await choose(wrapper, image('shirt.jpg'))
	w.server.fail('PUT', /^\/items\//, 422, { code: 'validation_failed', message: '', fields: { name: 'Too long.' } })
	await submit(wrapper)
	expect(wrapper.text()).toContain('Too long.')
	expect(field(wrapper, 'Name').attributes('aria-invalid')).toBe('true')
	expect(w.server.writes).toEqual([])
	expect(button(wrapper, 'Cancel').attributes('href')).toBe('/items')
})

test('a photo is dropped anywhere on the page, or taken with the camera', async () => {
	const w = world()
	const { wrapper } = await show(ItemAdd, w.server)
	const page = wrapper.find('.wdr-page')
	await page.trigger('dragover')
	expect(wrapper.find('.wdr-add__photo--over').exists()).toBe(true)
	await page.trigger('drop', { dataTransfer: { files: [image('dropped.webp', 'image/webp')] } })
	expect(wrapper.find('.wdr-add__photo--over').exists()).toBe(false)
	expect(wrapper.find('.wdr-add__photo img').attributes('src')).toBe('blob:dropped.webp')

	expect(wrapper.find('#wdr-add-camera').attributes('capture')).toBe('environment')
	await choose(wrapper, image('taken.jpg'), '#wdr-add-camera')
	expect(wrapper.find('.wdr-add__photo img').attributes('src')).toBe('blob:taken.jpg')
	expect(hidden).toHaveBeenCalledWith('blob:dropped.webp')

	// What the server can't read is refused at once, and the photo stays.
	await page.trigger('drop', { dataTransfer: { files: [image('list.pdf', 'application/pdf')] } })
	expect(wrapper.find('.wdr-add__photo [role="alert"]').text()).toBe('Only JPEG, PNG and WebP images can be added.')
	expect(wrapper.find('.wdr-add__photo img').attributes('src')).toBe('blob:taken.jpg')
})

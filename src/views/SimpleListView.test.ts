// SPDX-FileCopyrightText: Copyright 2026  Heinz Wiesinger, Amsterdam, The Netherlands
// SPDX-License-Identifier: AGPL-3.0-or-later

import { flushPromises } from '@vue/test-utils'
import { afterEach, expect, test } from 'vitest'
import SimpleListView from './SimpleListView.vue'
import { button, cleanup, show, unnamed, world } from '../testing/mount.ts'

afterEach(cleanup)

test('kinds of care are added, renamed and deleted', async () => {
	const w = world()
	w.server.seed('care-kinds', { name: 'Aired' })
	const { wrapper, store } = await show(SimpleListView, w.server, { kind: 'care-kinds' })
	expect(wrapper.find('h2').text()).toBe('Kinds of care')
	const forms = () => wrapper.findAll('ul form')
	expect(forms().map((form) => form.attributes('aria-label'))).toEqual(['Washed', 'Aired'])
	expect(unnamed(wrapper)).toEqual([])

	await wrapper.find('#wdr-care-kinds-new').setValue('Dry')
	await wrapper.find('form[aria-label="Add"]').trigger('submit')
	await flushPromises()
	expect(w.server.rows['care-kinds'].map((kind) => kind.name)).toEqual(['Washed', 'Aired', 'Dry'])
	expect(wrapper.find('[role="status"]').text()).toBe('Added.')
	expect((wrapper.find('#wdr-care-kinds-new').element as HTMLInputElement).value).toBe('')
	// The other views have it at once.
	expect(store.careKinds.map((kind) => kind.name)).toContain('Dry')

	await forms()[2]!.find('input[type="text"]').setValue('Dried')
	await forms()[2]!.trigger('submit')
	await flushPromises()
	expect(w.server.rows['care-kinds'].find((kind) => kind.name === 'Dried')).toMatchObject({ position: 2 })
	// They keep their order; there is no number to type for it.
	expect(forms().map((form) => form.attributes('aria-label'))).toEqual(['Washed', 'Aired', 'Dried'])
	expect(wrapper.find('ul input[type="number"]').exists()).toBe(false)

	w.server.fail('DELETE', /^\/care-kinds\//, 409, { code: 'in_use', message: '', count: 2 })
	await button(wrapper, 'Delete Aired').trigger('click')
	await button(wrapper, 'Delete for good').trigger('click')
	await flushPromises()
	expect(wrapper.find('[role="status"]').text()).toBe('This is still in use (2 times) and can\'t be deleted.')
	await button(wrapper, 'Delete Aired').trigger('click')
	await button(wrapper, 'Delete for good').trigger('click')
	await flushPromises()
	expect(w.server.rows['care-kinds'].map((kind) => kind.name)).toEqual(['Washed', 'Dried'])
	expect(wrapper.find('[role="status"]').text()).toBe('Deleted.')
})

test('a storage place has a note and can be inside another', async () => {
	const w = world()
	const { wrapper } = await show(SimpleListView, w.server, { kind: 'storage-places' })
	const shelf = wrapper.find('form[aria-label="Shelf"]')
	expect((shelf.find('select').element as HTMLSelectElement).value).toBe(w.hall.id)
	// Not inside itself.
	expect(shelf.findAll('option').map((option) => option.text())).toEqual(['Nothing', 'Hall'])
	expect(shelf.find('input[type="number"]').exists()).toBe(false)
	// The first option: inside nothing.
	const select = shelf.find('select')
	;(select.element as HTMLSelectElement).selectedIndex = 0
	await select.trigger('change')
	await shelf.findAll('input[type="text"]')[1]!.setValue('The top one.')
	await shelf.trigger('submit')
	await flushPromises()
	expect(w.server.rows['storage-places'].find((place) => place.id === w.shelf.id)).toMatchObject({ parent: null, note: 'The top one.' })
	expect(unnamed(wrapper)).toEqual([])
})

test('a kind of care says whether it starts the count of wears anew', async () => {
	const w = world()
	const { wrapper } = await show(SimpleListView, w.server, { kind: 'care-kinds' })
	const washed = wrapper.find('form[aria-label="Washed"]')
	const resets = washed.find('input[type="checkbox"]')
	expect((resets.element as HTMLInputElement).checked).toBe(true)
	await resets.setValue(false)
	await washed.trigger('submit')
	await flushPromises()
	expect(w.server.rows['care-kinds'][0]).toMatchObject({ name: 'Washed', resets_wear_counter: false })
	expect(unnamed(wrapper)).toEqual([])
})

test('who may only look sees the lists without a way to change them', async () => {
	const w = world()
	w.server.wardrobes[0]!.permission = 'view'
	const { wrapper } = await show(SimpleListView, w.server, { kind: 'care-kinds' })
	expect(wrapper.findAll('button')).toEqual([])
	expect(wrapper.findAll('input').every((input) => input.attributes('disabled') !== undefined)).toBe(true)
})

test('what the server refuses is said, and what was typed stays', async () => {
	const w = world()
	const { wrapper } = await show(SimpleListView, w.server, { kind: 'care-kinds' })
	const row = wrapper.findAll('ul form')[0]!
	const name = row.find('input[type="text"]')
	await name.setValue('A name that is too long')
	w.server.fail('PUT', /^\/care-kinds\//, 422, { code: 'validation_failed', message: '', fields: { name: 'At most 10 characters.' } })
	await row.trigger('submit')
	await flushPromises()
	expect(wrapper.find('[role="status"]').text()).toBe('Some values are not valid. At most 10 characters.')
	expect((name.element as HTMLInputElement).value).toBe('A name that is too long')
})

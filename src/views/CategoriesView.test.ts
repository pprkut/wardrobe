// SPDX-FileCopyrightText: Copyright 2026  Heinz Wiesinger, Amsterdam, The Netherlands
// SPDX-License-Identifier: AGPL-3.0-or-later

import { flushPromises } from '@vue/test-utils'
import { afterEach, expect, test } from 'vitest'
import CategoriesView from './CategoriesView.vue'
import { button, cleanup, field, show, unnamed, world } from '../testing/mount.ts'

afterEach(cleanup)

test('the categories are a tree, and each can be changed', async () => {
	const w = world()
	const { wrapper } = await show(CategoriesView, w.server)
	const entries = wrapper.findAll('.wdr-tree__entry')
	expect(entries.map((entry) => [entry.text(), entry.attributes('style')])).toEqual([
		['Clothing', 'padding-inline-start: 0px;'],
		['Tops', 'padding-inline-start: 24px;'],
		['Shoes', 'padding-inline-start: 0px;'],
	])
	expect(wrapper.find('form').exists()).toBe(false)

	await button(wrapper, 'Clothing › Tops').trigger('click')
	expect(button(wrapper, 'Clothing › Tops').attributes('aria-pressed')).toBe('true')
	expect(field(wrapper, 'Name').element.value).toBe('Tops')
	expect(field(wrapper, 'Below').element.value).toBe(w.clothing.id)
	expect(field(wrapper, 'Where it is worn').element.value).toBe('top')
	expect(field(wrapper, 'Wears before care is due').element.value).toBe('2')
	expect(field(wrapper, 'Icon (its name)').element.value).toBe('tshirt-crew')
	// A category can't be put below itself.
	expect(field(wrapper, 'Below').findAll('option').map((option) => option.text())).toEqual(['Nothing: at the top', 'Clothing', 'Shoes'])
	expect(wrapper.text()).toContain('From the categories above: Fit')
	expect(unnamed(wrapper)).toEqual([])

	await field(wrapper, 'Name').setValue('Shirts')
	await field(wrapper, 'Below').setValue(w.shoes.id)
	await field(wrapper, 'Position').setValue('7')
	await field(wrapper, 'Usual layer').setValue(w.outer.id)
	await field(wrapper, 'Where it is worn').setValue('whole')
	await field(wrapper, 'Wears before care is due').setValue('')
	await field(wrapper, 'Icon (its name)').setValue('')
	await wrapper.find('form').trigger('submit')
	await flushPromises()
	expect(w.server.rows.categories.find((category) => category.id === w.tops.id)).toMatchObject({
		name: 'Shirts',
		parent: w.shoes.id,
		position: 7,
		default_layer: w.outer.id,
		body_zone: 'whole',
		wears_before_care: null,
		icon: null,
	})
	expect(wrapper.find('[role="status"]').text()).toBe('Saved.')
	expect(wrapper.findAll('.wdr-tree__entry').map((entry) => entry.text())).toEqual(['Clothing', 'Shoes', 'Shirts'])
})

test('a category is made, and deleted unless it is in use', async () => {
	const w = world()
	const { wrapper } = await show(CategoriesView, w.server)
	await button(wrapper, 'New category').trigger('click')
	expect(wrapper.find('h3').text()).toBe('New category')
	// Attributes belong to a category that exists.
	expect(wrapper.find('section[aria-label="Attributes"]').exists()).toBe(false)
	await field(wrapper, 'Name').setValue('Bags')
	await wrapper.find('form').trigger('submit')
	await flushPromises()
	const bags = w.server.rows.categories.find((category) => category.name === 'Bags')!
	expect(bags).toMatchObject({ parent: null, wardrobe: w.tops.wardrobe })
	expect(w.server.writes).toEqual([`PUT /categories/${bags.id}`])
	// It is the one in the form now, ready for its attributes.
	expect(wrapper.find('h3').text()).toBe('Bags')
	expect(wrapper.find('section[aria-label="Attributes"]').exists()).toBe(true)

	w.server.fail('DELETE', /^\/categories\//, 409, { code: 'in_use', message: '', count: 3 })
	await button(wrapper, 'Delete category').trigger('click')
	await flushPromises()
	expect(wrapper.find('[role="status"]').text()).toBe('This is still in use (3 times) and can\'t be deleted.')
	expect(w.server.rows.categories).toHaveLength(4)

	await button(wrapper, 'Delete category').trigger('click')
	await flushPromises()
	expect(w.server.rows.categories.map((category) => category.name)).toEqual(['Clothing', 'Tops', 'Shoes'])
	expect(wrapper.find('form').exists()).toBe(false)
})

test('attributes of every type are defined, changed and deleted', async () => {
	const w = world()
	const { wrapper } = await show(CategoriesView, w.server)
	await button(wrapper, 'Shoes').trigger('click')
	const fresh = () => wrapper.find('form[aria-label="New attribute"]')
	const within = (label: string) => fresh().find(`[id="${fresh().findAll('label').find((candidate) => candidate.text() === label)!.attributes('for')}"]`)

	await within('Label').setValue('Sole')
	await within('Key').setValue('sole')
	await within('Kind of value').setValue('choice')
	await button(wrapper, 'Add an option').trigger('click')
	await button(wrapper, 'Add an option').trigger('click')
	await button(wrapper, 'Add an option').trigger('click')
	await within('Option 1').setValue('Leather')
	await fresh().find('[id$="option-value-0"]').setValue('leather')
	await within('Option 2').setValue('Rubber')
	await fresh().find('[id$="option-value-1"]').setValue('rubber')
	await button(wrapper, 'Remove option 3').trigger('click')
	expect(unnamed(wrapper)).toEqual([])
	await fresh().trigger('submit')
	await flushPromises()
	const sole = w.server.rows.attributes.find((attribute) => attribute.key === 'sole')!
	expect(sole).toMatchObject({
		category: w.shoes.id,
		label: 'Sole',
		type: 'choice',
		unit: null,
		options: [{ value: 'leather', label: 'Leather' }, { value: 'rubber', label: 'Rubber' }],
	})
	// The form is ready for the next one.
	expect((within('Label').element as HTMLInputElement).value).toBe('')

	await within('Label').setValue('Heel')
	await within('Key').setValue('heel')
	await within('Kind of value').setValue('measurement')
	expect((within('Unit').element as HTMLSelectElement).value).toBe('cm')
	await within('Unit').setValue('mm')
	await fresh().trigger('submit')
	await flushPromises()
	expect(w.server.rows.attributes.find((attribute) => attribute.key === 'heel')).toMatchObject({ type: 'measurement', unit: 'mm', options: null })

	// What is stored can be changed, but for its key and its type.
	const stored = wrapper.find('form[aria-label="Sole"]')
	expect(stored.find('[id$="-key"]').attributes('readonly')).toBeDefined()
	expect(stored.find('[id$="-type"]').attributes('disabled')).toBeDefined()
	await stored.find('[id$="-label"]').setValue('Sole material')
	await stored.find('[id$="option-label-1"]').setValue('Natural rubber')
	await stored.find('[id$="-position"]').setValue('4')
	await stored.trigger('submit')
	await flushPromises()
	expect(w.server.rows.attributes.find((attribute) => attribute.key === 'sole')).toMatchObject({
		label: 'Sole material',
		position: 4,
		options: [{ value: 'leather', label: 'Leather' }, { value: 'rubber', label: 'Natural rubber' }],
	})

	await button(wrapper, 'Delete Heel').trigger('click')
	await flushPromises()
	expect(w.server.rows.attributes.some((attribute) => attribute.key === 'heel')).toBe(false)

	w.server.fail('PUT', /^\/attributes\//, 422, { code: 'validation_failed', message: '', fields: { key: 'Taken.' } })
	await within('Label').setValue('Sole again')
	await within('Key').setValue('sole')
	await fresh().trigger('submit')
	await flushPromises()
	expect(fresh().text()).toContain('Taken.')
	// What was typed is still there to correct.
	expect((within('Label').element as HTMLInputElement).value).toBe('Sole again')
})

test('trying again doesn\'t overwrite what someone else changed', async () => {
	const w = world()
	const { wrapper } = await show(CategoriesView, w.server)
	await button(wrapper, 'Clothing › Tops').trigger('click')
	await flushPromises()
	// The form may be far below the tree: that is where the user is now.
	expect(document.activeElement?.textContent?.trim()).toBe('Tops')
	w.server.rows.categories = w.server.rows.categories.map((category) => (category.id === w.tops.id ? { ...category, name: 'Theirs', etag: 'ffff' } : category))
	await field(wrapper, 'Name').setValue('Mine')
	for (let i = 0; i < 2; i++) {
		await wrapper.find('form').trigger('submit')
		await flushPromises()
		expect(wrapper.find('[role="status"]').text()).toContain('Someone else changed this')
		expect(field(wrapper, 'Name').element.value).toBe('Mine')
	}
	expect(w.server.rows.categories.find((category) => category.id === w.tops.id)!.name).toBe('Theirs')
})

test('what is wrong with an attribute is said in its own form', async () => {
	const w = world()
	const { wrapper } = await show(CategoriesView, w.server)
	await button(wrapper, 'Clothing').trigger('click')
	await wrapper.find('form[aria-label="Fit"] [id$="-label"]').setValue('Another label')
	w.server.fail('PUT', /^\/attributes\//, 422, { code: 'validation_failed', message: '', fields: { label: 'No.' } })
	await wrapper.find('section[aria-label="Attributes"] li form').trigger('submit')
	await flushPromises()
	expect(wrapper.find('section[aria-label="Attributes"] li form').text()).toContain('No.')
	expect(wrapper.find('form[aria-label="New attribute"]').text()).not.toContain('No.')
	expect((wrapper.find('section[aria-label="Attributes"] li [id$="-label"]').element as HTMLInputElement).value).toBe('Another label')
})

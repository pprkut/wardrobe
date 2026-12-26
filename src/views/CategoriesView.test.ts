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
	expect(entries.map((entry) => [entry.find('button').text(), entry.attributes('style')])).toEqual([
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
	expect(field(wrapper, 'Usual wears before care').element.value).toBe('2')
	expect(field(wrapper, 'Icon (its name)').element.value).toBe('tshirt-crew')
	// A category can't be put below itself.
	expect(field(wrapper, 'Below').findAll('option').map((option) => option.text())).toEqual(['Nothing: at the top', 'Clothing', 'Shoes'])
	expect(wrapper.text()).toContain('From the categories above: Fit')
	expect(unnamed(wrapper)).toEqual([])

	await field(wrapper, 'Name').setValue('Shirts')
	await field(wrapper, 'Below').setValue(w.shoes.id)
	await field(wrapper, 'Where it is worn').setValue('whole')
	await field(wrapper, 'Usual wears before care').setValue('')
	await field(wrapper, 'Icon (its name)').setValue('')
	await wrapper.find('form').trigger('submit')
	await flushPromises()
	expect(w.server.rows.categories.find((category) => category.id === w.tops.id)).toMatchObject({
		name: 'Shirts',
		parent: w.shoes.id,
		default_layer: null,
		body_zone: 'whole',
		wears_before_care: null,
		icon: null,
	})
	expect(wrapper.find('[role="status"]').text()).toBe('Saved.')
	expect(wrapper.findAll('[data-category] button').map((entry) => entry.text())).toEqual(['Clothing', 'Shoes', 'Shirts'])
})

test('a category is made, and deleted unless it is in use', async () => {
	const w = world()
	const { wrapper } = await show(CategoriesView, w.server)
	await button(wrapper, 'New category').trigger('click')
	expect(wrapper.find('h3').text()).toBe('New category')
	// Attributes belong to a category that exists.
	expect(wrapper.find('section[aria-label="Attributes"]').exists()).toBe(false)
	await field(wrapper, 'Name').setValue('Bags')
	await field(wrapper, 'Below').setValue(w.clothing.id)
	await wrapper.find('form').trigger('submit')
	await flushPromises()
	const bags = w.server.rows.categories.find((category) => category.name === 'Bags')!
	expect(bags).toMatchObject({ parent: w.clothing.id, wardrobe: w.tops.wardrobe, default_layer: w.main.id })
	expect(w.server.writes).toEqual([`PUT /categories/${bags.id}`])
	// It is the one in the form now, ready for its attributes.
	expect(wrapper.find('h3').text()).toBe('Bags')
	expect(wrapper.find('section[aria-label="Attributes"]').exists()).toBe(true)

	w.server.fail('DELETE', /^\/categories\//, 409, { code: 'in_use', message: '', count: 3 })
	await button(wrapper, 'Delete category').trigger('click')
	await button(wrapper, 'Delete for good').trigger('click')
	await flushPromises()
	expect(wrapper.find('[role="status"]').text()).toBe('This is still in use (3 times) and can\'t be deleted.')
	expect(w.server.rows.categories).toHaveLength(4)

	await button(wrapper, 'Delete category').trigger('click')
	await button(wrapper, 'Delete for good').trigger('click')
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
	await stored.trigger('submit')
	await flushPromises()
	expect(w.server.rows.attributes.find((attribute) => attribute.key === 'sole')).toMatchObject({
		label: 'Sole material',
		options: [{ value: 'leather', label: 'Leather' }, { value: 'rubber', label: 'Natural rubber' }],
	})

	await button(wrapper, 'Delete Heel').trigger('click')
	await button(wrapper, 'Delete for good').trigger('click')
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

test('a category is dragged next to another one or into it', async () => {
	const w = world()
	const { wrapper } = await show(CategoriesView, w.server)
	const names = () => wrapper.findAll('.wdr-tree__entry').map((entry) => `${entry.attributes('style')!.replace(/\D/g, '')} ${entry.find('button').text()}`)
	const entry = (name: string) => wrapper.findAll('.wdr-tree__entry').find((candidate) => candidate.find('button').text() === name)!
	let line = ''
	const drag = async (what: string, onto: string, part: number, x = 50, wait = true) => {
		const target = entry(onto)
		target.element.getBoundingClientRect = () => ({ top: 100, left: 0, height: 40 }) as DOMRect
		document.elementFromPoint = () => target.find('button').element
		await entry(what).find('button').trigger('pointerdown', { clientX: 50, clientY: 0, button: 0 })
		await target.trigger('pointermove', { clientX: x, clientY: 100 + 40 * part })
		line = (target.element as HTMLElement).style.getPropertyValue('--wdr-line-start')
		const mark = target.classes().find((name) => /--(before|inside|after)$/.test(name))
		await target.trigger('pointerup')
		if (wait) {
			await flushPromises()
		}
		return mark
	}
	expect(names()).toEqual(['0 Clothing', '24 Tops', '0 Shoes'])

	expect(await drag('Shoes', 'Clothing', 0.1)).toBe('wdr-tree__entry--before')
	expect(names()).toEqual(['0 Shoes', '0 Clothing', '24 Tops'])
	expect(wrapper.find('[role="status"]').text()).toBe('Moved.')
	expect(await drag('Shoes', 'Tops', 0.9)).toBe('wdr-tree__entry--after')
	expect(line).toBe('24px')
	expect(names()).toEqual(['0 Clothing', '24 Tops', '24 Shoes'])
	expect(await drag('Shoes', 'Tops', 0.5)).toBe('wdr-tree__entry--inside')
	expect(names()).toEqual(['0 Clothing', '24 Tops', '48 Shoes'])

	// It is shown at once, and a second move doesn't wait for the first.
	await drag('Shoes', 'Shoes', 0.9, 10, false)
	expect(line).toBe('0px')
	expect(names()).toEqual(['0 Clothing', '24 Tops', '0 Shoes'])
	await drag('Tops', 'Shoes', 0.9, 50, false)
	expect(names()).toEqual(['0 Clothing', '0 Shoes', '0 Tops'])
	await flushPromises()
	expect(names()).toEqual(['0 Clothing', '0 Shoes', '0 Tops'])
	expect(w.server.rows.categories.map((category) => [category.name, category.parent, category.position]).sort((a, b) => Number(a[2]) - Number(b[2]))).toEqual([['Clothing', null, 0], ['Shoes', null, 1], ['Tops', null, 2]])
	await drag('Shoes', 'Clothing', 0.5)

	// Not into itself: nothing is marked, and nothing written.
	const writes = w.server.writes.length
	expect(await drag('Clothing', 'Shoes', 0.5)).toBeUndefined()
	expect(w.server.writes).toHaveLength(writes)
})

test('a press is no drag, and Escape ends one', async () => {
	const w = world()
	const { wrapper } = await show(CategoriesView, w.server)
	const [clothing, , shoes] = wrapper.findAll('.wdr-tree__entry')
	document.elementFromPoint = () => clothing!.element
	clothing!.element.getBoundingClientRect = () => ({ top: 0, height: 40 }) as DOMRect
	await shoes!.trigger('pointerdown', { clientX: 50, clientY: 90, button: 0 })
	await shoes!.trigger('pointermove', { clientX: 51, clientY: 91 })
	await shoes!.trigger('pointerup')
	expect(shoes!.classes()).not.toContain('wdr-tree__entry--dragged')

	await shoes!.trigger('pointerdown', { clientX: 50, clientY: 90, button: 0 })
	await shoes!.trigger('pointermove', { clientX: 50, clientY: 4 })
	expect(shoes!.classes()).toContain('wdr-tree__entry--dragged')
	await shoes!.trigger('keydown', { key: 'Escape' })
	await shoes!.trigger('pointerup')

	// A finger scrolls, but on the handle.
	await shoes!.trigger('pointerdown', { clientX: 50, clientY: 90, button: 0, pointerType: 'touch' })
	await shoes!.trigger('pointermove', { clientX: 50, clientY: 4 })
	expect(shoes!.classes()).not.toContain('wdr-tree__entry--dragged')
	await shoes!.trigger('pointerup')
	await flushPromises()
	expect(w.server.writes).toEqual([])
})

test('Alt and the arrow keys move a category too, and what is typed in its form stays', async () => {
	const w = world()
	const { wrapper } = await show(CategoriesView, w.server)
	await button(wrapper, 'Shoes').trigger('click')
	await field(wrapper, 'Name').setValue('Footwear')
	const press = (key: string) => button(wrapper, 'Shoes').trigger('keydown', { key, altKey: true })
	expect(button(wrapper, 'Shoes').attributes('aria-keyshortcuts')).toBe('Alt+ArrowUp Alt+ArrowDown')
	await press('ArrowDown')
	await flushPromises()
	expect(w.server.writes).toEqual([])
	await press('ArrowUp')
	await flushPromises()
	expect(document.activeElement).toBe(button(wrapper, 'Shoes').element)
	expect(wrapper.findAll('[data-category] button').map((entry) => entry.text())).toEqual(['Shoes', 'Clothing', 'Tops'])
	expect(field(wrapper, 'Name').element.value).toBe('Footwear')

	// The own move is no change of someone else.
	await wrapper.find('form').trigger('submit')
	await flushPromises()
	expect(wrapper.find('[role="status"]').text()).toBe('Saved.')
	expect(wrapper.findAll('[data-category] button').map((entry) => entry.text())).toEqual(['Footwear', 'Clothing', 'Tops'])
})

test('a move that fails says so', async () => {
	const w = world()
	const { wrapper } = await show(CategoriesView, w.server)
	await button(wrapper, 'Shoes').trigger('click')
	w.server.fail('PUT', /^\/categories\//, 0, {})
	await button(wrapper, 'Shoes').trigger('keydown', { key: 'ArrowUp', altKey: true })
	await flushPromises()
	expect(wrapper.find('[role="status"]').text()).toBe('The server can\'t be reached. Check the connection and try again.')
	expect(wrapper.findAll('[data-category] button').map((entry) => entry.text())).toEqual(['Clothing', 'Tops', 'Shoes'])
})

test('attributes are ordered by dragging, and what is typed stays', async () => {
	const w = world()
	const { wrapper } = await show(CategoriesView, w.server)
	await button(wrapper, 'Clothing › Tops').trigger('click')
	const rows = () => wrapper.findAll('[data-attribute]')
	const names = () => rows().map((row) => row.find('form').attributes('aria-label'))
	const stored = () => w.server.rows.attributes.filter((attribute) => attribute.category === w.tops.id)
		.sort((a, b) => Number(a.position) - Number(b.position)).map((attribute) => attribute.label)
	expect(names()).toEqual(['Sleeve length', 'Lined', 'Care symbols', 'Model', 'Made on', 'Pockets'])
	expect(wrapper.find('[id$="-position"]').exists()).toBe(false)
	expect(unnamed(wrapper)).toEqual([])
	await wrapper.find('form[aria-label="Lined"] [id$="-label"]').setValue('With lining')

	const drag = async (from: number, grip: string, onto: number, part: number) => {
		const target = rows()[onto]!
		target.element.getBoundingClientRect = () => ({ top: 200, left: 0, height: 100 }) as DOMRect
		document.elementFromPoint = () => target.element
		await rows()[from]!.find(grip).trigger('pointerdown', { clientX: 10, clientY: 0, button: 0 })
		await target.trigger('pointermove', { clientX: 10, clientY: 200 + 100 * part })
		const mark = target.classes().find((name) => /--(before|inside|after)$/.test(name))
		await target.trigger('pointerup')
		await flushPromises()
		return mark
	}
	// The fields are for typing, and only the handle drags.
	expect(await drag(1, 'input', 0, 0.2)).toBeUndefined()
	expect(w.server.writes).toEqual([])
	expect(await drag(1, '.wdr-tree__handle', 0, 0.4)).toBe('wdr-tree__entry--before')
	expect(wrapper.find('[role="status"]').text()).toBe('Moved.')
	expect(stored()).toEqual(['Lined', 'Sleeve length', 'Care symbols', 'Model', 'Made on', 'Pockets'])
	expect(await drag(1, '.wdr-tree__handle', 5, 0.6)).toBe('wdr-tree__entry--after')
	expect(stored()).toEqual(['Lined', 'Care symbols', 'Model', 'Made on', 'Pockets', 'Sleeve length'])
	await button(wrapper, 'Move Sleeve length').trigger('keydown', { key: 'ArrowUp', altKey: true })
	await flushPromises()
	expect(stored()).toEqual(['Lined', 'Care symbols', 'Model', 'Made on', 'Sleeve length', 'Pockets'])
	expect(document.activeElement).toBe(button(wrapper, 'Move Sleeve length').element)

	// What was typed before is still there, and is no change of someone else.
	const lined = rows()[0]!.find('form')
	expect((lined.find('[id$="-label"]').element as HTMLInputElement).value).toBe('With lining')
	await lined.trigger('submit')
	await flushPromises()
	expect(wrapper.find('[role="status"]').text()).toBe('Saved.')
	expect(stored()).toEqual(['With lining', 'Care symbols', 'Model', 'Made on', 'Sleeve length', 'Pockets'])
})

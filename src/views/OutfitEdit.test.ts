// SPDX-FileCopyrightText: Copyright 2026  Heinz Wiesinger, Amsterdam, The Netherlands
// SPDX-License-Identifier: AGPL-3.0-or-later

import type { VueWrapper } from '@vue/test-utils'

import { flushPromises } from '@vue/test-utils'
import { afterEach, expect, test } from 'vitest'
import OutfitEdit from './OutfitEdit.vue'
import { OWN } from '../testing/FakeServer.ts'
import { button, cleanup, dressed, field, show, unnamed } from '../testing/mount.ts'

afterEach(cleanup)

/**
 * What is in each layer, as it is shown.
 *
 * @param wrapper the editor
 */
function levels(wrapper: VueWrapper): string[] {
	return wrapper.findAll('.wdr-levels section').map((level) => `${level.attributes('aria-label')}: ${level.findAll('.wdr-levels__name').map((name) => name.text()).join(', ')}`)
}

/**
 * Drags a piece.
 *
 * @param wrapper the editor
 * @param name the piece
 * @param onto what a drag finds the target by
 * @param part how far down the target
 * @return the class that marks where it lands
 */
async function drag(wrapper: VueWrapper, name: string, onto: string, part = 0.5): Promise<string | undefined> {
	const target = wrapper.find(`[data-piece="${onto}"]`)
	target.element.getBoundingClientRect = () => ({ top: 200, left: 0, height: 40 }) as DOMRect
	document.elementFromPoint = () => target.element
	await button(wrapper, `Move ${name}`).trigger('pointerdown', { clientX: 10, clientY: 0, button: 0 })
	await target.trigger('pointermove', { clientX: 10, clientY: 200 + 40 * part })
	const mark = target.classes().find((candidate) => /--(before|inside|after)$/.test(candidate))
	await target.trigger('pointerup')
	await flushPromises()
	return mark?.replace('wdr-tree__entry--', '')
}

const UUID = /^[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/

test('a new outfit is put together from items, a combo and a slot, and stored as it was made', async () => {
	const w = dressed()
	const { wrapper, router } = await show(OutfitEdit, w.server)
	expect(wrapper.find('h2').text()).toBe('New outfit')
	expect(unnamed(wrapper)).toEqual([])

	await field(wrapper, 'Name').setValue(' Sunday ')
	await field(wrapper, 'Tags, separated by commas').setValue('slow, slow , home')
	await field(wrapper, 'Note').setValue('Nothing planned.')
	expect(button(wrapper, 'Add item').attributes('disabled')).toBeDefined()
	await field(wrapper, 'Item to add').setValue(`${OWN}/${w.other.id}`)
	await button(wrapper, 'Add item').trigger('click')
	// What is in it can't be added again.
	expect(field(wrapper, 'Item to add').findAll('option').map((option) => option.text())).toEqual(['Choose\u00a0…', 'Grey trousers', 'Rain jacket', 'Striped shirt', 'Walking boots'])
	await field(wrapper, 'Combo to add').setValue(`${OWN}/${w.block.id}`)
	await button(wrapper, 'Add combo').trigger('click')
	expect(field(wrapper, 'Category of an open slot').findAll('option').map((option) => option.text())).toContain('Shoes › Boots')
	await field(wrapper, 'Category of an open slot').setValue(w.shoes.id)
	await button(wrapper, 'Add slot').trigger('click')
	// Where things like them go, and a combo with the layers it has.
	expect(levels(wrapper)).toEqual(['Layer 1: Plain shirt', 'Combos that keep their own layers: Rainy basics', 'In no layer: Any of: Shoes'])
	expect(unnamed(wrapper)).toEqual([])

	// The slot into the layer of the shirt, before it, and the combo as a
	// whole into a new layer over both.
	const members = () => wrapper.findAll('li[data-piece]').map((row) => row.attributes('data-piece')!)
	expect(await drag(wrapper, 'Any of: Shoes', members()[0]!, 0.2)).toBe('before')
	expect(await drag(wrapper, 'Rainy basics', 'new:1')).toBe('inside')
	expect(levels(wrapper)).toEqual(['Layer 1: Any of: Shoes, Plain shirt', 'Layer 2: Rainy basics'])
	expect(wrapper.find('[role="status"].wdr-hidden').text()).toBe('Rainy basics: Layer 2, 1 of 1')
	await field(wrapper, 'Show in the list of outfits (otherwise it is a building block for other outfits)').setValue(false)

	await wrapper.find('form').trigger('submit')
	await flushPromises()
	const sent = w.server.sent('PUT', /^\/combos\//)
	expect(sent.headers['If-None-Match']).toBe('*')
	expect(sent.body).toMatchObject({ wardrobe: OWN, name: 'Sunday', tags: ['slow', 'home'], note: 'Nothing planned.', listed: false })
	const stored = sent.body.members as Array<Record<string, unknown>>
	// The new layer is between the two of the wardrobe.
	const layers = [...w.server.rows.layers].sort((a, b) => Number(a.position) - Number(b.position))
	expect(layers.map((layer) => [layer.name, layer.position])).toEqual([['Main', 0], ['Layer 3', 1], ['Outerwear', 2]])
	expect(stored).toMatchObject([
		{ type: 'slot', category: w.shoes.id, item: null, combo: null, layer: w.main.id, placement: null },
		{ type: 'item', item: w.other.id, item_wardrobe: OWN, layer: null, keep_layers: true },
		{ type: 'combo', combo: w.block.id, combo_wardrobe: OWN, layer: layers[1]!.id, keep_layers: false },
	])
	expect(stored.every((member) => UUID.test(String(member.id)))).toBe(true)
	expect(new Set(stored.map((member) => member.id)).size).toBe(3)
	const made = w.server.rows.combos.at(-1)!
	expect(router.currentRoute.value).toMatchObject({ name: 'outfit', params: { wardrobe: OWN, id: made.id } })
})

test('editing keeps the members with their ids and places, and sends the version that was read', async () => {
	const w = dressed()
	const stored = w.server.rows.combos.find((row) => row.id === w.outfit.id)!
	const before = stored.members as Array<{ id: string, placement: unknown }>
	before[0]!.placement = { x: 0.3, y: 0.3, scale: 1, rotation: 0, z: 5 }
	const ids = before.map((member) => member.id)
	const { wrapper, router } = await show(OutfitEdit, w.server, { wardrobe: w.outfit.wardrobe, id: w.outfit.id })
	expect(wrapper.find('h2').text()).toBe('Edit outfit')
	expect((field(wrapper, 'Name').element as HTMLInputElement).value).toBe('Walk in the rain')
	expect((field(wrapper, 'Tags, separated by commas').element as HTMLInputElement).value).toBe('outdoors')
	expect(levels(wrapper)).toEqual(['Layer 1: Striped shirt', 'Combos that keep their own layers: Rainy basics', 'In no layer: Any of: Shoes'])
	// It can't be put into itself.
	expect(field(wrapper, 'Combo to add').findAll('option').map((option) => option.text())).toEqual(['Choose\u00a0…'])
	expect(unnamed(wrapper)).toEqual([])

	await button(wrapper, 'Take Any of: Shoes out').trigger('click')
	// Nothing changed places, so nothing but the members is written.
	await wrapper.find('form').trigger('submit')
	await flushPromises()
	let sent = w.server.sent('PUT', /^\/combos\//)
	expect(sent.headers['If-Match']).toBe(`"${w.outfit.etag}"`)
	expect((sent.body.members as Array<{ id: string, placement: unknown }>).map((member) => [member.id, member.placement])).toEqual([
		[ids[0], { x: 0.3, y: 0.3, scale: 1, rotation: 0, z: 5 }],
		[ids[1], null],
	])
	expect(w.server.writes).toEqual([`PUT /combos/${w.outfit.id}`])
	expect(router.currentRoute.value.name).toBe('outfit')
	cleanup()

	// A place can be given back to the arrangement.
	const again = await show(OutfitEdit, w.server, { wardrobe: w.outfit.wardrobe, id: w.outfit.id })
	await button(again.wrapper, 'Arrange Striped shirt automatically').trigger('click')
	await again.wrapper.find('form').trigger('submit')
	await flushPromises()
	sent = w.server.sent('PUT', /^\/combos\//)
	expect((sent.body.members as Array<{ placement: unknown }>).map((member) => member.placement)).toEqual([null, null])
})

test('what the server refuses is said at the field, and the form stays', async () => {
	const w = dressed()
	const { wrapper, router } = await show(OutfitEdit, w.server)
	await field(wrapper, 'Name').setValue('Loop')
	w.server.fail('PUT', /^\/combos\//, 422, { code: 'validation_failed', message: 'Invalid.', fields: { members: 'A combo can\'t hold itself.', name: 'Taken.' } })
	await wrapper.find('form').trigger('submit')
	await flushPromises()
	expect(wrapper.findAll('.wdr-error').map((error) => error.text()).filter((text) => text !== '')).toEqual(['Taken.', 'A combo can\'t hold itself.', 'Some values are not valid.'])
	expect(field(wrapper, 'Name').attributes('aria-invalid')).toBe('true')
	expect(router.currentRoute.value.name).not.toBe('outfit')
})

test('a piece is moved with the keyboard, into a layer of its own when it leaves others', async () => {
	const w = dressed()
	const { wrapper } = await show(OutfitEdit, w.server)
	for (const item of [w.shirt, w.trousers, w.jacket]) {
		await field(wrapper, 'Item to add').setValue(`${OWN}/${item.id}`)
		await button(wrapper, 'Add item').trigger('click')
	}
	expect(levels(wrapper)).toEqual(['Layer 1: Striped shirt, Grey trousers', 'Layer 2: Rain jacket'])
	const press = async (key: string) => {
		await button(wrapper, 'Move Grey trousers').trigger('keydown', { key, altKey: true })
		await flushPromises()
		expect(document.activeElement).toBe(button(wrapper, 'Move Grey trousers').element)
		return levels(wrapper)
	}
	expect(await press('ArrowDown')).toEqual(['Layer 1: Striped shirt', 'Layer 2: Grey trousers', 'Layer 3: Rain jacket'])
	expect(await press('ArrowDown')).toEqual(['Layer 1: Striped shirt', 'Layer 2: Grey trousers, Rain jacket'])
	expect(await press('ArrowUp')).toEqual(['Layer 1: Striped shirt', 'Layer 2: Grey trousers', 'Layer 3: Rain jacket'])
	expect(await press('ArrowUp')).toEqual(['Layer 1: Striped shirt, Grey trousers', 'Layer 2: Rain jacket'])
})

test('what is not shared any more is a gap that is kept, moved or taken out', async () => {
	const w = dressed()
	const gap = { id: '00000000-0000-4000-8000-00000000aaaa', type: 'item', missing: true, item: null, item_wardrobe: null, combo: null, combo_wardrobe: null, category: null, layer: w.outer.id, keep_layers: true, placement: null }
	;(w.server.rows.combos.find((row) => row.id === w.outfit.id)!.members as unknown[]).push(gap)
	const { wrapper } = await show(OutfitEdit, w.server, { wardrobe: w.outfit.wardrobe, id: w.outfit.id })
	const name = 'An item that isn\'t shared with you any more'
	expect(levels(wrapper)[1]).toBe(`Layer 2: ${name}`)
	await wrapper.find('form').trigger('submit')
	await flushPromises()
	expect((w.server.sent('PUT', /^\/combos\//).body.members as unknown[]).at(-1)).toEqual(gap)
	cleanup()

	const again = await show(OutfitEdit, w.server, { wardrobe: w.outfit.wardrobe, id: w.outfit.id })
	await button(again.wrapper, `Take ${name} out`).trigger('click')
	await again.wrapper.find('form').trigger('submit')
	await flushPromises()
	expect(w.server.sent('PUT', /^\/combos\//).body.members).toHaveLength(3)
})

test('an outfit that can\'t be stored at first makes its new layer once', async () => {
	const w = dressed()
	const { wrapper } = await show(OutfitEdit, w.server)
	await field(wrapper, 'Name').setValue('Layers')
	for (const item of [w.shirt, w.other]) {
		await field(wrapper, 'Item to add').setValue(`${OWN}/${item.id}`)
		await button(wrapper, 'Add item').trigger('click')
	}
	await drag(wrapper, 'Plain shirt', 'new:1')
	w.server.fail('PUT', /^\/combos\//, 0, {})
	await wrapper.find('form').trigger('submit')
	await flushPromises()
	expect(wrapper.text()).toContain('The server can\'t be reached.')
	expect(levels(wrapper)).toEqual(['Layer 1: Striped shirt', 'Layer 2: Plain shirt'])
	await wrapper.find('form').trigger('submit')
	await flushPromises()
	expect(w.server.rows.layers).toHaveLength(3)
	const made = w.server.rows.layers.at(-1)!
	expect((w.server.sent('PUT', /^\/combos\//).body.members as Array<{ layer: string | null }>).map((member) => member.layer)).toEqual([null, made.id])
})

// SPDX-FileCopyrightText: Copyright 2026  Heinz Wiesinger, Amsterdam, The Netherlands
// SPDX-License-Identifier: AGPL-3.0-or-later

import { flushPromises } from '@vue/test-utils'
import { afterEach, expect, test } from 'vitest'
import OutfitEdit from './OutfitEdit.vue'
import { OWN } from '../testing/FakeServer.ts'
import { button, cleanup, dressed, field, show, unnamed } from '../testing/mount.ts'

afterEach(cleanup)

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
	expect(wrapper.findAll('.wdr-members > li > strong').map((name) => name.text())).toEqual(['Plain shirt', 'Rainy basics', 'Any of: Shoes'])
	expect(unnamed(wrapper)).toEqual([])

	// The slot first, the combo as a whole in the outer layer.
	await button(wrapper, 'Move Any of: Shoes up').trigger('click')
	await button(wrapper, 'Move Any of: Shoes up').trigger('click')
	expect(button(wrapper, 'Move Any of: Shoes up').attributes('disabled')).toBeDefined()
	const layer = field(wrapper, 'Layer of Rainy basics')
	expect(layer.findAll('option').map((option) => option.text())).toEqual(['As in the combo', 'Main', 'Outerwear'])
	;(layer.element as unknown as HTMLSelectElement).selectedIndex = 2
	await layer.trigger('change')
	await field(wrapper, 'The pieces of Rainy basics keep their own layers').setValue(false)
	await field(wrapper, 'Show in the list of outfits (otherwise it is a building block for other outfits)').setValue(false)

	await wrapper.find('form').trigger('submit')
	await flushPromises()
	const sent = w.server.sent('PUT', /^\/combos\//)
	expect(sent.headers['If-None-Match']).toBe('*')
	expect(sent.body).toMatchObject({ wardrobe: OWN, name: 'Sunday', tags: ['slow', 'home'], note: 'Nothing planned.', listed: false })
	const members = sent.body.members as Array<Record<string, unknown>>
	expect(members).toMatchObject([
		{ type: 'slot', category: w.shoes.id, item: null, combo: null, layer: null, placement: null },
		{ type: 'item', item: w.other.id, item_wardrobe: OWN, layer: null, keep_layers: true },
		{ type: 'combo', combo: w.block.id, combo_wardrobe: OWN, layer: w.outer.id, keep_layers: false },
	])
	expect(members.every((member) => UUID.test(String(member.id)))).toBe(true)
	expect(new Set(members.map((member) => member.id)).size).toBe(3)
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
	expect(wrapper.findAll('.wdr-members > li > strong').map((name) => name.text())).toEqual(['Striped shirt', 'Rainy basics', 'Any of: Shoes'])
	// It can't be put into itself.
	expect(field(wrapper, 'Combo to add').findAll('option').map((option) => option.text())).toEqual(['Choose\u00a0…'])
	expect(unnamed(wrapper)).toEqual([])

	await button(wrapper, 'Take Any of: Shoes out').trigger('click')
	await button(wrapper, 'Move Striped shirt down').trigger('click')
	await wrapper.find('form').trigger('submit')
	await flushPromises()
	let sent = w.server.sent('PUT', /^\/combos\//)
	expect(sent.headers['If-Match']).toBe(`"${w.outfit.etag}"`)
	expect((sent.body.members as Array<{ id: string, placement: unknown }>).map((member) => [member.id, member.placement])).toEqual([
		[ids[1], null],
		[ids[0], { x: 0.3, y: 0.3, scale: 1, rotation: 0, z: 5 }],
	])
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

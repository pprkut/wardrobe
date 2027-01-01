// SPDX-FileCopyrightText: Copyright 2026  Heinz Wiesinger, Amsterdam, The Netherlands
// SPDX-License-Identifier: AGPL-3.0-or-later

import type { VueWrapper } from '@vue/test-utils'
import type { FakeServer } from '../testing/FakeServer.ts'

import { flushPromises } from '@vue/test-utils'
import { afterEach, expect, test } from 'vitest'
import OutfitEdit from './OutfitEdit.vue'
import OutfitView from './OutfitView.vue'
import { id, OWN } from '../testing/FakeServer.ts'
import { button, cleanup, dressed, field, hold, show, unnamed } from '../testing/mount.ts'

afterEach(cleanup)

const LAYERS = '.wdr-editor__layers'
const PICTURE = '.wdr-editor__picture .wdr-outfit__member'

/**
 * What is in each layer, as it is listed: the outermost first.
 *
 * @param wrapper the editor
 */
function levels(wrapper: VueWrapper): string[] {
	return wrapper.findAll('.wdr-levels section').map((level) => `${level.attributes('aria-label')}: ${level.findAll('.wdr-levels__name').map((name) => name.text()).join(', ')}`)
}

/**
 * What is drawn, from the back to the front, and where.
 *
 * @param wrapper the editor or the page of an outfit
 * @param pieces what finds the pieces of the picture
 */
function drawn(wrapper: VueWrapper, pieces: string): Array<[string, string]> {
	return wrapper.findAll(pieces).map((piece) => [piece.attributes('data-path')!, piece.attributes('style')!])
}

/**
 * The names of what is drawn, from the back to the front.
 *
 * @param wrapper the editor
 */
function names(wrapper: VueWrapper): string[] {
	return wrapper.findAll(PICTURE).map((piece) => piece.attributes('aria-label')!.split(': move')[0]!)
}

/**
 * Clicks things in the grid they are chosen from.
 *
 * @param wrapper the editor
 * @param wanted what they are called
 */
async function pick(wrapper: VueWrapper, ...wanted: string[]): Promise<void> {
	for (const name of wanted) {
		await wrapper.findAll('.wdr-pick').find((choice) => choice.attributes('title') === name)!.trigger('click')
	}
}

/**
 * Drags a piece of the list.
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

/**
 * The line of the list that shows a name.
 *
 * @param wrapper the editor
 * @param name the name
 */
function line(wrapper: VueWrapper, name: string): string {
	return wrapper.findAll('li[data-piece]').find((entry) => entry.find('.wdr-levels__name').text().startsWith(name))!.attributes('data-piece')!
}

/**
 * The ids of the outfits that were sent, also of those that failed.
 *
 * @param server the server
 */
function tries(server: FakeServer): string[] {
	return server.requests.filter((request) => request.method === 'PUT' && request.path.startsWith('/combos/')).map((request) => request.path.split('/').pop()!)
}

/**
 * The id of the outfit that was written last.
 *
 * @param server the server
 */
function written(server: FakeServer): string {
	return tries(server).at(-1)!
}

/**
 * Saves, and looks at the outfit's page: it shows what the editor did.
 *
 * @param wrapper the editor
 * @param server the server
 * @return the members as they were stored
 */
async function saved(wrapper: VueWrapper, server: FakeServer): Promise<Array<Record<string, unknown>>> {
	const before = drawn(wrapper, PICTURE)
	const layered = wrapper.findAll('.wdr-levels section').filter((level) => !level.attributes('aria-label')!.startsWith('Combos'))
		.map((level) => [level.attributes('aria-label'), ...level.findAll('.wdr-levels__name').map((name) => name.element.firstChild!.textContent!.trim())
			// A combo that is worn in one layer is one line in the editor.
			.flatMap((name) => {
				const combo = server.rows.combos.find((row) => row.name === name)
				return combo === undefined ? [name] : (combo.members as Array<{ item?: string }>).map((member) => String(server.rows.items.find((item) => item.id === member.item)?.name ?? 'Any of: Shoes')).reverse()
			})])
	expect(before.length).toBeGreaterThan(0)
	await wrapper.find('form').trigger('submit')
	await flushPromises()
	const sent = server.sent('PUT', /^\/combos\//)
	const { wrapper: page } = await show(OutfitView, server, { wardrobe: sent.body.wardrobe, id: written(server) })
	expect(drawn(page, '.wdr-outfit__member')).toEqual(before)
	expect(page.findAll('.wdr-level').map((level) => [level.find('strong').text(), ...level.findAll('li').map((entry) => entry.text())])).toEqual(layered)
	return sent.body.members as Array<Record<string, unknown>>
}

const UUID = /^[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/

test('a new outfit is made of pictures, and is in its picture at once, before anything is stored', async () => {
	const w = dressed()
	const { wrapper, router } = await show(OutfitEdit, w.server)
	expect(wrapper.find('h2').text()).toBe('New outfit')
	expect(unnamed(wrapper)).toEqual([])
	expect(names(wrapper)).toEqual([])

	await pick(wrapper, 'Rain jacket', 'Striped shirt')
	expect(names(wrapper)).toEqual(['Striped shirt', 'Rain jacket'])
	expect(levels(wrapper)).toEqual(['Layer 2: Rain jacket', 'Layer 1: Striped shirt'])
	expect(wrapper.find(`${LAYERS} [role="status"]`).text()).toBe('Striped shirt: Layer 1, 1 of 1')
	// What is in it is marked, and a second click takes it out.
	expect(wrapper.findAll('.wdr-pick[aria-pressed="true"]').map((choice) => choice.attributes('title'))).toEqual(['Rain jacket', 'Striped shirt'])
	await pick(wrapper, 'Striped shirt')
	expect(names(wrapper)).toEqual(['Rain jacket'])
	expect(wrapper.find(`${LAYERS} [role="status"]`).text()).toBe('Striped shirt is taken out')
	await pick(wrapper, 'Rain jacket', 'Plain shirt')

	// A combo by its picture, and a slot by its category.
	await field(wrapper, 'Combos').setValue(true)
	expect(wrapper.findAll('.wdr-pick').map((choice) => [choice.attributes('title'), choice.findAll('.wdr-outfit__member').length])).toEqual([['Rainy basics', 2], ['Walk in the rain', 4]])
	await pick(wrapper, 'Rainy basics')
	await field(wrapper, 'Any of a category').setValue(true)
	await button(wrapper, 'Add a place for: Shoes › Boots').trigger('click')
	expect(names(wrapper)).toEqual(['Plain shirt', 'Grey trousers', 'Rain jacket', 'Boots'])
	expect(levels(wrapper)).toEqual([
		'In no layer: Any of: Boots',
		'Combos that keep their own layers: Rainy basics',
		'Layer 2: Rain jacket In Rainy basics',
		'Layer 1: Grey trousers In Rainy basics, Plain shirt',
	])
	expect(unnamed(wrapper)).toEqual([])
	// What the combo brings along can't be added again.
	await field(wrapper, 'Items').setValue(true)
	const jacket = wrapper.findAll('.wdr-pick').find((choice) => choice.attributes('title') === 'Rain jacket')!
	expect(jacket.attributes('disabled')).toBeDefined()
	expect(jacket.text()).toContain('In Rainy basics')
	expect(w.server.writes).toEqual([])

	await field(wrapper, 'Tags, separated by commas').setValue('slow, slow , home')
	await field(wrapper, 'Note').setValue('Nothing planned.')
	await field(wrapper, 'Show in the list of outfits (otherwise it is a building block for other outfits)').setValue(false)
	const members = await saved(wrapper, w.server)
	const sent = w.server.sent('PUT', /^\/combos\//)
	expect(sent.headers['If-None-Match']).toBe('*')
	// Without a name it is called after what it is made of.
	expect(sent.body).toMatchObject({ wardrobe: OWN, name: 'Plain shirt, Rainy basics, Any of: Boots', tags: ['slow', 'home'], note: 'Nothing planned.', listed: false })
	expect(members).toMatchObject([
		{ type: 'item', item: w.other.id, item_wardrobe: OWN, layer: null, keep_layers: true, placement: null },
		{ type: 'combo', combo: w.block.id, combo_wardrobe: OWN, layer: null, keep_layers: true, placement: null },
		{ type: 'slot', category: w.boots.id, item: null, combo: null, layer: null, placement: null },
	])
	expect(members.every((member) => UUID.test(String(member.id)))).toBe(true)
	expect(w.server.writes).toHaveLength(1)
	expect(router.currentRoute.value).toMatchObject({ name: 'outfit', params: { wardrobe: OWN, id: written(w.server) } })
})

test('what can be added is found by words and by category', async () => {
	const w = dressed()
	w.server.seed('items', { category: w.tops.id, name: 'Old shirt', state: 'retired' })
	const { wardrobe: bobs } = w.server.share({ id: 'bob', display_name: 'Bob' })
	const hats = w.server.seed('categories', { wardrobe: bobs, name: 'Hats', body_zone: 'head' })
	w.server.seed('items', { wardrobe: bobs, category: hats.id, name: 'Straw hat' })
	const { wrapper } = await show(OutfitEdit, w.server)
	const shown = () => wrapper.findAll('.wdr-pick').map((choice) => choice.attributes('title'))
	// Nothing that is retired.
	expect(shown()).toHaveLength(6)
	expect(wrapper.find('.wdr-pick .wdr-shared').text()).toBe('Shared by Bob')
	await field(wrapper, 'Search').setValue('SHIRT str')
	expect(shown()).toEqual(['Striped shirt'])
	// By the name of a category above its own, too.
	await field(wrapper, 'Search').setValue('clothing')
	expect(shown()).toHaveLength(4)
	await field(wrapper, 'Search').setValue('')
	// Only categories that something is in, and with what is below them.
	expect(field(wrapper, 'Category').findAll('option').map((option) => option.text())).toEqual(['All', 'Clothing', 'Clothing › Tops', 'Clothing › Bottoms', 'Clothing › Jackets', 'Shoes', 'Shoes › Boots', 'Hats (shared by Bob)'])
	await field(wrapper, 'Category').setValue(`${OWN}/${w.shoes.id}`)
	expect(shown()).toEqual(['Walking boots'])
	await field(wrapper, 'Search').setValue('hat')
	expect(wrapper.find('.wdr-picker').text()).toContain('Nothing found.')
})

test('another layer changes the picture at once, and a layer can be hidden', async () => {
	const w = dressed()
	const { wrapper } = await show(OutfitEdit, w.server)
	await pick(wrapper, 'Striped shirt', 'Plain shirt', 'Rain jacket')
	expect(names(wrapper)).toEqual(['Striped shirt', 'Plain shirt', 'Rain jacket'])
	// Further up in the list is further in front, also within a layer.
	expect(levels(wrapper)).toEqual(['Layer 2: Rain jacket', 'Layer 1: Plain shirt, Striped shirt'])
	expect(await drag(wrapper, 'Striped shirt', line(wrapper, 'Plain shirt'), 0.2)).toBe('before')
	expect(names(wrapper)).toEqual(['Plain shirt', 'Striped shirt', 'Rain jacket'])
	// Over everything, which makes a layer.
	expect(await drag(wrapper, 'Plain shirt', 'new:2')).toBe('inside')
	expect(levels(wrapper)).toEqual(['Layer 3: Plain shirt', 'Layer 2: Rain jacket', 'Layer 1: Striped shirt'])
	expect(names(wrapper)).toEqual(['Striped shirt', 'Rain jacket', 'Plain shirt'])

	await field(wrapper, 'Layer 3').setValue(false)
	expect(names(wrapper)).toEqual(['Striped shirt', 'Rain jacket'])
	// What is added to a hidden layer shows it again.
	await field(wrapper, 'Layer 1').setValue(false)
	await pick(wrapper, 'Grey trousers')
	expect(names(wrapper)).toEqual(['Striped shirt', 'Grey trousers', 'Rain jacket'])
	await field(wrapper, 'Layer 3').setValue(true)
	await saved(wrapper, w.server)
})

test('pieces are moved, and what is in front stays as the layers say', async () => {
	const w = dressed()
	const { wrapper } = await show(OutfitEdit, w.server)
	await pick(wrapper, 'Striped shirt', 'Plain shirt', 'Rain jacket')
	const shirt = () => wrapper.find(`${PICTURE}[aria-label^="Striped shirt"]`)
	await shirt().trigger('keydown', { key: 'ArrowRight' })
	await shirt().trigger('keydown', { key: '+' })
	await shirt().trigger('keydown', { key: 'r' })
	expect(shirt().attributes('style')).toContain('rotate(15deg)')
	expect(names(wrapper)).toEqual(['Striped shirt', 'Plain shirt', 'Rain jacket'])
	expect(w.server.writes).toEqual([])
	// It goes in front of the other shirt by the list only.
	await button(wrapper, 'Move Striped shirt').trigger('keydown', { key: 'ArrowUp', altKey: true })
	await flushPromises()
	expect(names(wrapper)).toEqual(['Plain shirt', 'Striped shirt', 'Rain jacket'])
	const members = await saved(wrapper, w.server)
	expect(members.map((member) => member.placement)).toMatchObject([null, { scale: 0.77, rotation: 15 }, null])
	cleanup()

	// It is read as it was, and given back to the arrangement.
	const made = w.server.rows.combos.at(-1)!
	const again = await show(OutfitEdit, w.server, { wardrobe: OWN, id: made.id })
	expect(names(again.wrapper)).toEqual(['Plain shirt', 'Striped shirt', 'Rain jacket'])
	await button(again.wrapper, 'Arrange Striped shirt automatically').trigger('click')
	expect(again.wrapper.findAll('button').some((candidate) => candidate.text() === 'Arrange everything automatically')).toBe(false)
	expect((await saved(again.wrapper, w.server)).map((member) => member.placement)).toEqual([null, null, null])
})

test('with nested combos and borrowed things, the outfit\'s page shows what the editor did', async () => {
	const w = dressed()
	const { wardrobe: bobs } = w.server.share({ id: 'bob', display_name: 'Bob' })
	const theirMain = w.server.seed('layers', { wardrobe: bobs, name: 'Main', position: 0 })
	const theirCoats = w.server.seed('layers', { wardrobe: bobs, name: 'Coats', position: 1 })
	const coats = w.server.seed('categories', { wardrobe: bobs, name: 'Coats', body_zone: 'top', default_layer: theirCoats.id })
	const vests = w.server.seed('categories', { wardrobe: bobs, name: 'Vests', body_zone: 'top', default_layer: theirMain.id })
	const coat = w.server.seed('items', { wardrobe: bobs, category: coats.id, name: 'Long coat' })
	const vest = w.server.seed('items', { wardrobe: bobs, category: vests.id, name: 'Knitted vest' })
	w.server.seed('combos', {
		wardrobe: bobs,
		name: 'Bob in winter',
		members: [
			{ id: id(), type: 'item', item: coat.id, item_wardrobe: bobs },
			{ id: id(), type: 'item', item: vest.id, item_wardrobe: bobs, placement: { x: 0.2, y: 0.4, scale: 1.2, rotation: 10, z: 9 } },
		],
	})
	const { wrapper } = await show(OutfitEdit, w.server)
	await pick(wrapper, 'Striped shirt')
	await field(wrapper, 'Combos').setValue(true)
	await pick(wrapper, 'Bob in winter', 'Rainy basics')
	expect(names(wrapper)).toEqual(['Striped shirt', 'Knitted vest', 'Grey trousers', 'Long coat', 'Rain jacket'])
	expect(levels(wrapper)).toEqual([
		'Combos that keep their own layers: Rainy basics, Bob in winter',
		'Layer 2: Rain jacket In Rainy basics, Long coat In Bob in winter',
		'Layer 1: Grey trousers In Rainy basics, Knitted vest In Bob in winter, Striped shirt',
	])

	// The shirt between the two pieces of a combo, where there is no room
	// for a layer: it goes behind the coat in its one. The combo of this wardrobe is turned as a whole.
	await field(wrapper, 'Items').setValue(true)
	await pick(wrapper, 'Plain shirt')
	expect(await drag(wrapper, 'Plain shirt', 'new:1')).toBe('inside')
	expect(names(wrapper).indexOf('Plain shirt')).toBeGreaterThan(names(wrapper).indexOf('Grey trousers'))
	expect(names(wrapper).indexOf('Plain shirt')).toBeLessThan(names(wrapper).indexOf('Rain jacket'))
	await wrapper.find(`${PICTURE}[aria-label^="Grey trousers"]`).trigger('keydown', { key: 'R' })
	const first = await saved(wrapper, w.server)
	expect(first.map((member) => member.type)).toEqual(['item', 'item', 'combo', 'combo'])
	cleanup()

	// The same combo in one layer, next to a piece of the other one.
	const made = w.server.rows.combos.at(-1)!
	const again = await show(OutfitEdit, w.server, { wardrobe: OWN, id: made.id })
	expect(await drag(again.wrapper, 'Rainy basics', line(again.wrapper, 'Knitted vest'), 0.8)).toBe('after')
	expect(levels(again.wrapper).at(-1)).toMatch(/^Layer 1: Knitted vest.*, Rainy basics, Striped shirt$/)
	const second = await saved(again.wrapper, w.server)
	expect(second.find((member) => member.combo === w.block.id)).toMatchObject({ keep_layers: false })
})

/**
 * Another user's coat and vest, in a combo and in neighbouring layers.
 *
 * @param server the server
 */
function winter(server: FakeServer): void {
	const { wardrobe: bobs } = server.share({ id: 'bob', display_name: 'Bob' })
	const worn = (name: string, position: number) => {
		const layer = server.seed('layers', { wardrobe: bobs, name, position })
		const category = server.seed('categories', { wardrobe: bobs, name, body_zone: 'top', default_layer: layer.id })
		return { id: id(), type: 'item', item: server.seed('items', { wardrobe: bobs, category: category.id, name }).id, item_wardrobe: bobs }
	}
	server.seed('combos', { wardrobe: bobs, name: 'Bob in winter', members: [worn('Knitted vest', 4), worn('Long coat', 5)] })
}

test.each([1, 2, 3, 4, 5, 6, 7, 8])('however pieces are moved about, the page shows the same as the editor (%i)', async (seed) => {
	const w = dressed()
	const { wardrobe: bobs } = w.server.share({ id: 'bob', display_name: 'Bob' })
	const scarves = w.server.seed('categories', { wardrobe: bobs, name: 'Scarves', default_layer: w.server.seed('layers', { wardrobe: bobs, name: 'Far out', position: 1 }).id })
	w.server.seed('items', { wardrobe: bobs, category: scarves.id, name: 'Borrowed scarf' })
	// Most of the combo is further out than the shirts.
	const windy = w.server.seed('items', { category: w.jackets.id, name: 'Wind jacket' })
	;(w.server.rows.combos.find((row) => row.id === w.block.id)!.members as unknown[]).push({ ...w.block.members[0], id: id(), item: windy.id })
	// One without room between its layers, and one in no layer.
	winter(w.server)
	w.server.seed('layers', { name: 'Fourth', position: 4 })
	w.server.seed('layers', { name: 'Fifth', position: 5 })
	w.server.seed('combos', { name: 'Any shoes', members: [{ id: id(), type: 'slot', category: w.shoes.id }] })
	const { wrapper } = await show(OutfitEdit, w.server)
	await pick(wrapper, 'Striped shirt', 'Borrowed scarf', 'Plain shirt', 'Walking boots')
	await field(wrapper, 'Combos').setValue(true)
	await pick(wrapper, 'Rainy basics', 'Bob in winter', 'Any shoes')
	let state = seed * 7919
	const random = (below: number) => {
		state = (state * 48271) % 2147483647
		return state % below
	}
	for (let moves = 0; moves < 25; moves++) {
		const handles = wrapper.findAll('.wdr-tree__handle')
		await handles[random(handles.length)]!.trigger('keydown', { key: random(2) === 0 ? 'ArrowUp' : 'ArrowDown', altKey: true })
		await flushPromises()
		const pieces = wrapper.findAll(PICTURE)
		if (random(3) === 0) {
			await pieces[random(pieces.length)]!.trigger('keydown', { key: ['ArrowLeft', '+', 'r', 'Delete'][random(4)] })
		}
	}
	const before = drawn(wrapper, PICTURE)
	const layered = levels(wrapper)
	// Nor does a save change anything that fails: at the outfit or, if
	// there are any to write, at its first or its second layer.
	w.server.fail('PUT', [/^\/combos\//, /^\/(layers|combos)\//, /^\/layers\//][seed % 3]!, 0, {}, seed % 3 === 2 ? 1 : 0)
	await wrapper.find('form').trigger('submit')
	await flushPromises()
	expect(drawn(wrapper, PICTURE)).toEqual(before)
	expect(levels(wrapper)).toEqual(layered)
	await saved(wrapper, w.server)
	cleanup()
	// Nor does opening it again change anything.
	const again = await show(OutfitEdit, w.server, { wardrobe: OWN, id: written(w.server) })
	expect(drawn(again.wrapper, PICTURE)).toEqual(before)
})

test('the pieces of a nested combo are listed as they are drawn, whatever its list says', async () => {
	const w = dressed()
	const placement = { x: 0.5, y: 0.5, scale: 1, rotation: 0 }
	w.server.seed('combos', {
		name: 'Two shirts',
		members: [
			{ id: id(), type: 'item', item: w.shirt.id, placement: { ...placement, z: 5 } },
			{ id: id(), type: 'item', item: w.other.id, placement: { ...placement, z: 1 } },
		],
	})
	const { wrapper } = await show(OutfitEdit, w.server)
	await field(wrapper, 'Combos').setValue(true)
	await pick(wrapper, 'Two shirts')
	expect(names(wrapper)).toEqual(['Plain shirt', 'Striped shirt'])
	expect(levels(wrapper).at(-1)).toBe('Layer 1: Striped shirt In Two shirts, Plain shirt In Two shirts')
	await saved(wrapper, w.server)
})

test.each(['dragged', 'moved with the keyboard'])('a piece %s gets between two pieces of a borrowed combo, without a layer that isn\'t needed', async (how) => {
	const w = dressed()
	winter(w.server)
	// As many layers as the other wardrobe has, so there is no room.
	w.server.seed('layers', { name: 'Fourth', position: 4 })
	w.server.seed('layers', { name: 'Fifth', position: 5 })
	const { wrapper } = await show(OutfitEdit, w.server)
	await field(wrapper, 'Combos').setValue(true)
	await pick(wrapper, 'Bob in winter')
	await field(wrapper, 'Items').setValue(true)
	await pick(wrapper, 'Plain shirt')
	expect(names(wrapper)).toEqual(['Plain shirt', 'Knitted vest', 'Long coat'])
	if (how === 'dragged') {
		expect(await drag(wrapper, 'Plain shirt', 'new:2')).toBe('inside')
	} else {
		for (let i = 0; i < 5 && names(wrapper)[1] !== 'Plain shirt'; i++) {
			await button(wrapper, 'Move Plain shirt').trigger('keydown', { key: 'ArrowUp', altKey: true })
			await flushPromises()
		}
	}
	expect(names(wrapper)).toEqual(['Knitted vest', 'Plain shirt', 'Long coat'])
	await saved(wrapper, w.server)
	expect(w.server.writes.filter((write) => write.includes('/layers/'))).toEqual([])
})

test('saving changes no order for when something that is missing is shared again', async () => {
	const w = dressed()
	const vest = w.server.seed('items', { category: w.tops.id, name: 'Vest' })
	const polo = w.server.seed('items', { category: w.tops.id, name: 'Polo' })
	const gone = { type: 'item', item: null, missing: true }
	const placement = (z: number) => ({ x: 0.5, y: 0.5, scale: 1, rotation: 0, z })
	const row = w.server.seed('combos', {
		name: 'Shirts',
		members: [
			{ id: id(), ...gone },
			{ id: id(), ...gone, placement: placement(1) },
			{ id: id(), type: 'item', item: w.shirt.id, placement: placement(2) },
			{ id: id(), type: 'item', item: w.other.id },
		],
	})
	const { wrapper } = await show(OutfitEdit, w.server, { wardrobe: OWN, id: row.id })
	// What is missing counts in the order, also while it isn't drawn.
	expect(names(wrapper)).toEqual(['Striped shirt', 'Plain shirt'])
	await wrapper.find('form').trigger('submit')
	await flushPromises()
	const members = w.server.sent('PUT', /^\/combos\//).body.members as Array<{ placement: { z: number } | null }>
	expect(members.map((member) => member.placement?.z ?? null)).toEqual([null, 1, 2, null])

	const stored = w.server.rows.combos.find((candidate) => candidate.id === row.id)!.members as Array<Record<string, unknown>>
	Object.assign(stored[0]!, { item: vest.id, missing: false })
	Object.assign(stored[1]!, { item: polo.id, missing: false })
	const { wrapper: page } = await show(OutfitView, w.server, { wardrobe: OWN, id: row.id })
	expect(drawn(page, '.wdr-outfit__member').map(([path]) => path)).toEqual(stored.map((member) => member.id))
})

/**
 * Opens a stored outfit, saves it with another name, and says what its page
 * shows before, what the editor shows, and what the page shows after.
 *
 * @param server the server
 * @param outfit its id
 */
async function renamed(server: FakeServer, outfit: string) {
	const page = async () => drawn((await show(OutfitView, server, { wardrobe: OWN, id: outfit })).wrapper, '.wdr-outfit__member')
	const before = await page()
	cleanup()
	const { wrapper } = await show(OutfitEdit, server, { wardrobe: OWN, id: outfit })
	const editor = drawn(wrapper, PICTURE)
	await field(wrapper, 'Name').setValue('Another name')
	await wrapper.find('form').trigger('submit')
	await flushPromises()
	cleanup()
	return { before, editor, after: await page() }
}

test('an item that is also in a combo stays where it was put, and in front of what it was', async () => {
	const w = dressed()
	const row = w.server.seed('combos', {
		name: 'Twice',
		members: [
			{ id: id(), type: 'item', item: w.trousers.id, placement: { x: 0.3, y: 0.4, scale: 1.5, rotation: 20, z: 9 } },
			{ id: id(), type: 'combo', combo: w.block.id },
			{ id: id(), type: 'item', item: w.shirt.id },
		],
	})
	const [own, , shirt] = (row.members as Array<{ id: string }>).map((member) => member.id)
	const { before, editor, after } = await renamed(w.server, row.id as string)
	expect(before.map(([path]) => path).slice(0, 2)).toEqual([shirt, own])
	expect(editor).toEqual(before)
	expect(after).toEqual(before)

	// Given back to the arrangement it is still the one that is drawn.
	const { wrapper } = await show(OutfitEdit, w.server, { wardrobe: OWN, id: row.id })
	await wrapper.find(`${PICTURE}[data-path="${own}"]`).trigger('keydown', { key: 'Delete' })
	expect(drawn(wrapper, PICTURE).map(([path]) => path)).toContain(own)
	await saved(wrapper, w.server)
})

test('an item that was put somewhere stays when a combo with it is added, wherever it is moved', async () => {
	const w = dressed()
	const { wrapper } = await show(OutfitEdit, w.server)
	await pick(wrapper, 'Grey trousers')
	await wrapper.find(PICTURE).trigger('keydown', { key: 'ArrowRight' })
	const own = drawn(wrapper, PICTURE)[0]!
	await pick(wrapper, 'Striped shirt')
	await field(wrapper, 'Combos').setValue(true)
	await pick(wrapper, 'Rainy basics')
	for (let i = 0; i < 2; i++) {
		await button(wrapper, 'Move Grey trousers').trigger('keydown', { key: 'ArrowUp', altKey: true })
		await flushPromises()
		expect(drawn(wrapper, PICTURE)).toContainEqual(own)
	}
	await saved(wrapper, w.server)
})

test.each([1, 2, 3, 4, 5, 6, 7, 8])('opening and saving changes nothing in the picture, whatever is stored (%i)', async (seed) => {
	const w = dressed()
	let state = seed * 7919
	const random = (below: number) => {
		state = (state * 48271) % 2147483647
		return state % below
	}
	const things = [w.shirt, w.other, w.trousers, w.jacket, w.pair]
	const placement = () => (random(2) === 0 ? null : { x: 0.2 + random(7) / 10, y: 0.2 + random(7) / 10, scale: 1, rotation: 0, z: random(12) - 3 })
	const some = (count: number) => Array.from({ length: count }, () => ({ id: id(), type: 'item', item: things[random(things.length)]!.id, placement: placement() }))
	const combos = [w.block, ...['One', 'Two'].map((name) => w.server.seed('combos', { name, members: some(3) }))]
	const members: Array<Record<string, unknown>> = [
		...some(4),
		...combos.map((combo) => ({ id: id(), type: 'combo', combo: combo.id, keep_layers: random(3) > 0, placement: placement() })),
		{ id: id(), type: 'item', item: null, missing: true, placement: placement() },
	].map((member) => ({ member, at: random(1000) })).sort((a, b) => a.at - b.at).map(({ member }) => member)
	const row = w.server.seed('combos', { name: 'Stored', members })
	const { before, editor, after } = await renamed(w.server, row.id as string)
	expect(before.length).toBeGreaterThan(1)
	expect(editor).toEqual(before)
	expect(after).toEqual(before)
})

test('a combo that is too large has no picture, and can\'t be added', async () => {
	const w = dressed()
	let last = w.block.id as string
	for (let i = 1; i <= 30; i++) {
		last = w.server.seed('combos', { name: `Nested ${i}`, members: [{ id: id(), type: 'combo', combo: last }, { id: id(), type: 'combo', combo: last }] }).id
	}
	// What holds the outfit itself can't be added, at any depth.
	w.server.seed('combos', { name: 'Around it', members: [{ id: id(), type: 'combo', combo: w.outfit.id }] })
	w.server.seed('combos', { name: 'Further around it', members: [{ id: id(), type: 'combo', combo: w.server.rows.combos.at(-1)!.id }] })
	const { wrapper } = await show(OutfitEdit, w.server, { wardrobe: OWN, id: w.outfit.id })
	const before = names(wrapper)
	await field(wrapper, 'Combos').setValue(true)
	expect(wrapper.findAll('.wdr-pick').filter((choice) => /around|Walk/.test(choice.attributes('title')!))).toEqual([])
	expect(wrapper.find('.wdr-pick[title="Nested 30"]').findAll('.wdr-outfit__member')).toHaveLength(0)
	expect(wrapper.find('.wdr-pick[title="Nested 2"]').findAll('.wdr-outfit__member').length).toBeGreaterThan(0)
	await pick(wrapper, 'Nested 30')
	expect(wrapper.find('.wdr-error').text()).toBe('An outfit can hold at most 1000 things, counted through the combos in it.')
	expect(names(wrapper)).toEqual(before)
	await pick(wrapper, 'Rainy basics')
	expect(wrapper.find('.wdr-error').text()).toBe('')
})

test('a piece is dragged within its own limits, also while another one is selected', async () => {
	const w = dressed()
	const { wrapper } = await show(OutfitEdit, w.server)
	await pick(wrapper, 'Striped shirt', 'Grey trousers')
	wrapper.find('.wdr-editor__picture .wdr-outfit').element.getBoundingClientRect = () => ({ left: 0, top: 0, width: 300, height: 400 }) as DOMRect
	const piece = (name: string) => wrapper.find(`${PICTURE}[aria-label^="${name}"]`)
	const pull = async (name: string, down: number) => {
		await piece(name).trigger('pointerdown', { pointerId: 1, clientX: 150, clientY: 200 })
		await piece(name).trigger('pointermove', { pointerId: 1, clientX: 150, clientY: 200 + down })
		await piece(name).trigger('pointerup', { pointerId: 1 })
		const style = piece(name).attributes('style')!
		const value = (key: string) => Number(new RegExp(`${key}: ([-0-9.]+)%`).exec(style)![1])
		return value('top') + value('height') / 2
	}
	// What was added last is selected: the trousers.
	expect(await pull('Striped shirt', 2000)).toBeCloseTo(100)
	expect(await pull('Grey trousers', -2000)).toBeCloseTo(0)
	expect(await pull('Striped shirt', -2000)).toBeCloseTo(0)
})

test('Enter on what only changes the view doesn\'t save the outfit', async () => {
	const w = dressed()
	const { wrapper } = await show(OutfitEdit, w.server)
	await pick(wrapper, 'Striped shirt')
	const inputs = [...wrapper.findAll('.wdr-picker input'), ...wrapper.findAll('.wdr-levels input')]
	expect(inputs).toHaveLength(5)
	for (const input of inputs) {
		const event = new KeyboardEvent('keydown', { key: 'Enter', bubbles: true, cancelable: true })
		input.element.dispatchEvent(event)
		expect(event.defaultPrevented).toBe(true)
	}
	// Where it is the click of a button it still is one.
	const event = new KeyboardEvent('keydown', { key: 'Enter', bubbles: true, cancelable: true })
	wrapper.find('.wdr-pick').element.dispatchEvent(event)
	expect(event.defaultPrevented).toBe(false)
})

test('a combo that is added is seen, also where its layers were hidden', async () => {
	const w = dressed()
	const { wrapper } = await show(OutfitEdit, w.server)
	await pick(wrapper, 'Striped shirt')
	await wrapper.find('.wdr-levels section input[type="checkbox"]').setValue(false)
	expect(names(wrapper)).toEqual([])
	await field(wrapper, 'Combos').setValue(true)
	await pick(wrapper, 'Rainy basics')
	expect(names(wrapper)).toEqual(['Striped shirt', 'Grey trousers', 'Rain jacket'])
})

test('on the keyboard a piece in no layer also gets past what a nested combo has there', async () => {
	const w = dressed()
	w.server.seed('combos', { name: 'Any shoes', members: [{ id: id(), type: 'slot', category: w.shoes.id }] })
	const { wrapper } = await show(OutfitEdit, w.server)
	await pick(wrapper, 'Walking boots')
	await field(wrapper, 'Combos').setValue(true)
	await pick(wrapper, 'Any shoes')
	expect(names(wrapper)).toEqual(['Walking boots', 'Shoes'])
	const move = async (key: string) => {
		await button(wrapper, 'Move Walking boots').trigger('keydown', { key, altKey: true })
		await flushPromises()
		return names(wrapper)
	}
	expect(await move('ArrowUp')).toEqual(['Shoes', 'Walking boots'])
	expect(await move('ArrowDown')).toEqual(['Walking boots', 'Shoes'])
	expect(levels(wrapper)[0]).toBe('In no layer: Any of: Shoes In Any shoes, Walking boots')
})

test('editing keeps the members with their ids, and sends the version that was read', async () => {
	const w = dressed()
	const stored = w.server.rows.combos.find((row) => row.id === w.outfit.id)!
	const before = stored.members as Array<{ id: string, placement: unknown }>
	before[0]!.placement = { x: 0.3, y: 0.3, scale: 1, rotation: 0, z: 0 }
	const ids = before.map((member) => member.id)
	const { wrapper, router } = await show(OutfitEdit, w.server, { wardrobe: w.outfit.wardrobe, id: w.outfit.id })
	expect(wrapper.find('h2').text()).toBe('Edit outfit')
	expect((field(wrapper, 'Name').element as HTMLInputElement).value).toBe('Walk in the rain')
	expect((field(wrapper, 'Tags, separated by commas').element as HTMLInputElement).value).toBe('outdoors')
	// It can't be put into itself, nor into what is in it.
	await field(wrapper, 'Combos').setValue(true)
	expect(wrapper.findAll('.wdr-pick').map((choice) => choice.attributes('title'))).toEqual(['Rainy basics'])
	expect(unnamed(wrapper)).toEqual([])

	await button(wrapper, 'Take Any of: Shoes out').trigger('click')
	await flushPromises()
	// The button is gone, so the focus is on the list.
	expect(document.activeElement).toBe(wrapper.find(LAYERS).element)
	// Nothing changed places, so nothing but the members is written.
	await wrapper.find('form').trigger('submit')
	await flushPromises()
	const sent = w.server.sent('PUT', /^\/combos\//)
	expect(sent.headers['If-Match']).toBe(`"${w.outfit.etag}"`)
	expect((sent.body.members as Array<{ id: string, placement: unknown }>).map((member) => [member.id, member.placement])).toEqual([
		[ids[0], { x: 0.3, y: 0.3, scale: 1, rotation: 0, z: 0 }],
		[ids[1], null],
	])
	expect(w.server.writes).toEqual([`PUT /combos/${w.outfit.id}`])
	expect(router.currentRoute.value.name).toBe('outfit')
})

test('what the server refuses is said at the field, and the form stays', async () => {
	const w = dressed()
	const { wrapper, router } = await show(OutfitEdit, w.server)
	await field(wrapper, 'Name').setValue('Loop')
	w.server.fail('PUT', /^\/combos\//, 422, { code: 'validation_failed', message: 'Invalid.', fields: { members: 'A combo can\'t hold itself.', name: 'Taken.' } })
	await wrapper.find('form').trigger('submit')
	await flushPromises()
	expect(wrapper.findAll('.wdr-error').map((error) => error.text()).filter((text) => text !== '')).toEqual(['Some values are not valid.', 'Taken.', 'A combo can\'t hold itself.'])
	expect(field(wrapper, 'Name').attributes('aria-invalid')).toBe('true')
	expect(router.currentRoute.value.name).not.toBe('outfit')
})

test('someone else\'s change in the meantime is not overwritten', async () => {
	const w = dressed()
	const { wrapper } = await show(OutfitEdit, w.server, { wardrobe: w.outfit.wardrobe, id: w.outfit.id })
	const row = w.server.rows.combos.find((candidate) => candidate.id === w.outfit.id)!
	row.etag = 'changed'
	await wrapper.find(PICTURE).trigger('keydown', { key: 'ArrowLeft' })
	await wrapper.find('form').trigger('submit')
	await flushPromises()
	expect(wrapper.find('.wdr-error').text()).toBe('Someone else changed this in the meantime. Reload and try again.')
	expect(row.members).toEqual(w.outfit.members)
})

test('a piece is moved with the keyboard, up is further out', async () => {
	const w = dressed()
	const { wrapper } = await show(OutfitEdit, w.server)
	await pick(wrapper, 'Striped shirt', 'Grey trousers', 'Rain jacket')
	expect(levels(wrapper)).toEqual(['Layer 2: Rain jacket', 'Layer 1: Grey trousers, Striped shirt'])
	const press = async (key: string) => {
		await button(wrapper, 'Move Grey trousers').trigger('keydown', { key, altKey: true })
		await flushPromises()
		expect(document.activeElement).toBe(button(wrapper, 'Move Grey trousers').element)
		return levels(wrapper)
	}
	expect(await press('ArrowUp')).toEqual(['Layer 3: Rain jacket', 'Layer 2: Grey trousers', 'Layer 1: Striped shirt'])
	expect(await press('ArrowUp')).toEqual(['Layer 2: Rain jacket, Grey trousers', 'Layer 1: Striped shirt'])
	expect(await press('ArrowDown')).toEqual(['Layer 3: Rain jacket', 'Layer 2: Grey trousers', 'Layer 1: Striped shirt'])
	expect(await press('ArrowDown')).toEqual(['Layer 2: Rain jacket', 'Layer 1: Grey trousers, Striped shirt'])
})

test('what is not shared any more is a gap that is kept, moved or taken out', async () => {
	const w = dressed()
	const gap = { id: '00000000-0000-4000-8000-00000000aaaa', type: 'item', missing: true, item: null, item_wardrobe: null, combo: null, combo_wardrobe: null, category: null, layer: w.outer.id, keep_layers: true, placement: null }
	;(w.server.rows.combos.find((row) => row.id === w.outfit.id)!.members as unknown[]).push(gap)
	const { wrapper } = await show(OutfitEdit, w.server, { wardrobe: w.outfit.wardrobe, id: w.outfit.id })
	const name = 'An item that isn\'t shared with you any more'
	expect(levels(wrapper)[2]).toBe(`Layer 2: ${name}, Rain jacket In Rainy basics`)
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
	await pick(wrapper, 'Striped shirt', 'Plain shirt')
	await drag(wrapper, 'Plain shirt', 'new:1')
	w.server.fail('PUT', /^\/combos\//, 0, {})
	await wrapper.find('form').trigger('submit')
	await flushPromises()
	expect(wrapper.text()).toContain('The server can\'t be reached.')
	expect(levels(wrapper)).toEqual(['Layer 2: Plain shirt', 'Layer 1: Striped shirt'])
	await saved(wrapper, w.server)
	expect(w.server.rows.layers).toHaveLength(3)
	const made = w.server.rows.layers.at(-1)!
	expect((w.server.sent('PUT', /^\/combos\//).body.members as Array<{ layer: string | null }>).map((member) => member.layer)).toEqual([null, made.id])
	// Both tries were for the same outfit.
	expect(tries(w.server)).toHaveLength(2)
	expect(new Set(tries(w.server)).size).toBe(1)
})

test('a save that fails leaves borrowed things where they are', async () => {
	const w = dressed()
	winter(w.server)
	const bobs = w.server.rows.layers.find((layer) => layer.name === 'Long coat')!.wardrobe
	const capes = w.server.seed('categories', { wardrobe: bobs, name: 'Capes', default_layer: w.server.seed('layers', { wardrobe: bobs, name: 'Capes', position: 6 }).id })
	w.server.seed('items', { wardrobe: bobs, category: capes.id, name: 'Cape' })
	const { wrapper } = await show(OutfitEdit, w.server)
	await field(wrapper, 'Name').setValue('Borrowed')
	await pick(wrapper, 'Striped shirt', 'Cape')
	await field(wrapper, 'Combos').setValue(true)
	await pick(wrapper, 'Bob in winter')
	expect(names(wrapper)).toEqual(['Striped shirt', 'Knitted vest', 'Long coat', 'Cape'])
	w.server.fail('PUT', /^\/combos\//, 0, {})
	await wrapper.find('form').trigger('submit')
	await flushPromises()
	expect(names(wrapper)).toEqual(['Striped shirt', 'Knitted vest', 'Long coat', 'Cape'])
	await saved(wrapper, w.server)
	expect(w.server.writes.filter((write) => write.includes('/layers/'))).toEqual([])
})

test('a layer that was made elsewhere since the app was loaded is kept', async () => {
	const w = dressed()
	const row = w.server.rows.combos.find((candidate) => candidate.id === w.outfit.id)!
	const { wrapper } = await show(OutfitEdit, w.server, { wardrobe: OWN, id: w.outfit.id }, () => {
		const layer = w.server.seed('layers', { name: 'Made on a phone', position: 7 })
		;(row.members as Array<Record<string, unknown>>)[0]!.layer = layer.id
	})
	expect(levels(wrapper)).toContain('Layer 3: Striped shirt')
	await field(wrapper, 'Name').setValue('Another name')
	const sent = await saved(wrapper, w.server)
	expect(sent[0]!.layer).toBe(w.server.rows.layers.at(-1)!.id)
})

test('the name of a new outfit says nothing of things from other wardrobes', async () => {
	const w = dressed()
	winter(w.server)
	const { wrapper } = await show(OutfitEdit, w.server)
	const name = field(wrapper, 'Name').element as HTMLInputElement
	await pick(wrapper, 'Long coat')
	await field(wrapper, 'Combos').setValue(true)
	await pick(wrapper, 'Bob in winter')
	// Nothing is left to call it after, so the browser asks for a name.
	expect(name.placeholder).toBe('')
	expect(name.required).toBe(true)
	await field(wrapper, 'Items').setValue(true)
	await pick(wrapper, 'Striped shirt')
	expect(name.placeholder).toBe('Striped shirt')
	expect(name.required).toBe(false)
	await saved(wrapper, w.server)
	expect(w.server.sent('PUT', /^\/combos\//).body.name).toBe('Striped shirt')
})

test('a new outfit whose answer got lost is there once', async () => {
	const w = dressed()
	const { wrapper, router } = await show(OutfitEdit, w.server)
	await pick(wrapper, 'Striped shirt')
	w.server.fail('PUT', /^\/combos\//, 0, {})
	await wrapper.find('form').trigger('submit')
	await flushPromises()
	// It was stored all the same.
	const { body } = w.server.sent('PUT', /^\/combos\//)
	const count = w.server.rows.combos.length
	w.server.seed('combos', { ...body, id: written(w.server) })
	await pick(wrapper, 'Rain jacket')
	await wrapper.find('form').trigger('submit')
	await flushPromises()
	expect(w.server.rows.combos).toHaveLength(count + 1)
	expect(w.server.rows.combos.at(-1)!.members).toHaveLength(2)
	expect(router.currentRoute.value.name).toBe('outfit')
})

test('who leaves during a save stays if it fails', async () => {
	const w = dressed()
	const { wrapper, router } = await show(OutfitEdit, w.server)
	await router.push({ name: 'outfit-new' })
	await pick(wrapper, 'Striped shirt')
	let release = hold(w.server, /^\/combos\//)
	w.server.fail('PUT', /^\/combos\//, 0, {})
	await wrapper.find('form').trigger('submit')
	// What is changed now would be lost, and it is too late to cancel.
	expect(wrapper.find('.wdr-editor').attributes('inert')).toBeDefined()
	expect(wrapper.text()).not.toContain('Cancel')
	let left = router.push({ name: 'items' })
	await release()
	await left
	expect(router.currentRoute.value.name).toBe('outfit-new')
	expect(wrapper.text()).toContain('The server can\'t be reached.')

	release = hold(w.server, /^\/combos\//)
	await wrapper.find('form').trigger('submit')
	left = router.push({ name: 'items' })
	await release()
	await left
	await flushPromises()
	// Where the user wanted to go, not the outfit's page.
	expect(router.currentRoute.value.name).toBe('items')
	expect(w.server.rows.combos.at(-1)!.name).toBe('Striped shirt')
})

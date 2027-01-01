// SPDX-FileCopyrightText: Copyright 2026  Heinz Wiesinger, Amsterdam, The Netherlands
// SPDX-License-Identifier: AGPL-3.0-or-later

import { flushPromises } from '@vue/test-utils'
import { afterEach, expect, test } from 'vitest'
import OutfitsView from './OutfitsView.vue'
import { button, cleanup, dressed, field, show, unnamed } from '../testing/mount.ts'

afterEach(cleanup)

test('the outfits are listed as pictures, and the building blocks on request', async () => {
	const w = dressed()
	w.server.seed('items', { category: w.tops.id, name: 'Old shirt', state: 'retired' })
	const old = w.server.rows.items.at(-1)!
	w.server.seed('combos', { name: 'Yesterday', listed: true, tags: ['indoors'], members: [{ type: 'item', item: old.id }] })
	const { wrapper } = await show(OutfitsView, w.server)

	const cards = wrapper.findAll('.wdr-card')
	expect(cards.map((card) => card.find('a').text())).toEqual(['Walk in the rain', 'Yesterday'])
	expect(cards[0]!.find('a').attributes('href')).toBe(`/outfits/${w.outfit.wardrobe}/${w.outfit.id}`)
	expect(cards[0]!.findAll('.wdr-outfit__member')).toHaveLength(4)
	expect(cards[0]!.find('img').attributes('src')).toContain('size=256')
	expect(cards[0]!.find('.wdr-badge').exists()).toBe(false)
	expect(cards[1]!.find('.wdr-badge').text()).toBe('1 piece can\'t be worn')
	expect(wrapper.find('[role="status"]').text()).toBe('2 found')
	expect(button(wrapper, 'New outfit').attributes('href')).toBe('/outfits/new')
	expect(unnamed(wrapper)).toEqual([])

	// The tags that were seen can be filtered by.
	expect(field(wrapper, 'Tag').findAll('option').map((option) => option.text())).toEqual(['Any', 'indoors', 'outdoors'])
	await field(wrapper, 'Tag').setValue('indoors')
	await flushPromises()
	expect(wrapper.findAll('.wdr-card a').map((link) => link.text())).toEqual(['Yesterday'])
	expect(w.server.sent('GET', /^\/combos$/).query).toMatchObject({ listed: true, tag: 'indoors' })

	await field(wrapper, 'Tag').setValue('')
	const kind = field(wrapper, 'Show')
	;(kind.element as unknown as HTMLSelectElement).selectedIndex = 1
	await kind.trigger('change')
	await flushPromises()
	expect(wrapper.find('h2').text()).toBe('Building blocks')
	expect(wrapper.findAll('.wdr-card a').map((link) => link.text())).toEqual(['Rainy basics'])
})

test('a combo that grew too large is listed without a picture, next to the others', async () => {
	const w = dressed()
	let last = w.block.id as string
	for (let i = 1; i <= 10; i++) {
		last = w.server.seed('combos', { name: `Nested ${i}`, listed: i === 10, members: [{ type: 'combo', combo: last }, { type: 'combo', combo: last }] }).id
	}
	const { wrapper } = await show(OutfitsView, w.server)
	expect(wrapper.findAll('.wdr-card').map((card) => [card.find('a').text(), card.findAll('.wdr-outfit__member').length])).toEqual([['Nested 10', 0], ['Walk in the rain', 4]])
	expect(wrapper.find('[role="status"]').text()).toBe('2 found')
})

test('an empty list and a failure are said', async () => {
	const w = dressed()
	w.server.rows.combos.splice(0)
	const { wrapper } = await show(OutfitsView, w.server)
	expect(wrapper.find('[role="status"]').text()).toBe('Nothing here yet.')

	w.server.fail('GET', /^\/combos$/, 500, { code: 'internal', message: '' })
	await wrapper.find('form').trigger('submit')
	await flushPromises()
	expect(wrapper.find('[role="status"]').text()).toBe('The server answered with an error (500).')
})

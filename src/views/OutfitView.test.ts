// SPDX-FileCopyrightText: Copyright 2026  Heinz Wiesinger, Amsterdam, The Netherlands
// SPDX-License-Identifier: AGPL-3.0-or-later

import { flushPromises } from '@vue/test-utils'
import { afterEach, expect, test } from 'vitest'
import OutfitView from './OutfitView.vue'
import { button, cleanup, dressed, field, show, unnamed } from '../testing/mount.ts'

afterEach(cleanup)

test('an outfit is shown with its picture, what it is made of and its layers to switch', async () => {
	const w = dressed()
	const { wrapper } = await show(OutfitView, w.server, { wardrobe: w.outfit.wardrobe, id: w.outfit.id })
	expect(wrapper.find('h2').text()).toBe('Walk in the rain')
	expect(wrapper.findAll('.wdr-outfit__member')).toHaveLength(4)
	expect(wrapper.find('.wdr-outfit img').attributes('src')).toContain('size=1024')
	// By layer from the outermost in, and the layers have no names.
	expect(wrapper.findAll('.wdr-level').map((level) => [level.find('strong').text(), ...level.findAll('li').map((entry) => entry.text())])).toEqual([
		['In no layer', 'Any of: Shoes'],
		['Layer 2', 'Rain jacket'],
		['Layer 1', 'Grey trousers', 'Striped shirt'],
	])
	expect(wrapper.text()).not.toContain('Outerwear')
	expect(wrapper.find('.wdr-level a').attributes('href')).toBe(`/items/${w.jacket.wardrobe}/${w.jacket.id}`)
	const details = Object.fromEntries(wrapper.findAll('dt').map((term) => [term.text(), term.element.nextElementSibling?.textContent?.trim()]))
	expect(details).toEqual({ Tags: 'outdoors', Note: 'With an umbrella.' })
	expect(button(wrapper, 'Wear this').attributes('href')).toBe(`/outfits/${w.outfit.wardrobe}/${w.outfit.id}/wear`)
	expect(button(wrapper, 'Edit').attributes('href')).toBe(`/outfits/${w.outfit.wardrobe}/${w.outfit.id}/edit`)
	expect(unnamed(wrapper)).toEqual([])

	// Without the outer layer: what is under the jacket.
	expect((field(wrapper, 'Layer 2').element as HTMLInputElement).checked).toBe(true)
	await field(wrapper, 'Layer 2').setValue(false)
	expect(wrapper.findAll('.wdr-outfit__member').map((piece) => piece.text() || piece.find('img').attributes('alt'))).toEqual(['Striped shirt', 'Grey trousers', 'Any of: Shoes'])
	await field(wrapper, 'Layer 2').setValue(true)
	expect(wrapper.findAll('.wdr-outfit__member')).toHaveLength(4)
})

test('an outfit is deleted only after asking, and one that is only shared to look at can\'t be changed', async () => {
	const w = dressed()
	const { wrapper, router } = await show(OutfitView, w.server, { wardrobe: w.outfit.wardrobe, id: w.outfit.id })
	await button(wrapper, 'Delete').trigger('click')
	expect(w.server.writes).toEqual([])
	await button(wrapper, 'Delete for good').trigger('click')
	await flushPromises()
	expect(w.server.writes).toEqual([`DELETE /combos/${w.outfit.id}`])
	expect(router.currentRoute.value.name).toBe('outfits')
	cleanup()

	const other = dressed()
	other.server.wardrobes[0]!.permission = 'view'
	const seen = await show(OutfitView, other.server, { wardrobe: other.outfit.wardrobe, id: other.outfit.id })
	expect(seen.wrapper.findAll('button, a').map((candidate) => candidate.text()).filter((text) => ['Edit', 'Delete'].includes(text))).toEqual([])
	expect(button(seen.wrapper, 'Wear this').exists()).toBe(true)
})

test('an outfit that is not there is said to be not there', async () => {
	const w = dressed()
	const { wrapper } = await show(OutfitView, w.server, { wardrobe: w.outfit.wardrobe, id: 'none' })
	expect(wrapper.find('[role="status"]').text()).toBe('This doesn\'t exist, or is not shared with you.')
})

test('what is not shared any more is said', async () => {
	const w = dressed()
	const gap = { id: '00000000-0000-4000-8000-00000000aaaa', type: 'item', missing: true, item: null, item_wardrobe: null, combo: null, combo_wardrobe: null, category: null, layer: null, keep_layers: true, placement: null }
	;(w.server.rows.combos.find((row) => row.id === w.outfit.id)!.members as unknown[]).push(gap)
	const { wrapper } = await show(OutfitView, w.server, { wardrobe: w.outfit.wardrobe, id: w.outfit.id })
	expect(wrapper.findAll('.wdr-outfit__member')).toHaveLength(4)
	expect(wrapper.text()).toContain('1 more piece isn\'t shared with you any more.')
})

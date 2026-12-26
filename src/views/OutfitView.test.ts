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
	// By layer from the body outwards, and the layers have no names.
	expect(wrapper.findAll('.wdr-level').map((level) => [level.find('strong').text(), ...level.findAll('li').map((entry) => entry.text())])).toEqual([
		['Layer 1', 'Striped shirt', 'Grey trousers'],
		['Layer 2', 'Rain jacket'],
		['In no layer', 'Any of: Shoes'],
	])
	expect(wrapper.text()).not.toContain('Outerwear')
	expect(wrapper.find('.wdr-level a').attributes('href')).toBe(`/items/${w.shirt.wardrobe}/${w.shirt.id}`)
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

test('arranging stores where a piece was moved to, with the version that was read', async () => {
	const w = dressed()
	const [shirt, block] = w.outfit.members as Array<{ id: string }>
	const { wrapper } = await show(OutfitView, w.server, { wardrobe: w.outfit.wardrobe, id: w.outfit.id })
	expect(wrapper.findAll('button.wdr-outfit__member')).toHaveLength(0)
	await button(wrapper, 'Arrange the picture').trigger('click')
	expect(unnamed(wrapper)).toEqual([])
	const etag = w.outfit.etag

	await wrapper.find(`[data-path="${shirt!.id}"]`).trigger('keydown', { key: 'ArrowLeft' })
	await flushPromises()
	let sent = w.server.sent('PUT', /^\/combos\//)
	expect(sent.headers['If-Match']).toBe(`"${etag}"`)
	expect(sent.body).toMatchObject({ wardrobe: w.outfit.wardrobe, name: 'Walk in the rain', note: 'With an umbrella.', tags: ['outdoors'], listed: true })
	const members = sent.body.members as Array<{ id: string, placement: { x: number, z: number } | null }>
	expect(members.map((member) => member.id)).toEqual((w.outfit.members as Array<{ id: string }>).map((member) => member.id))
	expect(members[0]!.placement).toMatchObject({ x: 0.48, y: 0.34, scale: 1, rotation: 0, z: 3 })
	expect(members[1]!.placement).toBeNull()

	// The next move is made from what was stored, with its version.
	const stored = w.server.rows.combos.find((row) => row.id === w.outfit.id)!.etag
	expect(stored).not.toBe(etag)
	await wrapper.find(`[data-path="${shirt!.id}"]`).trigger('keydown', { key: 'ArrowLeft' })
	await flushPromises()
	sent = w.server.sent('PUT', /^\/combos\//)
	expect(sent.headers['If-Match']).toBe(`"${stored}"`)
	expect((sent.body.members as typeof members)[0]!.placement).toMatchObject({ x: 0.46, z: 4 })

	// The nested combo moves as a block.
	await wrapper.findAll('button.wdr-outfit__member').find((piece) => piece.attributes('data-path')?.startsWith(block!.id))!.trigger('keydown', { key: 'ArrowDown' })
	await flushPromises()
	expect((w.server.sent('PUT', /^\/combos\//).body.members as typeof members)[1]!.placement).toMatchObject({ x: 0.5, y: 0.52 })

	await button(wrapper, 'Arrange everything automatically').trigger('click')
	await flushPromises()
	expect((w.server.sent('PUT', /^\/combos\//).body.members as typeof members).map((member) => member.placement)).toEqual([null, null, null])
	expect(wrapper.findAll('button').some((candidate) => candidate.text() === 'Arrange everything automatically')).toBe(false)
})

test('a change by someone else in the meantime is said, and nothing is overwritten', async () => {
	const w = dressed()
	const [shirt] = w.outfit.members as Array<{ id: string }>
	const { wrapper } = await show(OutfitView, w.server, { wardrobe: w.outfit.wardrobe, id: w.outfit.id })
	await button(wrapper, 'Arrange the picture').trigger('click')
	w.server.rows.combos.find((row) => row.id === w.outfit.id)!.etag = 'changed'
	await wrapper.find(`[data-path="${shirt!.id}"]`).trigger('keydown', { key: 'ArrowLeft' })
	await flushPromises()
	expect(wrapper.find('.wdr-error').text()).toBe('Someone else changed this in the meantime. Reload and try again.')
	expect((w.server.rows.combos.find((row) => row.id === w.outfit.id)!.members as Array<{ placement: unknown }>)[0]!.placement).toBeNull()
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
	expect(seen.wrapper.findAll('button, a').map((candidate) => candidate.text()).filter((text) => ['Edit', 'Delete', 'Arrange the picture'].includes(text))).toEqual([])
	expect(button(seen.wrapper, 'Wear this').exists()).toBe(true)
})

test('an outfit that is not there is said to be not there', async () => {
	const w = dressed()
	const { wrapper } = await show(OutfitView, w.server, { wardrobe: w.outfit.wardrobe, id: 'none' })
	expect(wrapper.find('[role="status"]').text()).toBe('This doesn\'t exist, or is not shared with you.')
})

test('what is not shared any more is said, and moving a piece keeps it', async () => {
	const w = dressed()
	const gap = { id: '00000000-0000-4000-8000-00000000aaaa', type: 'item', missing: true, item: null, item_wardrobe: null, combo: null, combo_wardrobe: null, category: null, layer: null, keep_layers: true, placement: null }
	;(w.server.rows.combos.find((row) => row.id === w.outfit.id)!.members as unknown[]).push(gap)
	const { wrapper } = await show(OutfitView, w.server, { wardrobe: w.outfit.wardrobe, id: w.outfit.id })
	expect(wrapper.findAll('.wdr-outfit__member')).toHaveLength(4)
	expect(wrapper.text()).toContain('1 more piece isn\'t shared with you any more.')
	await button(wrapper, 'Arrange the picture').trigger('click')
	await wrapper.find('button.wdr-outfit__member').trigger('keydown', { key: 'ArrowLeft' })
	await flushPromises()
	expect((w.server.sent('PUT', /^\/combos\//).body.members as unknown[]).at(-1)).toEqual(gap)
})

// SPDX-FileCopyrightText: Copyright 2026  Heinz Wiesinger, Amsterdam, The Netherlands
// SPDX-License-Identifier: AGPL-3.0-or-later

import type { Outfit } from '../outfit/load.ts'

import { afterEach, expect, test } from 'vitest'
import OutfitPicture from './OutfitPicture.vue'
import { Api } from '../api/api.ts'
import { loadOutfit } from '../outfit/load.ts'
import { createStore } from '../store.ts'
import { cleanup, dressed, show, unnamed } from '../testing/mount.ts'

afterEach(cleanup)

/**
 * The picture of the outfit of `dressed()`.
 *
 * @param props what else the picture is given
 * @param change what is done to the outfit before it is drawn
 */
async function picture(props: Record<string, unknown> = {}, change: (outfit: Outfit) => void = () => {}) {
	const w = dressed()
	const store = createStore(new Api(w.server))
	await store.load()
	const outfit = await loadOutfit(store.api, store, w.outfit.wardrobe, w.outfit.id)
	change(outfit)
	const { wrapper } = await show(OutfitPicture, w.server, { outfit, ...props })
	const members = outfit.members.map((member) => member.id)
	return { w, wrapper, outfit, members }
}

/**
 * The centre of what is drawn for a path, in hundredths of the picture.
 *
 * @param style the style of the element
 */
function centre(style: string): [number, number] {
	const value = (name: string) => Number(new RegExp(`${name}: ([-0-9.]+)%`).exec(style)?.[1])
	return [Math.round(value('left') + value('width') / 2), Math.round(value('top') + value('height') / 2)]
}

test('every piece is drawn where the arrangement puts it: an image with its name, or the name', async () => {
	const { wrapper, members } = await picture()
	const pieces = wrapper.findAll('.wdr-outfit__member')
	// In the order they are drawn: the main layer, the outer one, then
	// what has no layer.
	expect(pieces.map((piece) => piece.find('img').exists() ? `image: ${piece.find('img').attributes('alt')}` : piece.text())).toEqual([
		'image: Striped shirt',
		'Grey trousers',
		'Rain jacket',
		'Any of: Shoes',
	])
	expect(pieces[0]!.find('img').attributes('src')).toContain('/photos/')
	expect(pieces[0]!.find('img').attributes('src')).toContain('size=512')
	expect(pieces[0]!.attributes('data-path')).toBe(members[0])
	// The nested combo is arranged by itself, so its jacket is over the
	// shirt, not beside it; the trousers are below, the shoes at the
	// bottom.
	const at = pieces.map((piece) => centre(piece.attributes('style') ?? ''))
	expect(at[0]).toEqual(at[2])
	expect(at[1]![1]).toBeGreaterThan(at[0]![1])
	expect(at[3]![1]).toBeGreaterThan(at[1]![1])
	expect(wrapper.attributes('aria-label')).toBe('Picture of Walk in the rain')
	expect(wrapper.findAll('button')).toHaveLength(0)
	expect(unnamed(wrapper)).toEqual([])
})

test('a layer that is switched off is not drawn', async () => {
	const { wrapper, w } = await picture({ hidden: [99] })
	expect(wrapper.findAll('.wdr-outfit__member')).toHaveLength(4)
	await wrapper.setProps({ hidden: [w.outer.position] })
	expect(wrapper.findAll('.wdr-outfit__member').map((piece) => piece.text() || piece.find('img').attributes('alt'))).toEqual(['Striped shirt', 'Grey trousers', 'Any of: Shoes'])
	await wrapper.setProps({ hidden: [w.outer.position, w.main.position] })
	expect(wrapper.findAll('.wdr-outfit__member').map((piece) => piece.text())).toEqual(['Any of: Shoes'])
})

test('a piece is moved with the keyboard, and stays where it is in its layer', async () => {
	const { wrapper, members } = await picture({ editable: true })
	const pieces = wrapper.findAll('button.wdr-outfit__member')
	expect(pieces).toHaveLength(4)
	expect(pieces[0]!.attributes('aria-label')).toContain('Striped shirt: move with the arrow keys')
	expect(unnamed(wrapper)).toEqual([])
	const before = centre(pieces[0]!.attributes('style') ?? '')

	await pieces[0]!.trigger('keydown', { key: 'ArrowRight' })
	await pieces[0]!.trigger('keydown', { key: 'ArrowDown', shiftKey: true })
	await pieces[0]!.trigger('keydown', { key: '+' })
	await pieces[0]!.trigger('keydown', { key: 'r' })
	await pieces[0]!.trigger('keydown', { key: 'a' })
	await pieces[0]!.trigger('keydown', { key: 'Delete' })
	const placed = wrapper.emitted('place') as Array<[string, { x: number, y: number, scale: number, rotation: number, z: number } | null]>
	expect(placed.map(([member]) => member)).toEqual([members[0], members[0], members[0], members[0], members[0]])
	expect(Math.round(placed[0]![1]!.x * 100)).toBe(before[0] + 2)
	expect(Math.round(placed[0]![1]!.y * 100)).toBe(before[1])
	expect(Math.round(placed[1]![1]!.y * 100)).toBe(before[1] + 10)
	expect(placed[2]![1]).toMatchObject({ scale: 1.1 })
	expect(placed[3]![1]).toMatchObject({ rotation: 15 })
	// It is the first of the three members by its layer.
	expect(placed[0]![1]!.z).toBe(0)
	expect(placed[4]![1]).toBeNull()
})

test('a piece of a nested combo moves the combo as a block, from where the block is', async () => {
	const { wrapper, members } = await picture({ editable: true })
	const trousers = wrapper.findAll('button.wdr-outfit__member')[1]!
	await trousers.trigger('keydown', { key: 'ArrowLeft' })
	expect(wrapper.emitted('place')).toEqual([[members[1], { x: 0.48, y: 0.5, scale: 1, rotation: 0, z: 1 }]])
})

test('a piece that has a place is moved from there, and a z puts it in front of nothing further out', async () => {
	const { wrapper, members } = await picture({ editable: true }, (outfit) => {
		outfit.members[0]!.placement = { x: 0.2, y: 0.3, scale: 2, rotation: 90, z: 7 }
	})
	// Its z only counts in its layer, where the trousers are, too.
	expect(wrapper.findAll('.wdr-outfit__member').map((piece) => piece.attributes('data-path'))[1]).toBe(members[0])
	const shirt = wrapper.find(`[data-path="${members[0]}"]`)
	expect(centre(shirt.attributes('style') ?? '')).toEqual([20, 30])
	expect(shirt.attributes('style')).toContain('rotate(90deg)')
	await shirt.trigger('keydown', { key: 'ArrowUp' })
	expect(wrapper.emitted('place')).toEqual([[members[0], { x: 0.2, y: 0.28, scale: 2, rotation: 90, z: 7 }]])
})

test('a piece is dragged by as much of the picture as the pointer moves', async () => {
	const { wrapper, members } = await picture({ editable: true }, (outfit) => {
		outfit.members[0]!.placement = { x: 0.5, y: 0.5, scale: 1, rotation: 0, z: 0 }
	})
	wrapper.element.getBoundingClientRect = () => ({ left: 0, top: 0, width: 300, height: 400 }) as DOMRect
	const shirt = wrapper.find(`[data-path="${members[0]}"]`)
	await shirt.trigger('pointerdown', { pointerId: 1, clientX: 150, clientY: 200 })
	await shirt.trigger('pointermove', { pointerId: 1, clientX: 180, clientY: 100 })
	// While it is dragged it is drawn where it is, and nothing is stored.
	expect(centre(wrapper.find(`[data-path="${members[0]}"]`).attributes('style') ?? '')).toEqual([60, 25])
	expect(wrapper.emitted('place')).toBeUndefined()
	await shirt.trigger('pointerup', { pointerId: 1, clientX: 180, clientY: 100 })
	expect(wrapper.emitted('place')).toEqual([[members[0], { x: 0.6, y: 0.25, scale: 1, rotation: 0, z: 0 }]])

	// A click that moves nothing places nothing.
	await shirt.trigger('pointerdown', { pointerId: 2, clientX: 10, clientY: 10 })
	await shirt.trigger('pointerup', { pointerId: 2, clientX: 10, clientY: 10 })
	expect(wrapper.emitted('place')).toHaveLength(1)
})

test('a piece is drawn with its cut-out, also when the photo has a pretty image on a background', async () => {
	const plain = await picture()
	expect(plain.wrapper.find('img[alt="Striped shirt"]').attributes('src')).toContain('/displayed?')
	cleanup()

	const { wrapper } = await picture({}, (outfit) => {
		for (const leaf of Object.values(outfit.leaves)) {
			if (leaf.item?.photo) {
				leaf.item.photo.has_mask = true
			}
		}
	})
	expect(wrapper.find('img[alt="Striped shirt"]').attributes('src')).toContain('/cutout?')
})

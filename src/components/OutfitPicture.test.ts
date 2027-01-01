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

test('the grips scale and turn a piece around its centre', async () => {
	const { wrapper, members, outfit } = await picture({ editable: true }, (outfit) => {
		outfit.members[0]!.placement = { x: 0.5, y: 0.5, scale: 1, rotation: 0, z: 0 }
	})
	wrapper.element.getBoundingClientRect = () => ({ left: 0, top: 0, width: 300, height: 400 }) as DOMRect
	expect(wrapper.find('.wdr-outfit__frame').exists()).toBe(false)
	await wrapper.find(`[data-path="${members[0]}"]`).trigger('focus')
	expect(centre(wrapper.find('.wdr-outfit__frame').attributes('style') ?? '')).toEqual([50, 50])
	const pull = async (grip: string, from: [number, number], to: [number, number], more = {}) => {
		const handle = wrapper.find(`.wdr-outfit__grip--${grip}`)
		await handle.trigger('pointerdown', { pointerId: 1, clientX: from[0], clientY: from[1] })
		await handle.trigger('pointermove', { pointerId: 1, clientX: to[0], clientY: to[1], ...more })
		await handle.trigger('pointerup', { pointerId: 1, clientX: to[0], clientY: to[1] })
		return (wrapper.emitted('place') as Array<[string, unknown]>).at(-1)
	}
	// Also over the edge of the picture the grips can be reached.
	await wrapper.setProps({ outfit: { ...outfit, members: outfit.members.map((member, index) => (index === 0 ? { ...member, placement: { x: 1.1, y: 0.5, scale: 1, rotation: 0, z: 0 } } : member)) } })
	expect(wrapper.find('.wdr-outfit__grip--scale').attributes('style')).toContain('left: 97%')
	await wrapper.setProps({ outfit })
	// Twice as far from the centre is twice as large.
	expect(await pull('scale', [180, 240], [210, 280])).toEqual([members[0], { x: 0.5, y: 0.5, scale: 2, rotation: 0, z: 0 }])
	// From above the centre to the right of it is a quarter.
	expect(await pull('turn', [150, 150], [200, 200])).toEqual([members[0], { x: 0.5, y: 0.5, scale: 1, rotation: 90, z: 0 }])
	expect(await pull('turn', [150, 150], [199, 190], { shiftKey: true })).toMatchObject([members[0], { rotation: 75 }])

	// Beside the pieces nothing is selected.
	await wrapper.find('.wdr-outfit__pieces').trigger('pointerdown')
	expect(wrapper.find('.wdr-outfit__frame').exists()).toBe(false)
})

test.each([1.02, 1.1, 1.2, -0.1])('a grip that is held inside the picture works as if it were at its corner (x = %f)', async (x) => {
	const { wrapper, members } = await picture({ editable: true }, (outfit) => {
		outfit.members[0]!.placement = { x, y: 0.5, scale: 1, rotation: 0, z: 0 }
	})
	wrapper.element.getBoundingClientRect = () => ({ left: 0, top: 0, width: 300, height: 400 }) as DOMRect
	await wrapper.find(`[data-path="${members[0]}"]`).trigger('focus')
	const part = (style: string, name: string) => Number(new RegExp(`${name}: ([-0-9.]+)%`).exec(style)![1]) / 100
	const frame = wrapper.find('.wdr-outfit__frame').attributes('style')!
	const [halfWidth, halfHeight] = [part(frame, 'width') * 150, part(frame, 'height') * 200]
	const pull = async (act: string, dx: number, dy: number) => {
		const grip = wrapper.find(`.wdr-outfit__grip--${act}`)
		const from = { clientX: part(grip.attributes('style')!, 'left') * 300, clientY: part(grip.attributes('style')!, 'top') * 400 }
		await grip.trigger('pointerdown', { pointerId: 1, ...from })
		await grip.trigger('pointermove', { pointerId: 1, clientX: from.clientX + dx, clientY: from.clientY + dy })
		await grip.trigger('pointerup', { pointerId: 1 })
		return (wrapper.emitted('place') as Array<[string, { scale: number, rotation: number }]>).at(-1)![1]
	}
	// Half as far out again as the corner is, and half of the way back.
	expect((await pull('scale', halfWidth / 2, halfHeight / 2)).scale).toBeCloseTo(1.5, 3)
	expect((await pull('scale', -halfWidth / 2, -halfHeight / 2)).scale).toBeCloseTo(0.5, 3)
	// Beyond the centre it stays small, and doesn't grow again.
	expect((await pull('scale', -halfWidth * 3, -halfHeight * 3)).scale).toBe(0.01)
	expect((await pull('turn', halfHeight, halfHeight)).rotation).toBeCloseTo(90, 3)
})

test('a piece that shares its zone keeps the size it is drawn at when it is first moved or turned', async () => {
	const { w, outfit } = await picture()
	// The jacket next to the shirt, both without a place of their own.
	const own = { ...outfit.members[0]!, id: 'second' } as Outfit['members'][number]
	const two = { ...outfit, members: [outfit.members[0]!, own], leaves: { ...outfit.leaves, second: { ...outfit.leaves[outfit.members[0]!.id]!, path: ['second'] } } }
	const { wrapper } = await show(OutfitPicture, w.server, { outfit: two, editable: true })
	wrapper.element.getBoundingClientRect = () => ({ left: 0, top: 0, width: 300, height: 400 }) as DOMRect
	const piece = wrapper.find('[data-path="second"]')
	const width = () => /width: [^;]+/.exec(wrapper.find('[data-path="second"]').attributes('style')!)![0]
	const before = width()
	await piece.trigger('pointerdown', { pointerId: 1, clientX: 150, clientY: 150 })
	await piece.trigger('pointermove', { pointerId: 1, clientX: 180, clientY: 150 })
	expect(width()).toBe(before)
	await piece.trigger('pointerup', { pointerId: 1 })
	const turn = wrapper.find('.wdr-outfit__grip--turn')
	await turn.trigger('pointerdown', { pointerId: 1, clientX: 200, clientY: 80 })
	await turn.trigger('pointermove', { pointerId: 1, clientX: 260, clientY: 120 })
	expect(width()).toBe(before)
	await turn.trigger('pointerup', { pointerId: 1 })
	await piece.trigger('keydown', { key: 'ArrowLeft' })
	expect((wrapper.emitted('place') as Array<[string, { scale: number }]>).map(([, placement]) => placement.scale)).toEqual([0.85, 0.85, 0.85])
})

test('a drag ends when its piece is gone, or when the pointer goes up elsewhere', async () => {
	const { wrapper, outfit, members } = await picture({ editable: true })
	wrapper.element.getBoundingClientRect = () => ({ left: 0, top: 0, width: 300, height: 400 }) as DOMRect
	const start = async (path: string) => {
		const piece = wrapper.find(`[data-path="${path}"]`)
		await piece.trigger('pointerdown', { pointerId: 1, clientX: 150, clientY: 200 })
		await piece.trigger('pointermove', { pointerId: 1, clientX: 180, clientY: 200 })
		return piece
	}
	// Taken out with another finger, and the first one never comes up.
	await start(members[0]!)
	await wrapper.setProps({ outfit: { ...outfit, members: outfit.members.slice(1) } })
	await start(`${members[1]}/${Object.keys(outfit.leaves).find((path) => path.startsWith(members[1]!))!.split('/')[1]}`)
	document.body.dispatchEvent(new PointerEvent('pointerup', { pointerId: 1, bubbles: true }))
	expect(wrapper.emitted('place')).toMatchObject([[members[1], { x: 0.6 }]])
	await wrapper.setProps({ outfit })
	const shirt = await start(members[0]!)
	await shirt.trigger('pointerup', { pointerId: 1 })
	expect(wrapper.emitted('place')).toHaveLength(2)
})

test('a piece can\'t be moved out of reach, by pointer or keyboard, nor can what is seen of a combo', async () => {
	const { wrapper, outfit, members } = await picture({ editable: true })
	wrapper.element.getBoundingClientRect = () => ({ left: 0, top: 0, width: 300, height: 400 }) as DOMRect
	type Placed = { x: number, y: number, scale: number, rotation: number, z: number }
	let now = outfit
	const pieces = Object.keys(outfit.leaves)
	const block = pieces.find((path) => path.startsWith(`${members[1]}/`))!
	const press = async (path: string, key: string, times: number) => {
		for (let i = 0; i < times; i++) {
			const count = wrapper.emitted('place')?.length ?? 0
			await wrapper.find(`[data-path="${path}"]`).trigger('focus')
			await wrapper.find(`[data-path="${path}"]`).trigger('keydown', { key, shiftKey: true })
			const [member, placement] = (wrapper.emitted('place') as Array<[string, Placed]>).at(-1) ?? []
			if ((wrapper.emitted('place')?.length ?? 0) > count) {
				expect(Math.max(Math.abs(placement!.x), Math.abs(placement!.y))).toBeLessThanOrEqual(10)
				now = { ...now, members: now.members.map((one) => (one.id === member ? { ...one, placement: placement! } as typeof one : one)) }
				await wrapper.setProps({ outfit: now })
			}
		}
	}
	const seen = () => {
		const style = wrapper.find('.wdr-outfit__frame').attributes('style')!
		const value = (name: string) => Number(new RegExp(`${name}: ([-0-9.]+)%`).exec(style)?.[1])
		return [value('left') + value('width') / 2, value('top') + value('height') / 2]
	}
	await press(members[0]!, 'ArrowRight', 130)
	expect(seen()[0]).toBeCloseTo(100)
	await press(members[0]!, 'ArrowUp', 130)
	expect(seen()[1]).toBeCloseTo(0)
	await press(block, 'ArrowDown', 130)
	expect(seen()[1]).toBeCloseTo(100, 1)
	// Larger and larger it stays there, too, until the server's limits.
	await press(block, '+', 60)
	expect(seen()[1]).toBeGreaterThanOrEqual(-0.1)
	expect(seen()[1]).toBeLessThanOrEqual(100.1)

	const shirt = wrapper.find(`[data-path="${members[0]}"]`)
	await shirt.trigger('pointerdown', { pointerId: 1, clientX: 290, clientY: 10 })
	await shirt.trigger('pointermove', { pointerId: 1, clientX: 9000, clientY: -9000 })
	await shirt.trigger('pointermove', { pointerId: 1, clientX: -9000, clientY: 9000 })
	await shirt.trigger('pointerup', { pointerId: 1 })
	expect((wrapper.emitted('place') as Array<[string, Placed]>).at(-1)![1]).toMatchObject({ x: 0, y: 1 })
})

test('a click that shakes a little selects a piece and moves nothing', async () => {
	const { wrapper, members } = await picture({ editable: true })
	wrapper.element.getBoundingClientRect = () => ({ left: 0, top: 0, width: 300, height: 400 }) as DOMRect
	const shirt = wrapper.find(`[data-path="${members[0]}"]`)
	const before = shirt.attributes('style')
	const pull = async (element: typeof shirt, ...to: Array<[number, number]>) => {
		await element.trigger('pointerdown', { pointerId: 1, clientX: 150, clientY: 200 })
		for (const [clientX, clientY] of to) {
			await element.trigger('pointermove', { pointerId: 1, clientX, clientY })
		}
		const style = shirt.attributes('style')
		await element.trigger('pointerup', { pointerId: 1 })
		return style
	}
	expect(await pull(shirt, [151, 200], [153, 203])).toBe(before)
	expect(wrapper.find('.wdr-outfit__frame').exists()).toBe(true)
	expect(await pull(wrapper.find('.wdr-outfit__grip--scale'), [152, 202])).toBe(before)
	expect(await pull(wrapper.find('.wdr-outfit__grip--turn'), [146, 200])).toBe(before)
	expect(wrapper.emitted('place')).toBeUndefined()
	// Once it is a drag it can also end near where it began.
	await pull(shirt, [180, 200], [153, 200])
	expect(wrapper.emitted('place')).toHaveLength(1)
})

test.each([0.01, 0.03, 40, 100])('turning leaves the size as it is (%f)', async (scale) => {
	const { wrapper, members } = await picture({ editable: true }, (outfit) => {
		outfit.members[0]!.placement = { x: 0.5, y: 0.5, scale, rotation: 0, z: 0 }
	})
	wrapper.element.getBoundingClientRect = () => ({ left: 0, top: 0, width: 300, height: 400 }) as DOMRect
	await wrapper.find(`[data-path="${members[0]}"]`).trigger('focus')
	const grip = wrapper.find('.wdr-outfit__grip--turn')
	await grip.trigger('pointerdown', { pointerId: 1, clientX: 150, clientY: 150 })
	await grip.trigger('pointermove', { pointerId: 1, clientX: 200, clientY: 210 })
	await grip.trigger('pointerup', { pointerId: 1 })
	expect(wrapper.emitted('place')).toMatchObject([[members[0], { x: 0.5, y: 0.5, scale }]])
})

test('a combo is scaled and turned around what is seen of it', async () => {
	const { wrapper, members } = await picture({ editable: true, selected: null })
	wrapper.element.getBoundingClientRect = () => ({ left: 0, top: 0, width: 300, height: 400 }) as DOMRect
	await wrapper.findAll('button.wdr-outfit__member')[1]!.trigger('focus')
	const middle = () => {
		const style = wrapper.find('.wdr-outfit__frame').attributes('style') ?? ''
		const value = (name: string) => Number(new RegExp(`${name}: ([-0-9.]+)%`).exec(style)?.[1])
		return [value('left') + value('width') / 2, value('top') + value('height') / 2]
	}
	const before = middle()
	const centreY = before[1]! * 4
	const handle = wrapper.find('.wdr-outfit__grip--scale')
	await handle.trigger('pointerdown', { pointerId: 1, clientX: 150, clientY: centreY + 50 })
	await handle.trigger('pointermove', { pointerId: 1, clientX: 150, clientY: centreY + 100 })
	// While it grows it stays where it is.
	expect(middle()[0]).toBeCloseTo(before[0]!)
	expect(middle()[1]).toBeCloseTo(before[1]!)
	await handle.trigger('pointercancel', { pointerId: 1 })
	expect(wrapper.emitted('place')).toBeUndefined()
	await handle.trigger('pointerdown', { pointerId: 1, clientX: 150, clientY: centreY + 50 })
	await handle.trigger('pointermove', { pointerId: 1, clientX: 150, clientY: centreY + 100 })
	await handle.trigger('pointerup', { pointerId: 1 })
	expect(wrapper.emitted('place')).toMatchObject([[members[1], { scale: 2, rotation: 0 }]])
})

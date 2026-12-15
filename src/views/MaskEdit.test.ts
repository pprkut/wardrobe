// SPDX-FileCopyrightText: Copyright 2026  Heinz Wiesinger, Amsterdam, The Netherlands
// SPDX-License-Identifier: AGPL-3.0-or-later

import { flushPromises } from '@vue/test-utils'
import { afterEach, beforeEach, expect, test, vi } from 'vitest'
import MaskEdit from './MaskEdit.vue'
import { button, cleanup, field, show, unnamed, world } from '../testing/mount.ts'

/** What was done to any canvas, in order. */
let painted: string[] = []

beforeEach(() => {
	painted = []
	// The test environment loads no images and paints on no canvas:
	// images load at once here, and a canvas writes down what is done.
	vi.stubGlobal('Image', class {
		onload: (() => void) | null = null
		naturalWidth = 300
		naturalHeight = 400
		set src(value: string) {
			painted.push(`load ${value.replace(/[0-9a-f-]{36}/g, 'ID').replace(/&v=\d+/, '')}`)
			queueMicrotask(() => this.onload?.())
		}
	})
	const surface = new Proxy({} as Record<string, unknown>, {
		get: (target, name: string) => {
			if (name === 'getImageData') {
				return () => ({ data: new Uint8ClampedArray(4) })
			}
			return name in target
				? target[name]
				: (...args: unknown[]) => painted.push(`${name}(${args.filter((arg) => typeof arg === 'number').map((arg) => Math.round(Number(arg))).join(',')})`)
		},
		set: (target, name: string, value) => {
			target[name] = value
			if (name === 'globalCompositeOperation') {
				painted.push(String(value))
			}
			return true
		},
	})
	vi.spyOn(HTMLCanvasElement.prototype, 'getContext').mockReturnValue(surface as unknown as CanvasRenderingContext2D)
	vi.spyOn(HTMLCanvasElement.prototype, 'toBlob').mockImplementation(function(this: HTMLCanvasElement, done: BlobCallback, type?: string) {
		painted.push(`toBlob ${this.width}x${this.height}`)
		done(new Blob(['mask'], { type }))
	})
})

afterEach(() => {
	cleanup()
	vi.unstubAllGlobals()
	vi.restoreAllMocks()
})

/**
 * A world with a photo to cut out.
 *
 * @param fields what else the photo has
 */
function one(fields: Record<string, unknown> = {}) {
	const w = world()
	const item = w.server.seed('items', { category: w.tops.id, name: 'Striped shirt' })
	const photo = w.server.seed('photos', { item: item.id, has_original: true, displayed: 'original', width: 3000, height: 4000, ...fields })
	return { ...w, item, photo }
}

test('what is painted over is hidden, in the size of the photo, and can be taken back', async () => {
	const w = one()
	const { wrapper, router } = await show(MaskEdit, w.server, { wardrobe: w.photo.wardrobe, id: w.photo.id })
	await flushPromises()
	expect(painted[0]).toBe('load /fake/photos/ID/original?wardrobe=ID&size=1024')
	expect(painted.filter((line) => line.startsWith('load'))).toHaveLength(1)
	expect(unnamed(wrapper)).toEqual([])
	const canvas = wrapper.find('canvas')
	expect([canvas.element.width, canvas.element.height]).toEqual([300, 400])
	expect(canvas.attributes('aria-label')).toContain('Brush at 50 % from the left, 50 % from the top.')
	expect(button(wrapper, 'Undo').attributes('disabled')).toBeDefined()
	expect(wrapper.findAll('button').some((candidate) => candidate.text() === 'Show the photo as it is')).toBe(false)

	// With the keyboard: the brush goes left and up, and paints.
	await canvas.trigger('keydown', { key: 'ArrowLeft', shiftKey: true })
	await canvas.trigger('keydown', { key: 'ArrowUp' })
	expect(canvas.attributes('aria-label')).toContain('Brush at 40 % from the left, 48 % from the top.')
	await canvas.trigger('keydown', { key: ' ' })
	// With a pointer: a line, with a brush that brings back.
	canvas.element.getBoundingClientRect = () => ({ left: 10, top: 20, width: 150, height: 200 }) as DOMRect
	await field(wrapper, 'Brings back').setValue(true)
	await field(wrapper, 'Size of the brush').setValue(20)
	await canvas.trigger('pointerdown', { pointerId: 1, clientX: 10, clientY: 20 })
	await canvas.trigger('pointermove', { pointerId: 1, clientX: 85, clientY: 120 })
	await canvas.trigger('pointerup', { pointerId: 1 })
	await canvas.trigger('pointermove', { pointerId: 1, clientX: 160, clientY: 220 })
	await button(wrapper, 'Hide everything').trigger('click')
	await button(wrapper, 'Undo').trigger('click')
	expect(button(wrapper, 'Redo').attributes('disabled')).toBeUndefined()

	painted = []
	await button(wrapper, 'Save the cut-out').trigger('click')
	await flushPromises()
	expect(painted).toEqual([
		'source-over',
		'clearRect(0,0,3000,4000)',
		// Without a mask, everything is kept to begin with.
		'fillRect(0,0,3000,4000)',
		// The dab: 8 % of the width, at 40 % and 48 %.
		'destination-out',
		'beginPath()',
		'arc(1200,1920,120,0,6)',
		'fill()',
		// The line: from the corner to the middle, 20 % of the width.
		'source-over',
		'beginPath()',
		'arc(0,0,300,0,6)',
		'fill()',
		'beginPath()',
		'moveTo(0,0)',
		'lineTo(1500,2000)',
		'stroke()',
		'source-over',
		// Black, with what is kept in white on it.
		'fillRect(0,0,3000,4000)',
		'drawImage(0,0)',
		'toBlob 3000x4000',
	])
	expect(w.server.uploads).toEqual([{ path: `/photos/${w.photo.id}/mask`, type: 'image/png', size: 4 }])
	expect(w.server.sent('PUT', /mask$/).query).toEqual({ wardrobe: w.photo.wardrobe })
	expect(router.currentRoute.value).toMatchObject({ name: 'item', params: { id: w.item.id } })
})

test('a photo that has a mask starts from it, and the mask can be removed', async () => {
	const w = one({ has_mask: true, displayed: 'cutout' })
	const { wrapper, router } = await show(MaskEdit, w.server, { wardrobe: w.photo.wardrobe, id: w.photo.id })
	await flushPromises()
	expect(painted.filter((line) => line.startsWith('load'))).toEqual([
		'load /fake/photos/ID/original?wardrobe=ID&size=1024',
		'load /fake/photos/ID/mask?wardrobe=ID&size=1024',
	])
	painted = []
	await button(wrapper, 'Show everything').trigger('click')
	await button(wrapper, 'Undo').trigger('click')
	await button(wrapper, 'Redo').trigger('click')
	painted = []
	await button(wrapper, 'Save the cut-out').trigger('click')
	await flushPromises()
	// The stored mask, in the photo's size, under what was painted.
	expect(painted.slice(0, 5)).toEqual(['source-over', 'clearRect(0,0,3000,4000)', 'drawImage(0,0,3000,4000)', 'source-over', 'fillRect(0,0,3000,4000)'])
	expect(router.currentRoute.value.name).toBe('item')
	cleanup()

	const again = await show(MaskEdit, w.server, { wardrobe: w.photo.wardrobe, id: w.photo.id })
	await flushPromises()
	await button(again.wrapper, 'Show the photo as it is').trigger('click')
	await flushPromises()
	expect(w.server.writes.at(-1)).toBe(`DELETE /photos/${w.photo.id}/mask`)
	expect(w.server.rows.photos[0]).toMatchObject({ has_mask: false, displayed: 'original' })
	expect(again.router.currentRoute.value.name).toBe('item')
})

test('a mask the server refuses is said, and the drawing stays', async () => {
	const w = one()
	const { wrapper, router } = await show(MaskEdit, w.server, { wardrobe: w.photo.wardrobe, id: w.photo.id })
	await flushPromises()
	await button(wrapper, 'Hide everything').trigger('click')
	w.server.fail('PUT', /mask$/, 422, { code: 'mask_empty', message: 'The mask hides the whole photo.' })
	await button(wrapper, 'Save the cut-out').trigger('click')
	await flushPromises()
	expect(wrapper.find('[role="status"]').text()).toBe('The mask hides the whole photo.')
	expect(button(wrapper, 'Undo').attributes('disabled')).toBeUndefined()
	expect(router.currentRoute.value.name).not.toBe('item')
})

test('the item\'s page leads to the cut-out of each photo that has a file', async () => {
	const w = one()
	const { default: ItemView } = await import('./ItemView.vue')
	const { wrapper } = await show(ItemView, w.server, { wardrobe: w.item.wardrobe, id: w.item.id })
	await flushPromises()
	expect(button(wrapper, 'Cut out photo 1').attributes('href')).toBe(`/photos/${w.photo.wardrobe}/${w.photo.id}/mask`)
})

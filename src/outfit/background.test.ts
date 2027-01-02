// SPDX-FileCopyrightText: Copyright 2026  Heinz Wiesinger, Amsterdam, The Netherlands
// SPDX-License-Identifier: AGPL-3.0-or-later

import type { Pixels } from './background.ts'

import { expect, test } from 'vitest'
import { findBackground, hiddenBy, patchLevels, PLAIN } from './background.ts'

type Colour = [number, number, number]

const WIDTH = 120
const HEIGHT = 160

/**
 * A drawn photo with a little noise, the same each time.
 *
 * @param colour the colour of each place
 * @param noise how far a value may be off
 */
function draw(colour: (x: number, y: number) => Colour, noise = 2): Pixels {
	const data = new Uint8ClampedArray(WIDTH * HEIGHT * 4)
	let seed = 7
	for (let at = 0; at < WIDTH * HEIGHT; at++) {
		seed = (seed * 1103515245 + 12345) % 2147483648
		const off = Math.round((seed / 2147483648 * 2 - 1) * noise)
		const parts = colour(at % WIDTH, Math.floor(at / WIDTH))
		parts.forEach((part, index) => {
			data[at * 4 + index] = part + off
		})
		data[at * 4 + 3] = 255
	}
	return { width: WIDTH, height: HEIGHT, data }
}

const inside = (x: number, y: number, left: number, top: number, right: number, bottom: number) => x >= left && x < right && y >= top && y < bottom
/** A garment: a body and two sleeves. */
const garment = (x: number, y: number) => inside(x, y, 35, 20, 85, 140) || inside(x, y, 15, 20, 35, 90) || inside(x, y, 85, 20, 105, 90)

/**
 * How much of a photo is hidden wrongly or shown wrongly, as a part of it.
 *
 * @param hidden the mask that was found
 * @param kept what belongs to the item
 */
function wrong(hidden: Uint8ClampedArray, kept: (x: number, y: number) => boolean): number {
	return hidden.reduce((sum, value, at) => sum + (kept(at % WIDTH, Math.floor(at / WIDTH)) === (value < 200) ? 0 : 1), 0) / hidden.length
}

test.each<[string, Colour, Colour]>([
	['red on white', [255, 255, 255], [180, 30, 40]],
	['black on light grey', [238, 238, 238], [20, 20, 22]],
	['beige on a blue sheet', [90, 120, 170], [210, 190, 160]],
	['off-white on white', [255, 255, 255], [232, 228, 218]],
])('a plain background is found: %s', (_, ground, cloth) => {
	const found = findBackground(draw((x, y) => (garment(x, y) ? cloth : ground)))
	expect(found.plain).toBeGreaterThan(0.95)
	expect(found.tolerance).not.toBeNull()
	expect(wrong(hiddenBy(found.levels, WIDTH, found.tolerance!), garment)).toBeLessThan(0.01)
})

test('light that falls off towards a side is still one background', () => {
	const found = findBackground(draw((x, y) => (garment(x, y) ? [40, 60, 90] : [240 - x / 15, 240 - x / 15, 238 - x / 15])))
	expect(wrong(hiddenBy(found.levels, WIDTH, found.tolerance!), garment)).toBeLessThan(0.01)
})

test('a colour of the background inside the item stays', () => {
	const print = (x: number, y: number) => inside(x, y, 50, 50, 70, 70)
	const found = findBackground(draw((x, y) => (garment(x, y) && !print(x, y) ? [30, 30, 90] : [255, 255, 255])))
	expect(wrong(hiddenBy(found.levels, WIDTH, found.tolerance!), garment)).toBeLessThan(0.01)
})

test('white on white, and light grey on light grey, are refused instead of broken', () => {
	expect(findBackground(draw((x, y) => (garment(x, y) ? [254, 254, 254] : [255, 255, 255]))).tolerance).toBeNull()
	expect(findBackground(draw((x, y) => (garment(x, y) ? [236, 236, 237] : [238, 238, 238]))).tolerance).toBeNull()
	// Only its folds differ from the background: what would be left is shreds.
	const folds = (x: number, y: number) => garment(x, y) && x % 9 < 2
	expect(findBackground(draw((x, y) => (folds(x, y) ? [205, 205, 205] : [250, 250, 250]))).tolerance).toBeNull()
})

test('a background that isn\'t plain is refused', () => {
	const found = findBackground(draw((x, y) => (garment(x, y) ? [180, 30, 40] : [(x * 7) % 256, (y * 5) % 256, 120])))
	expect(found.plain).toBeLessThan(PLAIN)
	expect(found.tolerance).toBeNull()
})

test.each<[string, (x: number, y: number) => boolean]>([
	['checks', (x, y) => (Math.floor(x / 20) + Math.floor(y / 20)) % 2 === 0],
	['stripes', (_, y) => Math.floor(y / 20) % 2 === 0],
	['narrow stripes', (x) => x % 20 < 6],
])('a background of two greys goes as a whole: %s', (_, second) => {
	for (const [one, other] of [[255, 245], [240, 225], [230, 205], [225, 190]] as const) {
		const found = findBackground(draw((x, y) => (garment(x, y) ? [180, 30, 40] : second(x, y) ? [one, one, one] : [other, other, other])))
		expect(found.tolerance, `${one} and ${other}`).not.toBeNull()
		expect(wrong(hiddenBy(found.levels, WIDTH, found.tolerance!), garment), `${one} and ${other}`).toBeLessThan(0.01)
	}
})

test('an item that reaches over the edges is not taken for a pattern', () => {
	const trousers = (x: number, y: number) => inside(x, y, 25, 0, 55, HEIGHT) || inside(x, y, 65, 0, 95, HEIGHT)
	const found = findBackground(draw((x, y) => (trousers(x, y) ? [215, 215, 200] : [255, 255, 255])))
	expect(wrong(hiddenBy(found.levels, WIDTH, found.tolerance!), trousers)).toBeLessThan(0.01)
})

test('a click hides the gap inside a strap, and the shadow under a shoe, and not the item', () => {
	const strap = (x: number, y: number) => inside(x, y, 40, 20, 80, 70) && !inside(x, y, 46, 26, 74, 70)
	const bag = (x: number, y: number) => strap(x, y) || inside(x, y, 25, 70, 95, 130)
	const shadow = (x: number, y: number) => inside(x, y, 25, 130, 95, 140)
	const photo = draw((x, y) => (bag(x, y) ? [150, 30, 60] : shadow(x, y) ? [190, 190, 192] : [255, 255, 255]))
	const found = findBackground(photo)
	const before = hiddenBy(found.levels, WIDTH, found.tolerance!)
	const at = (x: number, y: number) => y * WIDTH + x
	expect([before[at(5, 5)], before[at(60, 50)], before[at(60, 135)]]).toEqual([255, 0, 0])
	const gap = hiddenBy(patchLevels(photo, 60 / WIDTH, 50 / HEIGHT), WIDTH, 12)
	expect([gap[at(60, 50)], gap[at(43, 50)], gap[at(60, 100)], gap[at(5, 5)]]).toEqual([255, 0, 0, 0])
	const under = hiddenBy(patchLevels(photo, 60 / WIDTH, 135 / HEIGHT), WIDTH, 12)
	expect([under[at(60, 135)], under[at(60, 100)]]).toEqual([255, 0])
})

test('the pixels next to what is hidden are hidden by half', () => {
	expect([...hiddenBy(new Uint8Array([0, 0, 90, 90, 90]), 5, 10)]).toEqual([255, 255, 128, 0, 0])
	// The end of a row isn't next to the start of the following one.
	expect([...hiddenBy(new Uint8Array([90, 90, 0, 90, 90, 90]), 3, 10)]).toEqual([0, 128, 255, 0, 0, 128])
})

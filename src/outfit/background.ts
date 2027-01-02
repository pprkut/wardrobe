// SPDX-FileCopyrightText: Copyright 2026  Heinz Wiesinger, Amsterdam, The Netherlands
// SPDX-License-Identifier: AGPL-3.0-or-later

/** An image as a canvas gives it: red, green, blue and alpha per pixel. */
export interface Pixels {
	width: number
	height: number
	data: Uint8ClampedArray
}

/** The background of a photo, as its edges show it. */
export interface Background {
	/** Its colour: red, green and blue. */
	colour: [number, number, number]
	/** How much of the photo's edges has that colour, from 0 to 1. */
	plain: number
	/**
	 * For each pixel, how much a pixel may differ from the colour for the
	 * background to reach it from the edges of the photo.
	 */
	levels: Uint8Array
	/** The difference that hides the background and not the item; null if none does. */
	tolerance: number | null
}

/** Below this part of the edges, a background isn't plain. */
export const PLAIN = 0.6
/** How far a pixel of the edges may be from their colour to count as it. */
const SPREAD = 40
/** A fill that leaves more than this part of the edges, in more stretches than an item has there, leaves a pattern. */
const PATTERN = 0.08
const STRETCHES = 4
/** The differences that are tried. */
const FIRST = 3
const LAST = 60
/** How much more may be hidden while the tolerance grows, before it is taken to eat into the item. */
const STILL = 0.012
/** For how many steps it must stay so. */
const STEPS = 4
/** What is kept must be more than this part of the photo, and in pieces, not shreds. */
const LEAST = 0.02
const SHREDS = 0.12
/** An outline this long for its area, and this much of it nearly in the background's colour: the item is broken. */
const RAGGED = 14
const WEAK = 0.7

/**
 * A pixel's colour, on white where it is clear.
 *
 * @param pixels the image
 * @param at the index of the pixel
 */
function colourAt(pixels: Pixels, at: number): [number, number, number] {
	const { data } = pixels
	const alpha = data[at * 4 + 3]! / 255
	const on = (value: number) => Math.round(value * alpha + 255 * (1 - alpha))
	return [on(data[at * 4]!), on(data[at * 4 + 1]!), on(data[at * 4 + 2]!)]
}

/**
 * How far each pixel is from a colour: the largest difference of its
 * three parts.
 *
 * @param pixels the image
 * @param colour the colour
 */
function distances(pixels: Pixels, colour: [number, number, number]): Uint8Array {
	const count = pixels.width * pixels.height
	const far = new Uint8Array(count)
	for (let at = 0; at < count; at++) {
		const [red, green, blue] = colourAt(pixels, at)
		far[at] = Math.max(Math.abs(red - colour[0]), Math.abs(green - colour[1]), Math.abs(blue - colour[2]))
	}
	return far
}

/**
 * The pixels at the edges of an image, in the order of a walk around it.
 *
 * @param width its width
 * @param height its height
 */
function walk(width: number, height: number): number[] {
	const all: number[] = []
	for (let x = 0; x < width; x++) {
		all.push(x)
	}
	for (let y = 1; y < height; y++) {
		all.push(y * width + width - 1)
	}
	for (let x = width - 2; x >= 0 && height > 1; x--) {
		all.push((height - 1) * width + x)
	}
	for (let y = height - 2; y > 0 && width > 1; y--) {
		all.push(y * width)
	}
	return all
}

/**
 * How much must be allowed for a fill to get from some pixels to each
 * other one. So one pass answers for every tolerance: what a fill with a
 * tolerance reaches are the pixels whose level is not above it.
 *
 * @param far how far each pixel is from the colour that is filled
 * @param width the width of the image
 * @param from where the fill starts
 */
export function fillLevels(far: Uint8Array, width: number, from: number[]): Uint8Array {
	const levels = new Uint8Array(far.length).fill(255)
	const seen = new Uint8Array(far.length)
	const waiting: number[][] = Array.from({ length: 256 }, () => [])
	for (const at of from) {
		if (seen[at] === 0) {
			seen[at] = 1
			waiting[far[at]!]!.push(at)
		}
	}
	for (let level = 0; level < 256; level++) {
		const list = waiting[level]!
		// Grows while it is gone through.
		for (let next = 0; next < list.length; next++) {
			const at = list[next]!
			levels[at] = level
			const x = at % width
			for (const beside of [x > 0 ? at - 1 : -1, x < width - 1 ? at + 1 : -1, at - width, at + width]) {
				if (beside >= 0 && beside < far.length && seen[beside] === 0) {
					seen[beside] = 1
					waiting[Math.max(level, far[beside]!)]!.push(beside)
				}
			}
		}
		waiting[level] = []
	}
	return levels
}

/**
 * How much of what is kept is shreds: pixels without room for a square of
 * five around or beside them. A fill that broke into an item of nearly
 * the background's colour leaves folds and seams of it.
 *
 * @param levels what the fill needs for each pixel
 * @param width the width of the image
 * @param tolerance what it is allowed
 */
function shreds(levels: Uint8Array, width: number, tolerance: number): { kept: number, thin: number } {
	const height = levels.length / width
	const solid = new Uint8Array(levels.length)
	// Sums over the image, so that a square is looked up and not counted.
	const sums = new Uint32Array((width + 1) * (height + 1))
	let kept = 0
	for (let y = 0; y < height; y++) {
		let row = 0
		for (let x = 0; x < width; x++) {
			const is = levels[y * width + x]! > tolerance ? 1 : 0
			kept += is
			row += is
			sums[(y + 1) * (width + 1) + x + 1] = sums[y * (width + 1) + x + 1]! + row
		}
	}
	for (let y = 0; y + 5 <= height; y++) {
		for (let x = 0; x + 5 <= width; x++) {
			const sum = sums[(y + 5) * (width + 1) + x + 5]! - sums[y * (width + 1) + x + 5]! - sums[(y + 5) * (width + 1) + x]! + sums[y * (width + 1) + x]!
			if (sum === 25) {
				for (let dy = 0; dy < 5; dy++) {
					solid.fill(1, (y + dy) * width + x, (y + dy) * width + x + 5)
				}
			}
		}
	}
	let whole = 0
	for (const is of solid) {
		whole += is
	}
	return { kept, thin: kept - whole }
}

/**
 * Whether the outline of what is kept is that of an item the fill broke
 * into: long for its area, and for the most part barely different from
 * what is hidden.
 *
 * @param levels what the fill needs for each pixel
 * @param width the width of the image
 * @param tolerance what it is allowed
 */
function broken(levels: Uint8Array, width: number, tolerance: number): boolean {
	let kept = 0
	let outline = 0
	let weak = 0
	for (let at = 0; at < levels.length; at++) {
		if (levels[at]! <= tolerance) {
			continue
		}
		kept++
		const x = at % width
		if ((x > 0 && levels[at - 1]! <= tolerance) || (x < width - 1 && levels[at + 1]! <= tolerance)
			|| (at >= width && levels[at - width]! <= tolerance) || (at + width < levels.length && levels[at + width]! <= tolerance)) {
			outline++
			weak += levels[at]! <= tolerance * 2 + 4 ? 1 : 0
		}
	}
	return outline > RAGGED * Math.sqrt(kept) && weak > WEAK * outline
}

/**
 * Whether a fill leaves much of the photo's edges that looks like more
 * background and not like an item: an item that reaches the edges covers
 * a few stretches of them, the second colour of a pattern many.
 *
 * @param levels what the fill needs for each pixel
 * @param width the width of the image
 * @param tolerance what it is allowed
 */
function leavesPattern(levels: Uint8Array, width: number, tolerance: number): boolean {
	const ring = walk(width, levels.length / width)
	let left = 0
	let stretches = 0
	ring.forEach((at, index) => {
		if (levels[at]! > tolerance) {
			left++
			stretches += levels[ring.at(index - 1)!]! > tolerance ? 0 : 1
		}
	})
	return left > PATTERN * ring.length && stretches > STRETCHES
}

/**
 * Looks for a plain background and for how much its colour may differ.
 *
 * As more is allowed, the fill first takes the whole background, then for
 * a while nearly nothing, then it breaks into the item. What is wanted is
 * in that while. With two colours close to each other, like checks or
 * stripes, there is such a while before the second one is reached, too;
 * it is passed over. Where there is none, or what is left is in shreds,
 * the item is too much like its background.
 *
 * @param pixels the photo
 */
export function findBackground(pixels: Pixels): Background {
	const { width, height } = pixels
	const around = walk(width, height)
	const colours = around.map((at) => colourAt(pixels, at)).sort((a, b) => (a[0] + a[1] + a[2]) - (b[0] + b[1] + b[2]))
	const colour = colours[colours.length >> 1] ?? [255, 255, 255]
	const within = (most: number) => colours.filter((one) => one.every((part, index) => Math.abs(part - colour[index]!) <= most)).length / Math.max(1, colours.length)
	const levels = fillLevels(distances(pixels, colour), width, around)

	const hidden = new Array<number>(256).fill(0)
	for (const level of levels) {
		hidden[level]!++
	}
	for (let level = 1; level < 256; level++) {
		hidden[level]! += hidden[level - 1]!
	}
	let tolerance: number | null = null
	const plain = within(SPREAD)
	if (plain >= PLAIN) {
		for (let first = FIRST; first + STEPS <= LAST; first++) {
			let last = first
			while (last < LAST && hidden[last + 1]! - hidden[first]! <= STILL * levels.length) {
				last++
			}
			if (last - first < STEPS) {
				continue
			}
			// Nearer to where it begins: what comes after is the item.
			const found = Math.round(first + (last - first) * 0.4)
			if (leavesPattern(levels, width, found)) {
				first = last
				continue
			}
			const { kept, thin } = shreds(levels, width, found)
			tolerance = kept >= LEAST * levels.length && thin <= SHREDS * kept && !broken(levels, width, found) ? found : null
			break
		}
	}
	return { colour, plain, levels, tolerance }
}

/**
 * How much a fill must be allowed to get from one place to each pixel,
 * by the colour around that place.
 *
 * @param pixels the photo
 * @param x how far from the left, as a part of its width
 * @param y how far from the top, as a part of its height
 */
export function patchLevels(pixels: Pixels, x: number, y: number): Uint8Array {
	const column = Math.min(pixels.width - 1, Math.max(0, Math.floor(x * pixels.width)))
	const row = Math.min(pixels.height - 1, Math.max(0, Math.floor(y * pixels.height)))
	const at = row * pixels.width + column
	return fillLevels(distances(pixels, colourAt(pixels, at)), pixels.width, [at])
}

/**
 * How much of each pixel a fill hides, from 0 to 255: all of what it
 * reaches, and half of what is next to that, where item and background
 * are mixed in one pixel.
 *
 * @param levels what the fill needs for each pixel
 * @param width the width of the image
 * @param tolerance what it is allowed
 */
export function hiddenBy(levels: Uint8Array, width: number, tolerance: number): Uint8ClampedArray {
	const hidden = new Uint8ClampedArray(levels.length)
	for (let at = 0; at < levels.length; at++) {
		if (levels[at]! > tolerance) {
			continue
		}
		hidden[at] = 255
		const x = at % width
		for (const beside of [x > 0 ? at - 1 : -1, x < width - 1 ? at + 1 : -1, at - width, at + width]) {
			if (beside >= 0 && beside < levels.length && levels[beside]! > tolerance) {
				hidden[beside] = 128
			}
		}
	}
	return hidden
}

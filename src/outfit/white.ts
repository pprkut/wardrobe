// SPDX-FileCopyrightText: Copyright 2026  Heinz Wiesinger, Amsterdam, The Netherlands
// SPDX-License-Identifier: AGPL-3.0-or-later

// The correction of a photo's colours from something white in it, as the
// server does it (lib/Photo/White.php, docs/item-pictures.md). The examples
// in api/fixtures/white.json hold the two together.

import type { Pixels } from './background.ts'

export type Colour = [number, number, number]

const PAPER = 240
const DARKEST = 64
const CLIPPED = 253
const COLOURED = 0.35

/**
 * @param white a colour as the API has it, `#rrggbb`
 */
export function parseWhite(white: string): Colour {
	return [1, 3, 5].map((at) => Number.parseInt(white.slice(at, at + 2), 16)) as Colour
}

/**
 * @param colour red, green and blue
 */
export function formatWhite(colour: Colour): string {
	return `#${colour.map((part) => part.toString(16).padStart(2, '0')).join('')}`
}

/**
 * Why a colour can't be something white; null if it can.
 *
 * @param white the colour in the photo
 */
export function whiteProblem(white: Colour): 'too_dark' | 'too_bright' | 'coloured' | null {
	const strongest = Math.max(...white)
	const weakest = Math.min(...white)
	if (strongest < DARKEST) {
		return 'too_dark'
	}
	if (strongest >= CLIPPED && weakest < CLIPPED) {
		return 'too_bright'
	}
	return weakest < COLOURED * strongest ? 'coloured' : null
}

/**
 * How much light a value of sRGB stands for, from 0 to 1.
 *
 * @param value from 0 to 255
 */
function light(value: number): number {
	const part = value / 255
	return part <= 0.04045 ? part / 12.92 : ((part + 0.055) / 1.055) ** 2.4
}

/**
 * What becomes of each value of red, green and blue.
 *
 * @param white the colour of the white thing in the photo
 */
export function whiteTables(white: Colour): [number[], number[], number[]] {
	const goal = light(Math.max(PAPER, ...white))
	return white.map((part) => {
		const factor = goal / light(part)
		return Array.from({ length: 256 }, (_, value) => {
			const lit = Math.min(1, light(value) * factor)
			return Math.floor((lit <= 0.0031308 ? lit * 12.92 : 1.055 * lit ** (1 / 2.4) - 0.055) * 255 + 0.5)
		})
	}) as [number[], number[], number[]]
}

/**
 * Corrects the colours of an image in place.
 *
 * @param pixels red, green, blue and alpha of each pixel
 * @param white the colour of the white thing in it
 */
export function correct(pixels: Uint8ClampedArray, white: Colour): void {
	const [red, green, blue] = whiteTables(white)
	for (let at = 0; at < pixels.length; at += 4) {
		pixels[at] = red[pixels[at]!]!
		pixels[at + 1] = green[pixels[at + 1]!]!
		pixels[at + 2] = blue[pixels[at + 2]!]!
	}
}

/**
 * The colour around a place in a photo: the middle one of a small square,
 * so that a speck or a fold of the paper doesn't count.
 *
 * @param pixels the photo
 * @param x how far from the left, as a part of its width
 * @param y how far from the top, as a part of its height
 */
export function colourAround(pixels: Pixels, x: number, y: number): Colour {
	const reach = Math.max(1, Math.round(Math.max(pixels.width, pixels.height) / 150))
	const middle = [Math.floor(x * pixels.width), Math.floor(y * pixels.height)] as const
	const parts: [number[], number[], number[]] = [[], [], []]
	for (let row = Math.max(0, middle[1] - reach); row <= Math.min(pixels.height - 1, middle[1] + reach); row++) {
		for (let column = Math.max(0, middle[0] - reach); column <= Math.min(pixels.width - 1, middle[0] + reach); column++) {
			const at = (row * pixels.width + column) * 4
			parts.forEach((values, part) => values.push(pixels.data[at + part]!))
		}
	}
	return parts.map((values) => values.sort((a, b) => a - b)[values.length >> 1] ?? 0) as Colour
}

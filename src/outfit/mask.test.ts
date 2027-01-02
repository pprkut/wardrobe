// SPDX-FileCopyrightText: Copyright 2026  Heinz Wiesinger, Amsterdam, The Netherlands
// SPDX-License-Identifier: AGPL-3.0-or-later

import type { Stroke, Surface } from './mask.ts'

import { expect, test } from 'vitest'
import { Drawing, maskToKept, paintKept } from './mask.ts'

/**
 * A canvas that writes down what is done to it.
 */
function recorder() {
	const calls: string[] = []
	const surface = new Proxy({} as Record<string, unknown>, {
		get: (target, name: string) => (name in target ? target[name] : (...args: unknown[]) => calls.push(`${name}(${args.map((arg) => (typeof arg === 'number' ? Math.round(arg * 100) / 100 : typeof arg)).join(',')})`)),
		set: (target, name: string, value) => {
			target[name] = value
			if (name === 'globalCompositeOperation' || name === 'lineWidth') {
				calls.push(`${name}=${String(value)}`)
			}
			return true
		},
	})
	return { calls, surface: surface as unknown as Surface }
}

test('what was drawn can be taken back and brought back, until something new is drawn', () => {
	const drawing = new Drawing()
	const stroke = (x: number): Stroke => ({ mode: 'hide', size: 0.1, points: [[x, 0]] })
	drawing.add(stroke(1))
	drawing.add(stroke(2))
	drawing.undo()
	expect(drawing.strokes.map((one) => one.points[0]![0])).toEqual([1])
	drawing.redo()
	expect(drawing.strokes.map((one) => one.points[0]![0])).toEqual([1, 2])
	drawing.undo()
	drawing.add(stroke(3))
	drawing.redo()
	expect(drawing.strokes.map((one) => one.points[0]![0])).toEqual([1, 3])
	drawing.undo()
	drawing.undo()
	drawing.undo()
	expect(drawing.strokes).toEqual([])
})

test('a changed stroke is a step of its own, and one step while the slider is held', () => {
	const drawing = new Drawing()
	const stroke = (size: number): Stroke => ({ mode: 'hide', size, points: [] })
	const sizes = () => drawing.strokes.map((one) => one.size)
	drawing.add(stroke(1))
	drawing.add(stroke(2))
	drawing.replaceLast(stroke(3), false)
	drawing.replaceLast(stroke(4), true)
	expect(sizes()).toEqual([1, 4])
	drawing.undo()
	expect(sizes()).toEqual([1, 2])
	drawing.redo()
	expect(sizes()).toEqual([1, 4])
})

test('without a mask everything is kept, and strokes hide and bring back in the size of the canvas', () => {
	const { calls, surface } = recorder()
	paintKept(surface, 200, 100, null, [
		{ mode: 'hide', size: 0.1, points: [[0.5, 0.5], [0.75, 0.5]] },
		{ mode: 'show', size: 0.05, points: [[0.25, 0.2]] },
		{ mode: 'hide', size: 0, points: [], everything: true },
		{ mode: 'show', size: 0.1, points: [] },
	])
	expect(calls).toEqual([
		'globalCompositeOperation=source-over',
		'clearRect(0,0,200,100)',
		'fillRect(0,0,200,100)',
		// A line of a tenth of the width from the middle to the right.
		'globalCompositeOperation=destination-out',
		'beginPath()',
		'arc(100,50,10,0,6.28)',
		'fill()',
		'lineWidth=20',
		'beginPath()',
		'moveTo(100,50)',
		'lineTo(150,50)',
		'stroke()',
		// A dab.
		'globalCompositeOperation=source-over',
		'beginPath()',
		'arc(50,20,5,0,6.28)',
		'fill()',
		// Everything hidden; a stroke without a point is nothing.
		'globalCompositeOperation=destination-out',
		'fillRect(0,0,200,100)',
		'globalCompositeOperation=source-over',
		'globalCompositeOperation=source-over',
	])
})

test('with a mask the painting starts from what it keeps', () => {
	const { calls, surface } = recorder()
	paintKept(surface, 40, 30, {} as CanvasImageSource, [])
	expect(calls).toEqual(['globalCompositeOperation=source-over', 'clearRect(0,0,40,30)', 'drawImage(object,0,0,40,30)', 'globalCompositeOperation=source-over'])
})

test('a mask becomes white that is as opaque as the mask is bright', () => {
	const pixels = new Uint8ClampedArray([255, 255, 255, 255, 0, 0, 0, 255, 128, 128, 128, 255])
	maskToKept(pixels)
	expect([...pixels]).toEqual([255, 255, 255, 255, 255, 255, 255, 0, 255, 255, 255, 128])
})

// SPDX-FileCopyrightText: Copyright 2026  Heinz Wiesinger, Amsterdam, The Netherlands
// SPDX-License-Identifier: AGPL-3.0-or-later

/**
 * One movement of the brush over a photo, or the whole photo at once.
 * Positions and the size are parts of the photo's width and height, so
 * that a stroke drawn on the small image on the screen is the same on
 * the mask in the photo's full size.
 */
export interface Stroke {
	mode: 'hide' | 'show'
	/** The diameter of the brush, as a part of the width. */
	size: number
	points: Array<[number, number]>
	/** The whole photo, whatever the points. */
	everything?: boolean
}

/**
 * The strokes of a session, with what was taken back.
 */
export class Drawing {
	strokes: Stroke[] = []
	undone: Stroke[] = []

	add(stroke: Stroke): void {
		this.strokes.push(stroke)
		this.undone = []
	}

	undo(): void {
		const stroke = this.strokes.pop()
		if (stroke !== undefined) {
			this.undone.push(stroke)
		}
	}

	redo(): void {
		const stroke = this.undone.pop()
		if (stroke !== undefined) {
			this.strokes.push(stroke)
		}
	}
}

/** What of a canvas the painting needs. */
export type Surface = Pick<CanvasRenderingContext2D, 'globalCompositeOperation' | 'fillStyle' | 'strokeStyle' | 'lineWidth' | 'lineCap' | 'lineJoin' | 'clearRect' | 'fillRect' | 'drawImage' | 'beginPath' | 'moveTo' | 'lineTo' | 'stroke' | 'arc' | 'fill'>

/**
 * Paints what is kept of a photo: opaque where it is kept, clear where
 * it is hidden.
 *
 * @param surface the canvas to paint on
 * @param width its width
 * @param height its height
 * @param base what was kept before, in the same form; null if everything was
 * @param strokes the strokes since, in their order
 */
export function paintKept(surface: Surface, width: number, height: number, base: CanvasImageSource | null, strokes: Stroke[]): void {
	surface.globalCompositeOperation = 'source-over'
	surface.clearRect(0, 0, width, height)
	surface.fillStyle = '#fff'
	surface.strokeStyle = '#fff'
	surface.lineCap = 'round'
	surface.lineJoin = 'round'
	if (base === null) {
		surface.fillRect(0, 0, width, height)
	} else {
		surface.drawImage(base, 0, 0, width, height)
	}
	for (const stroke of strokes) {
		surface.globalCompositeOperation = stroke.mode === 'show' ? 'source-over' : 'destination-out'
		if (stroke.everything === true) {
			surface.fillRect(0, 0, width, height)
			continue
		}
		const [first, ...rest] = stroke.points
		if (first === undefined) {
			continue
		}
		const brush = Math.max(1, stroke.size * width)
		// A dab where the stroke begins, so that a click leaves a mark.
		surface.beginPath()
		surface.arc(first[0] * width, first[1] * height, brush / 2, 0, 2 * Math.PI)
		surface.fill()
		if (rest.length > 0) {
			surface.lineWidth = brush
			surface.beginPath()
			surface.moveTo(first[0] * width, first[1] * height)
			for (const [x, y] of rest) {
				surface.lineTo(x * width, y * height)
			}
			surface.stroke()
		}
	}
	surface.globalCompositeOperation = 'source-over'
}

/**
 * Turns the pixels of a mask (white is kept, black is hidden) into the
 * form the painting works with: white, and as opaque as the mask is
 * bright.
 *
 * @param pixels red, green, blue and alpha of each pixel; changed in place
 */
export function maskToKept(pixels: Uint8ClampedArray): void {
	for (let at = 0; at < pixels.length; at += 4) {
		pixels[at + 3] = pixels[at]!
		pixels[at] = pixels[at + 1] = pixels[at + 2] = 255
	}
}

/**
 * The mask as the API takes it: a PNG of the photo's size, white where
 * the photo is kept and black where it is hidden.
 *
 * @param width the width of the photo
 * @param height its height
 * @param base what was kept before; null if everything was
 * @param strokes the strokes since
 */
export function renderMask(width: number, height: number, base: CanvasImageSource | null, strokes: Stroke[]): Promise<Blob> {
	const kept = document.createElement('canvas')
	const mask = document.createElement('canvas')
	kept.width = mask.width = width
	kept.height = mask.height = height
	const surface = kept.getContext('2d')
	const out = mask.getContext('2d')
	if (surface === null || out === null) {
		return Promise.reject(new Error('This browser can\'t draw on a canvas.'))
	}
	paintKept(surface, width, height, base, strokes)
	out.fillStyle = '#000'
	out.fillRect(0, 0, width, height)
	out.drawImage(kept, 0, 0)
	return new Promise((resolve, reject) => {
		mask.toBlob((blob) => (blob === null ? reject(new Error('The mask could not be written.')) : resolve(blob)), 'image/png')
	})
}

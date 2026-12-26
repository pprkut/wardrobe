// SPDX-FileCopyrightText: Copyright 2026  Heinz Wiesinger, Amsterdam, The Netherlands
// SPDX-License-Identifier: AGPL-3.0-or-later

import type { Landing } from './order.ts'

import { onBeforeUnmount, ref } from 'vue'

/** How near to the top and the bottom of the window a list scrolls on. */
const EDGE = 100

interface Options {
	/** The rows have their id in this attribute: `category` is `data-category`. */
	name: string
	/** Whether only the handle drags, as the rows have fields in them. */
	byHandle?: boolean
	/** Whether something can be dragged now. */
	allowed: () => boolean
	/**
	 * Where it lands: over which row the pointer is, how far down that row
	 * (0 to 1), and how far in from its start, in pixels.
	 */
	land: (id: string, target: string, part: number, side: number) => Landing | null
	/** Puts it there. */
	move: (id: string, to: Landing) => void
}

/**
 * Dragging the rows of a list.
 *
 * Pointer events, not the browser's drag and drop: that knows no touch,
 * and Firefox doesn't start it on a button.
 *
 * @param options the list
 */
export function useDrag(options: Options) {
	/** What is dragged, and where it would go. */
	const dragged = ref<string | null>(null)
	const over = ref<Landing | null>(null)
	/** Where the pointer was put on a row, before it is a drag. */
	let taken: { id: string, x: number, y: number } | null = null

	/**
	 * The pointer goes down on a row. It is a drag once it moves; until
	 * then it may be a press of a button. With a finger only the handle
	 * drags, as the rest scrolls the page.
	 *
	 * @param event where it goes down
	 * @param id the row
	 */
	function take(event: PointerEvent, id: string): void {
		const handle = (event.target as HTMLElement).closest('.wdr-tree__handle') !== null
		if (!options.allowed() || event.button > 0 || (!handle && (options.byHandle || event.pointerType === 'touch'))) {
			return
		}
		letGo()
		taken = { id, x: event.clientX, y: event.clientY }
		window.addEventListener('pointermove', drag)
		window.addEventListener('pointerup', drop)
		window.addEventListener('pointercancel', letGo)
		window.addEventListener('keydown', escape)
	}

	/**
	 * Marks where it goes.
	 *
	 * @param event where the pointer is
	 */
	function drag(event: PointerEvent): void {
		if (taken === null || (dragged.value === null && Math.hypot(event.clientX - taken.x, event.clientY - taken.y) < 5)) {
			return
		}
		dragged.value = taken.id
		const entry = document.elementFromPoint(event.clientX, event.clientY)?.closest<HTMLElement>(`[data-${options.name}]`)
		const id = entry?.dataset[options.name]
		if (!entry || id === undefined) {
			over.value = null
			return
		}
		const box = entry.getBoundingClientRect()
		const side = getComputedStyle(entry).direction === 'rtl' ? box.right - event.clientX : event.clientX - box.left
		over.value = options.land(taken.id, id, (event.clientY - box.top) / box.height, side)
		// The list may be longer than the window.
		if (event.clientY < EDGE) {
			entry.previousElementSibling?.scrollIntoView({ block: 'nearest' })
		} else if (event.clientY > window.innerHeight - EDGE) {
			entry.nextElementSibling?.scrollIntoView({ block: 'nearest' })
		}
	}

	/**
	 * Puts what is dragged where it is.
	 */
	function drop(): void {
		const [id, to] = [dragged.value, over.value]
		letGo()
		if (id === null) {
			return
		}
		// The end of a drag is no press of the button under it.
		const swallow = (event: Event) => {
			event.stopPropagation()
			event.preventDefault()
		}
		window.addEventListener('click', swallow, { capture: true, once: true })
		setTimeout(() => window.removeEventListener('click', swallow, { capture: true }))
		if (to !== null) {
			options.move(id, to)
		}
	}

	/**
	 * Ends a drag without moving anything.
	 */
	function letGo(): void {
		taken = null
		dragged.value = null
		over.value = null
		window.removeEventListener('pointermove', drag)
		window.removeEventListener('pointerup', drop)
		window.removeEventListener('pointercancel', letGo)
		window.removeEventListener('keydown', escape)
	}

	/**
	 * @param event a key that is pressed during a drag
	 */
	function escape(event: KeyboardEvent): void {
		if (event.key === 'Escape') {
			letGo()
		}
	}

	onBeforeUnmount(letGo)

	return { dragged, over, take }
}

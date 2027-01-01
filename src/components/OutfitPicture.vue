<!--
SPDX-FileCopyrightText: Copyright 2026  Heinz Wiesinger, Amsterdam, The Netherlands
SPDX-License-Identifier: AGPL-3.0-or-later
-->

<template>
	<div
		ref="picture"
		class="wdr-outfit"
		:class="{ 'wdr-outfit--editable': editable }"
		role="group"
		:aria-label="label ?? t('wardrobe', 'Picture of {name}', { name: outfit.combo.name })">
		<div class="wdr-outfit__pieces" @pointerdown.self="selected = null">
			<component
				:is="editable ? 'button' : 'div'"
				v-for="placed in drawn"
				:key="placed.key"
				class="wdr-outfit__member"
				:class="{ 'wdr-outfit__member--slot': placed.leaf.type === 'slot', 'wdr-outfit__member--retired': placed.leaf.item?.state === 'retired' }"
				:style="placed.style"
				:type="editable ? 'button' : undefined"
				:aria-label="editable ? t('wardrobe', '{name}: move with the arrow keys, + and - for the size, R to turn, Delete to arrange automatically', { name: placed.leaf.name }) : undefined"
				:data-path="placed.key"
				@focus="editable && (selected = placed.path[0] ?? null)"
				@pointerdown="grab($event, 'move', placed.path[0])"
				@keydown="key($event, placed)">
				<img
					v-if="placed.src !== null"
					:src="placed.src"
					:alt="editable ? '' : placed.leaf.name"
					draggable="false"
					@load="measured(placed.key, $event)">
				<span v-else>{{ placed.leaf.type === 'slot' ? t('wardrobe', 'Any of: {category}', { category: placed.leaf.name }) : placed.leaf.name }}</span>
			</component>
			<div
				v-if="frame !== null"
				class="wdr-outfit__frame"
				:style="boxStyle(frame)"
				aria-hidden="true" />
		</div>
		<!-- For a pointer only: on the keyboard the piece itself has the keys. -->
		<span
			v-for="grip in grips"
			:key="grip.act"
			class="wdr-outfit__grip"
			:class="`wdr-outfit__grip--${grip.act}`"
			:style="grip.style"
			:title="grip.title"
			aria-hidden="true"
			@pointerdown="grab($event, grip.act, selected, grip.off)" />
	</div>
</template>

<script setup lang="ts">
import type { Placement } from '../api/types.ts'
import type { Member, Placed } from '../outfit/layout.ts'
import type { Leaf, Outfit } from '../outfit/load.ts'

import { computed, onBeforeUnmount, reactive, ref, watch } from 'vue'
import { t } from '../l10n.ts'
import { layout, ownSize, PICTURE_ASPECT } from '../outfit/layout.ts'
import { withAspects } from '../outfit/load.ts'
import { cutout } from '../photos.ts'
import { useStore } from '../store.ts'

/** The member that can be scaled and turned with the pointer. */
const selected = defineModel<string | null>('selected', { default: null })
const props = withDefaults(defineProps<{
	outfit: Outfit
	/** Where the layers are that are switched off. */
	hidden?: number[]
	/** Whether members can be moved. */
	editable?: boolean
	/** The longer side of the images to ask for. */
	size?: 256 | 512 | 1024
	/** What the picture is called, if not after the outfit. */
	label?: string
}>(), { hidden: () => [], editable: false, size: 512, label: undefined })
const emit = defineEmits<{
	/** A member of the outfit itself was moved, or given back to the arrangement. */
	place: [member: string, placement: Placement | null]
}>()

interface Drawn extends Placed {
	key: string
	leaf: Leaf
	src: string | null
	style: Record<string, string>
}

/** What a drag does: it moves the member, makes it larger or smaller, or turns it. */
type Act = 'move' | 'scale' | 'turn'
type Box = Pick<Placed, 'x' | 'y' | 'width' | 'height' | 'rotation'>

interface Drag {
	member: string
	act: Act
	pointer: number
	startX: number
	startY: number
	/** Whether the pointer went far enough; until then it may be a click. */
	begun: boolean
	/** What it is scaled and turned around, in parts of the picture. */
	pivot: { x: number, y: number }
	/** How far the grip is from where it would be, if that is outside of the picture. */
	off: { x: number, y: number }
	from: Placement
	to: Placement
}

const store = useStore()
const picture = ref<HTMLElement | null>(null)
/** Width by height of the images that have loaded, by path. */
const aspects = reactive<Record<string, number>>({})
/** The member being dragged, and where it is by now. */
const moving = ref<Drag | null>(null)

const members = computed((): Member[] => {
	const known = withAspects(props.outfit.members, aspects)
	const move = moving.value
	return move === null || !move.begun ? known : known.map((member) => (member.id === move.member && member.type !== 'gap' ? { ...member, placement: move.to } : member))
})

const drawn = computed((): Drawn[] => layout(members.value).flatMap((placed): Drawn[] => {
	const key = placed.path.join('/')
	const leaf = props.outfit.leaves[key]
	if (leaf === undefined || (leaf.layer !== null && props.hidden.includes(leaf.layer.position))) {
		return []
	}
	return [{
		...placed,
		key,
		leaf,
		src: cutout(store.api, leaf.item, props.size),
		style: boxStyle(placed),
	}]
}))

/** Around the member that is selected: a piece as it is turned, a combo with all that is drawn of it. */
const frame = computed((): Box | null => (props.editable && selected.value !== null ? around(selected.value) : null))

/**
 * The box around what is drawn of a member.
 *
 * @param id the member
 */
function around(id: string): Box | null {
	const pieces = drawn.value.filter((placed) => placed.path[0] === id)
	if (pieces.length === 0) {
		return null
	}
	if (pieces.length === 1 && pieces[0]!.path.length === 1) {
		return pieces[0]!
	}
	const sides = pieces.map((piece) => {
		const angle = piece.rotation * Math.PI / 180
		const [cos, sin] = [Math.abs(Math.cos(angle)), Math.abs(Math.sin(angle))]
		const [width, height] = [piece.width * PICTURE_ASPECT, piece.height]
		const across = (width * cos + height * sin) / 2 / PICTURE_ASPECT
		const down = (width * sin + height * cos) / 2
		return { left: piece.x - across, right: piece.x + across, top: piece.y - down, bottom: piece.y + down }
	})
	const [left, right] = [Math.min(...sides.map((side) => side.left)), Math.max(...sides.map((side) => side.right))]
	const [top, bottom] = [Math.min(...sides.map((side) => side.top)), Math.max(...sides.map((side) => side.bottom))]
	return { x: (left + right) / 2, y: (top + bottom) / 2, width: right - left, height: bottom - top, rotation: 0 }
}

/**
 * What the selected member is scaled and turned by: at a corner of its
 * frame and above it, but always within the picture, also where the member
 * goes over its edge.
 */
const grips = computed(() => {
	const box = frame.value
	if (box === null) {
		return []
	}
	const angle = box.rotation * Math.PI / 180
	const at = (across: number, down: number) => {
		const [dx, dy] = [across * box.width * PICTURE_ASPECT, down * box.height]
		const within = (part: number) => Math.min(0.97, Math.max(0.03, part))
		const x = box.x + (dx * Math.cos(angle) - dy * Math.sin(angle)) / PICTURE_ASPECT
		const y = box.y + dx * Math.sin(angle) + dy * Math.cos(angle)
		return {
			style: { left: `${within(x) * 100}%`, top: `${within(y) * 100}%` },
			off: { x: x - within(x), y: y - within(y) },
		}
	}
	return [
		{ act: 'scale' as const, title: t('wardrobe', 'Make it larger or smaller'), ...at(0.5, 0.5) },
		{ act: 'turn' as const, title: t('wardrobe', 'Turn it'), ...at(0, -0.5) },
	]
})

/**
 * @param box where something is, in parts of the picture
 */
function boxStyle(box: Box): Record<string, string> {
	return {
		left: `${(box.x - box.width / 2) * 100}%`,
		top: `${(box.y - box.height / 2) * 100}%`,
		width: `${box.width * 100}%`,
		height: `${box.height * 100}%`,
		transform: `rotate(${box.rotation}deg)`,
	}
}

/**
 * @param key the path of what the image belongs to
 * @param event the image's load
 */
function measured(key: string, event: Event): void {
	const image = event.target as HTMLImageElement
	if (image.naturalWidth > 0 && image.naturalHeight > 0) {
		aspects[key] = image.naturalWidth / image.naturalHeight
	}
}

/**
 * Where a member of the outfit is now: its placement, or where the
 * arrangement puts it.
 *
 * @param id the member
 */
function current(id: string): Placement {
	const member = members.value.find((candidate) => candidate.id === id)
	if (member?.placement) {
		return { ...member.placement }
	}
	// Moving changes nothing about what is in front.
	const z = props.outfit.members.findIndex((candidate) => candidate.id === id)
	// A block is where its own picture is; an item where it was drawn.
	const placed = drawn.value.find((candidate) => candidate.key === id)
	if (placed === undefined || member === undefined || member.type === 'combo' || member.type === 'gap') {
		return { x: 0.5, y: 0.5, scale: 1, rotation: 0, z }
	}
	// Where several share a zone they are drawn smaller than alone.
	return { x: placed.x, y: placed.y, scale: placed.width / ownSize(member).width, rotation: 0, z }
}

/**
 * A new placement that leaves the member in reach: the centre of what is
 * seen of it stays in the picture, or is no further out than it was. Null
 * if the server wouldn't take it, as for a combo that is scaled up so much
 * that the centre of its own picture is far away.
 *
 * @param from where it is
 * @param to where it would be
 * @param pivot the centre of what is seen of it now
 * @param pivot.x
 * @param pivot.y
 */
function reachable(from: Placement, to: Placement, pivot: Pick<Box, 'x' | 'y'>): Placement | null {
	const angle = (to.rotation - from.rotation) * Math.PI / 180
	const by = to.scale / from.scale
	const [dx, dy] = [(pivot.x - from.x) * PICTURE_ASPECT * by, (pivot.y - from.y) * by]
	const inside = (at: number, before: number) => Math.min(Math.max(1, before), Math.max(Math.min(0, before), at))
	const across = (dx * Math.cos(angle) - dy * Math.sin(angle)) / PICTURE_ASPECT
	const down = dx * Math.sin(angle) + dy * Math.cos(angle)
	const x = inside(to.x + across, pivot.x) - across
	const y = inside(to.y + down, pivot.y) - down
	return Math.max(Math.abs(x), Math.abs(y)) > 10 ? null : { ...to, x, y }
}

/**
 * @param event the pointer going down
 * @param act what the drag does
 * @param member what it does it to
 * @param off how far the grip is from where it would be
 */
function grab(event: PointerEvent, act: Act, member: string | null | undefined, off = { x: 0, y: 0 }): void {
	if (!props.editable || !member || event.button > 0 || moving.value !== null) {
		return
	}
	selected.value = member
	const from = current(member)
	// Not the frame: whoever holds the selection may not have passed it back
	// yet, and then it is still around the piece that was selected before.
	const pivot = around(member) ?? from
	moving.value = { member, act, pointer: event.pointerId, startX: event.clientX, startY: event.clientY, begun: false, pivot: { x: pivot.x, y: pivot.y }, off, from, to: { ...from } }
	;(event.currentTarget as HTMLElement).setPointerCapture?.(event.pointerId)
	// On the window, as what was grabbed may be gone before the pointer
	// goes up.
	window.addEventListener('pointermove', drag)
	window.addEventListener('pointerup', drop)
	window.addEventListener('pointercancel', cancel)
}

/**
 * @param event the pointer moving
 */
function drag(event: PointerEvent): void {
	const move = moving.value
	const box = picture.value?.getBoundingClientRect()
	if (move === null || move.pointer !== event.pointerId || box === undefined || box.width === 0) {
		return
	}
	// As far as in the lists (src/drag.ts).
	if (!move.begun && Math.hypot(event.clientX - move.startX, event.clientY - move.startY) < 5) {
		return
	}
	move.begun = true
	if (move.act === 'move') {
		move.to = reachable(move.from, {
			...move.to,
			x: move.from.x + (event.clientX - move.startX) / box.width,
			y: move.from.y + (event.clientY - move.startY) / box.height,
		}, move.pivot) ?? move.to
		return
	}
	// From what it turns around to the pointer, at first and now, as if
	// the grip were where it belongs.
	const centre = { x: box.left + (move.pivot.x - move.off.x) * box.width, y: box.top + (move.pivot.y - move.off.y) * box.height }
	const first = { x: move.startX - centre.x, y: move.startY - centre.y }
	const now = { x: event.clientX - centre.x, y: event.clientY - centre.y }
	// By how far the pointer is out in the direction of the grip, so that
	// beyond the centre it doesn't grow again. The limits are the API's.
	const out = (now.x * first.x + now.y * first.y) / Math.max(1, first.x ** 2 + first.y ** 2)
	const scale = move.act === 'scale' ? Math.min(100, Math.max(0.01, move.from.scale * out)) : move.from.scale
	let turned = move.act === 'turn' ? (Math.atan2(now.y, now.x) - Math.atan2(first.y, first.x)) * 180 / Math.PI : 0
	if (event.shiftKey && move.act === 'turn') {
		turned = Math.round((move.from.rotation + turned) / 15) * 15 - move.from.rotation
	}
	// A combo is placed by the centre of its own picture, which goes
	// around the centre of what is seen of it.
	const angle = turned * Math.PI / 180
	const by = scale / move.from.scale
	const dx = (move.from.x - move.pivot.x) * box.width * by
	const dy = (move.from.y - move.pivot.y) * box.height * by
	move.to = reachable(move.from, {
		...move.to,
		x: move.pivot.x + (dx * Math.cos(angle) - dy * Math.sin(angle)) / box.width,
		y: move.pivot.y + (dx * Math.sin(angle) + dy * Math.cos(angle)) / box.height,
		scale,
		rotation: (move.from.rotation + turned) % 360,
	}, move.pivot) ?? move.to
}

/**
 * @param event the pointer going up
 */
function drop(event: PointerEvent): void {
	const move = moving.value
	if (move === null || move.pointer !== event.pointerId) {
		return
	}
	letGo()
	if (move.begun && (['x', 'y', 'scale', 'rotation'] as const).some((value) => move.to[value] !== move.from[value])) {
		emit('place', move.member, round(move.to))
	}
}

/**
 * @param event the browser took the pointer away, as for scrolling
 */
function cancel(event: PointerEvent): void {
	if (moving.value?.pointer === event.pointerId) {
		letGo()
	}
}

/**
 * Ends a drag without moving anything.
 */
function letGo(): void {
	moving.value = null
	window.removeEventListener('pointermove', drag)
	window.removeEventListener('pointerup', drop)
	window.removeEventListener('pointercancel', cancel)
}

// What is dragged may be taken out meanwhile, with another finger.
watch(() => props.outfit.members, (now) => {
	if (moving.value !== null && !now.some((member) => member.id === moving.value?.member)) {
		letGo()
	}
})
onBeforeUnmount(letGo)

/**
 * @param placement a placement
 */
function round(placement: Placement): Placement {
	const to = (value: number) => Math.round(value * 10000) / 10000
	return { x: to(placement.x), y: to(placement.y), scale: to(placement.scale), rotation: to(placement.rotation), z: placement.z }
}

/**
 * The same as dragging, for a keyboard.
 *
 * @param event the key
 * @param placed what has the focus
 */
function key(event: KeyboardEvent, placed: Drawn): void {
	if (!props.editable || placed.path[0] === undefined) {
		return
	}
	const at = current(placed.path[0])
	const step = event.shiftKey ? 0.1 : 0.02
	const changes: Record<string, Partial<Placement> | null> = {
		ArrowLeft: { x: at.x - step },
		ArrowRight: { x: at.x + step },
		ArrowUp: { y: at.y - step },
		ArrowDown: { y: at.y + step },
		'+': { scale: Math.min(100, at.scale * 1.1) },
		'-': { scale: Math.max(0.01, at.scale / 1.1) },
		r: { rotation: (at.rotation + 15) % 360 },
		R: { rotation: (at.rotation - 15) % 360 },
		Delete: null,
		Backspace: null,
	}
	if (!(event.key in changes)) {
		return
	}
	event.preventDefault()
	const change = changes[event.key]
	const to = change === null || change === undefined ? null : reachable(at, { ...at, ...change }, around(placed.path[0]) ?? at)
	// Where it can't go any further nothing happens.
	if (to !== null || change === null) {
		emit('place', placed.path[0], to === null ? null : round(to))
	}
}
</script>

<style scoped>
.wdr-outfit {
	position: relative;
	aspect-ratio: 3 / 4;
	width: 100%;
	background: var(--color-background-hover);
	border-radius: var(--border-radius-large);
}

/* A finger drags the pieces, and scrolls the page everywhere else. */
.wdr-outfit--editable .wdr-outfit__member {
	touch-action: none;
}

.wdr-outfit__pieces {
	position: absolute;
	inset: 0;
	overflow: hidden;
	border-radius: inherit;
}

/* Over every piece, and what is under it can be touched. */
.wdr-outfit__frame {
	position: absolute;
	pointer-events: none;
	outline: 1px dashed var(--color-primary-element);
}

.wdr-outfit__grip {
	position: absolute;
	width: 18px;
	height: 18px;
	margin: -9px;
	background: var(--color-primary-element);
	border: 2px solid var(--color-main-background);
	touch-action: none;
}

/* A larger place to touch than to see. */
.wdr-outfit__grip::after {
	content: '';
	position: absolute;
	inset: -10px;
}

.wdr-outfit__grip--scale {
	cursor: nwse-resize;
}

.wdr-outfit__grip--turn {
	border-radius: 50%;
	cursor: grab;
}

.wdr-outfit__member {
	position: absolute;
	display: flex;
	align-items: center;
	justify-content: center;
	margin: 0;
	padding: 0;
	border: 0;
	border-radius: 0;
	background: none;
	min-height: 0;
	color: var(--color-main-text);
	font-size: var(--font-size-small, 13px);
	text-align: center;
	overflow: hidden;
}

/* Nextcloud paints every button; these are pictures to take hold of. */
button.wdr-outfit__member {
	cursor: grab;
}

button.wdr-outfit__member:has(img),
button.wdr-outfit__member:has(img):hover,
button.wdr-outfit__member:has(img):focus,
button.wdr-outfit__member:has(img):active {
	background-color: transparent !important;
	border: 0 !important;
	box-shadow: none !important;
}

button.wdr-outfit__member:focus-visible {
	outline: 2px solid var(--color-primary-element);
	outline-offset: 2px;
	overflow: visible;
}

.wdr-outfit__member img {
	width: 100%;
	height: 100%;
	object-fit: contain;
	pointer-events: none;
}

.wdr-outfit__member--slot,
.wdr-outfit__member:not(:has(img)) {
	border: 2px dashed var(--color-border-maxcontrast);
	border-radius: var(--border-radius-large);
	background: var(--color-main-background);
}

.wdr-outfit__member--retired {
	opacity: 0.5;
}
</style>

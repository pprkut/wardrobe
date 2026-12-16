<!--
SPDX-FileCopyrightText: Copyright 2026  Heinz Wiesinger, Amsterdam, The Netherlands
SPDX-License-Identifier: AGPL-3.0-or-later
-->

<template>
	<div
		ref="picture"
		class="wdr-outfit"
		role="group"
		:aria-label="t('wardrobe', 'Picture of {name}', { name: outfit.combo.name })">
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
			@pointerdown="grab($event, placed)"
			@pointermove="drag"
			@pointerup="drop"
			@pointercancel="drop"
			@keydown="key($event, placed)">
			<img
				v-if="placed.src !== null"
				:src="placed.src"
				:alt="editable ? '' : placed.leaf.name"
				draggable="false"
				@load="measured(placed.key, $event)">
			<span v-else>{{ placed.leaf.type === 'slot' ? t('wardrobe', 'Any of: {category}', { category: placed.leaf.name }) : placed.leaf.name }}</span>
		</component>
	</div>
</template>

<script setup lang="ts">
import type { Placement } from '../api/types.ts'
import type { Member, Placed } from '../outfit/layout.ts'
import type { Leaf, Outfit } from '../outfit/load.ts'

import { computed, reactive, ref } from 'vue'
import { t } from '../l10n.ts'
import { layout } from '../outfit/layout.ts'
import { withAspects } from '../outfit/load.ts'
import { useStore } from '../store.ts'

const props = withDefaults(defineProps<{
	outfit: Outfit
	/** Where the layers are that are switched off. */
	hidden?: number[]
	/** Whether members can be moved. */
	editable?: boolean
	/** The longer side of the images to ask for. */
	size?: 256 | 512 | 1024
}>(), { hidden: () => [], editable: false, size: 512 })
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

const store = useStore()
const picture = ref<HTMLElement | null>(null)
/** Width by height of the images that have loaded, by path. */
const aspects = reactive<Record<string, number>>({})
/** The member being dragged, and where it is by now. */
const moving = ref<{ member: string, pointer: number, startX: number, startY: number, from: Placement, to: Placement } | null>(null)

const members = computed((): Member[] => {
	const known = withAspects(props.outfit.members, aspects)
	const move = moving.value
	return move === null ? known : known.map((member) => (member.id === move.member ? { ...member, placement: move.to } : member))
})

const drawn = computed((): Drawn[] => layout(members.value).flatMap((placed): Drawn[] => {
	const key = placed.path.join('/')
	const leaf = props.outfit.leaves[key]
	if (leaf === undefined || (leaf.layer !== null && props.hidden.includes(leaf.layer.position))) {
		return []
	}
	const photo = leaf.item?.photo ?? null
	return [{
		...placed,
		key,
		leaf,
		src: photo === null || leaf.item === null ? null : store.api.image({ ...photo, wardrobe: leaf.item.wardrobe }, props.size, photo.has_mask ? 'cutout' : 'displayed'),
		style: {
			left: `${(placed.x - placed.width / 2) * 100}%`,
			top: `${(placed.y - placed.height / 2) * 100}%`,
			width: `${placed.width * 100}%`,
			height: `${placed.height * 100}%`,
			transform: `rotate(${placed.rotation}deg)`,
		},
	}]
}))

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
 * @param placed something drawn that belongs to the member
 */
function current(placed: Drawn): Placement {
	const member = props.outfit.members.find((candidate) => candidate.id === placed.path[0])
	if (member?.placement) {
		return { ...member.placement }
	}
	// A block is where its own picture is; an item where it was drawn.
	return member?.type === 'combo'
		? { x: 0.5, y: 0.5, scale: 1, rotation: 0, z: 0 }
		: { x: placed.x, y: placed.y, scale: 1, rotation: 0, z: 0 }
}

/**
 * A z in front of everything: what was moved last is on top.
 */
function front(): number {
	return Math.max(props.outfit.members.length, ...props.outfit.members.map((member) => (member.placement?.z ?? 0) + 1))
}

/**
 * @param event the pointer going down
 * @param placed what it went down on
 */
function grab(event: PointerEvent, placed: Drawn): void {
	if (!props.editable || placed.path[0] === undefined) {
		return
	}
	const from = current(placed)
	moving.value = { member: placed.path[0], pointer: event.pointerId, startX: event.clientX, startY: event.clientY, from, to: { ...from, z: front() } }
	;(event.currentTarget as HTMLElement).setPointerCapture?.(event.pointerId)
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
	move.to = {
		...move.to,
		x: move.from.x + (event.clientX - move.startX) / box.width,
		y: move.from.y + (event.clientY - move.startY) / box.height,
	}
}

/**
 * @param event the pointer going up
 */
function drop(event: PointerEvent): void {
	const move = moving.value
	if (move === null || move.pointer !== event.pointerId) {
		return
	}
	moving.value = null
	if (move.to.x !== move.from.x || move.to.y !== move.from.y) {
		emit('place', move.member, round(move.to))
	}
}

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
	const at = current(placed)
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
	emit('place', placed.path[0], change === null || change === undefined ? null : round({ ...at, ...change, z: front() }))
}
</script>

<style scoped>
.wdr-outfit {
	position: relative;
	aspect-ratio: 3 / 4;
	width: 100%;
	overflow: hidden;
	background: var(--color-background-hover);
	border-radius: var(--border-radius-large);
	touch-action: none;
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

<!--
SPDX-FileCopyrightText: Copyright 2026  Heinz Wiesinger, Amsterdam, The Netherlands
SPDX-License-Identifier: AGPL-3.0-or-later
-->

<template>
	<div class="wdr-page">
		<h2>{{ t('wardrobe', 'Cut out the photo') }}</h2>
		<p v-if="photo === null" role="status" :class="{ 'wdr-error': task.error.value !== '' }">
			{{ task.error.value !== '' ? task.error.value : t('wardrobe', 'Loading …') }}
		</p>
		<template v-else>
			<p class="wdr-hint">
				{{ t('wardrobe', 'Paint over what should not be in the picture. What is hidden is shown faintly here, and is not in the cut-out. With the keyboard: move the brush with the arrow keys and paint with the space bar.') }}
			</p>
			<p class="wdr-hint">
				{{ t('wardrobe', 'A plain background can be hidden with one click. What it leaves, like the gap in the strap of a bag or the shadow under a shoe, goes with a click on it and “Hides a patch of one colour”.') }}
			</p>
			<div class="wdr-row">
				<NcButton :disabled="!ready" @click="hideBackground">
					{{ t('wardrobe', 'Hide the background') }}
				</NcButton>
				<div class="wdr-field">
					<label for="wdr-mask-tolerance">{{ t('wardrobe', 'How much the colour may differ') }}</label>
					<input
						id="wdr-mask-tolerance"
						v-model.number="tolerance"
						type="range"
						min="1"
						max="80"
						@input="adjust"
						@change="held = false">
				</div>
			</div>
			<div class="wdr-row">
				<fieldset class="wdr-group">
					<legend>{{ t('wardrobe', 'What the brush or a click does') }}</legend>
					<div class="wdr-row wdr-brush">
						<label class="wdr-check">
							<input
								v-model="mode"
								type="radio"
								name="wdr-mask-mode"
								value="hide">
							{{ t('wardrobe', 'Hides') }}
						</label>
						<label class="wdr-check">
							<input
								v-model="mode"
								type="radio"
								name="wdr-mask-mode"
								value="show">
							{{ t('wardrobe', 'Brings back') }}
						</label>
						<label class="wdr-check">
							<input
								v-model="mode"
								type="radio"
								name="wdr-mask-mode"
								value="patch">
							{{ t('wardrobe', 'Hides a patch of one colour') }}
						</label>
						<label class="wdr-check">
							<input
								v-model="mode"
								type="radio"
								name="wdr-mask-mode"
								value="white">
							{{ t('wardrobe', 'Says what is white') }}
						</label>
					</div>
				</fieldset>
				<div class="wdr-field">
					<label for="wdr-mask-size">{{ t('wardrobe', 'Size of the brush') }}</label>
					<input
						id="wdr-mask-size"
						v-model.number="size"
						type="range"
						min="1"
						max="30">
				</div>
			</div>
			<div class="wdr-row">
				<NcButton :disabled="count === 0" @click="undo">
					{{ t('wardrobe', 'Undo') }}
				</NcButton>
				<NcButton :disabled="undone === 0" @click="redo">
					{{ t('wardrobe', 'Redo') }}
				</NcButton>
				<NcButton :disabled="!ready" @click="everything('hide')">
					{{ t('wardrobe', 'Hide everything') }}
				</NcButton>
				<NcButton :disabled="!ready" @click="everything('show')">
					{{ t('wardrobe', 'Show everything') }}
				</NcButton>
			</div>
			<canvas
				ref="canvas"
				class="wdr-mask"
				tabindex="0"
				role="img"
				:aria-label="t('wardrobe', 'The photo; what is hidden is faint. Brush at {x} % from the left, {y} % from the top.', { x: Math.round(cursor[0] * 100), y: Math.round(cursor[1] * 100) })"
				@pointerdown="down"
				@pointermove="moved"
				@pointerup="up"
				@pointercancel="up"
				@keydown="key" />
			<p role="status" aria-live="polite" :class="{ 'wdr-error': task.error.value !== '' }">
				{{ task.error.value !== '' ? task.error.value : (task.busy.value ? t('wardrobe', 'Working …') : said) }}
			</p>
			<section :aria-label="t('wardrobe', 'Colours')">
				<h3>{{ t('wardrobe', 'Colours') }}</h3>
				<p class="wdr-hint">
					{{ t('wardrobe', 'To get the colours right, lay a sheet of white paper beside the item and take the photo in daylight, near a window but not in the sun, with all lamps off. Then choose “Says what is white” and click on the paper. The photo itself isn\'t changed.') }}
				</p>
				<div class="wdr-row">
					<span>{{ white === null ? t('wardrobe', 'The colours are as they were taken.') : t('wardrobe', 'The colours are corrected.') }}</span>
					<NcButton v-if="white !== null" :disabled="!ready" @click="setWhite(null)">
						{{ t('wardrobe', 'Take the correction away') }}
					</NcButton>
				</div>
			</section>
			<div class="wdr-row">
				<NcButton variant="primary" :disabled="!ready || task.busy.value" @click="save">
					{{ t('wardrobe', 'Save') }}
				</NcButton>
				<NcButton v-if="photo.has_mask || photo.white !== null" :disabled="task.busy.value" @click="showAsTaken">
					{{ t('wardrobe', 'Show the photo as it was taken') }}
				</NcButton>
				<NcButton :to="back">
					{{ t('wardrobe', 'Cancel') }}
				</NcButton>
			</div>
		</template>
	</div>
</template>

<script setup lang="ts">
import type { Photo } from '../api/types.ts'
import type { Pixels } from '../outfit/background.ts'
import type { Stroke } from '../outfit/mask.ts'

import { computed, nextTick, onMounted, ref, watch } from 'vue'
import { useRouter } from 'vue-router'
import NcButton from '@nextcloud/vue/components/NcButton'
import { t } from '../l10n.ts'
import { findBackground, patchLevels, PLAIN } from '../outfit/background.ts'
import { Drawing, maskToKept, paintKept, renderMask } from '../outfit/mask.ts'
import { colourAround, correct, formatWhite, parseWhite, whiteProblem } from '../outfit/white.ts'
import { useStore } from '../store.ts'
import { useTask } from '../task.ts'

const props = defineProps<{ wardrobe: string, id: string }>()

const store = useStore()
const router = useRouter()
const task = useTask()
const photo = ref<Photo | null>(null)
const canvas = ref<HTMLCanvasElement | null>(null)
const mode = ref<Stroke['mode'] | 'patch' | 'white'>('hide')
/** How much a colour that is hidden may differ: of the last fill, and of the next. */
const tolerance = ref(12)
/** What the colours are corrected with; stored with "Save". */
const white = ref<string | null>(null)
/** What the last click came to, if it isn't seen in the picture. */
const said = ref('')
/** Whether the photo and its mask are here; until then nothing is changed. */
const ready = ref(false)
/** Whether the slider belongs to the last stroke, a fill that was just made. */
let adjusting = false
/** Whether the slider moved and wasn't let go yet. */
let held = false
/** The diameter of the brush, in hundredths of the width. */
const size = ref(8)
/** Where the keyboard's brush is. */
const cursor = ref<[number, number]>([0.5, 0.5])
const count = ref(0)
const undone = ref(0)

const drawing = new Drawing()
let image: HTMLImageElement | null = null
/** What the stored mask keeps, in the form the painting works with. */
let base: HTMLCanvasElement | null = null
let current: Stroke | null = null
/** The photo as it was taken, to find colours in. */
let pixels: Pixels | null = null
/** The photo as it is shown here: with its colours corrected, if they are. */
const shown = document.createElement('canvas')
const kept = document.createElement('canvas')
const cut = document.createElement('canvas')

const back = computed(() => (photo.value === null ? { name: 'items' } : { name: 'item', params: { wardrobe: props.wardrobe, id: photo.value.item } }))

/**
 * @param source the address of an image
 */
function fetchImage(source: string): Promise<HTMLImageElement | null> {
	return new Promise((resolve) => {
		const element = new Image()
		element.onload = () => resolve(element)
		element.onerror = () => resolve(null)
		element.src = source
	})
}

/**
 * Draws the photo with what is hidden faint, and the keyboard's brush.
 */
function redraw(): void {
	const view = canvas.value?.getContext('2d') ?? null
	const surface = kept.getContext('2d')
	const cutting = cut.getContext('2d')
	if (canvas.value === null || view === null || surface === null || cutting === null || image === null) {
		count.value = drawing.done.length
		undone.value = drawing.undone.length
		return
	}
	const { width, height } = canvas.value
	paintKept(surface, width, height, base, drawing.strokes)
	cutting.globalCompositeOperation = 'source-over'
	cutting.clearRect(0, 0, width, height)
	cutting.drawImage(kept, 0, 0)
	cutting.globalCompositeOperation = 'source-in'
	cutting.drawImage(shown, 0, 0, width, height)
	view.clearRect(0, 0, width, height)
	view.globalAlpha = 0.25
	view.drawImage(shown, 0, 0, width, height)
	view.globalAlpha = 1
	view.drawImage(cut, 0, 0)
	if (document.activeElement === canvas.value) {
		const brush = mode.value === 'hide' || mode.value === 'show' ? size.value / 100 * width / 2 : 6
		view.beginPath()
		view.arc(cursor.value[0] * width, cursor.value[1] * height, Math.max(2, brush), 0, 2 * Math.PI)
		view.lineWidth = 2
		view.strokeStyle = '#000'
		view.setLineDash([4, 4])
		view.stroke()
		view.strokeStyle = '#fff'
		view.lineDashOffset = 4
		view.stroke()
		view.setLineDash([])
		view.lineDashOffset = 0
	}
	count.value = drawing.done.length
	undone.value = drawing.undone.length
}

/**
 * Draws the photo anew with the colours it is corrected to.
 */
function recolour(): void {
	const surface = shown.getContext('2d')
	if (surface === null || pixels === null) {
		return
	}
	const copy = surface.createImageData(pixels.width, pixels.height)
	copy.data.set(pixels.data)
	if (white.value !== null) {
		correct(copy.data, parseWhite(white.value))
	}
	surface.putImageData(copy, 0, 0)
}

/**
 * Says something in place of what was said before, also of a request that
 * failed.
 *
 * @param text what to say
 */
function say(text: string): void {
	task.error.value = ''
	said.value = text
}

/**
 * Adds a stroke. Only a fill can be adjusted after it.
 *
 * @param stroke the stroke
 */
function add(stroke: Stroke): void {
	drawing.add(stroke)
	adjusting = stroke.fill !== undefined
	held = false
}

// Who chooses another tool sets the slider for what comes next.
watch(mode, () => {
	adjusting = false
})

/**
 * @param to what the colours are corrected with; null for not at all
 */
function setWhite(to: string | null): void {
	white.value = to
	say('')
	recolour()
	redraw()
}

/**
 * Hides the background, if it is plain.
 */
function hideBackground(): void {
	if (pixels === null) {
		return
	}
	const { plain, tolerance: found, levels } = findBackground(pixels)
	if (found === null) {
		say(plain < PLAIN
			? t('wardrobe', 'The background isn\'t plain enough to tell it from the item. Hide it with the brush.')
			: t('wardrobe', 'The item is too much like its background to tell them apart. Hide the background with the brush.'))
		return
	}
	say(t('wardrobe', 'The background is hidden. If too much or too little is, change how much the colour may differ.'))
	tolerance.value = found
	add({ mode: 'hide', size: 0, points: [], fill: { levels, width: pixels.width, height: pixels.height, tolerance: found } })
	redraw()
}

/**
 * The slider moved: the fill that was just made follows. After anything
 * else, another tool or a step back, it is set for the next one.
 */
function adjust(): void {
	const last = drawing.strokes.at(-1)
	if (adjusting && last?.fill !== undefined) {
		drawing.replaceLast({ ...last, fill: { ...last.fill, tolerance: tolerance.value } }, held)
		held = true
		redraw()
	}
}

/**
 * A click that looks at the colour of a place.
 *
 * @param what what it is for
 * @param place where, as parts of the width and the height
 */
function click(what: 'patch' | 'white', place: [number, number]): void {
	if (pixels === null) {
		return
	}
	if (what === 'patch') {
		say('')
		add({ mode: 'hide', size: 0, points: [], fill: { levels: patchLevels(pixels, ...place), width: pixels.width, height: pixels.height, tolerance: tolerance.value } })
		redraw()
		return
	}
	const colour = colourAround(pixels, ...place)
	const problem = whiteProblem(colour)
	if (problem === null) {
		setWhite(formatWhite(colour))
		return
	}
	say({
		too_dark: t('wardrobe', 'It is too dark there to tell the colours. Choose a lighter place.'),
		too_bright: t('wardrobe', 'It is too bright there to tell the colours. Choose a place in the shade, or take the photo with less light.'),
		coloured: t('wardrobe', 'That doesn\'t look like something white.'),
	}[problem])
}

/**
 * Where on the photo a pointer is.
 *
 * @param event the pointer's event
 */
function at(event: PointerEvent): [number, number] {
	const box = (event.currentTarget as HTMLElement).getBoundingClientRect()
	return box.width === 0 ? [0.5, 0.5] : [(event.clientX - box.left) / box.width, (event.clientY - box.top) / box.height]
}

/**
 * @param event the pointer going down
 */
function down(event: PointerEvent): void {
	if (!ready.value) {
		return
	}
	if (mode.value === 'patch' || mode.value === 'white') {
		click(mode.value, at(event))
		return
	}
	current = { mode: mode.value, size: size.value / 100, points: [at(event)] }
	add(current)
	;(event.currentTarget as HTMLElement).setPointerCapture?.(event.pointerId)
	redraw()
}

/**
 * @param event the pointer moving
 */
function moved(event: PointerEvent): void {
	if (current !== null) {
		current.points.push(at(event))
		redraw()
	}
}

/**
 * The stroke is done.
 */
function up(): void {
	current = null
}

/**
 * The brush for a keyboard: the arrows move it, the space bar paints.
 *
 * @param event the key
 */
function key(event: KeyboardEvent): void {
	if (!ready.value) {
		return
	}
	const step = event.shiftKey ? 0.1 : 0.02
	const moves: Record<string, [number, number]> = { ArrowLeft: [-step, 0], ArrowRight: [step, 0], ArrowUp: [0, -step], ArrowDown: [0, step] }
	const move = moves[event.key]
	if (move !== undefined) {
		cursor.value = [Math.min(1, Math.max(0, cursor.value[0] + move[0])), Math.min(1, Math.max(0, cursor.value[1] + move[1]))]
	} else if ((event.key === ' ' || event.key === 'Enter') && (mode.value === 'patch' || mode.value === 'white')) {
		click(mode.value, cursor.value)
	} else if ((event.key === ' ' || event.key === 'Enter') && (mode.value === 'hide' || mode.value === 'show')) {
		add({ mode: mode.value, size: size.value / 100, points: [[...cursor.value]] })
	} else {
		return
	}
	event.preventDefault()
	redraw()
}

/**
 * Takes the last stroke back.
 */
function undo(): void {
	drawing.undo()
	adjusting = false
	redraw()
}

/**
 * Brings back the stroke that was taken back last.
 */
function redo(): void {
	drawing.redo()
	adjusting = false
	redraw()
}

/**
 * @param what whether the whole photo is hidden or shown
 */
function everything(what: Stroke['mode']): void {
	add({ mode: what, size: 0, points: [], everything: true })
	redraw()
}

/**
 * Sends what was changed, the mask in the photo's size, and goes back to
 * the item.
 */
async function save(): Promise<void> {
	const stored = photo.value
	if (!ready.value || stored === null || stored.width === null || stored.height === null) {
		return
	}
	const { width, height } = stored
	let mask: Blob | null = null
	try {
		if (drawing.strokes.length > 0) {
			mask = await renderMask(width, height, base, drawing.strokes)
		}
	} catch (error) {
		task.error.value = error instanceof Error ? error.message : String(error)
		return
	}
	if (await task.run(async () => {
		const query = { wardrobe: stored.wardrobe }
		// The mask first: it is what may be refused, and then the colours
		// stay as they were, too.
		if (mask !== null) {
			photo.value = await store.api.upload<Photo>(`/photos/${stored.id}/mask`, mask, query)
		}
		if (white.value !== stored.white) {
			photo.value = white.value === null
				? await store.api.take<Photo>(`/photos/${stored.id}/white`, query)
				: await store.api.write<Photo>(`/photos/${stored.id}/white`, { white: white.value }, query)
		}
	})) {
		await router.push(back.value)
	}
}

/**
 * Takes away the mask and the correction of the colours, so that the
 * photo is shown as it was taken.
 */
async function showAsTaken(): Promise<void> {
	const stored = photo.value
	if (stored !== null && await task.run(async () => {
		const query = { wardrobe: stored.wardrobe }
		if (stored.has_mask) {
			photo.value = await store.api.take<Photo>(`/photos/${stored.id}/mask`, query)
		}
		if (stored.white !== null) {
			photo.value = await store.api.take<Photo>(`/photos/${stored.id}/white`, query)
		}
	})) {
		await router.push(back.value)
	}
}

onMounted(() => task.run(async () => {
	const loaded = await store.api.get<Photo>(`/photos/${props.id}`, { wardrobe: props.wardrobe })
	const [original, mask] = await Promise.all([
		fetchImage(store.api.image(loaded, 1024, 'original')),
		loaded.has_mask ? fetchImage(store.api.image(loaded, 1024, 'mask')) : null,
	])
	photo.value = loaded
	white.value = loaded.white
	await nextTick()
	if (canvas.value === null) {
		return
	}
	// Without the mask it would look as if there were none, and saving
	// would replace it.
	if (original === null || (loaded.has_mask && mask === null)) {
		task.error.value = t('wardrobe', 'The photo or its mask could not be loaded, so it can\'t be changed now. Reload the page to try again.')
		return
	}
	image = original
	const width = canvas.value.width = kept.width = cut.width = shown.width = original.naturalWidth
	const height = canvas.value.height = kept.height = cut.height = shown.height = original.naturalHeight
	const source = shown.getContext('2d', { willReadFrequently: true })
	if (source !== null) {
		source.drawImage(original, 0, 0, width, height)
		pixels = { width, height, data: source.getImageData(0, 0, width, height).data }
		recolour()
	}
	if (mask !== null) {
		base = document.createElement('canvas')
		base.width = width
		base.height = height
		const surface = base.getContext('2d')
		if (surface !== null) {
			surface.drawImage(mask, 0, 0, width, height)
			const pixels = surface.getImageData(0, 0, width, height)
			maskToKept(pixels.data)
			surface.putImageData(pixels, 0, 0)
		}
	}
	canvas.value.addEventListener('focus', redraw)
	canvas.value.addEventListener('blur', redraw)
	ready.value = pixels !== null
	redraw()
}))
</script>

<style scoped>
.wdr-brush {
	gap: calc(var(--default-grid-baseline) * 6);
}

.wdr-mask {
	display: block;
	margin-block: calc(var(--default-grid-baseline) * 4);
	max-width: min(100%, 640px);
	max-height: 70vh;
	border: 1px solid var(--color-border-maxcontrast);
	border-radius: var(--border-radius-large);
	/* A pattern behind the photo, so that what is hidden is seen as such. */
	background: repeating-conic-gradient(var(--color-background-dark) 0% 25%, var(--color-main-background) 0% 50%) 50% / 20px 20px;
	touch-action: none;
	cursor: crosshair;
}

.wdr-mask:focus-visible {
	outline: 2px solid var(--color-primary-element);
	outline-offset: 2px;
}
</style>

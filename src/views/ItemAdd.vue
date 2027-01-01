<!--
SPDX-FileCopyrightText: Copyright 2026  Heinz Wiesinger, Amsterdam, The Netherlands
SPDX-License-Identifier: AGPL-3.0-or-later
-->

<template>
	<div class="wdr-page">
		<h2>{{ t('wardrobe', 'Add item') }}</h2>
		<form
			class="wdr-add"
			novalidate
			@submit.prevent="save(false)">
			<section class="wdr-add__photo" :class="{ 'wdr-add__photo--over': over }" :aria-label="t('wardrobe', 'Photo')">
				<img v-if="preview !== ''" :src="preview" :alt="t('wardrobe', 'The photo you chose')">
				<p v-else class="wdr-hint">
					{{ t('wardrobe', 'Choose a photo, or drop one here.') }}
				</p>
				<div class="wdr-row">
					<NcButton
						ref="chooser"
						type="button"
						:disabled="busy"
						@click="picker?.click()">
						{{ preview === '' ? t('wardrobe', 'Choose a photo') : t('wardrobe', 'Choose another photo') }}
					</NcButton>
					<NcButton
						class="wdr-add__camera"
						type="button"
						:disabled="busy"
						@click="camera?.click()">
						{{ t('wardrobe', 'Take a photo') }}
					</NcButton>
					<NcButton
						v-if="preview !== ''"
						type="button"
						:disabled="busy"
						@click="take(null)">
						{{ t('wardrobe', 'Remove the photo') }}
					</NcButton>
				</div>
				<input
					id="wdr-add-file"
					ref="picker"
					type="file"
					hidden
					:aria-label="t('wardrobe', 'Choose a photo')"
					:accept="IMAGE_TYPES.join(',')"
					@change="chosen">
				<input
					id="wdr-add-camera"
					ref="camera"
					type="file"
					hidden
					capture="environment"
					:aria-label="t('wardrobe', 'Take a photo')"
					:accept="IMAGE_TYPES.join(',')"
					@change="chosen">
				<p role="alert" class="wdr-error">
					{{ photoProblem }}
				</p>
			</section>

			<div class="wdr-form">
				<div class="wdr-field">
					<label for="wdr-add-category">{{ t('wardrobe', 'Category') }}</label>
					<select
						id="wdr-add-category"
						v-model="form.category"
						required
						:disabled="busy"
						:aria-invalid="errors.category !== undefined">
						<option value="" disabled>
							{{ t('wardrobe', 'Choose …') }}
						</option>
						<option v-for="entry in categories" :key="entry.entity.id" :value="entry.entity.id">
							{{ entry.path.join(' › ') }}
						</option>
					</select>
					<span v-if="errors.category" class="wdr-error">{{ errors.category }}</span>
				</div>
				<div class="wdr-field">
					<label for="wdr-add-name">{{ t('wardrobe', 'Name') }}</label>
					<input
						id="wdr-add-name"
						v-model.trim="form.name"
						type="text"
						:readonly="busy"
						:aria-invalid="errors.name !== undefined">
					<span class="wdr-hint">{{ t('wardrobe', 'Without a name, brand and category stand for the item.') }}</span>
					<span v-if="errors.name" class="wdr-error">{{ errors.name }}</span>
				</div>
				<div class="wdr-field">
					<label for="wdr-add-brand">{{ t('wardrobe', 'Brand') }}</label>
					<input
						id="wdr-add-brand"
						v-model.trim="form.brand"
						type="text"
						list="wdr-add-brand-list"
						:readonly="busy"
						:aria-invalid="errors.brand !== undefined">
					<span v-if="errors.brand" class="wdr-error">{{ errors.brand }}</span>
				</div>
				<datalist id="wdr-add-brand-list">
					<option v-for="brand in brands" :key="brand.value" :value="brand.value" />
				</datalist>
				<p class="wdr-hint">
					{{ t('wardrobe', 'Everything else can be added later, with "Edit".') }}
				</p>
				<p role="alert" class="wdr-error">
					{{ task.error.value }}
				</p>
				<div class="wdr-row">
					<NcButton type="submit" variant="primary" :disabled="busy || form.category === ''">
						{{ t('wardrobe', 'Save') }}
					</NcButton>
					<NcButton type="button" :disabled="busy || form.category === ''" @click="save(true)">
						{{ t('wardrobe', 'Save and add another') }}
					</NcButton>
					<!-- What is being saved can't be cancelled any more. -->
					<NcButton v-if="made === null && !busy" :to="{ name: 'items' }">
						{{ t('wardrobe', 'Cancel') }}
					</NcButton>
					<NcButton v-else-if="!busy" type="button" @click="without">
						{{ t('wardrobe', 'Go on without a photo') }}
					</NcButton>
				</div>
				<p role="status" aria-live="polite">
					{{ busy ? t('wardrobe', 'Saving …') : said }}
				</p>
			</div>
		</form>
	</div>
</template>

<script setup lang="ts">
import type { Item, Suggestion } from '../api/types.ts'

import { computed, nextTick, onBeforeUnmount, onMounted, reactive, ref } from 'vue'
import { useRouter } from 'vue-router'
import NcButton from '@nextcloud/vue/components/NcButton'
import { ApiError } from '../api/api.ts'
import { t } from '../l10n.ts'
import { addPhoto, IMAGE_TYPES, takeBack } from '../photos.ts'
import { tree, useStore } from '../store.ts'
import { useTask } from '../task.ts'
import { newId } from '../uuid.ts'

const store = useStore()
const router = useRouter()
/** Writing the item, and sending its photo: each fails in its own way. */
const task = useTask()
const sending = useTask()

const brands = ref<Suggestion[]>([])
const form = reactive({ category: '', name: '', brand: '' })
/** The id of the item that is being added: the same however often it is tried. */
let id = newId()
/** The item, once it is there, although its photo isn't. */
const made = ref<Item | null>(null)
/** The photo that was tried: with the same id again, it is never there twice. */
let tried: { id: string, file: File } | null = null
/** What of an item is asked here. */
type Fields = Pick<Item, 'category' | 'name' | 'brand'>
/**
 * The form as it was last saved, or first tried, and everything that was
 * sent since: an answer may have got lost, so any of it may be there.
 */
let saved: Fields | null = null
let sent: Fields[] = []
/** The save that runs, and whether the user wants to go somewhere else after it. */
let saving: Promise<boolean> | null = null
let leaving = false
/** What was done last, for the one that is added next. */
const said = ref('')

const photo = ref<File | null>(null)
const preview = ref('')
const unreadable = ref(false)
const over = ref(false)
const picker = ref<HTMLInputElement | null>(null)
const camera = ref<HTMLInputElement | null>(null)
const chooser = ref<{ $el: HTMLElement } | null>(null)

const own = computed(() => store.own?.id ?? '')
const categories = computed(() => tree(store.categories.filter((category) => category.wardrobe === own.value), (a, b) => a.position - b.position))
const errors = computed(() => task.fields.value)
const busy = computed(() => task.busy.value || sending.busy.value)
const photoProblem = computed(() => {
	if (unreadable.value) {
		return t('wardrobe', 'Only JPEG, PNG and WebP images can be added.')
	}
	return sending.error.value === ''
		? ''
		: t('wardrobe', 'The item is saved, but its photo is not: {reason} You can save again, or choose another photo.', { reason: sending.error.value })
})

/**
 * Takes a photo and shows it, in place of the one before.
 *
 * @param file the photo, or null for none
 */
function take(file: File | null): void {
	sending.error.value = ''
	unreadable.value = file !== null && !IMAGE_TYPES.includes(file.type)
	if (unreadable.value) {
		return
	}
	if (preview.value !== '') {
		URL.revokeObjectURL(preview.value)
	}
	photo.value = file
	preview.value = file === null ? '' : URL.createObjectURL(file)
}

/**
 * @param event the change of a file input
 */
function chosen(event: Event): void {
	const input = event.target as HTMLInputElement
	const file = input.files?.[0]
	if (file !== undefined && !busy.value) {
		take(file)
	}
	// So that the same file can be chosen again.
	input.value = ''
}

/**
 * Whether files are dragged, and not text from one field to another.
 *
 * @param event the event of a drag
 */
function files(event: DragEvent): boolean {
	return event.dataTransfer?.types.includes('Files') ?? false
}

/**
 * @param event files are over the window
 */
function dragover(event: DragEvent): void {
	if (files(event)) {
		event.preventDefault()
		over.value = !busy.value
	}
}

/**
 * @param event the drag goes from one element to another, or out of the window
 */
function dragleave(event: DragEvent): void {
	if (event.relatedTarget === null) {
		over.value = false
	}
}

/**
 * @param event the drop; of several files the first is taken
 */
function drop(event: DragEvent): void {
	if (!files(event)) {
		return
	}
	event.preventDefault()
	over.value = false
	const file = event.dataTransfer?.files[0]
	if (file !== undefined && !busy.value) {
		take(file)
	}
}

/**
 * What the form says.
 */
function entered(): Fields {
	return { category: form.category, name: form.name === '' ? null : form.name, brand: form.brand === '' ? null : form.brand }
}

/**
 * The next save makes an item of its own.
 */
function begin(): void {
	id = newId()
	made.value = null
	tried = null
	saved = null
	sent = []
}

/**
 * Makes the item. If an earlier try made it already, it is read again, as
 * a photo that came and went is a change of its item, too, and gets what
 * was changed here since. What was changed elsewhere stays.
 */
async function write(): Promise<Item> {
	const fields = entered()
	saved ??= fields
	sent.push(fields)
	if (made.value === null) {
		try {
			return await store.api.put<Item>(`/items/${id}`, { wardrobe: own.value, ...fields }, null)
		} catch (error) {
			// It is there: the answer to an earlier try got lost.
			if (!(error instanceof ApiError) || error.code !== 'etag_mismatch') {
				throw error
			}
		}
	}
	let item: Item
	try {
		item = await store.api.get<Item>(`/items/${id}`, { wardrobe: own.value })
	} catch (error) {
		if (!(error instanceof ApiError) || error.code !== 'not_found') {
			throw error
		}
		// Deleted elsewhere, and its photos with it. Who saves wants it.
		begin()
		return await write()
	}
	const mine = (['category', 'name', 'brand'] as const).filter((key) => item[key] !== fields[key]
		&& (fields[key] !== saved![key] || sent.some((earlier) => earlier[key] === item[key])))
	return mine.length === 0
		? item
		: await store.api.put<Item>(`/items/${id}`, { ...item, ...Object.fromEntries(mine.map((key) => [key, fields[key]])) }, item.etag)
}

/**
 * Writes the item, then its photo, both as they are when it begins.
 * Without its photo the item stays. False if either failed.
 */
async function send(): Promise<boolean> {
	const file = photo.value
	if (!await task.run(async () => {
		made.value = await write()
		saved = entered()
		sent = [saved]
	})) {
		return false
	}
	const item = made.value!
	if (file === null && tried === null) {
		return true
	}
	return await sending.run(async () => {
		if (tried !== null && tried.file !== file) {
			// Another photo, or none: of the one before nothing stays.
			await takeBack(store.api, item.wardrobe, tried.id)
			tried = null
		}
		if (file !== null) {
			tried ??= { id: newId(), file }
			await addPhoto(store.api, item, 'main', file, tried.id)
		}
	})
}

/**
 * Saves, and if it worked shows the item or goes on with the next one.
 * If it didn't, the page stays as it is, to try again.
 *
 * @param another whether to go on with the next one
 */
async function save(another: boolean): Promise<void> {
	if (busy.value || form.category === '') {
		return
	}
	said.value = ''
	sending.error.value = ''
	unreadable.value = false
	leaving = false
	let done: boolean
	try {
		saving = send()
		done = await saving
	} finally {
		saving = null
	}
	if (!done) {
		return
	}
	// Whatever comes next, this item is done. Also who was leaving may
	// still be here, if they changed their mind.
	const item = made.value!
	begin()
	take(null)
	// The category stays: the next one is often of the same kind.
	Object.assign(form, { name: '', brand: '' })
	if (!another && !leaving) {
		await router.push({ name: 'item', params: { wardrobe: item.wardrobe, id: item.id } })
		return
	}
	said.value = item.name === null
		? t('wardrobe', 'The item is saved. Here is the next one.')
		: t('wardrobe', '"{name}" is saved. Here is the next one.', { name: item.name })
	if (!leaving) {
		await nextTick()
		chooser.value?.$el.focus()
	}
}

/**
 * Leaves the photo that failed out, and shows the item.
 */
async function without(): Promise<void> {
	take(null)
	await save(false)
}

/**
 * Who goes somewhere else during a save gets there when it is done. If it
 * fails they stay, as nobody would tell them on another page.
 */
const unguard = router.beforeEach(async () => {
	if (saving === null) {
		return true
	}
	leaving = true
	return await saving.catch(() => false)
})

/**
 * The same for closing the window, which the browser asks about.
 *
 * @param event the window is about to close
 */
function closing(event: BeforeUnloadEvent): void {
	if (saving !== null) {
		event.preventDefault()
	}
}

onMounted(() => {
	// On the window, as a photo that is dropped beside the form would be
	// opened by the browser in place of the page.
	window.addEventListener('dragover', dragover)
	window.addEventListener('dragleave', dragleave)
	window.addEventListener('drop', drop)
	window.addEventListener('beforeunload', closing)
	// Both only save some typing: the form doesn't wait for them, and does
	// without them if they fail. The newest item has the category that was
	// used last, on whichever device that was. One that was made since the
	// page was opened isn't in the list, and is not chosen unseen.
	store.api.list<Item>('/items', { wardrobe: own.value, state: 'all', sort: '-created_at', limit: 1 }).then((newest) => {
		const last = newest.items[0]?.category
		if (form.category === '' && categories.value.some((entry) => entry.entity.id === last)) {
			form.category = last!
		}
	}).catch(() => {})
	store.api.list<Suggestion>('/suggestions', { field: 'brand', wardrobe: own.value }).then((used) => {
		brands.value = used.items
	}).catch(() => {})
})
onBeforeUnmount(() => {
	unguard()
	window.removeEventListener('dragover', dragover)
	window.removeEventListener('dragleave', dragleave)
	window.removeEventListener('drop', drop)
	window.removeEventListener('beforeunload', closing)
	take(null)
})
</script>

<!--
SPDX-FileCopyrightText: Copyright 2026  Heinz Wiesinger, Amsterdam, The Netherlands
SPDX-License-Identifier: AGPL-3.0-or-later
-->

<template>
	<!-- All of the page takes a photo: one dropped beside the frame would
	otherwise be opened by the browser, in place of the page. -->
	<div
		class="wdr-page"
		@dragover.prevent="over = true"
		@dragleave.self="over = false"
		@drop.prevent="drop">
		<h2>{{ t('wardrobe', 'Add item') }}</h2>
		<p v-if="!ready" role="status">
			{{ task.error.value !== '' ? task.error.value : t('wardrobe', 'Loading …') }}
		</p>
		<form
			v-else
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
					<NcButton v-if="made === null" :to="{ name: 'items' }">
						{{ t('wardrobe', 'Cancel') }}
					</NcButton>
					<NcButton v-else :to="{ name: 'item', params: { wardrobe: made.wardrobe, id: made.id } }">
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
import { addPhoto, IMAGE_TYPES } from '../photos.ts'
import { tree, useStore } from '../store.ts'
import { useTask } from '../task.ts'
import { newId } from '../uuid.ts'

const store = useStore()
const router = useRouter()
/** Writing the item, and sending its photo: each fails in its own way. */
const task = useTask()
const sending = useTask()

const ready = ref(false)
const brands = ref<Suggestion[]>([])
const form = reactive({ category: '', name: '', brand: '' })
/** The id of the item that is being added: the same however often it is tried. */
let id = newId()
/** The item, once it is there, although its photo isn't. */
const made = ref<Item | null>(null)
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
	if (file !== undefined) {
		take(file)
	}
	// So that the same file can be chosen again.
	input.value = ''
}

/**
 * @param event the drop; of several files the first is taken
 */
function drop(event: DragEvent): void {
	over.value = false
	const file = event.dataTransfer?.files[0]
	if (file !== undefined && !busy.value) {
		take(file)
	}
}

/**
 * Makes the item. If an earlier try made it already, it is brought up to
 * what the form says now: it was read again, as a photo that came and
 * went is a change of its item, too.
 */
async function write(): Promise<Item> {
	const fields = { category: form.category, name: form.name === '' ? null : form.name, brand: form.brand === '' ? null : form.brand }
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
	const item = await store.api.get<Item>(`/items/${id}`, { wardrobe: own.value })
	return item.category === fields.category && item.name === fields.name && item.brand === fields.brand
		? item
		: await store.api.put<Item>(`/items/${id}`, { ...item, ...fields }, item.etag)
}

/**
 * Writes the item, then its photo. Without its photo the item stays, and
 * so does the page, to try again.
 *
 * @param another whether to go on with the next one, or show this one
 */
async function save(another: boolean): Promise<void> {
	if (busy.value || form.category === '') {
		return
	}
	said.value = ''
	sending.error.value = ''
	if (!await task.run(async () => {
		made.value = await write()
	})) {
		return
	}
	const item = made.value!
	const file = photo.value
	if (file !== null && !await sending.run(() => addPhoto(store.api, item, 'main', file))) {
		return
	}
	if (!another) {
		await router.push({ name: 'item', params: { wardrobe: item.wardrobe, id: item.id } })
		return
	}
	said.value = item.name === null
		? t('wardrobe', 'The item is saved. Here is the next one.')
		: t('wardrobe', '"{name}" is saved. Here is the next one.', { name: item.name })
	id = newId()
	made.value = null
	take(null)
	// The category stays: the next one is often of the same kind.
	Object.assign(form, { name: '', brand: '' })
	await nextTick()
	chooser.value?.$el.focus()
}

onMounted(async () => {
	await task.run(async () => {
		// The newest item has the category that was used last, on
		// whichever device that was.
		const [newest, used] = await Promise.all([
			store.api.list<Item>('/items', { wardrobe: own.value, state: 'all', sort: '-created_at', limit: 1 }),
			store.api.list<Suggestion>('/suggestions', { field: 'brand', wardrobe: own.value }),
		])
		form.category = newest.items[0]?.category ?? ''
		brands.value = used.items
		ready.value = true
	})
})
onBeforeUnmount(() => take(null))
</script>

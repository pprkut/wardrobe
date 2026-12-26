<!--
SPDX-FileCopyrightText: Copyright 2026  Heinz Wiesinger, Amsterdam, The Netherlands
SPDX-License-Identifier: AGPL-3.0-or-later
-->

<template>
	<section :aria-label="t('wardrobe', 'Photos')">
		<h3>{{ t('wardrobe', 'Photos') }}</h3>
		<p v-if="photos.length === 0" class="wdr-hint">
			{{ t('wardrobe', 'No photos yet.') }}
		</p>
		<ol class="wdr-photos">
			<li v-for="(photo, index) in photos" :key="photo.id">
				<img
					v-if="photo.displayed !== null && !photo.missing"
					:src="store.api.image(photo, 512)"
					:alt="t('wardrobe', 'Photo {number}: {role}', { number: index + 1, role: names.role[photo.role] ?? photo.role })">
				<span v-else class="wdr-card__picture">
					{{ photo.missing ? t('wardrobe', 'The file is missing') : t('wardrobe', 'No image yet') }}
				</span>
				<template v-if="editable">
					<div class="wdr-field">
						<label :for="`wdr-photo-role-${photo.id}`">{{ t('wardrobe', 'What photo {number} shows', { number: index + 1 }) }}</label>
						<select :id="`wdr-photo-role-${photo.id}`" :value="photo.role" @change="setRole(photo, ($event.target as HTMLSelectElement).value)">
							<option v-for="role in PHOTO_ROLES" :key="role" :value="role">
								{{ names.role[role] }}
							</option>
						</select>
					</div>
					<div v-if="photo.role === 'damage' && conditions.length > 0" class="wdr-field">
						<label :for="`wdr-photo-condition-${photo.id}`">{{ t('wardrobe', 'Remark that photo {number} belongs to', { number: index + 1 }) }}</label>
						<select :id="`wdr-photo-condition-${photo.id}`" :value="photo.condition ?? ''" @change="setCondition(photo, ($event.target as HTMLSelectElement).value)">
							<option value="">
								{{ t('wardrobe', 'None') }}
							</option>
							<option v-for="condition in conditions" :key="condition.id" :value="condition.id">
								{{ day(condition.since) }} {{ condition.note ?? names.condition[condition.kind] }}
							</option>
						</select>
					</div>
					<div class="wdr-row">
						<NcButton
							v-if="photo.has_original && !photo.missing"
							:to="{ name: 'photo-mask', params: { wardrobe: photo.wardrobe, id: photo.id } }"
							:aria-label="t('wardrobe', 'Cut out photo {number}', { number: index + 1 })">
							{{ t('wardrobe', 'Cut out') }}
						</NcButton>
						<NcButton
							v-if="photo.has_original && !photo.missing && photo.wardrobe === store.own?.id"
							:to="{ name: 'photo-pretty', params: { wardrobe: photo.wardrobe, id: photo.id } }"
							:aria-label="t('wardrobe', 'Pretty image of photo {number}', { number: index + 1 })">
							{{ t('wardrobe', 'Pretty image') }}
						</NcButton>
						<NcButton :disabled="index === 0 || task.busy.value" :aria-label="t('wardrobe', 'Move photo {number} forward', { number: index + 1 })" @click="move(index, -1)">
							{{ t('wardrobe', 'Forward') }}
						</NcButton>
						<NcButton :disabled="index === photos.length - 1 || task.busy.value" :aria-label="t('wardrobe', 'Move photo {number} back', { number: index + 1 })" @click="move(index, 1)">
							{{ t('wardrobe', 'Back') }}
						</NcButton>
						<DeleteButton :disabled="task.busy.value" :label="t('wardrobe', 'Delete photo {number}', { number: index + 1 })" @confirm="remove(photo)" />
					</div>
				</template>
				<span v-else>{{ names.role[photo.role] }}</span>
			</li>
		</ol>
		<div v-if="editable" class="wdr-field">
			<label for="wdr-photo-upload">{{ t('wardrobe', 'Add photos (JPEG, PNG or WebP)') }}</label>
			<input
				id="wdr-photo-upload"
				type="file"
				accept="image/jpeg,image/png,image/webp"
				multiple
				:disabled="task.busy.value"
				@change="upload">
		</div>
		<p role="status" aria-live="polite" :class="{ 'wdr-error': task.error.value !== '' }">
			{{ task.error.value !== '' ? task.error.value : (task.busy.value ? t('wardrobe', 'Working …') : '') }}
		</p>
	</section>
</template>

<script setup lang="ts">
import type { Condition, Item, Photo } from '../api/types.ts'

import { onMounted, ref } from 'vue'
import NcButton from '@nextcloud/vue/components/NcButton'
import DeleteButton from './DeleteButton.vue'
import { PHOTO_ROLES } from '../api/types.ts'
import { t } from '../l10n.ts'
import { useStore } from '../store.ts'
import { useTask } from '../task.ts'
import { day, labels } from '../text.ts'
import { newId } from '../uuid.ts'

const props = defineProps<{
	item: Item
	conditions: Condition[]
	editable: boolean
}>()
const emit = defineEmits<{
	/** The photo that stands for the item may be another one now. */
	changed: []
}>()

const store = useStore()
const task = useTask()
const names = labels() as { role: Record<string, string>, condition: Record<string, string> }
const photos = ref<Photo[]>([])

/**
 * Reads the photos of the item, in their order.
 */
async function load(): Promise<void> {
	photos.value = (await store.api.all<Photo>('/photos', { item: props.item.id, wardrobe: props.item.wardrobe }))
		.sort((a, b) => a.position - b.position)
}

/**
 * Runs a change, then shows what is there now.
 *
 * @param work the change
 */
async function change(work: () => Promise<void>): Promise<void> {
	await task.run(work)
	const failure = task.error.value
	await load()
	task.error.value = failure
	emit('changed')
}

/**
 * Sends the chosen files, one photo each.
 *
 * @param event the change of the file input
 */
async function upload(event: Event): Promise<void> {
	const input = event.target as HTMLInputElement
	const files = [...(input.files ?? [])]
	await change(async () => {
		for (const [index, file] of files.entries()) {
			const id = newId()
			const role = photos.value.length === 0 && index === 0 ? 'main' : 'detail'
			const photo = await store.api.put<Photo>(`/photos/${id}`, { wardrobe: props.item.wardrobe, item: props.item.id, role }, null)
			try {
				await store.api.upload(`/photos/${id}/original`, file, { wardrobe: props.item.wardrobe })
			} catch (error) {
				// A photo without its image is of no use to anyone. What
				// is said is why the image was refused.
				await store.api.remove(`/photos/${id}`, photo).catch(() => {})
				throw error
			}
		}
	})
	input.value = ''
}

/**
 * @param photo the photo
 * @param role what it shows
 */
async function setRole(photo: Photo, role: string): Promise<void> {
	await change(async () => {
		await store.api.put(`/photos/${photo.id}`, { ...photo, role, condition: role === 'damage' ? photo.condition : null }, photo.etag)
	})
}

/**
 * @param photo the photo
 * @param condition the remark it belongs to, or '' for none
 */
async function setCondition(photo: Photo, condition: string): Promise<void> {
	await change(async () => {
		await store.api.put(`/photos/${photo.id}`, { ...photo, condition: condition === '' ? null : condition }, photo.etag)
	})
}

/**
 * Moves a photo one place, and writes the positions that changed.
 *
 * @param index where it is
 * @param by -1 for forward, 1 for back
 */
async function move(index: number, by: -1 | 1): Promise<void> {
	const order = [...photos.value]
	const [moved] = order.splice(index, 1)
	if (moved === undefined) {
		return
	}
	order.splice(index + by, 0, moved)
	await change(async () => {
		for (const [position, photo] of order.entries()) {
			if (photo.position !== position) {
				await store.api.put(`/photos/${photo.id}`, { ...photo, position }, photo.etag)
			}
		}
	})
}

/**
 * @param photo the photo to delete, with its files
 */
async function remove(photo: Photo): Promise<void> {
	await change(async () => {
		await store.api.remove(`/photos/${photo.id}`, photo)
	})
}

onMounted(load)
defineExpose({ load })
</script>

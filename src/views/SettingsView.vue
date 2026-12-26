<!--
SPDX-FileCopyrightText: Copyright 2026  Heinz Wiesinger, Amsterdam, The Netherlands
SPDX-License-Identifier: AGPL-3.0-or-later
-->

<template>
	<div class="wdr-page">
		<h2>{{ t('wardrobe', 'Settings') }}</h2>
		<p role="status" aria-live="polite" :class="{ 'wdr-error': task.error.value !== '' }">
			{{ status }}
		</p>

		<form v-if="loaded" class="wdr-form" @submit.prevent="save">
			<h3>{{ t('wardrobe', 'Photos') }}</h3>
			<div class="wdr-field">
				<label for="wdr-settings-folder">{{ t('wardrobe', 'Folder for photos in your files') }}</label>
				<input
					id="wdr-settings-folder"
					v-model.trim="folder"
					type="text"
					required
					maxlength="250"
					autocomplete="off"
					:aria-invalid="task.fields.value.photo_folder !== undefined"
					aria-describedby="wdr-settings-folder-hint wdr-settings-folder-error">
				<span id="wdr-settings-folder-hint" class="wdr-hint">{{ t('wardrobe', 'New photos are stored there, one folder per item. Photos that are there already stay where they are.') }}</span>
				<span id="wdr-settings-folder-error" class="wdr-error">{{ task.fields.value.photo_folder }}</span>
			</div>
			<div class="wdr-row">
				<NcButton type="submit" variant="primary" :disabled="task.busy.value">
					{{ t('wardrobe', 'Save') }}
				</NcButton>
			</div>
		</form>

		<section v-if="loaded" class="wdr-form" aria-labelledby="wdr-settings-export">
			<h3 id="wdr-settings-export">
				{{ t('wardrobe', 'Export') }}
			</h3>
			<p>
				{{ t('wardrobe', 'One archive with everything in your own wardrobe and its photos. What others share with you is not in it, and neither is who you share with.') }}
			</p>
			<div class="wdr-row">
				<NcButton :disabled="task.busy.value" @click="exportAll">
					{{ t('wardrobe', 'Export my wardrobe') }}
				</NcButton>
			</div>
		</section>

		<form v-if="loaded" class="wdr-form" @submit.prevent="importAll">
			<h3>{{ t('wardrobe', 'Import') }}</h3>
			<p>
				{{ t('wardrobe', 'Reads an exported archive into your own wardrobe. Into an empty wardrobe it is read as it is. All of it is read, or nothing.') }}
			</p>
			<div class="wdr-field">
				<label for="wdr-settings-file">{{ t('wardrobe', 'Archive') }}</label>
				<input
					id="wdr-settings-file"
					ref="picker"
					type="file"
					required
					accept=".zip,application/zip"
					@change="file = ($event.target as HTMLInputElement).files?.[0] ?? null">
			</div>
			<div class="wdr-field">
				<label for="wdr-settings-mode">{{ t('wardrobe', 'What is in the wardrobe already') }}</label>
				<select id="wdr-settings-mode" v-model="mode">
					<option value="skip">
						{{ t('wardrobe', 'stays as it is') }}
					</option>
					<option value="replace">
						{{ t('wardrobe', 'is replaced by what the archive has') }}
					</option>
				</select>
			</div>
			<div class="wdr-row">
				<NcButton type="submit" :disabled="task.busy.value || file === null">
					{{ t('wardrobe', 'Import') }}
				</NcButton>
			</div>
			<table v-if="result !== null" class="wdr-table" aria-labelledby="wdr-settings-result">
				<caption id="wdr-settings-result">
					{{ t('wardrobe', 'What was read') }}
				</caption>
				<thead>
					<tr>
						<th scope="col">
							{{ t('wardrobe', 'Kind') }}
						</th>
						<th scope="col">
							{{ t('wardrobe', 'New') }}
						</th>
						<th scope="col">
							{{ t('wardrobe', 'Replaced') }}
						</th>
						<th scope="col">
							{{ t('wardrobe', 'Left as they were') }}
						</th>
					</tr>
				</thead>
				<tbody>
					<tr v-for="row in rows" :key="row.list">
						<th scope="row">
							{{ row.name }}
						</th>
						<td>{{ row.created }}</td>
						<td>{{ row.replaced }}</td>
						<td>{{ row.skipped }}</td>
					</tr>
				</tbody>
			</table>
			<p v-if="result !== null && result.dropped_references > 0">
				{{ n('wardrobe', '%n reference to something the wardrobe doesn\'t have was left out.', '%n references to things the wardrobe doesn\'t have were left out.', result.dropped_references) }}
			</p>
		</form>
	</div>
</template>

<script setup lang="ts">
import type { ImportResult, Settings } from '../api/types.ts'

import { computed, onMounted, ref } from 'vue'
import NcButton from '@nextcloud/vue/components/NcButton'
import { n, t } from '../l10n.ts'
import { useStore } from '../store.ts'
import { useTask } from '../task.ts'

const store = useStore()
const task = useTask()
const loaded = ref(false)
const folder = ref('')
const done = ref('')
const file = ref<File | null>(null)
const picker = ref<HTMLInputElement | null>(null)
const mode = ref<'skip' | 'replace'>('skip')
const result = ref<ImportResult | null>(null)

const status = computed(() => {
	if (task.error.value !== '') {
		return task.error.value
	}
	if (task.busy.value && loaded.value) {
		return t('wardrobe', 'Working …')
	}
	return loaded.value ? done.value : t('wardrobe', 'Loading …')
})

/** The lists of an archive (docs/export-format.md), in the user's words. Layers have none: the web UI doesn't show them as things. */
const lists = computed<Record<string, string>>(() => ({
	storage_places: t('wardrobe', 'Storage places'),
	care_kinds: t('wardrobe', 'Kinds of care'),
	categories: t('wardrobe', 'Categories'),
	attributes: t('wardrobe', 'Attributes'),
	items: t('wardrobe', 'Items'),
	conditions: t('wardrobe', 'Remarks'),
	photos: t('wardrobe', 'Photos'),
	combos: t('wardrobe', 'Outfits and building blocks'),
	wear_events: t('wardrobe', 'Days something was worn'),
	care_events: t('wardrobe', 'Care'),
	packing_lists: t('wardrobe', 'Packing lists'),
}))

const rows = computed(() => {
	const read = result.value
	if (read === null) {
		return []
	}
	const names = [...new Set([...Object.keys(read.created), ...Object.keys(read.replaced), ...Object.keys(read.skipped)])]
	return names
		.filter((list) => list !== 'layers')
		.map((list) => ({ list, name: lists.value[list] ?? list, created: read.created[list] ?? 0, replaced: read.replaced[list] ?? 0, skipped: read.skipped[list] ?? 0 }))
		.filter((row) => row.created + row.replaced + row.skipped > 0)
})

/**
 * Saves the folder for photos.
 */
async function save(): Promise<void> {
	done.value = ''
	await task.run(async () => {
		const saved = await store.api.write<Settings>('/settings', { photo_folder: folder.value })
		folder.value = saved.photo_folder
		done.value = t('wardrobe', 'Saved.')
	})
}

/**
 * Fetches the archive and hands it to the browser as a download.
 */
async function exportAll(): Promise<void> {
	done.value = ''
	await task.run(async () => {
		const archive = await store.api.download('/export')
		const link = document.createElement('a')
		link.href = URL.createObjectURL(archive)
		link.download = `wardrobe-${new Date().toISOString().slice(0, 10)}.zip`
		document.body.append(link)
		link.click()
		link.remove()
		URL.revokeObjectURL(link.href)
		done.value = t('wardrobe', 'The export is with your downloads.')
	})
}

/**
 * Sends the chosen archive to be read.
 */
async function importAll(): Promise<void> {
	const archive = file.value
	if (archive === null) {
		return
	}
	done.value = ''
	result.value = null
	await task.run(async () => {
		result.value = await store.api.send<ImportResult>('/import', archive, { mode: mode.value })
		// The lists every view uses may have changed.
		await store.load()
		done.value = t('wardrobe', 'The archive was read.')
		file.value = null
		if (picker.value !== null) {
			picker.value.value = ''
		}
	})
}

onMounted(async () => {
	await task.run(async () => {
		folder.value = (await store.api.get<Settings>('/settings')).photo_folder
		loaded.value = true
	})
})
</script>

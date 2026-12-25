<!--
SPDX-FileCopyrightText: Copyright 2026  Heinz Wiesinger, Amsterdam, The Netherlands
SPDX-License-Identifier: AGPL-3.0-or-later
-->

<template>
	<div class="wdr-page">
		<h2>{{ titles[kind] }}</h2>
		<p class="wdr-hint">
			{{ hints[kind] }}
		</p>
		<p role="status" aria-live="polite" :class="{ 'wdr-error': task.error.value !== '' }">
			{{ task.error.value !== '' ? [task.error.value, ...Object.values(task.fields.value)].join(' ') : done }}
		</p>
		<ul class="wdr-list">
			<li v-for="(row, index) in rows" :key="row.id">
				<form class="wdr-group" :aria-label="row.name" @submit.prevent="save(row)">
					<div class="wdr-row">
						<div class="wdr-field">
							<label :for="`wdr-${kind}-name-${index}`">{{ t('wardrobe', 'Name') }}</label>
							<input
								:id="`wdr-${kind}-name-${index}`"
								v-model.trim="row.name"
								type="text"
								required
								:disabled="!editable">
						</div>
						<div v-if="kind !== 'storage-places'" class="wdr-field">
							<label :for="`wdr-${kind}-position-${index}`">{{ t('wardrobe', 'Position') }}</label>
							<input
								:id="`wdr-${kind}-position-${index}`"
								v-model.number="row.position"
								type="number"
								min="0"
								step="1"
								:disabled="!editable">
						</div>
						<template v-else>
							<div class="wdr-field">
								<label :for="`wdr-${kind}-parent-${index}`">{{ t('wardrobe', 'Inside') }}</label>
								<select :id="`wdr-${kind}-parent-${index}`" v-model="row.parent" :disabled="!editable">
									<option :value="null">
										{{ t('wardrobe', 'Nothing') }}
									</option>
									<option v-for="other in rows.filter((candidate) => candidate.id !== row.id)" :key="other.id" :value="other.id">
										{{ other.name }}
									</option>
								</select>
							</div>
							<div class="wdr-field">
								<label :for="`wdr-${kind}-note-${index}`">{{ t('wardrobe', 'Note') }}</label>
								<input
									:id="`wdr-${kind}-note-${index}`"
									v-model="row.note"
									type="text"
									:disabled="!editable">
							</div>
						</template>
						<label v-if="kind === 'care-kinds'" class="wdr-check">
							<input v-model="row.resets_wear_counter" type="checkbox" :disabled="!editable">
							{{ t('wardrobe', 'Starts the count of wears anew') }}
						</label>
						<template v-if="editable">
							<NcButton type="submit" :disabled="task.busy.value" :aria-label="t('wardrobe', 'Save {name}', { name: row.name })">
								{{ t('wardrobe', 'Save') }}
							</NcButton>
							<NcButton
								type="button"
								variant="error"
								:disabled="task.busy.value"
								:aria-label="t('wardrobe', 'Delete {name}', { name: row.name })"
								@click="remove(row)">
								{{ t('wardrobe', 'Delete') }}
							</NcButton>
						</template>
					</div>
				</form>
			</li>
		</ul>
		<form
			v-if="editable"
			class="wdr-group"
			:aria-label="t('wardrobe', 'Add')"
			@submit.prevent="add">
			<div class="wdr-row">
				<div class="wdr-field">
					<label :for="`wdr-${kind}-new`">{{ t('wardrobe', 'A new one') }}</label>
					<input
						:id="`wdr-${kind}-new`"
						v-model.trim="fresh"
						type="text"
						required>
				</div>
				<NcButton type="submit" variant="primary" :disabled="task.busy.value">
					{{ t('wardrobe', 'Add') }}
				</NcButton>
			</div>
		</form>
	</div>
</template>

<script setup lang="ts">
import type { Entity } from '../api/types.ts'

import { t } from '@nextcloud/l10n'
import { computed, onMounted, ref, watch } from 'vue'
import NcButton from '@nextcloud/vue/components/NcButton'
import { useStore } from '../store.ts'
import { useTask } from '../task.ts'
import { newId } from '../uuid.ts'

interface Row extends Entity {
	name: string
	position?: number
	parent?: string | null
	note?: string | null
	resets_wear_counter?: boolean
}

const props = defineProps<{
	/** Which of the user's lists: its path in the API. */
	kind: 'layers' | 'storage-places' | 'care-kinds'
}>()

const store = useStore()
const task = useTask()
const rows = ref<Row[]>([])
const fresh = ref('')
const done = ref('')

const titles = { layers: t('wardrobe', 'Layers'), 'storage-places': t('wardrobe', 'Storage places'), 'care-kinds': t('wardrobe', 'Kinds of care') }
const hints = {
	layers: t('wardrobe', 'What is worn over what, from the skin outwards. An outfit shows its items by layer.'),
	'storage-places': t('wardrobe', 'Where things are kept. A place can be inside another one.'),
	'care-kinds': t('wardrobe', 'What can be done to care for an item.'),
}
const wardrobe = computed(() => store.own?.id ?? '')
const editable = computed(() => store.canEdit(wardrobe.value))

/**
 * Reads the list of the user's own wardrobe.
 */
async function load(): Promise<void> {
	const read = await store.api.all<Row>(`/${props.kind}`, { wardrobe: wardrobe.value })
	rows.value = read
		.map((row) => ({ ...row }))
		.sort((a, b) => (a.position ?? 0) - (b.position ?? 0) || a.name.localeCompare(b.name))
}

/**
 * Runs a change, then reads the list again, for this view and for the
 * others. If it fails, what was typed stays, and with it the version it
 * was typed for.
 *
 * @param work the change
 * @param said what to say when it worked
 */
async function change(work: () => Promise<void>, said: string): Promise<void> {
	done.value = ''
	if (await task.run(work) && await task.run(async () => {
		await load()
		await store.load()
	})) {
		done.value = said
	}
}

/**
 * @param row the entry as it is in its form
 */
async function save(row: Row): Promise<void> {
	await change(() => store.api.put(`/${props.kind}/${row.id}`, { ...row, note: row.note === '' ? null : row.note }, row.etag), t('wardrobe', 'Saved.'))
}

/**
 * @param row the entry to delete
 */
async function remove(row: Row): Promise<void> {
	await change(() => store.api.remove(`/${props.kind}/${row.id}`, row), t('wardrobe', 'Deleted.'))
}

/**
 * Adds an entry with the name of the form, at the end.
 */
async function add(): Promise<void> {
	await change(async () => {
		await store.api.put(`/${props.kind}/${newId()}`, { wardrobe: wardrobe.value, name: fresh.value }, null)
		fresh.value = ''
	}, t('wardrobe', 'Added.'))
}

onMounted(() => task.run(load))
watch(() => props.kind, () => task.run(load))
</script>

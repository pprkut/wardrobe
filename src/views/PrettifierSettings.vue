<!--
SPDX-FileCopyrightText: Copyright 2026  Heinz Wiesinger, Amsterdam, The Netherlands
SPDX-License-Identifier: AGPL-3.0-or-later
-->

<template>
	<div class="wdr-page">
		<h2>{{ t('wardrobe', 'Pretty images') }}</h2>
		<p v-if="settings === null" role="status" :class="{ 'wdr-error': task.error.value !== '' }">
			{{ task.error.value !== '' ? task.error.value : t('wardrobe', 'Loading …') }}
		</p>
		<form v-else class="wdr-form" @submit.prevent="save">
			<p class="wdr-hint">
				{{ t('wardrobe', 'On request, a service outside this server makes an image in the style of a shop photo from the cut-out of a photo. It is paid for with the key you enter here. Only the cut-out and a short hint of the user are sent to it. Without a service, the feature is off for everyone.') }}
			</p>
			<NcNoteCard :type="settings.available ? 'success' : 'info'">
				{{ settings.available ? t('wardrobe', 'Pretty images are switched on.') : t('wardrobe', 'Pretty images are switched off.') }}
			</NcNoteCard>
			<div class="wdr-field">
				<label for="wdr-prettifier-provider">{{ t('wardrobe', 'Service') }}</label>
				<select id="wdr-prettifier-provider" v-model="provider">
					<option value="">
						{{ t('wardrobe', 'None (switched off)') }}
					</option>
					<option v-for="candidate in settings.providers" :key="candidate.id" :value="candidate.id">
						{{ candidate.name }}
					</option>
				</select>
				<span v-if="task.fields.value.provider" class="wdr-error">{{ task.fields.value.provider }}</span>
			</div>
			<div v-if="chosen !== undefined" class="wdr-field">
				<label for="wdr-prettifier-model">{{ t('wardrobe', 'Model (empty for the default, {model})', { model: chosen.default_model }) }}</label>
				<input
					id="wdr-prettifier-model"
					v-model="model"
					type="text"
					maxlength="100"
					autocomplete="off">
				<span v-if="task.fields.value.model" class="wdr-error">{{ task.fields.value.model }}</span>
			</div>
			<div v-if="chosen !== undefined && chosen.needs_key" class="wdr-field">
				<label for="wdr-prettifier-key">
					{{ settings.has_key ? t('wardrobe', 'A new key (a key is stored; empty keeps it)') : t('wardrobe', 'Key of the service') }}
				</label>
				<input
					id="wdr-prettifier-key"
					v-model="key"
					type="password"
					maxlength="500"
					autocomplete="off">
				<span class="wdr-hint">{{ t('wardrobe', 'The key is stored encrypted and is never shown again.') }}</span>
				<span v-if="task.fields.value.key" class="wdr-error">{{ task.fields.value.key }}</span>
			</div>
			<div class="wdr-field">
				<label for="wdr-prettifier-limit">{{ t('wardrobe', 'Attempts per user and month') }}</label>
				<input
					id="wdr-prettifier-limit"
					v-model.number="limit"
					type="number"
					min="0"
					max="100000"
					step="1">
				<span v-if="task.fields.value.monthly_limit" class="wdr-error">{{ task.fields.value.monthly_limit }}</span>
			</div>
			<p role="status" aria-live="polite" :class="{ 'wdr-error': task.error.value !== '' }">
				{{ task.error.value !== '' ? task.error.value : said }}
			</p>
			<div class="wdr-row">
				<NcButton variant="primary" type="submit" :disabled="task.busy.value">
					{{ t('wardrobe', 'Save') }}
				</NcButton>
				<NcButton v-if="settings.has_key" :disabled="task.busy.value" @click="removeKey">
					{{ t('wardrobe', 'Remove the stored key') }}
				</NcButton>
			</div>
		</form>
	</div>
</template>

<script setup lang="ts">
import type { PrettifierSettings } from '../api/types.ts'

import { t } from '@nextcloud/l10n'
import { computed, onMounted, ref } from 'vue'
import NcButton from '@nextcloud/vue/components/NcButton'
import NcNoteCard from '@nextcloud/vue/components/NcNoteCard'
import { useStore } from '../store.ts'
import { useTask } from '../task.ts'

const store = useStore()
const task = useTask()
const settings = ref<PrettifierSettings | null>(null)
const provider = ref('')
const model = ref('')
/** Only ever what was typed now: the server doesn't give the key back. */
const key = ref('')
const limit = ref(0)
const said = ref('')

const chosen = computed(() => settings.value?.providers.find((candidate) => candidate.id === provider.value))

/**
 * Shows what the server has.
 *
 * @param loaded the settings
 */
function take(loaded: PrettifierSettings): void {
	settings.value = loaded
	provider.value = loaded.provider ?? ''
	model.value = loaded.model ?? ''
	limit.value = loaded.monthly_limit
	key.value = ''
}

/**
 * Saves the form. A key that was not typed stays as it is.
 */
async function save(): Promise<void> {
	said.value = ''
	await task.run(async () => {
		take(await store.api.write<PrettifierSettings>('/admin/prettifier', {
			provider: provider.value === '' ? null : provider.value,
			model: model.value.trim() === '' ? null : model.value.trim(),
			monthly_limit: limit.value,
			...(key.value === '' ? {} : { key: key.value }),
		}))
		said.value = t('wardrobe', 'Saved.')
	})
}

/**
 * Deletes the key from the server.
 */
async function removeKey(): Promise<void> {
	said.value = ''
	await task.run(async () => {
		take(await store.api.write<PrettifierSettings>('/admin/prettifier', { key: '' }))
		said.value = t('wardrobe', 'The key was removed.')
	})
}

onMounted(async () => {
	await task.run(async () => {
		take(await store.api.get<PrettifierSettings>('/admin/prettifier'))
	})
	if (settings.value === null && task.status.value === 403) {
		task.error.value = t('wardrobe', 'Only an administrator can set this up.')
	}
})
</script>

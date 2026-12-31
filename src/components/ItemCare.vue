<!--
SPDX-FileCopyrightText: Copyright 2026  Heinz Wiesinger, Amsterdam, The Netherlands
SPDX-License-Identifier: AGPL-3.0-or-later
-->

<template>
	<form class="wdr-group" :aria-label="t('wardrobe', 'Log care')" @submit.prevent="save">
		<div class="wdr-row">
			<div class="wdr-field">
				<label for="wdr-care-kind">{{ t('wardrobe', 'What was done') }}</label>
				<select
					id="wdr-care-kind"
					v-model="form.kind"
					required
					:aria-invalid="errors.kind !== undefined">
					<option v-for="kind in kinds" :key="kind.id" :value="kind.id">
						{{ kind.name }}
					</option>
				</select>
				<span v-if="errors.kind" class="wdr-error">{{ errors.kind }}</span>
			</div>
			<div class="wdr-field">
				<label for="wdr-care-date">{{ t('wardrobe', 'Day') }}</label>
				<input
					id="wdr-care-date"
					v-model="form.date"
					type="date"
					required
					:aria-invalid="errors.date !== undefined">
				<span v-if="errors.date" class="wdr-error">{{ errors.date }}</span>
			</div>
			<div class="wdr-field">
				<label for="wdr-care-note">{{ t('wardrobe', 'Note') }}</label>
				<input id="wdr-care-note" v-model.trim="form.note" type="text">
			</div>
		</div>
		<label v-if="returns" class="wdr-check">
			<input v-model="form.back" type="checkbox">
			{{ t('wardrobe', 'Put it back in the closet') }}
		</label>
		<p role="status" aria-live="polite" class="wdr-error">
			{{ task.error.value }}
		</p>
		<div class="wdr-row">
			<NcButton type="submit" variant="primary" :disabled="task.busy.value || form.kind === ''">
				{{ t('wardrobe', 'Save') }}
			</NcButton>
			<NcButton type="button" @click="emit('close')">
				{{ t('wardrobe', 'Cancel') }}
			</NcButton>
		</div>
	</form>
</template>

<script setup lang="ts">
import type { CareEvent, Item } from '../api/types.ts'

import { computed, reactive } from 'vue'
import NcButton from '@nextcloud/vue/components/NcButton'
import { t } from '../l10n.ts'
import { comesBack } from '../states.ts'
import { useStore } from '../store.ts'
import { useTask } from '../task.ts'
import { today } from '../text.ts'
import { newId } from '../uuid.ts'

const props = defineProps<{ item: Item }>()
const emit = defineEmits<{
	/** The care is logged; whether to put the item back in the closet. */
	logged: [back: boolean]
	close: []
}>()

const store = useStore()
const task = useTask()
const id = newId()
const kinds = computed(() => store.careKinds.filter((kind) => kind.wardrobe === props.item.wardrobe))
// Who may only look logs care for what they borrow, and changes nothing
// else of it.
const returns = computed(() => comesBack(props.item) && store.canEdit(props.item.wardrobe))
const form = reactive({ kind: kinds.value[0]?.id ?? '', date: today(), note: '', back: true })
const errors = computed(() => task.fields.value)

/**
 * Logs the care.
 */
async function save(): Promise<void> {
	const done = await task.run(async () => {
		await store.api.put<CareEvent>(`/care-events/${id}`, {
			wardrobe: props.item.wardrobe,
			items: [props.item.id],
			kind: form.kind,
			date: form.date,
			note: form.note === '' ? null : form.note,
		}, null)
	})
	if (done) {
		emit('logged', returns.value && form.back)
	}
}
</script>

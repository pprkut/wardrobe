<!--
SPDX-FileCopyrightText: Copyright 2026  Heinz Wiesinger, Amsterdam, The Netherlands
SPDX-License-Identifier: AGPL-3.0-or-later
-->

<template>
	<div class="wdr-page">
		<h2>{{ t('wardrobe', 'Packing lists') }}</h2>
		<p role="status" aria-live="polite" :class="{ 'wdr-error': task.error.value !== '' }">
			{{ status }}
		</p>
		<ul class="wdr-list wdr-packing">
			<li v-for="list in lists" :key="`${list.wardrobe}/${list.id}`" class="wdr-row">
				<RouterLink :to="{ name: 'packing-list', params: { wardrobe: list.wardrobe, id: list.id } }">
					{{ list.name }}
				</RouterLink>
				<SharedMark :wardrobe="list.wardrobe" />
				<span v-if="list.from !== null || list.to !== null">{{ period(list) }}</span>
				<span class="wdr-badge">{{ t('wardrobe', '{packed} of {all} packed', { packed: list.members.filter((member) => member.packed).length, all: list.members.length }) }}</span>
			</li>
		</ul>
		<form v-if="store.own !== undefined" class="wdr-form" @submit.prevent="make">
			<h3>{{ t('wardrobe', 'A new list') }}</h3>
			<div class="wdr-row">
				<div class="wdr-field">
					<label for="wdr-packing-name">{{ t('wardrobe', 'Name') }}</label>
					<input
						id="wdr-packing-name"
						v-model="form.name"
						required
						maxlength="255"
						:aria-invalid="errors.name !== undefined">
					<span v-if="errors.name" class="wdr-error">{{ errors.name }}</span>
				</div>
				<div class="wdr-field">
					<label for="wdr-packing-from">{{ t('wardrobe', 'From (optional)') }}</label>
					<input id="wdr-packing-from" v-model="form.from" type="date">
				</div>
				<div class="wdr-field">
					<label for="wdr-packing-to">{{ t('wardrobe', 'Until (optional)') }}</label>
					<input
						id="wdr-packing-to"
						v-model="form.to"
						type="date"
						:aria-invalid="errors.to !== undefined">
					<span v-if="errors.to" class="wdr-error">{{ errors.to }}</span>
				</div>
				<NcButton type="submit" variant="primary" :disabled="task.busy.value">
					{{ t('wardrobe', 'Make the list') }}
				</NcButton>
			</div>
		</form>
	</div>
</template>

<script setup lang="ts">
import type { PackingList } from '../api/types.ts'

import { computed, onMounted, reactive, ref } from 'vue'
import { RouterLink, useRouter } from 'vue-router'
import NcButton from '@nextcloud/vue/components/NcButton'
import SharedMark from '../components/SharedMark.vue'
import { n, t } from '../l10n.ts'
import { useStore } from '../store.ts'
import { useTask } from '../task.ts'
import { day } from '../text.ts'
import { newId } from '../uuid.ts'

const store = useStore()
const router = useRouter()
const task = useTask()
const lists = ref<PackingList[]>([])
const form = reactive({ name: '', from: '', to: '' })

const errors = computed(() => task.fields.value)
const status = computed(() => {
	if (task.error.value !== '') {
		return task.error.value
	}
	return task.busy.value ? t('wardrobe', 'Loading …') : n('wardrobe', '%n list', '%n lists', lists.value.length)
})

/**
 * The days a list is for, as people write them.
 *
 * @param list the list
 */
function period(list: PackingList): string {
	if (list.from !== null && list.to !== null && list.from !== list.to) {
		return t('wardrobe', '{from} to {to}', { from: day(list.from), to: day(list.to) })
	}
	return day(list.from ?? list.to)
}

/**
 * Makes the list and opens it, to put things on it.
 */
async function make(): Promise<void> {
	const id = newId()
	let made: PackingList | null = null
	await task.run(async () => {
		made = await store.api.put<PackingList>(`/packing-lists/${id}`, {
			name: form.name.trim(),
			from: form.from === '' ? null : form.from,
			to: form.to === '' ? null : form.to,
			members: [],
		}, null)
	})
	if (made !== null) {
		await router.push({ name: 'packing-list', params: { wardrobe: (made as PackingList).wardrobe, id } })
	}
}

onMounted(() => task.run(async () => {
	lists.value = await store.api.all<PackingList>('/packing-lists', { mine: store.mine })
}))
</script>

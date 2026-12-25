<!--
SPDX-FileCopyrightText: Copyright 2026  Heinz Wiesinger, Amsterdam, The Netherlands
SPDX-License-Identifier: AGPL-3.0-or-later
-->

<template>
	<section :aria-label="t('wardrobe', 'Remarks')">
		<h3>{{ t('wardrobe', 'Remarks') }}</h3>
		<p v-if="conditions.length === 0" class="wdr-hint">
			{{ t('wardrobe', 'Nothing is wrong with this item.') }}
		</p>
		<ul class="wdr-list">
			<li v-for="(condition, index) in drafts" :key="condition.id">
				<form
					v-if="editable"
					class="wdr-group"
					:aria-label="t('wardrobe', 'Remark {number}', { number: index + 1 })"
					@submit.prevent="save(condition)">
					<div class="wdr-row">
						<div class="wdr-field">
							<label :for="`wdr-condition-kind-${condition.id}`">{{ t('wardrobe', 'What') }}</label>
							<select :id="`wdr-condition-kind-${condition.id}`" v-model="condition.kind">
								<option v-for="kind in CONDITION_KINDS" :key="kind" :value="kind">
									{{ names.condition[kind] }}
								</option>
							</select>
						</div>
						<div class="wdr-field">
							<label :for="`wdr-condition-since-${condition.id}`">{{ t('wardrobe', 'Since') }}</label>
							<input
								:id="`wdr-condition-since-${condition.id}`"
								v-model="condition.since"
								type="date"
								required>
						</div>
						<div class="wdr-field">
							<label :for="`wdr-condition-resolved-${condition.id}`">{{ t('wardrobe', 'Resolved on') }}</label>
							<input :id="`wdr-condition-resolved-${condition.id}`" v-model="condition.resolved_at" type="date">
						</div>
					</div>
					<div class="wdr-field">
						<label :for="`wdr-condition-note-${condition.id}`">{{ t('wardrobe', 'Note') }}</label>
						<input :id="`wdr-condition-note-${condition.id}`" v-model="condition.note" type="text">
					</div>
					<div class="wdr-row">
						<NcButton type="submit" :disabled="task.busy.value">
							{{ t('wardrobe', 'Save') }}
						</NcButton>
						<NcButton
							v-if="condition.resolved_at === null || condition.resolved_at === ''"
							type="button"
							:disabled="task.busy.value"
							@click="resolve(condition)">
							{{ t('wardrobe', 'Resolved today') }}
						</NcButton>
						<DeleteButton :disabled="task.busy.value" :label="t('wardrobe', 'Delete remark {number}', { number: index + 1 })" @confirm="remove(condition)" />
					</div>
				</form>
				<p v-else>
					<strong>{{ names.condition[condition.kind] }}</strong>,
					{{ t('wardrobe', 'since {date}', { date: day(condition.since) }) }}<template v-if="condition.resolved_at">
						, {{ t('wardrobe', 'resolved on {date}', { date: day(condition.resolved_at) }) }}
					</template><template v-if="condition.note">
						: {{ condition.note }}
					</template>
				</p>
			</li>
		</ul>
		<form
			v-if="editable"
			class="wdr-group"
			:aria-label="t('wardrobe', 'New remark')"
			@submit.prevent="add">
			<div class="wdr-row">
				<div class="wdr-field">
					<label for="wdr-condition-new-kind">{{ t('wardrobe', 'What is wrong') }}</label>
					<select id="wdr-condition-new-kind" v-model="fresh.kind">
						<option v-for="kind in CONDITION_KINDS" :key="kind" :value="kind">
							{{ names.condition[kind] }}
						</option>
					</select>
				</div>
				<div class="wdr-field">
					<label for="wdr-condition-new-since">{{ t('wardrobe', 'Since') }}</label>
					<input
						id="wdr-condition-new-since"
						v-model="fresh.since"
						type="date"
						required>
				</div>
				<div class="wdr-field">
					<label for="wdr-condition-new-note">{{ t('wardrobe', 'Note') }}</label>
					<input id="wdr-condition-new-note" v-model="fresh.note" type="text">
				</div>
				<NcButton type="submit" :disabled="task.busy.value">
					{{ t('wardrobe', 'Add remark') }}
				</NcButton>
			</div>
		</form>
		<p role="status" aria-live="polite" class="wdr-error">
			{{ task.error.value }}
		</p>
	</section>
</template>

<script setup lang="ts">
import type { Condition, Item } from '../api/types.ts'

import { t } from '@nextcloud/l10n'
import { reactive, ref, watch } from 'vue'
import NcButton from '@nextcloud/vue/components/NcButton'
import DeleteButton from './DeleteButton.vue'
import { CONDITION_KINDS } from '../api/types.ts'
import { useStore } from '../store.ts'
import { useTask } from '../task.ts'
import { day, labels, today } from '../text.ts'
import { newId } from '../uuid.ts'

const props = defineProps<{
	item: Item
	conditions: Condition[]
	editable: boolean
}>()
const emit = defineEmits<{
	/** A remark was added, changed or deleted. */
	changed: []
}>()

const store = useStore()
const task = useTask()
const names = labels() as { condition: Record<string, string> }
const drafts = ref<Condition[]>([])
const fresh = reactive({ kind: 'damaged' as Condition['kind'], since: today(), note: '' })

watch(() => props.conditions, (conditions) => {
	drafts.value = conditions.map((condition) => ({ ...condition }))
}, { immediate: true })

/**
 * @param work the change
 */
async function change(work: () => Promise<void>): Promise<void> {
	if (await task.run(work)) {
		emit('changed')
	}
}

/**
 * @param condition the remark as it is in its form
 */
function body(condition: Condition) {
	return { ...condition, note: condition.note === '' ? null : condition.note, resolved_at: condition.resolved_at === '' ? null : condition.resolved_at }
}

/**
 * @param condition the remark to write
 */
async function save(condition: Condition): Promise<void> {
	await change(async () => {
		await store.api.put(`/conditions/${condition.id}`, body(condition), condition.etag)
	})
}

/**
 * @param condition the remark that is no longer true
 */
async function resolve(condition: Condition): Promise<void> {
	await change(async () => {
		await store.api.put(`/conditions/${condition.id}`, { ...body(condition), resolved_at: today() }, condition.etag)
	})
}

/**
 * @param condition the remark to delete
 */
async function remove(condition: Condition): Promise<void> {
	await change(async () => {
		await store.api.remove(`/conditions/${condition.id}`, condition)
	})
}

/**
 * Adds the remark of the form at the end.
 */
async function add(): Promise<void> {
	await change(async () => {
		await store.api.put(`/conditions/${newId()}`, {
			wardrobe: props.item.wardrobe,
			item: props.item.id,
			kind: fresh.kind,
			since: fresh.since,
			note: fresh.note === '' ? null : fresh.note,
		}, null)
		fresh.note = ''
	})
}
</script>

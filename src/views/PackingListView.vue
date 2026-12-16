<!--
SPDX-FileCopyrightText: Copyright 2026  Heinz Wiesinger, Amsterdam, The Netherlands
SPDX-License-Identifier: AGPL-3.0-or-later
-->

<template>
	<div class="wdr-page">
		<p v-if="list === null" role="status" :class="{ 'wdr-error': task.error.value !== '' }">
			{{ task.error.value !== '' ? task.error.value : t('wardrobe', 'Loading …') }}
		</p>
		<template v-else>
			<header class="wdr-toolbar">
				<h2>
					{{ list.name }}
					<SharedMark :wardrobe />
				</h2>
				<div class="wdr-row">
					<NcButton :to="{ name: 'packing-lists' }">
						{{ t('wardrobe', 'All lists') }}
					</NcButton>
					<NcButton
						v-if="editable"
						variant="error"
						:disabled="task.busy.value"
						@click="confirming = true">
						{{ t('wardrobe', 'Delete') }}
					</NcButton>
				</div>
			</header>
			<NcNoteCard v-if="confirming" type="warning">
				<p>{{ t('wardrobe', 'Delete this list? What is on it stays in the wardrobe.') }}</p>
				<div class="wdr-row">
					<NcButton variant="error" @click="remove">
						{{ t('wardrobe', 'Delete it') }}
					</NcButton>
					<NcButton @click="confirming = false">
						{{ t('wardrobe', 'Keep it') }}
					</NcButton>
				</div>
			</NcNoteCard>
			<p role="status" aria-live="polite" :class="{ 'wdr-error': task.error.value !== '' }">
				{{ task.error.value !== '' ? task.error.value : t('wardrobe', '{packed} of {all} packed', { packed: list.members.filter((member) => member.packed).length, all: list.members.length }) }}
			</p>

			<ul class="wdr-list wdr-packing">
				<li v-for="member in list.members" :key="member.id" class="wdr-row">
					<label class="wdr-check">
						<input
							type="checkbox"
							:checked="member.packed"
							:disabled="!editable || task.busy.value"
							@change="write({ members: list.members.map((other) => (other.id === member.id ? { ...other, packed: !other.packed } : other)) })">
						{{ name(member) }}
					</label>
					<span v-if="member.type === 'combo'" class="wdr-badge">{{ t('wardrobe', 'Outfit') }}</span>
					<NcButton
						v-if="editable"
						size="small"
						:disabled="task.busy.value"
						:aria-label="t('wardrobe', 'Take {name} off the list', { name: name(member) })"
						@click="write({ members: list.members.filter((other) => other.id !== member.id) })">
						{{ t('wardrobe', 'Take off') }}
					</NcButton>
				</li>
			</ul>
			<p v-if="list.members.length === 0" class="wdr-hint">
				{{ t('wardrobe', 'Nothing is on this list yet.') }}
			</p>

			<template v-if="editable">
				<div class="wdr-row">
					<div class="wdr-field">
						<label for="wdr-packing-item">{{ t('wardrobe', 'An item to add') }}</label>
						<select id="wdr-packing-item" v-model="addingItem">
							<option value="">
								{{ t('wardrobe', 'Choose …') }}
							</option>
							<option v-for="item in addableItems" :key="item.id" :value="item.id">
								{{ itemName(item, store.category(item.wardrobe, item.category)) }}
							</option>
						</select>
					</div>
					<NcButton :disabled="addingItem === '' || task.busy.value" @click="add('item')">
						{{ t('wardrobe', 'Add the item') }}
					</NcButton>
					<div class="wdr-field">
						<label for="wdr-packing-combo">{{ t('wardrobe', 'An outfit to add') }}</label>
						<select id="wdr-packing-combo" v-model="addingCombo">
							<option value="">
								{{ t('wardrobe', 'Choose …') }}
							</option>
							<option v-for="combo in addableCombos" :key="combo.id" :value="combo.id">
								{{ combo.name }}
							</option>
						</select>
					</div>
					<NcButton :disabled="addingCombo === '' || task.busy.value" @click="add('combo')">
						{{ t('wardrobe', 'Add the outfit') }}
					</NcButton>
				</div>

				<form class="wdr-form" @submit.prevent="write({ name: form.name.trim(), from: form.from === '' ? null : form.from, to: form.to === '' ? null : form.to, note: form.note.trim() === '' ? null : form.note })">
					<h3>{{ t('wardrobe', 'About the list') }}</h3>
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
					</div>
					<div class="wdr-field">
						<label for="wdr-packing-note">{{ t('wardrobe', 'Note') }}</label>
						<textarea id="wdr-packing-note" v-model="form.note" rows="3" />
					</div>
					<div class="wdr-row">
						<NcButton type="submit" :disabled="task.busy.value">
							{{ t('wardrobe', 'Save') }}
						</NcButton>
					</div>
				</form>
			</template>
			<template v-else>
				<p v-if="list.from !== null || list.to !== null">
					{{ [list.from, list.to].filter((date) => date !== null).map((date) => day(date)).join(' – ') }}
				</p>
				<p v-if="list.note !== null">
					{{ list.note }}
				</p>
			</template>
		</template>
	</div>
</template>

<script setup lang="ts">
import type { Combo, Item, PackingList, PackingMember } from '../api/types.ts'

import { computed, onMounted, reactive, ref } from 'vue'
import { useRouter } from 'vue-router'
import NcButton from '@nextcloud/vue/components/NcButton'
import NcNoteCard from '@nextcloud/vue/components/NcNoteCard'
import SharedMark from '../components/SharedMark.vue'
import { t } from '../l10n.ts'
import { useStore } from '../store.ts'
import { useTask } from '../task.ts'
import { day, itemName } from '../text.ts'
import { newId } from '../uuid.ts'

const props = defineProps<{ wardrobe: string, id: string }>()

const store = useStore()
const router = useRouter()
const task = useTask()
const list = ref<PackingList | null>(null)
const items = ref<Item[]>([])
const combos = ref<Combo[]>([])
const confirming = ref(false)
const addingItem = ref('')
const addingCombo = ref('')
const form = reactive({ name: '', from: '', to: '', note: '' })

const errors = computed(() => task.fields.value)
const editable = computed(() => store.canEdit(props.wardrobe))
const addableItems = computed(() => items.value.filter((item) => item.state !== 'retired' && item.state !== 'wanted' && !(list.value?.members ?? []).some((member) => member.item === item.id)))
const addableCombos = computed(() => combos.value.filter((combo) => !(list.value?.members ?? []).some((member) => member.combo === combo.id)))

/**
 * What a member is called.
 *
 * @param member the member
 */
function name(member: PackingMember): string {
	if (member.type === 'combo') {
		return combos.value.find((combo) => combo.id === member.combo)?.name ?? t('wardrobe', 'An outfit')
	}
	const item = items.value.find((candidate) => candidate.id === member.item)
	return item === undefined ? t('wardrobe', 'An item') : itemName(item, store.category(item.wardrobe, item.category))
}

/**
 * Shows the list as the server has it.
 *
 * @param now the list
 */
function take(now: PackingList): void {
	list.value = now
	Object.assign(form, { name: now.name, from: now.from ?? '', to: now.to ?? '', note: now.note ?? '' })
}

/**
 * Writes the list with something changed.
 *
 * @param change what is different
 */
async function write(change: Partial<PackingList>): Promise<void> {
	const current = list.value
	if (current === null) {
		return
	}
	await task.run(async () => {
		take(await store.api.put<PackingList>(`/packing-lists/${current.id}`, { ...current, ...change }, current.etag))
	})
}

/**
 * Puts the chosen item or outfit on the list.
 *
 * @param type which of the two
 */
async function add(type: PackingMember['type']): Promise<void> {
	const chosen = type === 'item' ? addingItem : addingCombo
	const member = { id: newId(), type, item: type === 'item' ? chosen.value : null, combo: type === 'combo' ? chosen.value : null, packed: false }
	await write({ members: [...(list.value?.members ?? []), member] })
	chosen.value = ''
}

/**
 * Deletes the list.
 */
async function remove(): Promise<void> {
	const current = list.value
	if (current === null) {
		return
	}
	confirming.value = false
	if (await task.run(() => store.api.remove(`/packing-lists/${current.id}`, current))) {
		await router.push({ name: 'packing-lists' })
	}
}

onMounted(() => task.run(async () => {
	const [loaded, allItems, allCombos] = await Promise.all([
		store.api.get<PackingList>(`/packing-lists/${props.id}`, { wardrobe: props.wardrobe }),
		store.api.all<Item>('/items', { wardrobe: props.wardrobe, state: 'all', sort: 'name' }),
		store.api.all<Combo>('/combos', { wardrobe: props.wardrobe }),
	])
	items.value = allItems
	combos.value = allCombos
	take(loaded)
}))
</script>

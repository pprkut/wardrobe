<!--
SPDX-FileCopyrightText: Copyright 2026  Heinz Wiesinger, Amsterdam, The Netherlands
SPDX-License-Identifier: AGPL-3.0-or-later
-->

<template>
	<div class="wdr-page">
		<h2>{{ id === undefined ? t('wardrobe', 'New outfit') : t('wardrobe', 'Edit outfit') }}</h2>
		<p v-if="!ready" role="status" :class="{ 'wdr-error': task.error.value !== '' }">
			{{ task.error.value !== '' ? task.error.value : t('wardrobe', 'Loading …') }}
		</p>
		<form v-else class="wdr-form" @submit.prevent="save">
			<div class="wdr-field">
				<label for="wdr-outfit-name">{{ t('wardrobe', 'Name') }}</label>
				<input
					id="wdr-outfit-name"
					v-model="form.name"
					required
					maxlength="255"
					:aria-invalid="errors.name !== undefined">
				<span v-if="errors.name" class="wdr-error">{{ errors.name }}</span>
			</div>
			<div class="wdr-field">
				<label for="wdr-outfit-tags">{{ t('wardrobe', 'Tags, separated by commas') }}</label>
				<input id="wdr-outfit-tags" v-model="form.tags" :aria-invalid="errors.tags !== undefined">
				<span v-if="errors.tags" class="wdr-error">{{ errors.tags }}</span>
			</div>
			<div class="wdr-field">
				<label for="wdr-outfit-note">{{ t('wardrobe', 'Note') }}</label>
				<textarea id="wdr-outfit-note" v-model="form.note" rows="3" />
			</div>
			<div class="wdr-field">
				<label class="wdr-check">
					<input v-model="form.listed" type="checkbox">
					{{ t('wardrobe', 'Show in the list of outfits (otherwise it is a building block for other outfits)') }}
				</label>
			</div>

			<fieldset class="wdr-group">
				<legend>{{ t('wardrobe', 'What it is made of') }}</legend>
				<p v-if="form.members.length === 0" class="wdr-hint">
					{{ t('wardrobe', 'Nothing yet. Add items, other combos, or a slot that is filled when the outfit is worn.') }}
				</p>
				<span v-if="errors.members" class="wdr-error">{{ errors.members }}</span>
				<ol class="wdr-list wdr-members">
					<li v-for="(member, index) in form.members" :key="member.id">
						<strong>{{ nameOf(member) }}</strong>
						<div class="wdr-row">
							<div class="wdr-field">
								<label :for="`wdr-member-layer-${member.id}`">{{ t('wardrobe', 'Layer of {name}', { name: nameOf(member) }) }}</label>
								<select :id="`wdr-member-layer-${member.id}`" v-model="member.layer">
									<option :value="null">
										{{ member.type === 'combo' ? t('wardrobe', 'As in the combo') : t('wardrobe', 'As usual for its category') }}
									</option>
									<option v-for="layer in layers" :key="layer.id" :value="layer.id">
										{{ layer.name }}
									</option>
								</select>
							</div>
							<label v-if="member.type === 'combo'" class="wdr-check">
								<input v-model="member.keep_layers" type="checkbox">
								{{ t('wardrobe', 'The pieces of {name} keep their own layers', { name: nameOf(member) }) }}
							</label>
						</div>
						<div class="wdr-row">
							<NcButton :disabled="index === 0" :aria-label="t('wardrobe', 'Move {name} up', { name: nameOf(member) })" @click="move(index, -1)">
								{{ t('wardrobe', 'Up') }}
							</NcButton>
							<NcButton :disabled="index === form.members.length - 1" :aria-label="t('wardrobe', 'Move {name} down', { name: nameOf(member) })" @click="move(index, 1)">
								{{ t('wardrobe', 'Down') }}
							</NcButton>
							<NcButton v-if="member.placement !== null" :aria-label="t('wardrobe', 'Arrange {name} automatically', { name: nameOf(member) })" @click="member.placement = null">
								{{ t('wardrobe', 'Arrange automatically') }}
							</NcButton>
							<NcButton variant="error" :aria-label="t('wardrobe', 'Take {name} out', { name: nameOf(member) })" @click="form.members.splice(index, 1)">
								{{ t('wardrobe', 'Take out') }}
							</NcButton>
						</div>
					</li>
				</ol>
				<div class="wdr-row">
					<div class="wdr-field">
						<label for="wdr-outfit-add-item">{{ t('wardrobe', 'Item to add') }}</label>
						<select id="wdr-outfit-add-item" v-model="adding.item">
							<option value="">
								{{ t('wardrobe', 'Choose …') }}
							</option>
							<option v-for="item in freeItems" :key="`${item.wardrobe}/${item.id}`" :value="`${item.wardrobe}/${item.id}`">
								{{ itemLabel(item) }}
							</option>
						</select>
					</div>
					<NcButton :disabled="adding.item === ''" @click="addItem">
						{{ t('wardrobe', 'Add item') }}
					</NcButton>
				</div>
				<div class="wdr-row">
					<div class="wdr-field">
						<label for="wdr-outfit-add-combo">{{ t('wardrobe', 'Combo to add') }}</label>
						<select id="wdr-outfit-add-combo" v-model="adding.combo">
							<option value="">
								{{ t('wardrobe', 'Choose …') }}
							</option>
							<option v-for="combo in freeCombos" :key="`${combo.wardrobe}/${combo.id}`" :value="`${combo.wardrobe}/${combo.id}`">
								{{ combo.name }}
							</option>
						</select>
					</div>
					<NcButton :disabled="adding.combo === ''" @click="addCombo">
						{{ t('wardrobe', 'Add combo') }}
					</NcButton>
				</div>
				<div class="wdr-row">
					<div class="wdr-field">
						<label for="wdr-outfit-add-slot">{{ t('wardrobe', 'Category of an open slot') }}</label>
						<select id="wdr-outfit-add-slot" v-model="adding.slot">
							<option value="">
								{{ t('wardrobe', 'Choose …') }}
							</option>
							<option v-for="entry in categories" :key="entry.entity.id" :value="entry.entity.id">
								{{ entry.path.join(' › ') }}
							</option>
						</select>
					</div>
					<NcButton :disabled="adding.slot === ''" @click="addSlot">
						{{ t('wardrobe', 'Add slot') }}
					</NcButton>
				</div>
			</fieldset>

			<p role="status" aria-live="polite" :class="{ 'wdr-error': task.error.value !== '' }">
				{{ task.error.value }}
			</p>
			<div class="wdr-row">
				<NcButton type="submit" variant="primary" :disabled="task.busy.value">
					{{ t('wardrobe', 'Save') }}
				</NcButton>
				<NcButton :to="id === undefined ? { name: 'outfits' } : { name: 'outfit', params: { wardrobe, id } }">
					{{ t('wardrobe', 'Cancel') }}
				</NcButton>
			</div>
		</form>
	</div>
</template>

<script setup lang="ts">
import type { Combo, ComboMember, Item } from '../api/types.ts'

import { t } from '@nextcloud/l10n'
import { computed, onMounted, reactive, ref } from 'vue'
import { useRouter } from 'vue-router'
import NcButton from '@nextcloud/vue/components/NcButton'
import { tree, useStore } from '../store.ts'
import { useTask } from '../task.ts'
import { itemName } from '../text.ts'

const props = defineProps<{ wardrobe?: string, id?: string }>()

const store = useStore()
const router = useRouter()
const task = useTask()
const ready = ref(false)
const etag = ref<string | null>(null)
const items = ref<Item[]>([])
const combos = ref<Combo[]>([])
const form = reactive({ name: '', tags: '', note: '', listed: true, members: [] as ComboMember[] })
const adding = reactive({ item: '', combo: '', slot: '' })

const errors = computed(() => task.fields.value)
/** The wardrobe the combo is in, or is made in. */
const home = computed(() => props.wardrobe ?? store.own?.id ?? '')
const layers = computed(() => store.layers.filter((layer) => layer.wardrobe === home.value).sort((a, b) => a.position - b.position))
const categories = computed(() => tree(store.categories.filter((category) => category.wardrobe === home.value), (a, b) => a.position - b.position))
const freeItems = computed(() => items.value.filter((item) => !form.members.some((member) => member.item === item.id)))
const freeCombos = computed(() => combos.value.filter((combo) => combo.id !== props.id && !form.members.some((member) => member.combo === combo.id)))

/**
 * @param item an item
 */
function itemLabel(item: Item): string {
	return itemName(item, store.category(item.wardrobe, item.category))
}

/**
 * What a member is called in the list.
 *
 * @param member the member
 */
function nameOf(member: ComboMember): string {
	if (member.type === 'item') {
		const item = items.value.find((candidate) => candidate.id === member.item)
		return item === undefined ? t('wardrobe', 'An item') : itemLabel(item)
	}
	if (member.type === 'combo') {
		return combos.value.find((candidate) => candidate.id === member.combo)?.name ?? t('wardrobe', 'A combo')
	}
	return t('wardrobe', 'Any of: {category}', { category: store.category(home.value, member.category)?.name ?? '' })
}

/**
 * @param fields what the new member is
 */
function add(fields: Partial<ComboMember> & Pick<ComboMember, 'type'>): void {
	form.members.push({ id: crypto.randomUUID(), item: null, item_wardrobe: null, combo: null, combo_wardrobe: null, category: null, layer: null, keep_layers: true, placement: null, ...fields })
}

/**
 * Adds the chosen item.
 */
function addItem(): void {
	const [wardrobe, id] = adding.item.split('/')
	add({ type: 'item', item: id, item_wardrobe: wardrobe })
	adding.item = ''
}

/**
 * Adds the chosen combo.
 */
function addCombo(): void {
	const [wardrobe, id] = adding.combo.split('/')
	add({ type: 'combo', combo: id, combo_wardrobe: wardrobe })
	adding.combo = ''
}

/**
 * Adds a slot for the chosen category.
 */
function addSlot(): void {
	add({ type: 'slot', category: adding.slot })
	adding.slot = ''
}

/**
 * @param index the member to move
 * @param by how far, and in which direction
 */
function move(index: number, by: number): void {
	const [member] = form.members.splice(index, 1)
	if (member !== undefined) {
		form.members.splice(index + by, 0, member)
	}
}

/**
 * Stores the combo and shows it.
 */
async function save(): Promise<void> {
	const id = props.id ?? crypto.randomUUID()
	const done = await task.run(async () => {
		await store.api.put<Combo>(`/combos/${id}`, {
			wardrobe: home.value,
			name: form.name.trim(),
			note: form.note.trim() === '' ? null : form.note,
			tags: form.tags.split(',').map((tag) => tag.trim()).filter((tag, index, all) => tag !== '' && all.indexOf(tag) === index),
			listed: form.listed,
			members: form.members,
		}, etag.value)
	})
	if (done) {
		await router.push({ name: 'outfit', params: { wardrobe: home.value, id } })
	}
}

onMounted(() => task.run(async () => {
	// What can be put into it: every item and combo the user may see.
	// A retired item that is in it stays in the list by its name.
	[items.value, combos.value] = await Promise.all([
		store.api.all<Item>('/items', { state: 'all', sort: 'name' }),
		store.api.all<Combo>('/combos'),
	])
	if (props.id !== undefined) {
		const combo = await store.api.get<Combo>(`/combos/${props.id}`, { wardrobe: props.wardrobe })
		Object.assign(form, { name: combo.name, tags: combo.tags.join(', '), note: combo.note ?? '', listed: combo.listed, members: combo.members.map((member) => ({ ...member })) })
		etag.value = combo.etag
	}
	ready.value = true
}))
</script>

<!--
SPDX-FileCopyrightText: Copyright 2026  Heinz Wiesinger, Amsterdam, The Netherlands
SPDX-License-Identifier: AGPL-3.0-or-later
-->

<template>
	<div class="wdr-page">
		<p v-if="outfit === null" role="status" :class="{ 'wdr-error': task.error.value !== '' }">
			{{ task.error.value !== '' ? task.error.value : t('wardrobe', 'Loading …') }}
		</p>
		<form v-else class="wdr-form" @submit.prevent="save">
			<h2>{{ t('wardrobe', 'Wear {name}', { name: outfit.combo.name }) }}</h2>
			<fieldset class="wdr-group">
				<legend>{{ t('wardrobe', 'What is worn') }}</legend>
				<p v-if="outfit.flat.missing.length > 0" class="wdr-hint">
					{{ n('wardrobe', '%n piece isn\'t shared with you any more and is left out.', '%n pieces aren\'t shared with you any more and are left out.', outfit.flat.missing.length) }}
				</p>
				<div v-for="row in rows" :key="row.key" class="wdr-field">
					<label :for="`wdr-wear-${row.key}`">{{ row.label }}</label>
					<select :id="`wdr-wear-${row.key}`" v-model="row.chosen">
						<option value="">
							{{ row.slot ? t('wardrobe', 'Nothing') : t('wardrobe', 'Left out this time') }}
						</option>
						<option v-for="item in row.options" :key="keyOf(item)" :value="keyOf(item)">
							{{ itemLabel(item) }}
						</option>
					</select>
				</div>
				<div class="wdr-row">
					<div class="wdr-field">
						<label for="wdr-wear-add">{{ t('wardrobe', 'Something else to add') }}</label>
						<select id="wdr-wear-add" v-model="adding">
							<option value="">
								{{ t('wardrobe', 'Choose …') }}
							</option>
							<option v-for="item in items" :key="keyOf(item)" :value="keyOf(item)">
								{{ itemLabel(item) }}
							</option>
						</select>
					</div>
					<NcButton :disabled="adding === ''" @click="add">
						{{ t('wardrobe', 'Add') }}
					</NcButton>
				</div>
				<span v-if="errors.items" class="wdr-error">{{ errors.items }}</span>
			</fieldset>
			<div class="wdr-row">
				<div class="wdr-field">
					<label for="wdr-wear-date">{{ t('wardrobe', 'Day') }}</label>
					<input
						id="wdr-wear-date"
						v-model="form.date"
						type="date"
						required
						:aria-invalid="errors.date !== undefined">
					<span v-if="errors.date" class="wdr-error">{{ errors.date }}</span>
				</div>
				<div class="wdr-field">
					<label for="wdr-wear-time">{{ t('wardrobe', 'Time (optional)') }}</label>
					<input id="wdr-wear-time" v-model="form.time" type="time">
				</div>
				<div class="wdr-field">
					<label for="wdr-wear-status">{{ t('wardrobe', 'Status') }}</label>
					<select id="wdr-wear-status" v-model="form.status">
						<option value="worn">
							{{ t('wardrobe', 'Worn') }}
						</option>
						<option value="planned">
							{{ t('wardrobe', 'Planned') }}
						</option>
					</select>
				</div>
			</div>
			<div class="wdr-field">
				<label for="wdr-wear-occasion">{{ t('wardrobe', 'Occasion') }}</label>
				<input id="wdr-wear-occasion" v-model="form.occasion" maxlength="255">
			</div>
			<div class="wdr-field">
				<label for="wdr-wear-rating">{{ t('wardrobe', 'Rating') }}</label>
				<select id="wdr-wear-rating" v-model="form.rating">
					<option :value="null">
						{{ t('wardrobe', 'None') }}
					</option>
					<option v-for="stars in 5" :key="stars" :value="stars">
						{{ n('wardrobe', '%n of 5', '%n of 5', stars) }}
					</option>
				</select>
			</div>
			<div class="wdr-field">
				<label for="wdr-wear-note">{{ t('wardrobe', 'Note') }}</label>
				<textarea id="wdr-wear-note" v-model="form.note" rows="3" />
			</div>
			<p role="status" aria-live="polite" :class="{ 'wdr-error': task.error.value !== '' }">
				{{ task.error.value }}
			</p>
			<div class="wdr-row">
				<NcButton type="submit" variant="primary" :disabled="task.busy.value">
					{{ t('wardrobe', 'Save') }}
				</NcButton>
				<NcButton :to="{ name: 'outfit', params: { wardrobe, id } }">
					{{ t('wardrobe', 'Cancel') }}
				</NcButton>
			</div>
		</form>
	</div>
</template>

<script setup lang="ts">
import type { Item, WearEvent } from '../api/types.ts'
import type { Outfit } from '../outfit/load.ts'

import { computed, onMounted, reactive, ref } from 'vue'
import { useRouter } from 'vue-router'
import NcButton from '@nextcloud/vue/components/NcButton'
import { n, t } from '../l10n.ts'
import { loadOutfit } from '../outfit/load.ts'
import { useStore } from '../store.ts'
import { useTask } from '../task.ts'
import { itemName, today } from '../text.ts'
import { newId } from '../uuid.ts'

interface Row {
	key: string
	label: string
	/** Whether it is a slot of the outfit, which has no item of its own. */
	slot: boolean
	/** The item worn, as `wardrobe/id`, or nothing. */
	chosen: string
	options: Item[]
	/** The layer the outfit has it in. */
	layer: { id: string, wardrobe: string } | null
}

const props = defineProps<{ wardrobe: string, id: string }>()

const store = useStore()
const router = useRouter()
const task = useTask()
const outfit = ref<Outfit | null>(null)
const items = ref<Item[]>([])
const rows = ref<Row[]>([])
const adding = ref('')
const form = reactive({ date: today(), time: '', status: 'worn' as WearEvent['status'], occasion: '', rating: null as number | null, note: '' })

const errors = computed(() => task.fields.value)
/**
 * The wardrobe the event is written to: that of the user, who wears it,
 * whoever the outfit belongs to.
 */
const home = computed(() => store.own?.id ?? props.wardrobe)

/**
 * @param item an item
 */
function keyOf(item: Pick<Item, 'id' | 'wardrobe'>): string {
	return `${item.wardrobe}/${item.id}`
}

/**
 * @param item an item
 */
function itemLabel(item: Item): string {
	return store.named(item.wardrobe, itemName(item, store.category(item.wardrobe, item.category)))
}

/**
 * The items of a category and of the categories below it.
 *
 * @param wardrobe the wardrobe of the category
 * @param category the category
 */
function within(wardrobe: string, category: string | null): Item[] {
	const ids = [category]
	for (const current of ids) {
		ids.push(...store.categories.filter((candidate) => candidate.wardrobe === wardrobe && candidate.parent === current).map((candidate) => candidate.id))
	}
	return items.value.filter((item) => item.wardrobe === wardrobe && ids.includes(item.category))
}

/**
 * Adds the chosen item to what is worn.
 */
function add(): void {
	const item = items.value.find((candidate) => keyOf(candidate) === adding.value)
	if (item !== undefined) {
		rows.value.push({ key: `added-${rows.value.length}`, label: t('wardrobe', 'Added'), slot: false, chosen: keyOf(item), options: [item], layer: null })
	}
	adding.value = ''
}

/**
 * Logs the event and goes back to the outfit.
 */
async function save(): Promise<void> {
	const worn = rows.value
		.filter((row) => row.chosen !== '')
		.filter((row, index, all) => all.findIndex((other) => other.chosen === row.chosen) === index)
		.map((row) => {
			const [wardrobe, item] = row.chosen.split('/')
			// A layer is one of the event's wardrobe; elsewhere the
			// server takes the usual one of the item's category.
			return { item, item_wardrobe: wardrobe, layer: row.layer?.wardrobe === home.value ? row.layer.id : null }
		})
	const done = await task.run(async () => {
		await store.api.put<WearEvent>(`/wear-events/${newId()}`, {
			wardrobe: home.value,
			date: form.date,
			time: form.time === '' ? null : form.time,
			status: form.status,
			outfit: props.id,
			outfit_wardrobe: props.wardrobe,
			occasion: form.occasion.trim() === '' ? null : form.occasion.trim(),
			rating: form.rating,
			note: form.note.trim() === '' ? null : form.note,
			items: worn,
		}, null)
	})
	if (done) {
		await router.push({ name: 'outfit', params: { wardrobe: props.wardrobe, id: props.id } })
	}
}

onMounted(() => task.run(async () => {
	const [loaded, all] = await Promise.all([
		loadOutfit(store.api, store, props.wardrobe, props.id),
		store.api.all<Item>('/items', { sort: 'name' }),
	])
	items.value = all
	rows.value = Object.values(loaded.leaves).map((leaf): Row => {
		const key = leaf.path.join('-')
		if (leaf.item === null) {
			return { key, label: t('wardrobe', 'Any of: {category}', { category: leaf.name }), slot: true, chosen: '', options: leaf.category === null ? [] : within(leaf.category.wardrobe, leaf.category.id), layer: leaf.layer }
		}
		const item = leaf.item
		// To swap it: the other items of its category. What is retired
		// can't be worn, and is left out to begin with.
		const others = within(item.wardrobe, item.category).filter((other) => other.id !== item.id)
		const wearable = item.state !== 'retired'
		return { key, label: leaf.name, slot: false, chosen: wearable ? keyOf(item) : '', options: wearable ? [item, ...others] : others, layer: leaf.layer }
	})
	outfit.value = loaded
}))
</script>

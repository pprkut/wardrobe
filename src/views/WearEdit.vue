<!--
SPDX-FileCopyrightText: Copyright 2026  Heinz Wiesinger, Amsterdam, The Netherlands
SPDX-License-Identifier: AGPL-3.0-or-later
-->

<template>
	<div class="wdr-page">
		<p v-if="!ready" role="status" :class="{ 'wdr-error': task.error.value !== '' }">
			{{ task.error.value !== '' ? task.error.value : t('wardrobe', 'Loading …') }}
		</p>
		<form v-else class="wdr-form" @submit.prevent="save">
			<h2>{{ existing === null ? t('wardrobe', 'Log or plan what is worn') : t('wardrobe', 'What is worn on {day}', { day: day(existing.date) }) }}</h2>
			<NcNoteCard v-if="!editable" type="info">
				{{ t('wardrobe', 'You may look at this, but not change it.') }}
			</NcNoteCard>
			<fieldset class="wdr-form wdr-plain" :disabled="!editable">
				<legend class="wdr-hidden">
					{{ t('wardrobe', 'The entry') }}
				</legend>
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
				<div class="wdr-row">
					<div class="wdr-field">
						<label for="wdr-wear-outfit">{{ t('wardrobe', 'Outfit (optional)') }}</label>
						<select id="wdr-wear-outfit" v-model="form.outfit" :aria-invalid="errors.outfit !== undefined">
							<option value="">
								{{ t('wardrobe', 'None') }}
							</option>
							<option v-for="combo in combos" :key="keyOf(combo)" :value="keyOf(combo)">
								{{ combo.name }}
							</option>
						</select>
						<span v-if="errors.outfit" class="wdr-error">{{ errors.outfit }}</span>
					</div>
					<NcButton :disabled="form.outfit === '' || task.busy.value" @click="takeOutfit">
						{{ t('wardrobe', 'Take its items') }}
					</NcButton>
				</div>
				<fieldset class="wdr-group">
					<legend>{{ t('wardrobe', 'What is worn') }}</legend>
					<p v-if="rows.length === 0" class="wdr-hint">
						{{ t('wardrobe', 'Nothing yet. What is planned may stay empty; what was worn needs at least one item.') }}
					</p>
					<ul class="wdr-list">
						<li v-for="(row, index) in rows" :key="row.key" class="wdr-row">
							<span class="wdr-worn__name">{{ row.name }}</span>
							<div class="wdr-field">
								<label :for="`wdr-wear-layer-${index}`">{{ t('wardrobe', 'Layer of {name}', { name: row.name }) }}</label>
								<select :id="`wdr-wear-layer-${index}`" v-model="row.layer">
									<option value="">
										{{ t('wardrobe', 'The usual one') }}
									</option>
									<option v-for="layer in layers" :key="layer.id" :value="layer.id">
										{{ layer.name }}
									</option>
								</select>
							</div>
							<NcButton :aria-label="t('wardrobe', 'Take {name} out', { name: row.name })" @click="rows.splice(index, 1)">
								{{ t('wardrobe', 'Take out') }}
							</NcButton>
						</li>
					</ul>
					<div class="wdr-row">
						<div class="wdr-field">
							<label for="wdr-wear-add">{{ t('wardrobe', 'Something to add') }}</label>
							<select id="wdr-wear-add" v-model="adding">
								<option value="">
									{{ t('wardrobe', 'Choose …') }}
								</option>
								<option v-for="item in addable" :key="keyOf(item)" :value="keyOf(item)">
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
			</fieldset>
			<p role="status" aria-live="polite" :class="{ 'wdr-error': task.error.value !== '' }">
				{{ task.error.value }}
			</p>
			<div class="wdr-row">
				<NcButton
					v-if="editable"
					type="submit"
					variant="primary"
					:disabled="task.busy.value">
					{{ t('wardrobe', 'Save') }}
				</NcButton>
				<NcButton :to="back">
					{{ editable ? t('wardrobe', 'Cancel') : t('wardrobe', 'Back to the calendar') }}
				</NcButton>
				<NcButton
					v-if="editable && existing !== null"
					variant="error"
					:disabled="task.busy.value"
					@click="confirming = true">
					{{ t('wardrobe', 'Delete') }}
				</NcButton>
			</div>
			<NcNoteCard v-if="confirming" type="warning">
				<p>{{ t('wardrobe', 'Delete this entry? The items are no longer counted as worn that day.') }}</p>
				<div class="wdr-row">
					<NcButton variant="error" @click="remove">
						{{ t('wardrobe', 'Delete it') }}
					</NcButton>
					<NcButton @click="confirming = false">
						{{ t('wardrobe', 'Keep it') }}
					</NcButton>
				</div>
			</NcNoteCard>
		</form>
	</div>
</template>

<script setup lang="ts">
import type { Combo, FlatCombo, Item, WearEvent } from '../api/types.ts'

import { computed, onMounted, reactive, ref } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import NcButton from '@nextcloud/vue/components/NcButton'
import NcNoteCard from '@nextcloud/vue/components/NcNoteCard'
import { n, t } from '../l10n.ts'
import { useStore } from '../store.ts'
import { useTask } from '../task.ts'
import { day, itemName, today } from '../text.ts'
import { newId } from '../uuid.ts'

interface Row {
	/** The item, as `wardrobe/id`. */
	key: string
	name: string
	/** A layer of the event's wardrobe, or nothing for the usual one. */
	layer: string
}

const props = defineProps<{ wardrobe?: string, id?: string }>()

const store = useStore()
const route = useRoute()
const router = useRouter()
const task = useTask()
const ready = ref(false)
const confirming = ref(false)
const existing = ref<WearEvent | null>(null)
const items = ref<Item[]>([])
const combos = ref<Combo[]>([])
const rows = ref<Row[]>([])
const adding = ref('')
const asked = typeof route.query.date === 'string' && /^\d{4}-\d{2}-\d{2}$/.test(route.query.date) ? route.query.date : today()
const form = reactive({
	date: asked,
	time: '',
	// A day that is still to come is planned, to begin with.
	status: (asked > today() ? 'planned' : 'worn') as WearEvent['status'],
	outfit: '',
	occasion: '',
	rating: null as number | null,
	note: '',
})

const errors = computed(() => task.fields.value)
/** The wardrobe the event is in: a new one is the user's own. */
const home = computed(() => existing.value?.wardrobe ?? store.own?.id ?? '')
const editable = computed(() => (existing.value === null ? store.own !== undefined : !existing.value.partial && store.canEdit(existing.value.wardrobe)))
const layers = computed(() => store.layers.filter((layer) => layer.wardrobe === home.value).sort((a, b) => a.position - b.position))
/** What can still be added: what is not retired and not in it yet. */
const addable = computed(() => items.value.filter((item) => item.state !== 'retired' && item.state !== 'wanted' && !rows.value.some((row) => row.key === keyOf(item))))
const back = computed(() => ({ name: 'calendar', query: { day: form.date } }))

/**
 * @param entity an item or a combo
 */
function keyOf(entity: Pick<Item, 'id' | 'wardrobe'>): string {
	return `${entity.wardrobe}/${entity.id}`
}

/**
 * @param item an item
 */
function itemLabel(item: Item): string {
	return itemName(item, store.category(item.wardrobe, item.category))
}

/**
 * A row for an item, if the user sees it.
 *
 * @param key the item, as `wardrobe/id`
 * @param layer the layer it is worn in, if it is one of the event's wardrobe
 */
function rowFor(key: string, layer: string | null): Row | null {
	const item = items.value.find((candidate) => keyOf(candidate) === key)
	return item === undefined ? null : { key, name: itemLabel(item), layer: layer !== null && layers.value.some((candidate) => candidate.id === layer) ? layer : '' }
}

/**
 * Adds the chosen item to what is worn.
 */
function add(): void {
	const row = rowFor(adding.value, null)
	if (row !== null && !rows.value.some((other) => other.key === row.key)) {
		rows.value.push(row)
	}
	adding.value = ''
}

/**
 * Puts the items of the chosen outfit in the place of what is there,
 * each in the layer the outfit has it in.
 */
async function takeOutfit(): Promise<void> {
	const [wardrobe, id] = form.outfit.split('/')
	await task.run(async () => {
		const flat = await store.api.get<FlatCombo>(`/combos/${id}/items`, { wardrobe })
		rows.value = flat.items
			.filter((entry) => entry.state !== 'retired')
			.map((entry) => rowFor(`${entry.wardrobe}/${entry.item}`, entry.layer?.wardrobe === home.value ? entry.layer.id : null))
			.filter((row): row is Row => row !== null)
	})
}

/**
 * Writes the event and goes back to its day in the calendar.
 */
async function save(): Promise<void> {
	const [outfitWardrobe, outfit] = form.outfit === '' ? [null, null] : form.outfit.split('/')
	const done = await task.run(async () => {
		await store.api.put<WearEvent>(`/wear-events/${existing.value?.id ?? newId()}`, {
			wardrobe: home.value,
			date: form.date,
			time: form.time === '' ? null : form.time,
			status: form.status,
			outfit,
			outfit_wardrobe: outfitWardrobe,
			occasion: form.occasion.trim() === '' ? null : form.occasion.trim(),
			rating: form.rating,
			note: form.note.trim() === '' ? null : form.note,
			items: rows.value.map((row) => {
				const [wardrobe, item] = row.key.split('/')
				return { item, item_wardrobe: wardrobe, layer: row.layer === '' ? null : row.layer }
			}),
		}, existing.value?.etag ?? null)
	})
	if (done) {
		await router.push(back.value)
	}
}

/**
 * Deletes the event.
 */
async function remove(): Promise<void> {
	const event = existing.value
	if (event === null) {
		return
	}
	confirming.value = false
	if (await task.run(() => store.api.remove(`/wear-events/${event.id}`, event))) {
		await router.push(back.value)
	}
}

onMounted(() => task.run(async () => {
	const [allItems, allCombos, event] = await Promise.all([
		store.api.all<Item>('/items', { state: 'all', sort: 'name' }),
		store.api.all<Combo>('/combos'),
		props.id === undefined ? null : store.api.get<WearEvent>(`/wear-events/${props.id}`, { wardrobe: props.wardrobe }),
	])
	items.value = allItems
	combos.value = allCombos
	if (event !== null) {
		existing.value = event
		Object.assign(form, {
			date: event.date,
			time: event.time ?? '',
			status: event.status,
			outfit: event.outfit === null || event.outfit_wardrobe === null ? '' : `${event.outfit_wardrobe}/${event.outfit}`,
			occasion: event.occasion ?? '',
			rating: event.rating,
			note: event.note ?? '',
		})
		rows.value = event.items
			.map((worn) => rowFor(`${worn.item_wardrobe}/${worn.item}`, worn.layer))
			.filter((row): row is Row => row !== null)
	}
	ready.value = true
}))
</script>

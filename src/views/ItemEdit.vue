<!--
SPDX-FileCopyrightText: Copyright 2026  Heinz Wiesinger, Amsterdam, The Netherlands
SPDX-License-Identifier: AGPL-3.0-or-later
-->

<template>
	<div class="wdr-page">
		<h2>{{ id === undefined ? t('wardrobe', 'New item') : t('wardrobe', 'Edit item') }}</h2>
		<p v-if="!ready" role="status">
			{{ task.error.value !== '' ? task.error.value : t('wardrobe', 'Loading …') }}
		</p>
		<form
			v-else
			class="wdr-form wdr-form--wide"
			novalidate
			@submit.prevent="save">
			<fieldset class="wdr-group">
				<legend>{{ t('wardrobe', 'The item') }}</legend>
				<div class="wdr-field">
					<label for="wdr-item-category">{{ t('wardrobe', 'Category') }}</label>
					<select
						id="wdr-item-category"
						v-model="form.category"
						required
						:aria-invalid="errors.category !== undefined">
						<option value="" disabled>
							{{ t('wardrobe', 'Choose …') }}
						</option>
						<option v-for="entry in categories" :key="entry.entity.id" :value="entry.entity.id">
							{{ entry.path.join(' › ') }}
						</option>
					</select>
					<span v-if="errors.category" class="wdr-error">{{ errors.category }}</span>
				</div>
				<div v-for="field in TEXTS" :key="field" class="wdr-field">
					<label :for="`wdr-item-${field}`">{{ textLabels[field] }}</label>
					<input
						:id="`wdr-item-${field}`"
						v-model.trim="form[field]"
						type="text"
						:list="field === 'name' ? undefined : `wdr-item-${field}-list`"
						:aria-invalid="errors[field] !== undefined">
					<span v-if="field === 'name'" class="wdr-hint">{{ t('wardrobe', 'Without a name, brand and category stand for the item.') }}</span>
					<span v-if="errors[field]" class="wdr-error">{{ errors[field] }}</span>
				</div>
				<datalist v-for="(values, list) in suggestions" :id="`wdr-item-${list}-list`" :key="list">
					<option v-for="suggestion in values" :key="suggestion.value" :value="suggestion.value" />
				</datalist>
				<div class="wdr-field">
					<label for="wdr-item-quantity">{{ t('wardrobe', 'Quantity') }}</label>
					<input
						id="wdr-item-quantity"
						v-model.number="form.quantity"
						type="number"
						min="1"
						step="1"
						:aria-invalid="errors.quantity !== undefined">
					<span class="wdr-hint">{{ t('wardrobe', 'Identical things are one item.') }}</span>
					<span v-if="errors.quantity" class="wdr-error">{{ errors.quantity }}</span>
				</div>
				<div class="wdr-field">
					<label for="wdr-item-care">{{ t('wardrobe', 'Wears before care is due') }}</label>
					<input
						id="wdr-item-care"
						v-model="form.wears_before_care"
						type="number"
						min="1"
						step="1"
						:aria-invalid="errors.wears_before_care !== undefined">
					<span class="wdr-hint">{{ usual === null
						? t('wardrobe', 'Empty: never, as its category says nothing.')
						: t('wardrobe', 'Empty: {count}, as its category says.', { count: usual }) }}</span>
					<span v-if="errors.wears_before_care" class="wdr-error">{{ errors.wears_before_care }}</span>
				</div>
			</fieldset>

			<fieldset class="wdr-group">
				<legend>{{ t('wardrobe', 'Colours, the most important first') }}</legend>
				<div v-for="(colour, index) in form.colours" :key="index" class="wdr-row">
					<div class="wdr-field">
						<label :for="`wdr-item-colour-${index}`">{{ t('wardrobe', 'Colour {number}', { number: index + 1 }) }}</label>
						<input
							:id="`wdr-item-colour-${index}`"
							v-model.trim="colour.name"
							type="text"
							list="wdr-item-colour-list">
					</div>
					<div class="wdr-field">
						<label :for="`wdr-item-rgb-${index}`">{{ t('wardrobe', 'Shade of colour {number}', { number: index + 1 }) }}</label>
						<input
							:id="`wdr-item-rgb-${index}`"
							type="color"
							:value="colour.rgb ?? '#808080'"
							@input="colour.rgb = ($event.target as HTMLInputElement).value">
					</div>
					<NcButton
						type="button"
						:disabled="index === 0"
						:aria-label="t('wardrobe', 'Move colour {number} up', { number: index + 1 })"
						@click="swap(form.colours, index)">
						{{ t('wardrobe', 'Up') }}
					</NcButton>
					<NcButton type="button" :aria-label="t('wardrobe', 'Remove colour {number}', { number: index + 1 })" @click="form.colours.splice(index, 1)">
						{{ t('wardrobe', 'Remove') }}
					</NcButton>
				</div>
				<span v-if="wrong('colours')" class="wdr-error">{{ wrong('colours') }}</span>
				<NcButton type="button" @click="form.colours.push({ name: '', rgb: null })">
					{{ t('wardrobe', 'Add a colour') }}
				</NcButton>
			</fieldset>

			<fieldset class="wdr-group">
				<legend>{{ t('wardrobe', 'Materials') }}</legend>
				<div v-for="(material, index) in form.materials" :key="index" class="wdr-row">
					<div class="wdr-field">
						<label :for="`wdr-item-material-${index}`">{{ t('wardrobe', 'Material {number}', { number: index + 1 }) }}</label>
						<input
							:id="`wdr-item-material-${index}`"
							v-model.trim="material.material"
							type="text"
							list="wdr-item-material-list">
					</div>
					<div class="wdr-field">
						<label :for="`wdr-item-percentage-${index}`">{{ t('wardrobe', 'Percent of material {number}', { number: index + 1 }) }}</label>
						<input
							:id="`wdr-item-percentage-${index}`"
							v-model="material.percentage"
							type="number"
							min="0"
							max="100"
							step="1">
					</div>
					<NcButton type="button" :aria-label="t('wardrobe', 'Remove material {number}', { number: index + 1 })" @click="form.materials.splice(index, 1)">
						{{ t('wardrobe', 'Remove') }}
					</NcButton>
				</div>
				<span v-if="wrong('materials')" class="wdr-error">{{ wrong('materials') }}</span>
				<NcButton type="button" @click="form.materials.push({ material: '', percentage: null })">
					{{ t('wardrobe', 'Add a material') }}
				</NcButton>
			</fieldset>

			<fieldset class="wdr-group">
				<legend>{{ t('wardrobe', 'Finding it') }}</legend>
				<div class="wdr-field">
					<label for="wdr-item-tags">{{ t('wardrobe', 'Tags, separated by commas') }}</label>
					<input
						id="wdr-item-tags"
						v-model="form.tags"
						type="text"
						:aria-invalid="wrong('tags') !== ''">
					<span v-if="suggestions.tag.length > 0" class="wdr-hint">
						{{ t('wardrobe', 'Used before: {tags}', { tags: suggestions.tag.map((tag) => tag.value).join(', ') }) }}
					</span>
					<span v-if="wrong('tags')" class="wdr-error">{{ wrong('tags') }}</span>
				</div>
				<div class="wdr-field">
					<label for="wdr-item-place">{{ t('wardrobe', 'Storage place') }}</label>
					<select id="wdr-item-place" v-model="form.storage_place">
						<option value="">
							{{ t('wardrobe', 'None') }}
						</option>
						<option v-for="entry in places" :key="entry.entity.id" :value="entry.entity.id">
							{{ entry.path.join(' › ') }}
						</option>
					</select>
					<span v-if="wrong('storage_place')" class="wdr-error">{{ wrong('storage_place') }}</span>
				</div>
			</fieldset>

			<fieldset class="wdr-group">
				<legend>{{ t('wardrobe', 'State') }}</legend>
				<div class="wdr-row">
					<div class="wdr-field">
						<label for="wdr-item-state">{{ t('wardrobe', 'State') }}</label>
						<select id="wdr-item-state" v-model="form.state" @change="otherState(($event.target as HTMLSelectElement).value as ItemStateName)">
							<option v-for="state in ITEM_STATES" :key="state" :value="state">
								{{ names.state[state] }}
							</option>
						</select>
					</div>
					<div v-if="form.state === 'retired'" class="wdr-field">
						<label for="wdr-item-retired">{{ t('wardrobe', 'Why it is gone') }}</label>
						<select id="wdr-item-retired" v-model="form.retired_reason" :aria-invalid="errors.retired_reason !== undefined">
							<option v-for="reason in RETIRED_REASONS" :key="reason" :value="reason">
								{{ names.retired[reason] }}
							</option>
						</select>
						<span v-if="errors.retired_reason" class="wdr-error">{{ errors.retired_reason }}</span>
					</div>
					<div class="wdr-field">
						<label for="wdr-item-since">{{ t('wardrobe', 'Since') }}</label>
						<input
							id="wdr-item-since"
							v-model="form.state_since"
							type="date"
							:aria-invalid="errors.state_since !== undefined">
						<span v-if="errors.state_since" class="wdr-error">{{ errors.state_since }}</span>
					</div>
				</div>
				<div class="wdr-field">
					<label for="wdr-item-state-note">{{ form.state === 'lent' ? t('wardrobe', 'Lent to') : t('wardrobe', 'Note on the state') }}</label>
					<input id="wdr-item-state-note" v-model.trim="form.state_note" type="text">
					<span v-if="wrong('state_note')" class="wdr-error">{{ wrong('state_note') }}</span>
				</div>
			</fieldset>

			<fieldset class="wdr-group">
				<legend>{{ t('wardrobe', 'Purchase') }}</legend>
				<div class="wdr-row">
					<div class="wdr-field">
						<label for="wdr-item-bought">{{ t('wardrobe', 'Bought on') }}</label>
						<input
							id="wdr-item-bought"
							v-model="form.purchase.date"
							type="date"
							:aria-invalid="errors['purchase.date'] !== undefined">
					</div>
					<div class="wdr-field">
						<label for="wdr-item-price">{{ t('wardrobe', 'Price') }}</label>
						<input
							id="wdr-item-price"
							v-model="form.purchase.price"
							type="number"
							min="0"
							step="any"
							:aria-invalid="errors['purchase.price'] !== undefined">
					</div>
					<div class="wdr-field">
						<label for="wdr-item-currency">{{ t('wardrobe', 'Currency (three letters)') }}</label>
						<input
							id="wdr-item-currency"
							v-model.trim="form.purchase.currency"
							type="text"
							maxlength="3"
							size="4"
							:aria-invalid="errors['purchase.currency'] !== undefined">
					</div>
				</div>
				<span v-if="wrong('purchase')" class="wdr-error">{{ wrong('purchase') }}</span>
				<div class="wdr-field">
					<label for="wdr-item-shop">{{ t('wardrobe', 'Shop') }}</label>
					<input
						id="wdr-item-shop"
						v-model.trim="form.purchase.shop"
						type="text"
						list="wdr-item-shop-list">
				</div>
				<label class="wdr-check">
					<input v-model="form.purchase.second_hand" type="checkbox">
					{{ t('wardrobe', 'Second hand') }}
				</label>
			</fieldset>

			<AttributeFields v-model="form.attributes" :attributes :errors />

			<fieldset v-if="Object.keys(form.orphaned).length > 0" class="wdr-group">
				<legend>{{ t('wardrobe', 'Values that are no longer defined') }}</legend>
				<p class="wdr-hint">
					{{ t('wardrobe', 'The category changed, or a definition was removed. They are kept until you remove them.') }}
				</p>
				<div v-for="(value, key) in form.orphaned" :key="key" class="wdr-row">
					<span>{{ key }}: {{ value }}</span>
					<NcButton type="button" :aria-label="t('wardrobe', 'Remove the value of {key}', { key })" @click="delete form.orphaned[key]">
						{{ t('wardrobe', 'Remove') }}
					</NcButton>
				</div>
			</fieldset>

			<div class="wdr-field">
				<label for="wdr-item-notes">{{ t('wardrobe', 'Notes') }}</label>
				<textarea id="wdr-item-notes" v-model="form.notes" />
				<span v-if="wrong('notes')" class="wdr-error">{{ wrong('notes') }}</span>
			</div>

			<div class="wdr-form__end">
				<p role="alert" class="wdr-error">
					{{ task.error.value }}
				</p>
				<div class="wdr-row">
					<NcButton type="submit" variant="primary" :disabled="task.busy.value">
						{{ t('wardrobe', 'Save') }}
					</NcButton>
					<NcButton :to="id === undefined ? { name: 'items' } : { name: 'item', params: { wardrobe: target, id } }">
						{{ t('wardrobe', 'Cancel') }}
					</NcButton>
				</div>
			</div>
		</form>
	</div>
</template>

<script setup lang="ts">
import type { AttributeValue, Colour, Item, ItemStateName, Suggestion } from '../api/types.ts'

import { t } from '@nextcloud/l10n'
import { computed, onMounted, reactive, ref } from 'vue'
import { useRouter } from 'vue-router'
import NcButton from '@nextcloud/vue/components/NcButton'
import AttributeFields from '../components/AttributeFields.vue'
import { ITEM_STATES, RETIRED_REASONS } from '../api/types.ts'
import { tree, useStore } from '../store.ts'
import { useTask } from '../task.ts'
import { labels, minorDigits, today } from '../text.ts'
import { newId } from '../uuid.ts'

const props = defineProps<{
	/** The wardrobe of the item to edit; a new one goes into the user's own. */
	wardrobe?: string
	/** The item to edit; without it a new one is made. */
	id?: string
}>()

const TEXTS = ['name', 'brand', 'size_label'] as const

const store = useStore()
const router = useRouter()
const task = useTask()
const names = labels() as { state: Record<string, string>, retired: Record<string, string> }
const textLabels = { name: t('wardrobe', 'Name'), brand: t('wardrobe', 'Brand'), size_label: t('wardrobe', 'Size, as on the label') }

const ready = ref(false)
const existing = ref<Item | null>(null)
const suggestions = reactive<Record<'brand' | 'size_label' | 'colour' | 'material' | 'shop' | 'tag', Suggestion[]>>({ brand: [], size_label: [], colour: [], material: [], shop: [], tag: [] })
// The form holds what inputs hold: text where the API has null or a number.
const form = reactive({
	category: '',
	name: '',
	brand: '',
	size_label: '',
	quantity: 1,
	wears_before_care: '' as number | string,
	colours: [] as Colour[],
	materials: [] as Array<{ material: string, percentage: number | string | null }>,
	tags: '',
	notes: '',
	storage_place: '',
	state: 'active' as ItemStateName,
	state_note: '',
	retired_reason: 'other' as typeof RETIRED_REASONS[number],
	state_since: '',
	purchase: { date: '', price: '' as number | string, currency: '', shop: '', second_hand: false },
	attributes: {} as Record<string, AttributeValue>,
	orphaned: {} as Record<string, unknown>,
})

const target = computed(() => props.wardrobe ?? store.own?.id ?? '')
const categories = computed(() => tree(store.categories.filter((category) => category.wardrobe === target.value), (a, b) => a.position - b.position))
const places = computed(() => tree(store.places.filter((place) => place.wardrobe === target.value), (a, b) => a.name.localeCompare(b.name)))
const attributes = computed(() => store.attributesFor(target.value, form.category))
/** What the category says about care, for an item that says nothing. */
const usual = computed(() => store.category(target.value, form.category)?.wears_before_care ?? null)
const errors = computed(() => task.fields.value)

/**
 * What the server says is wrong with a field, or with any entry of a list.
 *
 * @param name the field
 */
function wrong(name: string): string {
	return Object.entries(errors.value)
		.filter(([key]) => key === name || key.startsWith(`${name}.`))
		.map(([key, message]) => {
			const index = /^\w+\.(\d+)/.exec(key)?.[1]
			return index === undefined ? message : `${Number(index) + 1}: ${message}`
		})
		.join(' ')
}

/**
 * Another state begins today, and what was noted about the last one, like
 * whom the item was lent to, isn't true of it. Back at the state the item
 * has, it is as it was.
 *
 * @param state the state that was chosen
 */
function otherState(state: ItemStateName): void {
	const same = existing.value?.state === state
	form.state_since = same ? existing.value!.state_since : today()
	form.state_note = same ? existing.value!.state_note ?? '' : ''
}

/**
 * Moves an entry of a list one place up.
 *
 * @param list the list
 * @param index where the entry is
 */
function swap<T>(list: T[], index: number): void {
	const [entry] = list.splice(index, 1)
	if (entry !== undefined) {
		list.splice(index - 1, 0, entry)
	}
}

/**
 * Text as the API wants it: null when there is none.
 *
 * @param text what an input holds
 */
function orNull(text: string): string | null {
	return text === '' ? null : text
}

/**
 * The item as the form says it is.
 */
function body() {
	const currency = form.purchase.currency.toUpperCase()
	const price = form.purchase.price === '' ? null : Math.round(Number(form.purchase.price) * 10 ** minorDigits(orNull(currency)))
	const known = new Set(attributes.value.map((attribute) => attribute.key))
	return {
		wardrobe: target.value,
		category: form.category,
		name: orNull(form.name),
		brand: orNull(form.brand),
		size_label: orNull(form.size_label),
		quantity: form.quantity,
		wears_before_care: form.wears_before_care === '' ? null : Number(form.wears_before_care),
		colours: form.colours.filter((colour) => colour.name !== ''),
		materials: form.materials
			.filter((material) => material.material !== '')
			.map((material) => ({ material: material.material, percentage: material.percentage === '' || material.percentage === null ? null : Number(material.percentage) })),
		tags: form.tags.split(',').map((tag) => tag.trim()).filter((tag, index, all) => tag !== '' && all.indexOf(tag) === index),
		notes: orNull(form.notes),
		storage_place: orNull(form.storage_place),
		state: form.state,
		state_note: orNull(form.state_note),
		retired_reason: form.state === 'retired' ? form.retired_reason : null,
		state_since: orNull(form.state_since) ?? (existing.value?.state === form.state ? null : today()),
		purchase: {
			date: orNull(form.purchase.date),
			price,
			currency: orNull(currency),
			shop: orNull(form.purchase.shop),
			second_hand: form.purchase.second_hand,
		},
		// Only what the chosen category defines. What the item has for
		// another category the server keeps by itself, as orphaned.
		attributes: Object.fromEntries(Object.entries(form.attributes).filter(([key]) => known.has(key))),
		orphaned: form.orphaned,
	}
}

/**
 * Writes the item and shows it.
 */
async function save(): Promise<void> {
	const id = props.id ?? newId()
	const saved = await task.run(async () => {
		await store.api.put<Item>(`/items/${id}`, body(), existing.value?.etag ?? null)
	})
	if (saved) {
		await router.push({ name: 'item', params: { wardrobe: target.value, id } })
	}
}

onMounted(async () => {
	await task.run(async () => {
		if (props.id !== undefined) {
			const item = await store.api.get<Item>(`/items/${props.id}`, { wardrobe: target.value })
			existing.value = item
			Object.assign(form, {
				category: item.category,
				name: item.name ?? '',
				brand: item.brand ?? '',
				size_label: item.size_label ?? '',
				quantity: item.quantity,
				wears_before_care: item.wears_before_care ?? '',
				colours: item.colours.map((colour) => ({ ...colour })),
				materials: item.materials.map((material) => ({ ...material })),
				tags: item.tags.join(', '),
				notes: item.notes ?? '',
				storage_place: item.storage_place ?? '',
				state: item.state,
				state_note: item.state_note ?? '',
				retired_reason: item.retired_reason ?? 'other',
				state_since: item.state_since,
				purchase: {
					date: item.purchase.date ?? '',
					price: item.purchase.price === null ? '' : item.purchase.price / 10 ** minorDigits(item.purchase.currency),
					currency: item.purchase.currency ?? '',
					shop: item.purchase.shop ?? '',
					second_hand: item.purchase.second_hand,
				},
				attributes: { ...item.attributes },
				orphaned: { ...item.orphaned },
			})
		}
		ready.value = true
		for (const field of Object.keys(suggestions) as Array<keyof typeof suggestions>) {
			suggestions[field] = (await store.api.list<Suggestion>('/suggestions', { field, wardrobe: target.value })).items
		}
	})
})
</script>

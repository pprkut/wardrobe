<!--
SPDX-FileCopyrightText: Copyright 2026  Heinz Wiesinger, Amsterdam, The Netherlands
SPDX-License-Identifier: AGPL-3.0-or-later
-->

<template>
	<div class="wdr-page">
		<header class="wdr-toolbar">
			<h2>{{ t('wardrobe', 'Items') }}</h2>
			<NcButton variant="primary" :to="{ name: 'item-new' }">
				{{ t('wardrobe', 'New item') }}
			</NcButton>
		</header>

		<form
			class="wdr-row"
			role="search"
			:aria-label="t('wardrobe', 'Filter the items')"
			@submit.prevent="reload">
			<div class="wdr-field">
				<label for="wdr-filter-q">{{ t('wardrobe', 'Search') }}</label>
				<input id="wdr-filter-q" v-model.lazy.trim="filters.q" type="search">
			</div>
			<div class="wdr-field">
				<label for="wdr-filter-category">{{ t('wardrobe', 'Category') }}</label>
				<select id="wdr-filter-category" v-model="filters.category">
					<option value="">
						{{ t('wardrobe', 'All') }}
					</option>
					<option v-for="entry in categories" :key="entry.entity.id" :value="entry.entity.id">
						{{ entry.path.join(' › ') }}
					</option>
				</select>
			</div>
			<div class="wdr-field">
				<label for="wdr-filter-state">{{ t('wardrobe', 'State') }}</label>
				<select id="wdr-filter-state" v-model="filters.state">
					<option value="">
						{{ t('wardrobe', 'All but retired') }}
					</option>
					<option value="all">
						{{ t('wardrobe', 'All') }}
					</option>
					<option v-for="state in ITEM_STATES" :key="state" :value="state">
						{{ names.state[state] }}
					</option>
				</select>
			</div>
			<div class="wdr-field">
				<label for="wdr-filter-place">{{ t('wardrobe', 'Storage place') }}</label>
				<select id="wdr-filter-place" v-model="filters.storage_place">
					<option value="">
						{{ t('wardrobe', 'All') }}
					</option>
					<option v-for="entry in places" :key="entry.entity.id" :value="entry.entity.id">
						{{ entry.path.join(' › ') }}
					</option>
				</select>
			</div>
			<div v-for="field in SUGGESTED" :key="field" class="wdr-field">
				<label :for="`wdr-filter-${field}`">{{ suggestedLabels[field] }}</label>
				<select :id="`wdr-filter-${field}`" v-model="filters[field]">
					<option value="">
						{{ t('wardrobe', 'All') }}
					</option>
					<option v-for="suggestion in suggestions[field]" :key="suggestion.value" :value="suggestion.value">
						{{ suggestion.value }}
					</option>
				</select>
			</div>
			<div class="wdr-field">
				<label for="wdr-filter-condition">{{ t('wardrobe', 'Remarks') }}</label>
				<select id="wdr-filter-condition" v-model="filters.condition">
					<option value="">
						{{ t('wardrobe', 'All') }}
					</option>
					<option value="open">
						{{ t('wardrobe', 'With an open remark') }}
					</option>
					<option value="none">
						{{ t('wardrobe', 'Without') }}
					</option>
				</select>
			</div>
			<div class="wdr-field">
				<label for="wdr-filter-sort">{{ t('wardrobe', 'Order') }}</label>
				<select id="wdr-filter-sort" v-model="filters.sort">
					<option v-for="(label, sort) in sorts" :key="sort" :value="sort">
						{{ label }}
					</option>
				</select>
			</div>
			<label class="wdr-check">
				<input v-model="filters.care_due" type="checkbox">
				{{ t('wardrobe', 'Due for care') }}
			</label>
			<fieldset class="wdr-row">
				<legend class="wdr-hidden">
					{{ t('wardrobe', 'Show as') }}
				</legend>
				<label class="wdr-check">
					<input v-model="view" type="radio" value="grid">
					{{ t('wardrobe', 'Pictures') }}
				</label>
				<label class="wdr-check">
					<input v-model="view" type="radio" value="list">
					{{ t('wardrobe', 'List') }}
				</label>
			</fieldset>
		</form>

		<p role="status" aria-live="polite" :class="{ 'wdr-error': task.error.value !== '' }">
			{{ status }}
		</p>

		<form
			v-if="selected.length > 0"
			class="wdr-group"
			:aria-label="t('wardrobe', 'Change the selected items')"
			@submit.prevent="apply">
			<div class="wdr-row">
				<div class="wdr-field">
					<label for="wdr-bulk-action">{{ n('wardrobe', 'With %n selected item', 'With %n selected items', selected.length) }}</label>
					<select id="wdr-bulk-action" v-model="bulk.action">
						<option value="state">
							{{ t('wardrobe', 'Set the state') }}
						</option>
						<option value="place">
							{{ t('wardrobe', 'Set the storage place') }}
						</option>
						<option value="tag">
							{{ t('wardrobe', 'Add a tag') }}
						</option>
						<option value="delete">
							{{ t('wardrobe', 'Delete') }}
						</option>
					</select>
				</div>
				<div v-if="bulk.action === 'state'" class="wdr-field">
					<label for="wdr-bulk-state">{{ t('wardrobe', 'State') }}</label>
					<select id="wdr-bulk-state" v-model="bulk.state">
						<option v-for="state in ITEM_STATES" :key="state" :value="state">
							{{ names.state[state] }}
						</option>
					</select>
				</div>
				<div v-if="bulk.action === 'place'" class="wdr-field">
					<label for="wdr-bulk-place">{{ t('wardrobe', 'Storage place') }}</label>
					<select id="wdr-bulk-place" v-model="bulk.place">
						<option value="">
							{{ t('wardrobe', 'None') }}
						</option>
						<option v-for="entry in places" :key="entry.entity.id" :value="entry.entity.id">
							{{ entry.path.join(' › ') }}
						</option>
					</select>
				</div>
				<div v-if="bulk.action === 'tag'" class="wdr-field">
					<label for="wdr-bulk-tag">{{ t('wardrobe', 'Tag') }}</label>
					<input
						id="wdr-bulk-tag"
						v-model.trim="bulk.tag"
						type="text"
						required>
				</div>
				<NcButton type="submit" variant="primary" :disabled="task.busy.value">
					{{ bulk.action === 'delete' ? t('wardrobe', 'Delete for good') : t('wardrobe', 'Apply') }}
				</NcButton>
				<NcButton type="button" @click="selection = {}">
					{{ t('wardrobe', 'Select none') }}
				</NcButton>
			</div>
		</form>

		<NcEmptyContent
			v-if="loaded && items.length === 0"
			:name="t('wardrobe', 'Nothing here')"
			:description="t('wardrobe', 'No item matches. Change the filters, or add an item.')" />

		<ul v-else-if="view === 'grid'" class="wdr-grid" :aria-label="t('wardrobe', 'Items')">
			<li v-for="item in items" :key="item.wardrobe + item.id" class="wdr-card">
				<RouterLink :to="{ name: 'item', params: { wardrobe: item.wardrobe, id: item.id } }">
					<img
						v-if="item.photo"
						class="wdr-card__picture"
						loading="lazy"
						:src="store.api.image({ ...item.photo, wardrobe: item.wardrobe }, 256)"
						alt="">
					<span v-else class="wdr-card__picture">{{ t('wardrobe', 'No picture') }}</span>
					<span class="wdr-card__name">{{ name(item) }}</span>
				</RouterLink>
				<div v-if="badges(item).length > 0" class="wdr-badges">
					<span v-for="badge in badges(item)" :key="badge" class="wdr-badge">{{ badge }}</span>
				</div>
				<label v-if="store.canEdit(item.wardrobe)" class="wdr-card__select">
					<input v-model="selection[item.wardrobe + item.id]" type="checkbox">
					<span class="wdr-hidden">{{ t('wardrobe', 'Select {name}', { name: name(item) }) }}</span>
				</label>
			</li>
		</ul>

		<table v-else class="wdr-table">
			<caption class="wdr-hidden">
				{{ t('wardrobe', 'Items') }}
			</caption>
			<thead>
				<tr>
					<th scope="col">
						<span class="wdr-hidden">{{ t('wardrobe', 'Select') }}</span>
					</th>
					<th scope="col">
						{{ t('wardrobe', 'Name') }}
					</th>
					<th scope="col">
						{{ t('wardrobe', 'Category') }}
					</th>
					<th scope="col">
						{{ t('wardrobe', 'Brand') }}
					</th>
					<th scope="col">
						{{ t('wardrobe', 'Size') }}
					</th>
					<th scope="col">
						{{ t('wardrobe', 'State') }}
					</th>
					<th scope="col">
						{{ t('wardrobe', 'Worn') }}
					</th>
					<th scope="col">
						{{ t('wardrobe', 'Last worn') }}
					</th>
				</tr>
			</thead>
			<tbody>
				<tr v-for="item in items" :key="item.wardrobe + item.id">
					<td>
						<label v-if="store.canEdit(item.wardrobe)">
							<input v-model="selection[item.wardrobe + item.id]" type="checkbox">
							<span class="wdr-hidden">{{ t('wardrobe', 'Select {name}', { name: name(item) }) }}</span>
						</label>
					</td>
					<th scope="row">
						<RouterLink :to="{ name: 'item', params: { wardrobe: item.wardrobe, id: item.id } }">
							{{ name(item) }}
						</RouterLink>
						<span v-for="badge in badges(item)" :key="badge" class="wdr-badge">{{ badge }}</span>
					</th>
					<td>{{ store.category(item.wardrobe, item.category)?.name }}</td>
					<td>{{ item.brand }}</td>
					<td>{{ item.size_label }}</td>
					<td>{{ names.state[item.state] }}</td>
					<td>{{ item.wear_count }}</td>
					<td>{{ day(item.last_worn) }}</td>
				</tr>
			</tbody>
		</table>

		<NcButton v-if="cursor !== null" :disabled="task.busy.value" @click="more">
			{{ t('wardrobe', 'Show more') }}
		</NcButton>
	</div>
</template>

<script setup lang="ts">
import type { Item, ItemStateName, Suggestion } from '../api/types.ts'

import { n, t } from '@nextcloud/l10n'
import { computed, onMounted, reactive, ref, watch } from 'vue'
import { RouterLink } from 'vue-router'
import NcButton from '@nextcloud/vue/components/NcButton'
import NcEmptyContent from '@nextcloud/vue/components/NcEmptyContent'
import { ITEM_STATES } from '../api/types.ts'
import { tree, useStore } from '../store.ts'
import { useTask } from '../task.ts'
import { day, itemName, labels } from '../text.ts'

const SUGGESTED = ['tag', 'colour', 'brand'] as const

const store = useStore()
const task = useTask()
const names = labels() as { state: Record<ItemStateName, string> }
const suggestedLabels = { tag: t('wardrobe', 'Tag'), colour: t('wardrobe', 'Colour'), brand: t('wardrobe', 'Brand') }
const sorts = {
	'-created_at': t('wardrobe', 'Newest first'),
	name: t('wardrobe', 'Name'),
	brand: t('wardrobe', 'Brand'),
	'-purchase_date': t('wardrobe', 'Bought last'),
	'-wear_count': t('wardrobe', 'Worn most'),
	wear_count: t('wardrobe', 'Worn least'),
	'-last_worn': t('wardrobe', 'Worn last'),
	last_worn: t('wardrobe', 'Not worn for longest'),
}

const filters = reactive({ q: '', category: '', state: '', storage_place: '', tag: '', colour: '', brand: '', condition: '', care_due: false, sort: '-created_at' })
const view = ref<'grid' | 'list'>('grid')
const items = ref<Item[]>([])
const cursor = ref<string | null>(null)
const loaded = ref(false)
const selection = ref<Record<string, boolean>>({})
const suggestions = reactive<Record<typeof SUGGESTED[number], Suggestion[]>>({ tag: [], colour: [], brand: [] })
const bulk = reactive({ action: 'state' as 'state' | 'place' | 'tag' | 'delete', state: 'stored' as ItemStateName, place: '', tag: '' })
const done = ref('')

// The lists of the user's own wardrobe are what the filters offer.
const categories = computed(() => tree(store.categories.filter((category) => category.wardrobe === store.own?.id), (a, b) => a.position - b.position))
const places = computed(() => tree(store.places.filter((place) => place.wardrobe === store.own?.id), (a, b) => a.name.localeCompare(b.name)))
const selected = computed(() => items.value.filter((item) => selection.value[item.wardrobe + item.id] === true))
const status = computed(() => {
	if (task.error.value !== '') {
		return task.error.value
	}
	if (!loaded.value) {
		return t('wardrobe', 'Loading …')
	}
	return done.value !== '' ? done.value : n('wardrobe', '%n item', '%n items', items.value.length) + (cursor.value !== null ? ' ' + t('wardrobe', '(more to show)') : '')
})

/**
 * What an item is called.
 *
 * @param item the item
 */
function name(item: Item): string {
	return itemName(item, store.category(item.wardrobe, item.category))
}

/**
 * What marks an item in a list.
 *
 * @param item the item
 */
function badges(item: Item): string[] {
	return [
		item.state !== 'active' ? names.state[item.state] : '',
		item.care_due ? t('wardrobe', 'Due for care') : '',
		item.open_conditions > 0 ? n('wardrobe', '%n open remark', '%n open remarks', item.open_conditions) : '',
		item.quantity > 1 ? `× ${item.quantity}` : '',
	].filter((badge) => badge !== '')
}

/**
 * Reads the next page of the list.
 *
 * @param from the cursor of the page, or null for the first
 */
async function read(from: string | null): Promise<void> {
	await task.run(async () => {
		const page = await store.api.list<Item>('/items', { ...filters, care_due: filters.care_due ? true : null, limit: 60, cursor: from })
		items.value = from === null ? page.items : [...items.value, ...page.items]
		cursor.value = page.next_cursor
		loaded.value = true
	})
}

/**
 * Reads the list from the start.
 */
async function reload(): Promise<void> {
	selection.value = {}
	await read(null)
}

/**
 * Reads the next page.
 */
async function more(): Promise<void> {
	await read(cursor.value)
}

/**
 * Makes the chosen change to every selected item, one request each.
 */
async function apply(): Promise<void> {
	const chosen = selected.value
	let changed = 0
	const ok = await task.run(async () => {
		for (const item of chosen) {
			const path = `/items/${item.id}`
			if (bulk.action === 'delete') {
				await store.api.remove(path, item)
			} else if (bulk.action === 'state') {
				await store.api.put(path, { ...item, state: bulk.state, state_since: null, retired_reason: bulk.state === 'retired' ? 'other' : null }, item.etag)
			} else if (bulk.action === 'place') {
				await store.api.put(path, { ...item, storage_place: bulk.place === '' ? null : bulk.place }, item.etag)
			} else if (!item.tags.includes(bulk.tag)) {
				await store.api.put(path, { ...item, tags: [...item.tags, bulk.tag] }, item.etag)
			}
			changed += 1
		}
	})
	const failure = task.error.value
	await reload()
	if (ok) {
		done.value = n('wardrobe', '%n item changed.', '%n items changed.', changed)
	} else {
		// What was changed before the failure stays changed.
		task.error.value = t('wardrobe', '{changed} of {all} changed, then: {failure}', { changed, all: chosen.length, failure })
	}
}

watch(filters, () => {
	done.value = ''
	reload()
})

onMounted(async () => {
	await reload()
	for (const field of SUGGESTED) {
		suggestions[field] = (await store.api.list<Suggestion>('/suggestions', { field })).items
	}
})
</script>

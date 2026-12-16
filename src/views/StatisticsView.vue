<!--
SPDX-FileCopyrightText: Copyright 2026  Heinz Wiesinger, Amsterdam, The Netherlands
SPDX-License-Identifier: AGPL-3.0-or-later
-->

<template>
	<div class="wdr-page">
		<h2>{{ t('wardrobe', 'Statistics') }}</h2>
		<form class="wdr-row" @submit.prevent="load">
			<div v-if="store.wardrobes.length > 1" class="wdr-field">
				<label for="wdr-stats-wardrobe">{{ t('wardrobe', 'Wardrobe') }}</label>
				<select id="wdr-stats-wardrobe" v-model="form.wardrobe">
					<option value="">
						{{ t('wardrobe', 'All I can see') }}
					</option>
					<option v-for="wardrobe in store.wardrobes" :key="wardrobe.id" :value="wardrobe.id">
						{{ wardrobe.permission === 'owner' ? t('wardrobe', 'Mine') : t('wardrobe', 'Of {owner}', { owner: wardrobe.owner }) }}
					</option>
				</select>
			</div>
			<div class="wdr-field">
				<label for="wdr-stats-from">{{ t('wardrobe', 'From (optional)') }}</label>
				<input id="wdr-stats-from" v-model="form.from" type="date">
			</div>
			<div class="wdr-field">
				<label for="wdr-stats-to">{{ t('wardrobe', 'Until (optional)') }}</label>
				<input id="wdr-stats-to" v-model="form.to" type="date">
			</div>
			<div class="wdr-field">
				<label for="wdr-stats-days">{{ t('wardrobe', 'Not worn for (days)') }}</label>
				<input
					id="wdr-stats-days"
					v-model.number="form.days"
					type="number"
					min="1"
					max="36500"
					required>
			</div>
			<NcButton type="submit" :disabled="task.busy.value">
				{{ t('wardrobe', 'Show') }}
			</NcButton>
		</form>
		<p role="status" aria-live="polite" :class="{ 'wdr-error': task.error.value !== '' }">
			{{ task.error.value !== '' ? task.error.value : (task.busy.value ? t('wardrobe', 'Loading …') : period) }}
		</p>

		<template v-if="stats !== null">
			<table class="wdr-table wdr-totals" :aria-label="t('wardrobe', 'In short')">
				<tbody>
					<tr v-for="total in totals" :key="total.name">
						<th scope="row">
							{{ total.name }}
						</th>
						<td>{{ total.value }}</td>
					</tr>
				</tbody>
			</table>

			<section v-for="table in itemTables" :key="table.title" :aria-labelledby="table.id">
				<h3 :id="table.id">
					{{ table.title }}
				</h3>
				<p v-if="table.rows.length === 0" class="wdr-hint">
					{{ t('wardrobe', 'Nothing to show.') }}
				</p>
				<table v-else class="wdr-table" :aria-labelledby="table.id">
					<thead>
						<tr>
							<th scope="col">
								{{ t('wardrobe', 'Item') }}
							</th>
							<th scope="col">
								{{ table.column }}
							</th>
						</tr>
					</thead>
					<tbody>
						<tr v-for="row in table.rows" :key="`${row.item.wardrobe}/${row.item.id}`">
							<th scope="row">
								<RouterLink :to="{ name: 'item', params: { wardrobe: row.item.wardrobe, id: row.item.id } }">
									{{ itemName(row.item, store.category(row.item.wardrobe, row.item.category)) }}
								</RouterLink>
							</th>
							<td>{{ row.value }}</td>
						</tr>
					</tbody>
				</table>
			</section>

			<section v-for="table in countTables" :key="table.title" :aria-labelledby="table.id">
				<h3 :id="table.id">
					{{ table.title }}
				</h3>
				<p v-if="table.rows.length === 0" class="wdr-hint">
					{{ t('wardrobe', 'Nothing to show.') }}
				</p>
				<table v-else class="wdr-table" :aria-labelledby="table.id">
					<thead>
						<tr>
							<th scope="col">
								{{ table.first }}
							</th>
							<th scope="col">
								{{ table.column }}
							</th>
							<th scope="col">
								{{ t('wardrobe', 'Share') }}
							</th>
						</tr>
					</thead>
					<tbody>
						<tr v-for="row in table.rows" :key="row.key">
							<th scope="row">
								{{ row.name }}
							</th>
							<td>{{ row.count }}</td>
							<td>
								<span class="wdr-bar" aria-hidden="true"><span :style="{ inlineSize: `${row.share}%` }" /></span>
								{{ row.share }} %
							</td>
						</tr>
					</tbody>
				</table>
			</section>
		</template>
	</div>
</template>

<script setup lang="ts">
import type { Item, Statistics } from '../api/types.ts'

import { n, t } from '@nextcloud/l10n'
import { computed, onMounted, reactive, ref } from 'vue'
import { RouterLink } from 'vue-router'
import NcButton from '@nextcloud/vue/components/NcButton'
import { useStore } from '../store.ts'
import { useTask } from '../task.ts'
import { day, itemName, money, today } from '../text.ts'

interface ItemRow {
	item: Item
	value: string
}

interface CountRow {
	key: string
	name: string
	count: number
	/** Of all that the table counts, in percent. */
	share: number
}

const store = useStore()
const task = useTask()
const stats = ref<Statistics | null>(null)
const form = reactive({ wardrobe: '', from: '', to: '', days: 180 })

const period = computed(() => {
	const shown = stats.value
	if (shown === null) {
		return ''
	}
	if (shown.from !== null && shown.to !== null) {
		return t('wardrobe', 'From {from} to {to}', { from: day(shown.from), to: day(shown.to) })
	}
	if (shown.from !== null) {
		return t('wardrobe', 'Since {from}', { from: day(shown.from) })
	}
	return shown.to !== null ? t('wardrobe', 'Until {to}', { to: day(shown.to) }) : t('wardrobe', 'All that was ever logged')
})

const totals = computed(() => {
	const shown = stats.value
	if (shown === null) {
		return []
	}
	return [
		{ name: t('wardrobe', 'Items'), value: shown.totals.items },
		{ name: t('wardrobe', 'Worn at least once'), value: shown.totals.worn_items },
		{ name: t('wardrobe', 'Times an item was worn'), value: shown.totals.wears },
		{ name: t('wardrobe', 'Days and occasions logged'), value: shown.totals.events },
		{ name: n('wardrobe', 'Not worn for %n day or longer', 'Not worn for %n days or longer', shown.not_worn_for), value: shown.totals.not_worn_items },
	]
})

const itemTables = computed(() => {
	const shown = stats.value
	if (shown === null) {
		return []
	}
	const wears = (rows: Statistics['most_worn']): ItemRow[] => rows.map((row) => ({ item: row.item, value: String(row.wears) }))
	const cost = (rows: Statistics['cost_per_wear']['lowest']): ItemRow[] => rows.map((row) => ({ item: row.item, value: money(row.cost_per_wear, row.currency) }))
	return [
		{ id: 'wdr-stats-most', title: t('wardrobe', 'Worn most'), column: t('wardrobe', 'Times worn'), rows: wears(shown.most_worn) },
		{ id: 'wdr-stats-least', title: t('wardrobe', 'Worn least'), column: t('wardrobe', 'Times worn'), rows: wears(shown.least_worn) },
		{
			id: 'wdr-stats-idle',
			title: t('wardrobe', 'Not worn for a long time'),
			column: t('wardrobe', 'Last worn'),
			rows: shown.not_worn.map((row): ItemRow => ({ item: row.item, value: row.last_worn === null ? t('wardrobe', 'Never') : day(row.last_worn) })),
		},
		{ id: 'wdr-stats-cheap', title: t('wardrobe', 'Lowest cost per wear'), column: t('wardrobe', 'Cost per wear'), rows: cost(shown.cost_per_wear.lowest) },
		{ id: 'wdr-stats-dear', title: t('wardrobe', 'Highest cost per wear'), column: t('wardrobe', 'Cost per wear'), rows: cost(shown.cost_per_wear.highest) },
	]
})

/**
 * Rows with the share each has of their sum.
 *
 * @param rows what is counted, each with a key, a name and a number
 */
function shares(rows: Array<{ key: string, name: string, count: number }>): CountRow[] {
	const sum = rows.reduce((total, row) => total + row.count, 0)
	return rows.map((row) => ({ ...row, share: sum === 0 ? 0 : Math.round(row.count * 100 / sum) }))
}

const countTables = computed(() => {
	const shown = stats.value
	if (shown === null) {
		return []
	}
	return [
		{
			id: 'wdr-stats-categories',
			title: t('wardrobe', 'Wears by category'),
			first: t('wardrobe', 'Category'),
			column: t('wardrobe', 'Times worn'),
			rows: shares(shown.by_category.map((row) => ({ key: `${row.wardrobe}/${row.category}`, name: row.name, count: row.wears }))),
		},
		{
			id: 'wdr-stats-layers',
			title: t('wardrobe', 'Wears by layer'),
			first: t('wardrobe', 'Layer'),
			column: t('wardrobe', 'Times worn'),
			rows: shares(shown.by_layer.map((row) => ({ key: `${row.wardrobe}/${row.layer}`, name: row.name ?? t('wardrobe', 'No layer'), count: row.wears }))),
		},
		{
			id: 'wdr-stats-care',
			title: t('wardrobe', 'Care'),
			first: t('wardrobe', 'Kind of care'),
			column: t('wardrobe', 'Times an item was cared for'),
			rows: shares(shown.care.map((row) => ({ key: `${row.wardrobe}/${row.kind}`, name: row.name, count: row.items }))),
		},
	]
})

/**
 * Asks for the numbers of the wardrobe and the period that are chosen.
 */
async function load(): Promise<void> {
	await task.run(async () => {
		stats.value = await store.api.get<Statistics>('/statistics', {
			wardrobe: form.wardrobe,
			from: form.from,
			to: form.to,
			today: today(),
			not_worn_for: form.days,
			limit: 10,
		})
	})
}

onMounted(load)
</script>

<!--
SPDX-FileCopyrightText: Copyright 2026  Heinz Wiesinger, Amsterdam, The Netherlands
SPDX-License-Identifier: AGPL-3.0-or-later
-->

<template>
	<div class="wdr-page">
		<header class="wdr-toolbar">
			<h2>{{ title }}</h2>
			<NcButton v-if="store.own !== undefined" variant="primary" :to="{ name: 'wear-new', query: { date: anchor } }">
				{{ t('wardrobe', 'Log or plan') }}
			</NcButton>
		</header>
		<div class="wdr-row">
			<NcButton @click="go(view === 'month' ? previousMonth : shiftDay(anchor, -7))">
				{{ view === 'month' ? t('wardrobe', 'Previous month') : t('wardrobe', 'Previous week') }}
			</NcButton>
			<NcButton @click="go(today())">
				{{ t('wardrobe', 'Today') }}
			</NcButton>
			<NcButton @click="go(view === 'month' ? nextMonth : shiftDay(anchor, 7))">
				{{ view === 'month' ? t('wardrobe', 'Next month') : t('wardrobe', 'Next week') }}
			</NcButton>
			<div class="wdr-field">
				<label for="wdr-calendar-view">{{ t('wardrobe', 'Show') }}</label>
				<select id="wdr-calendar-view" :value="view" @change="show(($event.target as HTMLSelectElement).value)">
					<option value="month">
						{{ t('wardrobe', 'A month') }}
					</option>
					<option value="week">
						{{ t('wardrobe', 'A week') }}
					</option>
				</select>
			</div>
		</div>
		<p role="status" aria-live="polite" :class="{ 'wdr-error': task.error.value !== '' }">
			{{ task.error.value !== '' ? task.error.value : summary }}
		</p>

		<table v-if="view === 'month'" class="wdr-calendar" :aria-label="title">
			<thead>
				<tr>
					<th v-for="name in dayNames" :key="name.long" scope="col">
						<abbr :title="name.long">{{ name.short }}</abbr>
					</th>
				</tr>
			</thead>
			<tbody>
				<tr v-for="week in weeks" :key="week[0]">
					<td
						v-for="date in week"
						:key="date"
						:class="{ 'wdr-calendar__outside': date.slice(0, 7) !== anchor.slice(0, 7), 'wdr-calendar__today': date === today() }"
						:aria-current="date === today() ? 'date' : undefined">
						<div class="wdr-calendar__day">
							<span aria-hidden="true">{{ Number(date.slice(8)) }}</span>
							<span class="wdr-hidden">{{ day(date) }}</span>
							<RouterLink
								v-if="store.own !== undefined"
								:to="{ name: 'wear-new', query: { date } }"
								:aria-label="t('wardrobe', 'Log or plan for {day}', { day: day(date) })"
								:title="t('wardrobe', 'Log or plan for {day}', { day: day(date) })">
								+
							</RouterLink>
						</div>
						<CalendarEvents
							:events="byDay[date] ?? []"
							:items
							:combos
							:busy="task.busy.value"
							@worn="markWorn" />
					</td>
				</tr>
			</tbody>
		</table>

		<ul v-else class="wdr-list wdr-week">
			<li
				v-for="date in weeks[0]"
				:key="date"
				:class="{ 'wdr-calendar__today': date === today() }"
				:aria-current="date === today() ? 'date' : undefined">
				<div class="wdr-calendar__day">
					<h3>{{ longDay(date) }}</h3>
					<RouterLink v-if="store.own !== undefined" :to="{ name: 'wear-new', query: { date } }">
						{{ t('wardrobe', 'Log or plan for {day}', { day: day(date) }) }}
					</RouterLink>
				</div>
				<CalendarEvents
					:events="byDay[date] ?? []"
					:items
					:combos
					:busy="task.busy.value"
					@worn="markWorn" />
				<p v-if="(byDay[date] ?? []).length === 0" class="wdr-hint">
					{{ t('wardrobe', 'Nothing logged or planned.') }}
				</p>
			</li>
		</ul>
	</div>
</template>

<script setup lang="ts">
import type { Combo, Item, WearEvent } from '../api/types.ts'

import { getCanonicalLocale, getFirstDay } from '@nextcloud/l10n'
import { computed, ref, watch } from 'vue'
import { RouterLink, useRoute, useRouter } from 'vue-router'
import NcButton from '@nextcloud/vue/components/NcButton'
import CalendarEvents from '../components/CalendarEvents.vue'
import { n, t } from '../l10n.ts'
import { useStore } from '../store.ts'
import { useTask } from '../task.ts'
import { day, shiftDay, today } from '../text.ts'

const store = useStore()
const route = useRoute()
const router = useRouter()
const task = useTask()
const events = ref<WearEvent[]>([])
const items = ref<Item[]>([])
const combos = ref<Combo[]>([])
let namesLoaded = false

const view = computed(() => (route.query.view === 'week' ? 'week' : 'month'))
/** The day the calendar is opened at: its month or its week is shown. */
const anchor = computed(() => (typeof route.query.day === 'string' && /^\d{4}-\d{2}-\d{2}$/.test(route.query.day) && !Number.isNaN(Date.parse(route.query.day)) ? route.query.day : today()))

/**
 * The day of the week of a date, 0 for Sunday.
 *
 * @param date as YYYY-MM-DD
 */
function weekday(date: string): number {
	return new Date(`${date}T00:00:00Z`).getUTCDay()
}

/**
 * The first day of the week a date is in, as the user's locale counts.
 *
 * @param date as YYYY-MM-DD
 */
function weekStart(date: string): string {
	return shiftDay(date, -((weekday(date) - firstDay() + 7) % 7))
}

/**
 * The day a week begins with where the user lives, 0 for Sunday.
 */
function firstDay(): number {
	const first = Number(getFirstDay())
	return Number.isInteger(first) && first >= 0 && first <= 6 ? first : 1
}

const monthStart = computed(() => `${anchor.value.slice(0, 7)}-01`)
const previousMonth = computed(() => `${shiftDay(monthStart.value, -1).slice(0, 7)}-01`)
const nextMonth = computed(() => `${shiftDay(monthStart.value, 32).slice(0, 7)}-01`)

/** The weeks that are shown, each as its seven days. */
const weeks = computed(() => {
	const first = weekStart(view.value === 'month' ? monthStart.value : anchor.value)
	const last = view.value === 'month' ? shiftDay(nextMonth.value, -1) : first
	const all: string[][] = []
	for (let start = first; start <= last; start = shiftDay(start, 7)) {
		all.push(Array.from({ length: 7 }, (_, index) => shiftDay(start, index)))
	}
	return all
})

const dayNames = computed(() => (weeks.value[0] ?? []).map((date) => ({
	short: new Intl.DateTimeFormat(getCanonicalLocale(), { weekday: 'short', timeZone: 'UTC' }).format(new Date(`${date}T00:00:00Z`)),
	long: new Intl.DateTimeFormat(getCanonicalLocale(), { weekday: 'long', timeZone: 'UTC' }).format(new Date(`${date}T00:00:00Z`)),
})))

const title = computed(() => {
	if (view.value === 'month') {
		return new Intl.DateTimeFormat(getCanonicalLocale(), { month: 'long', year: 'numeric', timeZone: 'UTC' }).format(new Date(`${monthStart.value}T00:00:00Z`))
	}
	return t('wardrobe', 'Week from {day}', { day: day(weeks.value[0]![0]!) })
})

const byDay = computed(() => {
	const sorted: Record<string, WearEvent[]> = {}
	for (const event of events.value) {
		(sorted[event.date] ??= []).push(event)
	}
	return sorted
})

const summary = computed(() => {
	if (task.busy.value) {
		return t('wardrobe', 'Loading …')
	}
	const planned = events.value.filter((event) => event.status === 'planned').length
	return [
		n('wardrobe', '%n time worn', '%n times worn', events.value.length - planned),
		n('wardrobe', '%n planned', '%n planned', planned),
	].join(', ')
})

/**
 * @param date as YYYY-MM-DD
 */
function longDay(date: string): string {
	return new Intl.DateTimeFormat(getCanonicalLocale(), { weekday: 'long', day: 'numeric', month: 'long', timeZone: 'UTC' }).format(new Date(`${date}T00:00:00Z`))
}

/**
 * Opens the calendar at another day.
 *
 * @param date the day
 */
async function go(date: string): Promise<void> {
	await router.push({ name: 'calendar', query: { ...route.query, day: date } })
}

/**
 * Shows a month or a week.
 *
 * @param which `month` or `week`
 */
async function show(which: string): Promise<void> {
	await router.push({ name: 'calendar', query: { ...route.query, view: which } })
}

/**
 * Reads the events of the days that are shown.
 */
async function load(): Promise<void> {
	const all = weeks.value.flat()
	await task.run(async () => {
		if (!namesLoaded) {
			// What the events are called by: read once.
			[items.value, combos.value] = await Promise.all([
				store.api.all<Item>('/items', { state: 'all', sort: 'name' }),
				store.api.all<Combo>('/combos'),
			])
			namesLoaded = true
		}
		events.value = await store.api.all<WearEvent>('/wear-events', { from: all[0], to: all[all.length - 1], sort: 'date', mine: store.mine })
	})
}

/**
 * Says that what was planned was worn.
 *
 * @param event the event
 */
async function markWorn(event: WearEvent): Promise<void> {
	const done = await task.run(async () => {
		await store.api.put<WearEvent>(`/wear-events/${event.id}`, { ...event, status: 'worn' }, event.etag)
	})
	if (done) {
		await load()
	}
}

watch(() => `${view.value} ${weeks.value[0]?.[0]}`, load, { immediate: true })
</script>

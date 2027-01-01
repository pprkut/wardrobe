<!--
SPDX-FileCopyrightText: Copyright 2026  Heinz Wiesinger, Amsterdam, The Netherlands
SPDX-License-Identifier: AGPL-3.0-or-later
-->

<template>
	<div class="wdr-page">
		<p v-if="item === null" role="status" :class="{ 'wdr-error': task.error.value !== '' }">
			{{ task.error.value !== '' ? task.error.value : t('wardrobe', 'Loading …') }}
		</p>
		<template v-else>
			<header class="wdr-toolbar">
				<h2>
					{{ title }}
					<SharedMark :wardrobe />
				</h2>
				<div class="wdr-row">
					<NcButton v-if="editable && comesBack(item)" :disabled="task.busy.value" @click="putBack">
						{{ t('wardrobe', 'Put back in the closet') }}
					</NcButton>
					<NcButton v-if="item.state !== 'wanted' && !caring" @click="caring = true">
						{{ t('wardrobe', 'Log care') }}
					</NcButton>
					<NcButton v-if="editable" variant="primary" :to="{ name: 'item-edit', params: { wardrobe, id } }">
						{{ t('wardrobe', 'Edit') }}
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
				<p>{{ t('wardrobe', 'Delete this item with its photos and its history? To keep it in the statistics, retire it instead.') }}</p>
				<div class="wdr-row">
					<NcButton variant="error" :disabled="task.busy.value" @click="remove">
						{{ t('wardrobe', 'Delete for good') }}
					</NcButton>
					<NcButton @click="confirming = false">
						{{ t('wardrobe', 'Keep it') }}
					</NcButton>
				</div>
			</NcNoteCard>
			<p role="status" aria-live="polite" class="wdr-error">
				{{ task.error.value }}
			</p>

			<ItemCare
				v-if="caring"
				:item
				@logged="logged"
				@close="caring = false" />

			<div class="wdr-item">
				<ItemPhotos
					:item
					:conditions
					:editable
					@changed="load" />

				<section :aria-label="t('wardrobe', 'Details')">
					<h3>{{ t('wardrobe', 'Details') }}</h3>
					<dl class="wdr-details">
						<template v-for="[label, value] in details" :key="label">
							<dt>{{ label }}</dt>
							<dd>{{ value }}</dd>
						</template>
						<template v-if="item.colours.length > 0">
							<dt>{{ t('wardrobe', 'Colours') }}</dt>
							<dd>
								<span v-for="colour in item.colours" :key="colour.name">
									<span
										v-if="colour.rgb"
										class="wdr-swatch"
										:style="{ background: colour.rgb }"
										aria-hidden="true" />
									{{ colour.name }}&ensp;
								</span>
							</dd>
						</template>
					</dl>
				</section>
			</div>

			<ItemConditions
				:item
				:conditions
				:editable
				@changed="load" />

			<section class="wdr-history" :aria-label="t('wardrobe', 'History')">
				<div>
					<h3>{{ t('wardrobe', 'States') }}</h3>
					<ul class="wdr-list">
						<li v-for="state in states" :key="state.recorded_at">
							{{ day(state.since) }}: {{ names.state[state.state] }}<template v-if="state.retired_reason">
								({{ names.retired[state.retired_reason] ?? state.retired_reason }})
							</template><template v-if="state.state_note">
								, {{ state.state_note }}
							</template>
						</li>
					</ul>
				</div>
				<div>
					<h3>{{ t('wardrobe', 'Worn') }}</h3>
					<p v-if="wears.length === 0" class="wdr-hint">
						{{ store.canEdit(item.wardrobe) ? t('wardrobe', 'Not worn yet.') : t('wardrobe', 'Nothing logged by you.') }}
					</p>
					<ul class="wdr-list">
						<li v-for="wear in wears" :key="wear.wardrobe + wear.id">
							{{ day(wear.date) }}<template v-if="wear.status === 'planned'">
								({{ t('wardrobe', 'planned') }})
							</template><template v-if="wear.occasion">
								, {{ wear.occasion }}
							</template><template v-if="wear.logged_by !== store.own?.owner.id">
								, {{ t('wardrobe', 'by {user}', { user: wear.logged_by }) }}
							</template><template v-if="wear.note">
								: {{ wear.note }}
							</template>
						</li>
					</ul>
				</div>
				<div>
					<h3>{{ t('wardrobe', 'Care') }}</h3>
					<p v-if="cares.length === 0" class="wdr-hint">
						{{ store.canEdit(item.wardrobe) ? t('wardrobe', 'No care recorded.') : t('wardrobe', 'Nothing logged by you.') }}
					</p>
					<ul class="wdr-list">
						<li v-for="care in cares" :key="care.id">
							{{ day(care.date) }}: {{ store.careKinds.find((kind) => kind.wardrobe === care.wardrobe && kind.id === care.kind)?.name }}<template v-if="care.logged_by !== store.own?.owner.id">
								, {{ t('wardrobe', 'by {user}', { user: care.logged_by }) }}
							</template><template v-if="care.note">
								, {{ care.note }}
							</template>
						</li>
					</ul>
				</div>
				<div>
					<h3>{{ t('wardrobe', 'Outfits') }}</h3>
					<p v-if="combos.length === 0" class="wdr-hint">
						{{ t('wardrobe', 'In no outfit yet.') }}
					</p>
					<ul class="wdr-list">
						<li v-for="combo in combos" :key="combo.wardrobe + combo.id">
							{{ combo.name }}
						</li>
					</ul>
				</div>
			</section>
		</template>
	</div>
</template>

<script setup lang="ts">
import type { CareEvent, Combo, Condition, Item, ItemState, WearEvent } from '../api/types.ts'

import { computed, onMounted, ref, watch } from 'vue'
import { useRouter } from 'vue-router'
import NcButton from '@nextcloud/vue/components/NcButton'
import NcNoteCard from '@nextcloud/vue/components/NcNoteCard'
import ItemCare from '../components/ItemCare.vue'
import ItemConditions from '../components/ItemConditions.vue'
import ItemPhotos from '../components/ItemPhotos.vue'
import SharedMark from '../components/SharedMark.vue'
import { t } from '../l10n.ts'
import { comesBack, withState } from '../states.ts'
import { tree, useStore } from '../store.ts'
import { useTask } from '../task.ts'
import { day, itemName, labels, money } from '../text.ts'

const props = defineProps<{
	wardrobe: string
	id: string
}>()

const store = useStore()
const router = useRouter()
const task = useTask()
const names = labels() as { state: Record<string, string>, retired: Record<string, string> }

const item = ref<Item | null>(null)
const conditions = ref<Condition[]>([])
const states = ref<ItemState[]>([])
const wears = ref<WearEvent[]>([])
const cares = ref<CareEvent[]>([])
const combos = ref<Combo[]>([])
const confirming = ref(false)
const caring = ref(false)

const editable = computed(() => store.canEdit(props.wardrobe))
const title = computed(() => (item.value === null ? '' : itemName(item.value, store.category(props.wardrobe, item.value.category))))

/**
 * The names from the top down to a category or a storage place.
 *
 * @param list the categories or the places
 * @param id which one
 */
function path<T extends { id: string, wardrobe: string, name: string, parent: string | null, created_at: string, updated_at: string, etag: string }>(list: T[], id: string | null): string {
	return tree(list.filter((entry) => entry.wardrobe === props.wardrobe), () => 0)
		.find((entry) => entry.entity.id === id)?.path.join(' › ') ?? ''
}

// Label and value of everything that has a value.
const details = computed((): Array<[string, string]> => {
	const it = item.value
	if (it === null) {
		return []
	}
	const yes = t('wardrobe', 'Yes')
	const no = t('wardrobe', 'No')
	const attributes = store.attributesFor(props.wardrobe, it.category).map((attribute): [string, string] => {
		const value = it.attributes[attribute.key]
		const option = (stored: string) => attribute.options?.find((candidate) => candidate.value === stored)?.label ?? stored
		let shown = ''
		if (Array.isArray(value)) {
			shown = value.map(option).join(', ')
		} else if (typeof value === 'boolean') {
			shown = value ? yes : no
		} else if (value !== null && value !== undefined) {
			shown = attribute.type === 'choice' ? option(String(value)) : (attribute.type === 'date' ? day(String(value)) : `${value}${attribute.unit ? ' ' + attribute.unit : ''}`)
		}
		return [attribute.label, shown]
	})
	const limit = it.wears_before_care ?? store.category(props.wardrobe, it.category)?.wears_before_care ?? null
	const rows: Array<[string, string]> = [
		[t('wardrobe', 'Category'), path(store.categories, it.category)],
		[t('wardrobe', 'Quantity'), it.quantity === 1 ? '' : String(it.quantity)],
		[t('wardrobe', 'Brand'), it.brand ?? ''],
		[t('wardrobe', 'Size'), it.size_label ?? ''],
		[t('wardrobe', 'Materials'), it.materials.map((material) => (material.percentage === null ? material.material : `${material.percentage} % ${material.material}`)).join(', ')],
		[t('wardrobe', 'Tags'), it.tags.join(', ')],
		[t('wardrobe', 'Storage place'), path(store.places, it.storage_place)],
		[t('wardrobe', 'State'), [names.state[it.state], it.retired_reason ? names.retired[it.retired_reason] : '', it.state_note ?? ''].filter((part) => part !== '').join(', ') + ' ' + t('wardrobe', '(since {date})', { date: day(it.state_since) })],
		[t('wardrobe', 'Bought on'), day(it.purchase.date)],
		[t('wardrobe', 'Price'), it.purchase.price === null ? '' : money(it.purchase.price, it.purchase.currency)],
		[t('wardrobe', 'Shop'), it.purchase.shop ?? ''],
		[t('wardrobe', 'Second hand'), it.purchase.second_hand ? yes : ''],
		...attributes,
		...Object.entries(it.orphaned).map(([key, value]): [string, string] => [t('wardrobe', '{key} (no longer defined)', { key }), String(value)]),
		[t('wardrobe', 'Worn'), t('wardrobe', '{count} times', { count: it.wear_count })],
		[t('wardrobe', 'Last worn'), day(it.last_worn)],
		[t('wardrobe', 'Worn since the last care'), (limit === null ? String(it.wears_since_care) : t('wardrobe', '{count} of {limit}', { count: it.wears_since_care, limit })) + (it.care_due ? ' ' + t('wardrobe', '(due for care)') : '')],
		[t('wardrobe', 'Cost per wear'), it.cost_per_wear === null ? '' : money(it.cost_per_wear, it.purchase.currency)],
		[t('wardrobe', 'Notes'), it.notes ?? ''],
	]
	return rows.filter(([, value]) => value !== '')
})

/**
 * Reads the item and everything that is shown with it.
 */
async function load(): Promise<void> {
	await task.run(async () => {
		const of = { item: props.id, wardrobe: props.wardrobe }
		const [read, itsConditions, itsStates, itsWears, itsCares, itsCombos] = await Promise.all([
			store.api.get<Item>(`/items/${props.id}`, { wardrobe: props.wardrobe }),
			store.api.all<Condition>('/conditions', of),
			store.api.all<ItemState>(`/items/${props.id}/states`, { wardrobe: props.wardrobe }),
			store.api.all<WearEvent>('/wear-events', { item: props.id, item_wardrobe: props.wardrobe, sort: '-date' }),
			store.api.all<CareEvent>('/care-events', of),
			store.api.all<Combo>('/combos', { item: props.id, item_wardrobe: props.wardrobe }),
		])
		item.value = read
		conditions.value = itsConditions
		states.value = itsStates
		wears.value = itsWears
		cares.value = itsCares
		combos.value = itsCombos
	})
}

/**
 * Puts the item back in the closet.
 */
async function putBack(): Promise<void> {
	const it = item.value
	if (it !== null && await task.run(async () => {
		await store.api.put<Item>(`/items/${it.id}`, withState(it, 'active'), it.etag)
	})) {
		await load()
	}
}

/**
 * Care was logged, which changed the item: it is read again first.
 *
 * @param back whether it goes back in the closet
 */
async function logged(back: boolean): Promise<void> {
	caring.value = false
	await load()
	// Its state may have been changed while the form was open; that one stays.
	if (back && task.error.value === '' && item.value !== null && comesBack(item.value)) {
		await putBack()
	}
}

/**
 * Deletes the item and goes back to the list.
 */
async function remove(): Promise<void> {
	const it = item.value
	if (it !== null && await task.run(() => store.api.remove(`/items/${it.id}`, it))) {
		await router.push({ name: 'items' })
	}
}

onMounted(load)
watch(() => [props.wardrobe, props.id], load)
</script>

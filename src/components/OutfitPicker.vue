<!--
SPDX-FileCopyrightText: Copyright 2026  Heinz Wiesinger, Amsterdam, The Netherlands
SPDX-License-Identifier: AGPL-3.0-or-later
-->

<template>
	<section class="wdr-picker" :aria-label="t('wardrobe', 'Add to it')">
		<h3>{{ t('wardrobe', 'Add to it') }}</h3>
		<fieldset class="wdr-row wdr-plain">
			<legend class="wdr-hidden">
				{{ t('wardrobe', 'What to add') }}
			</legend>
			<!-- Enter would save the outfit, here and in the search. -->
			<label v-for="(label, one) in kinds" :key="one" class="wdr-check">
				<input
					v-model="kind"
					type="radio"
					name="wdr-picker-kind"
					:value="one"
					@keydown.enter.prevent>
				{{ label }}
			</label>
		</fieldset>
		<div class="wdr-picker__filters">
			<div class="wdr-field">
				<label for="wdr-picker-q">{{ t('wardrobe', 'Search') }}</label>
				<input
					id="wdr-picker-q"
					v-model="q"
					type="search"
					@keydown.enter.prevent>
			</div>
			<div v-if="kind === 'item'" class="wdr-field">
				<label for="wdr-picker-category">{{ t('wardrobe', 'Category') }}</label>
				<select id="wdr-picker-category" v-model="category">
					<option value="">
						{{ t('wardrobe', 'All') }}
					</option>
					<option v-for="entry in filters" :key="entry.key" :value="entry.key">
						{{ entry.label }}
					</option>
				</select>
			</div>
		</div>
		<p v-if="kind === 'slot'" class="wdr-hint">
			{{ t('wardrobe', 'A place for any item of a category. What goes there is chosen when the outfit is worn.') }}
		</p>
		<p class="wdr-hidden" role="status" aria-live="polite">
			{{ n('wardrobe', '%n found', '%n found', found) }}
		</p>
		<p v-if="found === 0" class="wdr-hint">
			{{ t('wardrobe', 'Nothing found.') }}
		</p>
		<ul v-if="kind === 'item'" class="wdr-picker__grid">
			<li v-for="{ item, name, key, picture, from } in shownItems" :key>
				<button
					type="button"
					class="wdr-pick"
					:aria-pressed="from !== undefined"
					:disabled="typeof from === 'string'"
					:title="name"
					@click="emit('item', item)">
					<img
						v-if="picture !== null"
						class="wdr-pick__picture"
						:src="picture"
						alt=""
						loading="lazy"
						draggable="false">
					<span v-else class="wdr-pick__picture wdr-pick__picture--none" aria-hidden="true" />
					<span class="wdr-pick__name">{{ name }}</span>
					<span v-if="typeof from === 'string'" class="wdr-hint">{{ t('wardrobe', 'In {name}', { name: from }) }}</span>
					<SharedMark :wardrobe="item.wardrobe" />
				</button>
			</li>
		</ul>
		<ul v-else-if="kind === 'combo'" class="wdr-picker__grid">
			<li v-for="outfit in shownCombos" :key="`${outfit.combo.wardrobe}/${outfit.combo.id}`">
				<button
					type="button"
					class="wdr-pick"
					:aria-pressed="taken.has(`${outfit.combo.wardrobe}/${outfit.combo.id}`)"
					:title="outfit.combo.name"
					@click="emit('combo', outfit.combo)">
					<OutfitPicture class="wdr-pick__outfit" :outfit :size="256" />
					<span class="wdr-pick__name">{{ outfit.combo.name }}</span>
					<SharedMark :wardrobe="outfit.combo.wardrobe" />
				</button>
			</li>
		</ul>
		<ul v-else class="wdr-picker__list">
			<li v-for="entry in shownSlots" :key="entry.entity.id">
				<NcButton
					alignment="start"
					variant="tertiary"
					wide
					:aria-label="t('wardrobe', 'Add a place for: {category}', { category: entry.path.join(' › ') })"
					@click="emit('slot', entry.entity.id)">
					{{ entry.path.join(' › ') }}
				</NcButton>
			</li>
		</ul>
	</section>
</template>

<script setup lang="ts">
import type { Category, Combo, Item } from '../api/types.ts'
import type { Outfit } from '../outfit/load.ts'

import { computed, ref } from 'vue'
import NcButton from '@nextcloud/vue/components/NcButton'
import OutfitPicture from './OutfitPicture.vue'
import SharedMark from './SharedMark.vue'
import { n, t } from '../l10n.ts'
import { cutout } from '../photos.ts'
import { tree, useStore } from '../store.ts'
import { itemName } from '../text.ts'

const props = defineProps<{
	items: Item[]
	combos: Outfit[]
	/** The wardrobe of the outfit, whose categories a slot can have. */
	wardrobe: string
	/** What is in the outfit, as `wardrobe/id`; for an item of a combo in it, that combo's name. */
	taken: Map<string, string | true>
}>()
const emit = defineEmits<{
	item: [item: Item]
	combo: [combo: Combo]
	slot: [category: string]
}>()

const store = useStore()
const kinds = { item: t('wardrobe', 'Items'), combo: t('wardrobe', 'Combos'), slot: t('wardrobe', 'Any of a category') }
const kind = ref<keyof typeof kinds>('item')
const q = ref('')
const category = ref('')

/**
 * The categories of a wardrobe, in their order.
 *
 * @param wardrobe the wardrobe
 */
function categoriesOf(wardrobe: string) {
	return tree(store.categories.filter((candidate) => candidate.wardrobe === wardrobe), (a, b) => a.position - b.position)
}

/**
 * A category and those above it.
 *
 * @param wardrobe the wardrobe
 * @param id the category
 */
function chain(wardrobe: string, id: string): Category[] {
	const result: Category[] = []
	for (let one = store.category(wardrobe, id); one !== undefined && !result.includes(one); one = store.category(wardrobe, one.parent)) {
		result.push(one)
	}
	return result
}

/**
 * Whether every word that is searched for is somewhere in some texts.
 *
 * @param texts the texts
 */
function matches(texts: Array<string | null>): boolean {
	const all = texts.join('\n').toLocaleLowerCase()
	return q.value.toLocaleLowerCase().split(/\s+/).every((word) => all.includes(word))
}

/** Each item with everything it is found by. */
const entries = computed(() => props.items.map((item) => {
	const above = chain(item.wardrobe, item.category)
	return {
		item,
		key: `${item.wardrobe}/${item.id}`,
		name: itemName(item, above[0]),
		picture: cutout(store.api, item, 256),
		categories: above.map((one) => `${one.wardrobe}/${one.id}`),
		texts: [item.name, item.brand, ...item.tags, ...above.map((one) => one.name)],
	}
}))
/** The categories that anything is in, the user's own first. */
const filters = computed(() => {
	const used = new Set(entries.value.flatMap((entry) => entry.categories))
	return [...store.wardrobes].sort((a, b) => Number(b === store.own) - Number(a === store.own))
		.flatMap(({ id }) => categoriesOf(id).map((entry) => ({ key: `${id}/${entry.entity.id}`, label: store.named(id, entry.path.join(' › ')) })))
		.filter(({ key }) => used.has(key))
})
const shownItems = computed(() => entries.value
	.filter((entry) => (category.value === '' || entry.categories.includes(category.value)) && matches(entry.texts))
	.map((entry) => ({ ...entry, from: props.taken.get(entry.key) })))
const shownCombos = computed(() => props.combos.filter(({ combo }) => matches([combo.name, ...combo.tags])))
const shownSlots = computed(() => categoriesOf(props.wardrobe).filter((entry) => matches(entry.path)))
const found = computed(() => ({ item: shownItems, combo: shownCombos, slot: shownSlots })[kind.value].value.length)
</script>

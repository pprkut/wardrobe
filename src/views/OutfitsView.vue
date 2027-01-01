<!--
SPDX-FileCopyrightText: Copyright 2026  Heinz Wiesinger, Amsterdam, The Netherlands
SPDX-License-Identifier: AGPL-3.0-or-later
-->

<template>
	<div class="wdr-page">
		<header class="wdr-toolbar">
			<h2>{{ blocks ? t('wardrobe', 'Building blocks') : t('wardrobe', 'Outfits') }}</h2>
			<NcButton v-if="store.own !== undefined" variant="primary" :to="{ name: 'outfit-new' }">
				{{ t('wardrobe', 'New outfit') }}
			</NcButton>
		</header>
		<form class="wdr-row" role="search" @submit.prevent="load">
			<div class="wdr-field">
				<label for="wdr-outfits-q">{{ t('wardrobe', 'Search') }}</label>
				<input id="wdr-outfits-q" v-model="q" type="search">
			</div>
			<div class="wdr-field">
				<label for="wdr-outfits-tag">{{ t('wardrobe', 'Tag') }}</label>
				<select id="wdr-outfits-tag" v-model="tag" @change="load">
					<option value="">
						{{ t('wardrobe', 'Any') }}
					</option>
					<option v-for="known in tags" :key="known" :value="known">
						{{ known }}
					</option>
				</select>
			</div>
			<div class="wdr-field">
				<label for="wdr-outfits-kind">{{ t('wardrobe', 'Show') }}</label>
				<select id="wdr-outfits-kind" v-model="blocks" @change="load">
					<option :value="false">
						{{ t('wardrobe', 'Outfits') }}
					</option>
					<option :value="true">
						{{ t('wardrobe', 'Building blocks') }}
					</option>
				</select>
			</div>
			<NcButton type="submit">
				{{ t('wardrobe', 'Search') }}
			</NcButton>
		</form>
		<p role="status" aria-live="polite" :class="{ 'wdr-error': task.error.value !== '' }">
			{{ status }}
		</p>
		<ul class="wdr-grid wdr-grid--outfits">
			<li v-for="outfit in outfits" :key="`${outfit.combo.wardrobe}/${outfit.combo.id}`" class="wdr-card">
				<OutfitPicture :outfit :size="256" />
				<RouterLink class="wdr-card__name" :to="{ name: 'outfit', params: { wardrobe: outfit.combo.wardrobe, id: outfit.combo.id } }">
					{{ outfit.combo.name }}
				</RouterLink>
				<span v-if="outfit.combo.unavailable_items > 0 || store.sharedBy(outfit.combo.wardrobe) !== null" class="wdr-badges">
					<SharedMark :wardrobe="outfit.combo.wardrobe" />
					<span v-if="outfit.combo.unavailable_items > 0" class="wdr-badge">{{ n('wardrobe', '%n piece can\'t be worn', '%n pieces can\'t be worn', outfit.combo.unavailable_items) }}</span>
				</span>
			</li>
		</ul>
	</div>
</template>

<script setup lang="ts">
import type { Combo } from '../api/types.ts'
import type { Outfit } from '../outfit/load.ts'

import { computed, onMounted, ref } from 'vue'
import { RouterLink } from 'vue-router'
import NcButton from '@nextcloud/vue/components/NcButton'
import OutfitPicture from '../components/OutfitPicture.vue'
import SharedMark from '../components/SharedMark.vue'
import { ApiError } from '../api/api.ts'
import { n, t } from '../l10n.ts'
import { assemble, loadOutfit } from '../outfit/load.ts'
import { useStore } from '../store.ts'
import { useTask } from '../task.ts'

const store = useStore()
const task = useTask()
const outfits = ref<Outfit[]>([])
const tags = ref<string[]>([])
const q = ref('')
const tag = ref('')
const blocks = ref(false)
const loaded = ref(false)
/** How often the list was asked for. */
let asked = 0

const status = computed(() => {
	if (task.error.value !== '') {
		return task.error.value
	}
	if (!loaded.value) {
		return t('wardrobe', 'Loading …')
	}
	return outfits.value.length === 0
		? t('wardrobe', 'Nothing here yet.')
		: n('wardrobe', '%n found', '%n found', outfits.value.length)
})

/**
 * A combo with what its picture needs. One that grew too large, by what is
 * in it, is listed without a picture, as the others are still there.
 *
 * @param combo the combo
 */
async function picture(combo: Combo): Promise<Outfit> {
	try {
		return await loadOutfit(store.api, store, combo.wardrobe, combo.id)
	} catch (error) {
		if (error instanceof ApiError && error.code === 'combo_too_large') {
			return assemble(store, combo, { items: [], slots: [], missing: [] }, { item: () => undefined, combo: () => undefined })
		}
		throw error
	}
}

/**
 * Reads the combos that the filters leave, each with what its picture
 * needs.
 */
async function load(): Promise<void> {
	asked += 1
	const mine = asked
	await task.run(async () => {
		const combos = await store.api.all<Combo>('/combos', { listed: !blocks.value, q: q.value, tag: tag.value, mine: store.mine })
		const read = await Promise.all(combos.map(picture))
		// An answer to an earlier question must not replace a later one.
		if (mine !== asked) {
			return
		}
		tags.value = [...new Set([...tags.value, ...combos.flatMap((combo) => combo.tags)])].sort()
		outfits.value = read
		loaded.value = true
	})
}

onMounted(load)
</script>

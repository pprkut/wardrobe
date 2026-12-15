<!--
SPDX-FileCopyrightText: Copyright 2026  Heinz Wiesinger, Amsterdam, The Netherlands
SPDX-License-Identifier: AGPL-3.0-or-later
-->

<template>
	<div class="wdr-page">
		<p v-if="outfit === null" role="status" :class="{ 'wdr-error': task.error.value !== '' }">
			{{ task.error.value !== '' ? task.error.value : t('wardrobe', 'Loading …') }}
		</p>
		<template v-else>
			<header class="wdr-toolbar">
				<h2>{{ outfit.combo.name }}</h2>
				<div class="wdr-row">
					<NcButton variant="primary" :to="{ name: 'outfit-wear', params: { wardrobe, id } }">
						{{ t('wardrobe', 'Wear this') }}
					</NcButton>
					<template v-if="editable">
						<NcButton :to="{ name: 'outfit-edit', params: { wardrobe, id } }">
							{{ t('wardrobe', 'Edit') }}
						</NcButton>
						<NcButton :pressed="arranging" @update:pressed="arranging = $event">
							{{ t('wardrobe', 'Arrange the picture') }}
						</NcButton>
						<NcButton variant="error" :disabled="task.busy.value" @click="confirming = true">
							{{ t('wardrobe', 'Delete') }}
						</NcButton>
					</template>
				</div>
			</header>
			<NcNoteCard v-if="confirming" type="warning">
				<p>{{ t('wardrobe', 'Delete this outfit? Its items stay, and so does what was worn.') }}</p>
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

			<div class="wdr-outfit-page">
				<div class="wdr-outfit-page__picture">
					<OutfitPicture
						:outfit
						:hidden
						:editable="arranging"
						:size="1024"
						@place="place" />
					<template v-if="arranging">
						<p class="wdr-hint">
							{{ t('wardrobe', 'Drag a piece to where it belongs. With the keyboard: Tab to a piece, the arrow keys to move it, + and - for its size, R to turn it, Delete to have it arranged automatically.') }}
						</p>
						<NcButton v-if="placed" :disabled="task.busy.value" @click="arrangeAll">
							{{ t('wardrobe', 'Arrange everything automatically') }}
						</NcButton>
					</template>
				</div>
				<div>
					<fieldset v-if="outfit.layers.length > 0" class="wdr-group">
						<legend>{{ t('wardrobe', 'Layers shown') }}</legend>
						<label v-for="layer in outfit.layers" :key="layer.id" class="wdr-check">
							<input type="checkbox" :checked="!hidden.includes(layer.id)" @change="toggle(layer.id)">
							{{ layer.name }}
						</label>
					</fieldset>
					<section :aria-label="t('wardrobe', 'What it is made of')">
						<h3>{{ t('wardrobe', 'What it is made of') }}</h3>
						<ul class="wdr-list">
							<li v-for="leaf in leaves" :key="leaf.path.join('/')">
								<RouterLink v-if="leaf.item !== null" :to="{ name: 'item', params: { wardrobe: leaf.item.wardrobe, id: leaf.item.id } }">
									{{ leaf.name }}
								</RouterLink>
								<span v-else>{{ t('wardrobe', 'Any of: {category}', { category: leaf.name }) }}</span>
								<span v-if="leaf.layer !== null" class="wdr-hint"> · {{ leaf.layer.name }}</span>
								<span v-if="leaf.item?.state === 'retired'" class="wdr-badge">{{ t('wardrobe', 'Retired') }}</span>
							</li>
						</ul>
					</section>
					<dl class="wdr-details">
						<template v-if="outfit.combo.tags.length > 0">
							<dt>{{ t('wardrobe', 'Tags') }}</dt>
							<dd>{{ outfit.combo.tags.join(', ') }}</dd>
						</template>
						<template v-if="outfit.combo.note">
							<dt>{{ t('wardrobe', 'Note') }}</dt>
							<dd>{{ outfit.combo.note }}</dd>
						</template>
						<template v-if="!outfit.combo.listed">
							<dt>{{ t('wardrobe', 'Kind') }}</dt>
							<dd>{{ t('wardrobe', 'A building block, not in the list of outfits') }}</dd>
						</template>
					</dl>
				</div>
			</div>
		</template>
	</div>
</template>

<script setup lang="ts">
import type { Combo, Placement } from '../api/types.ts'
import type { Outfit } from '../outfit/load.ts'

import { t } from '@nextcloud/l10n'
import { computed, onMounted, ref } from 'vue'
import { RouterLink, useRouter } from 'vue-router'
import NcButton from '@nextcloud/vue/components/NcButton'
import NcNoteCard from '@nextcloud/vue/components/NcNoteCard'
import OutfitPicture from '../components/OutfitPicture.vue'
import { buildOutfit, loadOutfit } from '../outfit/load.ts'
import { useStore } from '../store.ts'
import { useTask } from '../task.ts'

const props = defineProps<{ wardrobe: string, id: string }>()

const store = useStore()
const router = useRouter()
const task = useTask()
const outfit = ref<Outfit | null>(null)
/** The layers that are switched off. */
const hidden = ref<string[]>([])
const arranging = ref(false)
const confirming = ref(false)

const editable = computed(() => store.canEdit(props.wardrobe))
const leaves = computed(() => Object.values(outfit.value?.leaves ?? {}))
const placed = computed(() => outfit.value?.combo.members.some((member) => member.placement !== null) ?? false)

/**
 * @param layer the layer to show or to hide
 */
function toggle(layer: string): void {
	hidden.value = hidden.value.includes(layer) ? hidden.value.filter((other) => other !== layer) : [...hidden.value, layer]
}

/**
 * Stores the combo with other placements, and shows it as it is then.
 *
 * @param change what happens to the placement of each member
 */
async function replace(change: (member: Combo['members'][number]) => Placement | null): Promise<void> {
	const current = outfit.value
	if (current === null) {
		return
	}
	await task.run(async () => {
		const { combo } = current
		const stored = await store.api.put<Combo>(`/combos/${combo.id}`, {
			wardrobe: combo.wardrobe,
			name: combo.name,
			note: combo.note,
			tags: combo.tags,
			listed: combo.listed,
			members: combo.members.map((member) => ({ ...member, placement: change(member) })),
		}, combo.etag)
		// What is in it is the same, so what the server worked out holds.
		outfit.value = await buildOutfit(store.api, store, stored, current.flat)
	})
}

/**
 * @param member the member that was moved
 * @param placement where to, or null to let the picture arrange it
 */
function place(member: string, placement: Placement | null): Promise<void> {
	return replace((candidate) => (candidate.id === member ? placement : candidate.placement))
}

/**
 * Gives every member back to the arrangement.
 */
function arrangeAll(): Promise<void> {
	return replace(() => null)
}

/**
 * Deletes the outfit and goes back to the list.
 */
async function remove(): Promise<void> {
	const combo = outfit.value?.combo
	if (combo !== undefined && await task.run(() => store.api.remove(`/combos/${combo.id}`, combo))) {
		await router.push({ name: 'outfits' })
	}
}

onMounted(() => task.run(async () => {
	outfit.value = await loadOutfit(store.api, store, props.wardrobe, props.id)
}))
</script>

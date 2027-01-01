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
				<h2>
					{{ outfit.combo.name }}
					<SharedMark :wardrobe />
				</h2>
				<div class="wdr-row">
					<NcButton variant="primary" :to="{ name: 'outfit-wear', params: { wardrobe, id } }">
						{{ t('wardrobe', 'Wear this') }}
					</NcButton>
					<template v-if="editable">
						<NcButton :to="{ name: 'outfit-edit', params: { wardrobe, id } }">
							{{ t('wardrobe', 'Edit') }}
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
				<OutfitPicture :outfit :hidden :size="1024" />
				<div>
					<section :aria-label="t('wardrobe', 'What it is made of')">
						<h3>{{ t('wardrobe', 'What it is made of') }}</h3>
						<p v-if="outfit.layers.length > 1" class="wdr-hint">
							{{ t('wardrobe', 'From the outermost in. A layer that isn\'t ticked is left out of the picture.') }}
						</p>
						<div v-for="level in levels" :key="level.position ?? 'none'" class="wdr-level">
							<label v-if="level.position !== null" class="wdr-check">
								<input type="checkbox" :checked="!hidden.includes(level.position)" @change="toggle(level.position)">
								<strong>{{ level.name }}</strong>
							</label>
							<strong v-else-if="outfit.layers.length > 0">{{ level.name }}</strong>
							<ul class="wdr-level__pieces">
								<li v-for="leaf in level.leaves" :key="leaf.path.join('/')">
									<RouterLink v-if="leaf.item !== null" :to="{ name: 'item', params: { wardrobe: leaf.item.wardrobe, id: leaf.item.id } }">
										{{ leaf.name }}
									</RouterLink>
									<span v-else>{{ t('wardrobe', 'Any of: {category}', { category: leaf.name }) }}</span>
									<span v-if="leaf.item?.state === 'retired'" class="wdr-badge">{{ t('wardrobe', 'Retired') }}</span>
								</li>
							</ul>
						</div>
						<p v-if="outfit.flat.missing.length > 0" class="wdr-hint">
							{{ n('wardrobe', '%n more piece isn\'t shared with you any more. It comes back if it is shared again.', '%n more pieces aren\'t shared with you any more. They come back if they are shared again.', outfit.flat.missing.length) }}
						</p>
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
import type { Leaf, Outfit } from '../outfit/load.ts'

import { computed, onMounted, ref } from 'vue'
import { RouterLink, useRouter } from 'vue-router'
import NcButton from '@nextcloud/vue/components/NcButton'
import NcNoteCard from '@nextcloud/vue/components/NcNoteCard'
import OutfitPicture from '../components/OutfitPicture.vue'
import SharedMark from '../components/SharedMark.vue'
import { n, t } from '../l10n.ts'
import { layout } from '../outfit/layout.ts'
import { loadOutfit } from '../outfit/load.ts'
import { useStore } from '../store.ts'
import { useTask } from '../task.ts'

const props = defineProps<{ wardrobe: string, id: string }>()

const store = useStore()
const router = useRouter()
const task = useTask()
const outfit = ref<Outfit | null>(null)
/** Where the layers are that are switched off. */
const hidden = ref<number[]>([])
const confirming = ref(false)

const editable = computed(() => store.canEdit(props.wardrobe))
/** What it is made of by layer, from the front to the back, as the editor lists it. What is in no layer is in front. */
const levels = computed((): Array<{ position: number | null, name: string, leaves: Leaf[] }> => {
	const all = layout(outfit.value?.members ?? []).flatMap((placed) => outfit.value?.leaves[placed.path.join('/')] ?? []).reverse()
	const loose = all.filter((leaf) => leaf.layer === null)
	return [
		...(loose.length > 0 ? [{ position: null, name: t('wardrobe', 'In no layer'), leaves: loose }] : []),
		...(outfit.value?.layers ?? []).map((position, index) => ({
			position,
			name: t('wardrobe', 'Layer {number}', { number: index + 1 }),
			leaves: all.filter((leaf) => leaf.layer?.position === position),
		})).reverse(),
	]
})

/**
 * @param layer where the layer to show or to hide is
 */
function toggle(layer: number): void {
	hidden.value = hidden.value.includes(layer) ? hidden.value.filter((other) => other !== layer) : [...hidden.value, layer]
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

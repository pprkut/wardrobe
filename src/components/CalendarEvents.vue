<!--
SPDX-FileCopyrightText: Copyright 2026  Heinz Wiesinger, Amsterdam, The Netherlands
SPDX-License-Identifier: AGPL-3.0-or-later
-->

<template>
	<ul v-if="events.length > 0" class="wdr-calendar__events">
		<li v-for="event in events" :key="`${event.wardrobe}/${event.id}`" :class="{ 'wdr-calendar__planned': event.status === 'planned' }">
			<span v-if="event.time !== null">{{ event.time }}</span>
			<!-- An event of a wardrobe the user doesn't see is only known by the items of theirs in it. -->
			<span v-if="event.partial">{{ name(event) }}</span>
			<RouterLink v-else :to="{ name: 'wear-edit', params: { wardrobe: event.wardrobe, id: event.id } }">
				{{ name(event) }}
			</RouterLink>
			<span v-if="byAnother(event)" class="wdr-hint">{{ t('wardrobe', 'by {user}', { user: event.logged_by }) }}</span>
			<SharedMark :wardrobe="event.wardrobe" />
			<span v-if="event.status === 'planned'" class="wdr-badge">{{ t('wardrobe', 'Planned') }}</span>
			<NcButton
				v-if="event.status === 'planned' && !event.partial && store.canEdit(event.wardrobe)"
				size="small"
				:disabled="busy"
				:aria-label="t('wardrobe', 'Mark {what} on {day} as worn', { what: name(event), day: day(event.date) })"
				@click="emit('worn', event)">
				{{ t('wardrobe', 'Worn') }}
			</NcButton>
		</li>
	</ul>
</template>

<script setup lang="ts">
import type { Combo, Item, WearEvent } from '../api/types.ts'

import { RouterLink } from 'vue-router'
import NcButton from '@nextcloud/vue/components/NcButton'
import SharedMark from './SharedMark.vue'
import { n, t } from '../l10n.ts'
import { useStore } from '../store.ts'
import { day, itemName } from '../text.ts'

const props = defineProps<{
	/** The events of one day. */
	events: WearEvent[]
	/** The items and outfits they may name. */
	items: Item[]
	combos: Combo[]
	busy: boolean
}>()

const emit = defineEmits<{ worn: [event: WearEvent] }>()

const store = useStore()

/**
 * Whether to say who logged an event: not for the user's own, and not
 * where the mark says it already.
 *
 * @param event the event
 */
function byAnother(event: WearEvent): boolean {
	const owner = store.wardrobes.find((wardrobe) => wardrobe.id === event.wardrobe)?.owner.id
	return event.logged_by !== store.own?.owner.id
		&& !(event.logged_by === owner && store.sharedBy(event.wardrobe) !== null)
}

/**
 * What an event is called: its outfit, or else what was worn.
 *
 * @param event the event
 */
function name(event: WearEvent): string {
	const outfit = props.combos.find((combo) => combo.id === event.outfit && combo.wardrobe === event.outfit_wardrobe)
	if (outfit !== undefined) {
		return outfit.name
	}
	const names = event.items
		.map((worn) => props.items.find((item) => item.id === worn.item && item.wardrobe === worn.item_wardrobe))
		.filter((item): item is Item => item !== undefined)
		.map((item) => itemName(item, store.category(item.wardrobe, item.category)))
	if (names.length === 0) {
		return t('wardrobe', 'Nothing chosen yet')
	}
	return names.length <= 2 ? names.join(', ') : n('wardrobe', '{first} and %n more', '{first} and %n more', names.length - 1, { first: names[0]! })
}
</script>

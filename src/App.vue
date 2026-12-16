<!--
SPDX-FileCopyrightText: Copyright 2026  Heinz Wiesinger, Amsterdam, The Netherlands
SPDX-License-Identifier: AGPL-3.0-or-later
-->

<template>
	<NcContent appName="wardrobe">
		<NcAppNavigation :aria-label="t('wardrobe', 'Wardrobe')">
			<template #list>
				<NcAppNavigationItem :name="t('wardrobe', 'Items')" :to="{ name: 'items' }" />
				<NcAppNavigationItem :name="t('wardrobe', 'Outfits')" :to="{ name: 'outfits' }" />
				<NcAppNavigationItem :name="t('wardrobe', 'Calendar')" :to="{ name: 'calendar' }" />
				<NcAppNavigationItem :name="t('wardrobe', 'Packing lists')" :to="{ name: 'packing-lists' }" />
				<NcAppNavigationItem :name="t('wardrobe', 'Statistics')" :to="{ name: 'statistics' }" />
				<NcAppNavigationItem :name="t('wardrobe', 'Categories')" :to="{ name: 'categories' }" />
				<NcAppNavigationItem :name="t('wardrobe', 'Storage places')" :to="{ name: 'storage-places' }" />
				<NcAppNavigationItem :name="t('wardrobe', 'Kinds of care')" :to="{ name: 'care-kinds' }" />
				<NcAppNavigationItem v-if="admin" :name="t('wardrobe', 'Pretty images (administration)')" :to="{ name: 'admin-prettifier' }" />
			</template>
		</NcAppNavigation>
		<NcAppContent>
			<div v-if="failed !== ''" class="wdr-page">
				<NcNoteCard type="error">
					{{ failed }}
				</NcNoteCard>
			</div>
			<div v-else-if="!store.loaded" class="wdr-page" role="status">
				<NcLoadingIcon :name="t('wardrobe', 'Loading your wardrobe')" />
			</div>
			<!-- A view reads what it shows when it is put up, so another address is another view. -->
			<RouterView v-else v-slot="{ Component, route }">
				<component :is="Component" :key="route.path" />
			</RouterView>
		</NcAppContent>
	</NcContent>
</template>

<script setup lang="ts">
import { loadState } from '@nextcloud/initial-state'
import { onMounted, ref } from 'vue'
import { RouterView } from 'vue-router'
import NcAppContent from '@nextcloud/vue/components/NcAppContent'
import NcAppNavigation from '@nextcloud/vue/components/NcAppNavigation'
import NcAppNavigationItem from '@nextcloud/vue/components/NcAppNavigationItem'
import NcContent from '@nextcloud/vue/components/NcContent'
import NcLoadingIcon from '@nextcloud/vue/components/NcLoadingIcon'
import NcNoteCard from '@nextcloud/vue/components/NcNoteCard'
import { ApiError } from './api/api.ts'
import { t } from './l10n.ts'
import { useStore } from './store.ts'
import { describe } from './task.ts'

const store = useStore()
const failed = ref('')
/** Only for what is shown: the server asks again with every request. */
const admin = loadState('wardrobe', 'admin', false)

onMounted(async () => {
	try {
		await store.load()
	} catch (error) {
		if (!(error instanceof ApiError)) {
			throw error
		}
		failed.value = describe(error)
	}
})
</script>

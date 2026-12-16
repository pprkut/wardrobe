<!--
SPDX-FileCopyrightText: Copyright 2026  Heinz Wiesinger, Amsterdam, The Netherlands
SPDX-License-Identifier: AGPL-3.0-or-later
-->

<template>
	<!-- Things of a wardrobe the user merged carry no mark: they are among their own. -->
	<span v-if="owner !== null" class="wdr-badge wdr-shared">{{ t('wardrobe', 'Shared by {owner}', { owner }) }}</span>
</template>

<script setup lang="ts">
import { t } from '@nextcloud/l10n'
import { computed } from 'vue'
import { useStore } from '../store.ts'

const props = defineProps<{
	/** The wardrobe the marked thing is in. */
	wardrobe: string
}>()

const store = useStore()
const owner = computed(() => store.sharedBy(props.wardrobe))
</script>

<!--
SPDX-FileCopyrightText: Copyright 2026  Heinz Wiesinger, Amsterdam, The Netherlands
SPDX-License-Identifier: AGPL-3.0-or-later
-->

<template>
	<NcContent appName="wardrobe">
		<NcAppContent>
			<NcEmptyContent
				:name="t('wardrobe', 'Nothing here yet')"
				:description="t('wardrobe', 'Your wardrobe is empty.')" />
		</NcAppContent>
	</NcContent>
</template>

<script setup lang="ts">
import { t } from '@nextcloud/l10n'
import NcAppContent from '@nextcloud/vue/components/NcAppContent'
import NcContent from '@nextcloud/vue/components/NcContent'
import NcEmptyContent from '@nextcloud/vue/components/NcEmptyContent'
</script>

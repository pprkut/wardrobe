<!--
SPDX-FileCopyrightText: Copyright 2026  Heinz Wiesinger, Amsterdam, The Netherlands
SPDX-License-Identifier: AGPL-3.0-or-later
-->

<template>
	<NcButton
		v-if="!asking"
		type="button"
		variant="error"
		:disabled
		:aria-label="label"
		@click="ask">
		{{ text ?? t('wardrobe', 'Delete') }}
	</NcButton>
	<div
		v-else
		ref="question"
		class="wdr-question"
		role="group"
		:aria-label="label">
		<NcButton type="button" @click="asking = false">
			{{ t('wardrobe', 'Keep it') }}
		</NcButton>
		<NcButton
			type="button"
			variant="error"
			:disabled
			@click="confirm">
			{{ t('wardrobe', 'Delete for good') }}
		</NcButton>
	</div>
</template>

<script setup lang="ts">
import { t } from '@nextcloud/l10n'
import { nextTick, ref } from 'vue'
import NcButton from '@nextcloud/vue/components/NcButton'

defineProps<{
	/** What is deleted, for who doesn't see where the button is. */
	label: string
	/** What the button says, if not only "Delete". */
	text?: string
	disabled?: boolean
}>()
const emit = defineEmits<{
	/** It was said twice. */
	confirm: []
}>()

const asking = ref(false)
const question = ref<HTMLElement | null>(null)

/**
 * Asks in the place of the button. The keyboard goes on at the answer
 * that changes nothing.
 */
async function ask(): Promise<void> {
	asking.value = true
	await nextTick()
	question.value?.querySelector('button')?.focus()
}

/**
 * The second yes.
 */
function confirm(): void {
	asking.value = false
	emit('confirm')
}
</script>

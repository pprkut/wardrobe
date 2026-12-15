<!--
SPDX-FileCopyrightText: Copyright 2026  Heinz Wiesinger, Amsterdam, The Netherlands
SPDX-License-Identifier: AGPL-3.0-or-later
-->

<template>
	<form class="wdr-group" :aria-label="create ? t('wardrobe', 'New attribute') : draft.label" @submit.prevent="emit('save', { ...draft })">
		<fieldset class="wdr-row" :disabled="!editable">
			<legend class="wdr-hidden">
				{{ create ? t('wardrobe', 'New attribute') : draft.label }}
			</legend>
			<div class="wdr-field">
				<label :for="`${prefix}-label`">{{ t('wardrobe', 'Label') }}</label>
				<input
					:id="`${prefix}-label`"
					v-model.trim="draft.label"
					type="text"
					required>
				<span v-if="errors.label" class="wdr-error">{{ errors.label }}</span>
			</div>
			<div class="wdr-field">
				<label :for="`${prefix}-key`">{{ t('wardrobe', 'Key') }}</label>
				<input
					:id="`${prefix}-key`"
					v-model.trim="draft.key"
					type="text"
					required
					pattern="[a-z][a-z0-9_]*"
					:readonly="!create"
					:aria-describedby="create ? `${prefix}-key-hint` : undefined">
				<span v-if="create" :id="`${prefix}-key-hint`" class="wdr-hint">{{ t('wardrobe', 'Small letters, digits and _. It can\'t be changed later.') }}</span>
				<span v-if="errors.key" class="wdr-error">{{ errors.key }}</span>
			</div>
			<div class="wdr-field">
				<label :for="`${prefix}-type`">{{ t('wardrobe', 'Kind of value') }}</label>
				<select :id="`${prefix}-type`" v-model="draft.type" :disabled="!create">
					<option v-for="type in ATTRIBUTE_TYPES" :key="type" :value="type">
						{{ names.type[type] }}
					</option>
				</select>
			</div>
			<div v-if="draft.type === 'measurement'" class="wdr-field">
				<label :for="`${prefix}-unit`">{{ t('wardrobe', 'Unit') }}</label>
				<select :id="`${prefix}-unit`" v-model="draft.unit" required>
					<option v-for="unit in UNITS" :key="unit" :value="unit">
						{{ unit }}
					</option>
				</select>
				<span v-if="errors.unit" class="wdr-error">{{ errors.unit }}</span>
			</div>
			<div v-else-if="draft.type === 'number'" class="wdr-field">
				<label :for="`${prefix}-unit`">{{ t('wardrobe', 'Unit, if any') }}</label>
				<input :id="`${prefix}-unit`" v-model.trim="draft.unit" type="text">
				<span v-if="errors.unit" class="wdr-error">{{ errors.unit }}</span>
			</div>
			<div v-if="!create" class="wdr-field">
				<label :for="`${prefix}-position`">{{ t('wardrobe', 'Position') }}</label>
				<input
					:id="`${prefix}-position`"
					v-model.number="draft.position"
					type="number"
					min="0"
					step="1">
			</div>
		</fieldset>
		<fieldset v-if="draft.type === 'choice' || draft.type === 'choices'" class="wdr-field" :disabled="!editable">
			<legend>{{ t('wardrobe', 'What can be chosen') }}</legend>
			<div v-for="(option, index) in draft.options ?? []" :key="index" class="wdr-row">
				<div class="wdr-field">
					<label :for="`${prefix}-option-label-${index}`">{{ t('wardrobe', 'Option {number}', { number: index + 1 }) }}</label>
					<input
						:id="`${prefix}-option-label-${index}`"
						v-model.trim="option.label"
						type="text"
						required>
				</div>
				<div class="wdr-field">
					<label :for="`${prefix}-option-value-${index}`">{{ t('wardrobe', 'Stored as') }}</label>
					<input
						:id="`${prefix}-option-value-${index}`"
						v-model.trim="option.value"
						type="text"
						required
						pattern="[a-z0-9][a-z0-9_\-]*">
				</div>
				<NcButton type="button" :aria-label="t('wardrobe', 'Remove option {number}', { number: index + 1 })" @click="draft.options?.splice(index, 1)">
					{{ t('wardrobe', 'Remove') }}
				</NcButton>
			</div>
			<span class="wdr-hint">{{ t('wardrobe', 'Changing what an option is stored as orphans the values of items that have it.') }}</span>
			<span v-if="errors.options" class="wdr-error">{{ errors.options }}</span>
			<NcButton type="button" @click="addOption">
				{{ t('wardrobe', 'Add an option') }}
			</NcButton>
		</fieldset>
		<div v-if="editable" class="wdr-row">
			<NcButton type="submit" :disabled="busy" :aria-label="create ? undefined : t('wardrobe', 'Save {name}', { name: draft.label })">
				{{ create ? t('wardrobe', 'Add attribute') : t('wardrobe', 'Save') }}
			</NcButton>
			<NcButton
				v-if="!create"
				type="button"
				variant="error"
				:disabled="busy"
				:aria-label="t('wardrobe', 'Delete {name}', { name: draft.label })"
				@click="emit('remove')">
				{{ t('wardrobe', 'Delete') }}
			</NcButton>
		</div>
	</form>
</template>

<script setup lang="ts">
import type { Attribute } from '../api/types.ts'

import { t } from '@nextcloud/l10n'
import { computed, reactive, watch } from 'vue'
import NcButton from '@nextcloud/vue/components/NcButton'
import { ATTRIBUTE_TYPES, UNITS } from '../api/types.ts'
import { labels } from '../text.ts'

const props = withDefaults(defineProps<{
	/** The definition as it is stored, or a blank one. */
	attribute: Attribute
	editable: boolean
	busy: boolean
	create?: boolean
	errors?: Record<string, string>
}>(), { create: false, errors: () => ({}) })
const emit = defineEmits<{
	/** The definition as the form has it. */
	save: [attribute: Attribute]
	remove: []
}>()

const names = labels() as { type: Record<string, string> }
const prefix = computed(() => `wdr-attribute-${props.create ? 'new' : props.attribute.id}`)
// The form's own copy: what is stored changes when it is saved.
const draft = reactive(copy(props.attribute))

/**
 * @param attribute a definition
 */
function copy(attribute: Attribute): Attribute {
	return { ...attribute, options: attribute.options?.map((option) => ({ ...option })) ?? null }
}

/**
 * Adds an empty option to the definition.
 */
function addOption(): void {
	draft.options = [...(draft.options ?? []), { value: '', label: '' }]
}

watch(() => props.attribute, (attribute) => {
	Object.assign(draft, copy(attribute))
})
watch(() => draft.type, (type) => {
	if (type === 'measurement' && draft.unit === null) {
		draft.unit = 'cm'
	}
})
</script>

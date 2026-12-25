<!--
SPDX-FileCopyrightText: Copyright 2026  Heinz Wiesinger, Amsterdam, The Netherlands
SPDX-License-Identifier: AGPL-3.0-or-later
-->

<template>
	<fieldset v-if="attributes.length > 0" class="wdr-group">
		<legend>{{ t('wardrobe', 'For this category') }}</legend>
		<div v-for="attribute in attributes" :key="attribute.key" class="wdr-field">
			<fieldset v-if="attribute.type === 'choices'" class="wdr-field">
				<legend>{{ attribute.label }}</legend>
				<div class="wdr-choices">
					<label v-for="option in attribute.options ?? []" :key="option.value" class="wdr-check">
						<input
							type="checkbox"
							:checked="Array.isArray(values[attribute.key]) && (values[attribute.key] as string[]).includes(option.value)"
							@change="toggle(attribute.key, option.value, ($event.target as HTMLInputElement).checked)">
						{{ option.label }}
					</label>
				</div>
			</fieldset>
			<template v-else>
				<label :for="`wdr-attribute-${attribute.key}`">
					{{ attribute.label }}<template v-if="attribute.unit">
						({{ attribute.unit }})
					</template>
				</label>
				<select
					v-if="attribute.type === 'choice' || attribute.type === 'boolean'"
					:id="`wdr-attribute-${attribute.key}`"
					:value="values[attribute.key] === null || values[attribute.key] === undefined ? '' : String(values[attribute.key])"
					@change="set(attribute, ($event.target as HTMLSelectElement).value)">
					<option value="">
						{{ t('wardrobe', 'Not said') }}
					</option>
					<template v-if="attribute.type === 'boolean'">
						<option value="true">
							{{ t('wardrobe', 'Yes') }}
						</option>
						<option value="false">
							{{ t('wardrobe', 'No') }}
						</option>
					</template>
					<option
						v-for="option in attribute.options ?? []"
						v-else
						:key="option.value"
						:value="option.value">
						{{ option.label }}
					</option>
				</select>
				<input
					v-else
					:id="`wdr-attribute-${attribute.key}`"
					:type="attribute.type === 'text' ? 'text' : (attribute.type === 'date' ? 'date' : 'number')"
					step="any"
					:value="values[attribute.key] ?? ''"
					:aria-invalid="errors[`attributes.${attribute.key}`] !== undefined"
					@change="set(attribute, ($event.target as HTMLInputElement).value)">
			</template>
			<span v-if="errors[`attributes.${attribute.key}`]" class="wdr-error">{{ errors[`attributes.${attribute.key}`] }}</span>
		</div>
	</fieldset>
</template>

<script setup lang="ts">
import type { Attribute, AttributeValue } from '../api/types.ts'

import { t } from '@nextcloud/l10n'

// The values by key; a value that is not said is left out.
const values = defineModel<Record<string, AttributeValue>>({ required: true })

defineProps<{
	/** The definitions that hold for the item's category. */
	attributes: Attribute[]
	errors: Record<string, string>
}>()

/**
 * @param attribute the definition
 * @param raw what the input holds
 */
function set(attribute: Attribute, raw: string): void {
	const next = { ...values.value }
	if (raw === '') {
		delete next[attribute.key]
	} else if (attribute.type === 'boolean') {
		next[attribute.key] = raw === 'true'
	} else if (attribute.type === 'number' || attribute.type === 'measurement') {
		next[attribute.key] = Number(raw)
	} else {
		next[attribute.key] = raw
	}
	values.value = next
}

/**
 * @param key the key of a definition of several choices
 * @param option the value of the option
 * @param on whether it is chosen
 */
function toggle(key: string, option: string, on: boolean): void {
	const current = values.value[key]
	const chosen = (Array.isArray(current) ? current : []).filter((value) => value !== option)
	const next = { ...values.value }
	if (on) {
		chosen.push(option)
	}
	if (chosen.length === 0) {
		delete next[key]
	} else {
		next[key] = chosen
	}
	values.value = next
}
</script>

<!--
SPDX-FileCopyrightText: Copyright 2026  Heinz Wiesinger, Amsterdam, The Netherlands
SPDX-License-Identifier: AGPL-3.0-or-later
-->

<template>
	<div class="wdr-page">
		<h2>{{ t('wardrobe', 'Categories') }}</h2>
		<p class="wdr-hint">
			{{ t('wardrobe', 'A category says what its items can be described with. What is defined for a category holds for those below it.') }}
		</p>
		<p role="status" aria-live="polite" :class="{ 'wdr-error': task.error.value !== '' }">
			{{ task.error.value !== '' ? task.error.value : done }}
		</p>

		<div class="wdr-columns">
			<div>
				<ul class="wdr-list" :aria-label="t('wardrobe', 'Categories')">
					<li
						v-for="entry in entries"
						:key="entry.entity.id"
						class="wdr-tree__entry"
						:class="over?.id === entry.entity.id ? `wdr-tree__entry--${over.where}` : ''"
						:style="{ paddingInlineStart: `${entry.depth * 24}px` }"
						:draggable="editable"
						@dragstart="dragStart($event, entry.entity.id)"
						@dragover="dragOver($event, entry.entity.id)"
						@dragend="dragEnd"
						@drop.prevent="drop">
						<span v-if="editable" class="wdr-tree__handle" aria-hidden="true">⠿</span>
						<NcButton
							:variant="chosen === entry.entity.id ? 'primary' : 'tertiary'"
							:aria-pressed="chosen === entry.entity.id"
							:aria-label="entry.path.join(' › ')"
							@click="open(entry.entity.id)">
							{{ entry.entity.name }}
						</NcButton>
					</li>
				</ul>
				<p v-if="editable" class="wdr-hint">
					{{ t('wardrobe', 'Drag a category to put it elsewhere.') }}
				</p>
				<NcButton v-if="editable" @click="open('')">
					{{ t('wardrobe', 'New category') }}
				</NcButton>
			</div>
			<div v-if="chosen !== null">
				<form
					class="wdr-form"
					:aria-label="chosen === '' ? t('wardrobe', 'New category') : t('wardrobe', 'Category {name}', { name: form.name })"
					@submit.prevent="save">
					<h3 ref="heading" tabindex="-1">
						{{ chosen === '' ? t('wardrobe', 'New category') : form.name }}
					</h3>
					<fieldset class="wdr-group" :disabled="!editable">
						<legend class="wdr-hidden">
							{{ t('wardrobe', 'The category') }}
						</legend>
						<div class="wdr-row">
							<div class="wdr-field">
								<label for="wdr-category-name">{{ t('wardrobe', 'Name') }}</label>
								<input
									id="wdr-category-name"
									v-model.trim="form.name"
									type="text"
									required
									:aria-invalid="errors.name !== undefined">
								<span v-if="errors.name" class="wdr-error">{{ errors.name }}</span>
							</div>
							<div class="wdr-field">
								<label for="wdr-category-parent">{{ t('wardrobe', 'Below') }}</label>
								<select id="wdr-category-parent" v-model="form.parent" :aria-invalid="errors.parent !== undefined">
									<option :value="null">
										{{ t('wardrobe', 'Nothing: at the top') }}
									</option>
									<option v-for="entry in entries.filter((candidate) => candidate.entity.id !== chosen)" :key="entry.entity.id" :value="entry.entity.id">
										{{ entry.path.join(' › ') }}
									</option>
								</select>
								<span v-if="errors.parent" class="wdr-error">{{ errors.parent }}</span>
							</div>
							<template v-if="editable && existing !== undefined">
								<NcButton type="button" :disabled="task.busy.value || neighbour(-1) === undefined" @click="step(-1)">
									{{ t('wardrobe', 'Move up') }}
								</NcButton>
								<NcButton type="button" :disabled="task.busy.value || neighbour(1) === undefined" @click="step(1)">
									{{ t('wardrobe', 'Move down') }}
								</NcButton>
							</template>
						</div>
						<div class="wdr-row">
							<div class="wdr-field">
								<label for="wdr-category-layer">{{ t('wardrobe', 'Usual layer') }}</label>
								<select id="wdr-category-layer" v-model="form.default_layer">
									<option :value="null">
										{{ t('wardrobe', 'None') }}
									</option>
									<option v-for="layer in layers" :key="layer.id" :value="layer.id">
										{{ layer.name }}
									</option>
								</select>
							</div>
							<div class="wdr-field">
								<label for="wdr-category-zone">{{ t('wardrobe', 'Where it is worn') }}</label>
								<select id="wdr-category-zone" v-model="form.body_zone">
									<option :value="null">
										{{ t('wardrobe', 'Not said') }}
									</option>
									<option v-for="zone in BODY_ZONES" :key="zone" :value="zone">
										{{ names.zone[zone] }}
									</option>
								</select>
							</div>
							<div class="wdr-field">
								<label for="wdr-category-care">{{ t('wardrobe', 'Wears before care is due') }}</label>
								<input
									id="wdr-category-care"
									v-model="form.wears_before_care"
									type="number"
									min="1"
									step="1"
									:aria-invalid="errors.wears_before_care !== undefined">
								<span v-if="errors.wears_before_care" class="wdr-error">{{ errors.wears_before_care }}</span>
							</div>
							<div class="wdr-field">
								<label for="wdr-category-icon">{{ t('wardrobe', 'Icon (its name)') }}</label>
								<input
									id="wdr-category-icon"
									v-model.trim="form.icon"
									type="text"
									:aria-invalid="errors.icon !== undefined">
								<span v-if="errors.icon" class="wdr-error">{{ errors.icon }}</span>
							</div>
						</div>
						<div v-if="editable" class="wdr-row">
							<NcButton type="submit" variant="primary" :disabled="task.busy.value">
								{{ t('wardrobe', 'Save category') }}
							</NcButton>
							<DeleteButton
								v-if="chosen !== ''"
								:key="chosen ?? ''"
								:label="t('wardrobe', 'Delete category')"
								:text="t('wardrobe', 'Delete category')"
								:disabled="task.busy.value"
								@confirm="remove" />
						</div>
					</fieldset>
				</form>

				<section v-if="chosen" :aria-label="t('wardrobe', 'Attributes')">
					<h3>{{ t('wardrobe', 'What its items are described with') }}</h3>
					<p v-if="inherited.length > 0" class="wdr-hint">
						{{ t('wardrobe', 'From the categories above: {labels}', { labels: inherited.map((attribute) => attribute.label).join(', ') }) }}
					</p>
					<ul class="wdr-list">
						<li v-for="attribute in drafts" :key="attribute.id">
							<AttributeForm
								:attribute
								:editable
								:busy="task.busy.value"
								:errors="tried === attribute.id ? task.fields.value : {}"
								@save="saveAttribute($event, false)"
								@remove="removeAttribute(attribute)" />
						</li>
					</ul>
					<template v-if="editable">
						<h3>{{ t('wardrobe', 'A new attribute') }}</h3>
						<AttributeForm
							:attribute="fresh"
							:editable
							:busy="task.busy.value"
							:errors="tried === 'new' ? task.fields.value : {}"
							create
							@save="saveAttribute($event, true)" />
					</template>
				</section>
			</div>
		</div>
	</div>
</template>

<script setup lang="ts">
import type { Attribute, Category } from '../api/types.ts'
import type { Where } from '../order.ts'

import { t } from '@nextcloud/l10n'
import { computed, nextTick, reactive, ref, watch } from 'vue'
import NcButton from '@nextcloud/vue/components/NcButton'
import AttributeForm from '../components/AttributeForm.vue'
import DeleteButton from '../components/DeleteButton.vue'
import { BODY_ZONES } from '../api/types.ts'
import { arrange } from '../order.ts'
import { tree, useStore } from '../store.ts'
import { useTask } from '../task.ts'
import { labels } from '../text.ts'
import { newId } from '../uuid.ts'

const store = useStore()
const task = useTask()
const names = labels() as { zone: Record<string, string> }

/** The id of the category in the form; '' for a new one, null for none. */
const chosen = ref<string | null>(null)
const done = ref('')
const form = reactive({
	name: '',
	parent: null as string | null,
	default_layer: null as string | null,
	body_zone: null as Category['body_zone'],
	wears_before_care: '' as number | string,
	icon: '',
})
/** The version of the category that is in the form. */
const version = ref<string | null>(null)
/** The category that is dragged, and where it would go. */
const dragged = ref<string | null>(null)
const over = ref<{ id: string, where: Where } | null>(null)
const drafts = ref<Attribute[]>([])
const fresh = ref(blank())

const wardrobe = computed(() => store.own?.id ?? '')
const editable = computed(() => store.canEdit(wardrobe.value))
const entries = computed(() => tree(store.categories.filter((category) => category.wardrobe === wardrobe.value), (a, b) => a.position - b.position))
const layers = computed(() => store.layers.filter((layer) => layer.wardrobe === wardrobe.value).sort((a, b) => a.position - b.position))
const existing = computed(() => store.category(wardrobe.value, chosen.value))
const inherited = computed(() => store.attributesFor(wardrobe.value, chosen.value).filter((attribute) => attribute.category !== chosen.value))
/** What was last sent: '' for the category, 'new' or the id of an attribute. */
const tried = ref('')
const errors = computed(() => (tried.value === '' ? task.fields.value : {} as Record<string, string>))
const heading = ref<HTMLElement | null>(null)

/**
 * An attribute that is not made yet.
 */
function blank(): Attribute {
	return { id: '', wardrobe: '', category: '', key: '', label: '', type: 'text', options: null, unit: null, position: 0, created_at: '', updated_at: '', etag: '' }
}

/**
 * Shows the own attributes of the chosen category, as they are stored.
 */
function reset(): void {
	drafts.value = store.attributes
		.filter((attribute) => attribute.wardrobe === wardrobe.value && attribute.category === chosen.value)
		.sort((a, b) => a.position - b.position)
		.map((attribute) => ({ ...attribute, options: attribute.options?.map((option) => ({ ...option })) ?? null }))
}

/**
 * Puts a category into the form.
 *
 * @param id the category, or '' for a new one
 */
function choose(id: string): void {
	chosen.value = id
	const category = store.category(wardrobe.value, id)
	Object.assign(form, {
		name: category?.name ?? '',
		parent: category?.parent ?? null,
		default_layer: category?.default_layer ?? null,
		body_zone: category?.body_zone ?? null,
		wears_before_care: category?.wears_before_care ?? '',
		icon: category?.icon ?? '',
	})
	version.value = category?.etag ?? null
	fresh.value = blank()
	task.error.value = ''
	task.fields.value = {}
	done.value = ''
	reset()
}

/**
 * Shows a category the user asked for, and goes there: the tree is long,
 * and the form may be out of sight.
 *
 * @param id the category, or '' for a new one
 */
async function open(id: string): Promise<void> {
	choose(id)
	await nextTick()
	heading.value?.focus()
}

/**
 * Runs a change, then reads the lists again. If it fails, what was typed
 * stays, and with it the version it was typed for: trying again must not
 * overwrite what someone else did in the meantime.
 *
 * @param work the change
 * @param said what to say when it worked
 */
async function change(work: () => Promise<void>, said: string): Promise<boolean> {
	done.value = ''
	if (!await task.run(work) || !await task.run(() => store.load())) {
		return false
	}
	done.value = said
	reset()
	return true
}

/**
 * Writes the category of the form.
 */
async function save(): Promise<void> {
	tried.value = ''
	const id = chosen.value === '' || chosen.value === null ? newId() : chosen.value
	const ok = await change(() => store.api.put(`/categories/${id}`, {
		wardrobe: wardrobe.value,
		name: form.name,
		parent: form.parent,
		default_layer: form.default_layer,
		body_zone: form.body_zone,
		wears_before_care: form.wears_before_care === '' ? null : Number(form.wears_before_care),
		icon: form.icon === '' ? null : form.icon,
	}, version.value), t('wardrobe', 'Saved.'))
	if (ok) {
		choose(id)
		done.value = t('wardrobe', 'Saved.')
	}
}

/**
 * Puts a category somewhere else in the tree.
 *
 * @param moved the category
 * @param target the category it is put next to, or into
 * @param where on which side
 */
async function move(moved: string, target: string, where: Where): Promise<void> {
	const own = store.categories.filter((category) => category.wardrobe === wardrobe.value)
	const changed = arrange(own, moved, target, where)
	if (changed === null || changed.length === 0) {
		return
	}
	tried.value = ''
	const inForm = own.find((category) => category.id === chosen.value)
	const current = inForm?.etag === version.value
	const parent = inForm?.parent
	await change(async () => {
		for (const category of changed) {
			await store.api.put(`/categories/${category.id}`, category, category.etag)
		}
	}, t('wardrobe', 'Moved.'))
	if (task.error.value !== '') {
		// Some may be written: what is shown is what is there. What failed
		// is still said.
		const failure = task.error.value
		await task.run(() => store.load())
		task.error.value = failure
	}
	// The form of a category that was moved stays as it is, but for
	// where the category is now.
	const now = existing.value
	if (current && now !== undefined) {
		version.value = now.etag
		if (form.parent === parent) {
			form.parent = now.parent
		}
	}
}

/**
 * The category before or after the one in the form, below the same one.
 *
 * @param by -1 for before, 1 for after
 */
function neighbour(by: -1 | 1): Category | undefined {
	const siblings = entries.value.map((entry) => entry.entity).filter((category) => category.parent === existing.value?.parent)
	return siblings[siblings.findIndex((category) => category.id === chosen.value) + by]
}

/**
 * Moves the category in the form one place: what dragging does, for who
 * uses a keyboard or a finger.
 *
 * @param by -1 for up, 1 for down
 */
async function step(by: -1 | 1): Promise<void> {
	const next = neighbour(by)
	if (next !== undefined && chosen.value !== null) {
		await move(chosen.value, next.id, by === -1 ? 'before' : 'after')
	}
}

/**
 * @param event the start of a drag
 * @param id the category that is taken
 */
function dragStart(event: DragEvent, id: string): void {
	dragged.value = id
	event.dataTransfer?.setData('text/plain', id)
	if (event.dataTransfer) {
		event.dataTransfer.effectAllowed = 'move'
	}
}

/**
 * Over the upper part of a category it goes before it, over the lower
 * one after it, and in the middle into it.
 *
 * @param event the drag
 * @param id the category that is under it
 */
function dragOver(event: DragEvent, id: string): void {
	if (dragged.value === null) {
		return
	}
	const box = (event.currentTarget as HTMLElement).getBoundingClientRect()
	const part = box.height === 0 ? 0.5 : (event.clientY - box.top) / box.height
	const where: Where = part < 0.3 ? 'before' : (part > 0.7 ? 'after' : 'inside')
	if (arrange(store.categories.filter((category) => category.wardrobe === wardrobe.value), dragged.value, id, where) === null) {
		over.value = null
		return
	}
	event.preventDefault()
	over.value = { id, where }
}

/**
 * The end of a drag, wherever it was.
 */
function dragEnd(): void {
	dragged.value = null
	over.value = null
}

/**
 * Puts what is dragged where it is.
 */
async function drop(): Promise<void> {
	const [id, to] = [dragged.value, over.value]
	dragEnd()
	if (id !== null && to !== null && !task.busy.value) {
		await move(id, to.id, to.where)
	}
}

/**
 * Deletes the category of the form.
 */
async function remove(): Promise<void> {
	const category = existing.value
	tried.value = ''
	if (category !== undefined && await change(() => store.api.remove(`/categories/${category.id}`, category), t('wardrobe', 'Deleted.'))) {
		chosen.value = null
	}
}

/**
 * @param attribute the definition as it is in its form
 * @param create whether it is a new one
 */
async function saveAttribute(attribute: Attribute, create: boolean): Promise<void> {
	const choice = attribute.type === 'choice' || attribute.type === 'choices'
	const id = create ? newId() : attribute.id
	tried.value = create ? 'new' : attribute.id
	const ok = await change(() => store.api.put(`/attributes/${id}`, {
		wardrobe: wardrobe.value,
		category: chosen.value,
		key: attribute.key,
		label: attribute.label,
		type: attribute.type,
		options: choice ? (attribute.options ?? []).filter((option) => option.value !== '') : null,
		unit: (attribute.type === 'measurement' || attribute.type === 'number') && attribute.unit !== '' ? attribute.unit : null,
		position: create ? undefined : attribute.position,
	}, create ? null : attribute.etag), t('wardrobe', 'Saved.'))
	if (ok && create) {
		fresh.value = blank()
	}
}

/**
 * @param attribute the definition to delete
 */
async function removeAttribute(attribute: Attribute): Promise<void> {
	tried.value = attribute.id
	await change(() => store.api.remove(`/attributes/${attribute.id}`, attribute), t('wardrobe', 'Deleted.'))
}

watch(wardrobe, () => {
	chosen.value = null
})
</script>

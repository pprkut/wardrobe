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
				<ul class="wdr-list wdr-tree" :aria-label="t('wardrobe', 'Categories')">
					<li
						v-for="entry in entries"
						:key="entry.entity.id"
						class="wdr-tree__entry"
						:class="[
							over?.row === entry.entity.id ? `wdr-tree__entry--${over.side}` : '',
							{ 'wdr-tree__entry--movable': editable, 'wdr-tree__entry--dragged': dragged === entry.entity.id },
						]"
						:data-category="entry.entity.id"
						:style="{
							paddingInlineStart: `${entry.depth * INDENT}px`,
							'--wdr-line-start': over?.row === entry.entity.id ? `${over.depth * INDENT}px` : undefined,
						}"
						@pointerdown="take($event, entry.entity.id)"
						@keydown.alt.up.prevent="step($event, entry.entity.id, -1)"
						@keydown.alt.down.prevent="step($event, entry.entity.id, 1)">
						<span v-if="editable" class="wdr-tree__handle" aria-hidden="true">⠿</span>
						<NcButton
							:variant="chosen === entry.entity.id ? 'primary' : 'tertiary'"
							:aria-pressed="chosen === entry.entity.id"
							:aria-label="entry.path.join(' › ')"
							:aria-keyshortcuts="editable ? SHORTCUTS : undefined"
							@click="open(entry.entity.id)">
							{{ entry.entity.name }}
						</NcButton>
					</li>
				</ul>
				<p v-if="editable" class="wdr-hint">
					{{ t('wardrobe', 'Drag a category to put it elsewhere. At the end of a branch, further left is further out. On the keyboard, Alt with the arrow up or down moves it.') }}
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
						</div>
						<div class="wdr-row">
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
								<label for="wdr-category-care">{{ t('wardrobe', 'Usual wears before care') }}</label>
								<input
									id="wdr-category-care"
									v-model="form.wears_before_care"
									type="number"
									min="1"
									step="1"
									aria-describedby="wdr-category-care-hint"
									:aria-invalid="errors.wears_before_care !== undefined">
								<span id="wdr-category-care-hint" class="wdr-hint">{{ t('wardrobe', 'For its items without a number of their own.') }}</span>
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
					<ul class="wdr-list wdr-tree">
						<li
							v-for="attribute in drafts"
							:key="attribute.id"
							class="wdr-tree__entry"
							:class="[
								overAttribute?.row === attribute.id ? `wdr-tree__entry--${overAttribute.side}` : '',
								{ 'wdr-tree__entry--dragged': draggedAttribute === attribute.id },
							]"
							:data-attribute="attribute.id"
							@pointerdown="takeAttribute($event, attribute.id)">
							<button
								v-if="editable && drafts.length > 1"
								type="button"
								class="wdr-tree__handle"
								:aria-label="t('wardrobe', 'Move {name}', { name: attribute.label })"
								:title="t('wardrobe', 'Drag, or press Alt with the arrow up or down')"
								:aria-keyshortcuts="SHORTCUTS"
								@keydown.alt.up.prevent="stepAttribute($event, attribute.id, -1)"
								@keydown.alt.down.prevent="stepAttribute($event, attribute.id, 1)">
								⠿
							</button>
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
import { useDrag } from '../drag.ts'
import { useMoves } from '../moves.ts'
import { arrange, landing } from '../order.ts'
import { tree, useStore } from '../store.ts'
import { useTask } from '../task.ts'
import { labels } from '../text.ts'
import { newId } from '../uuid.ts'

/** How much further in a category is than the one above it, in pixels. */
const INDENT = 24
/** What moves an entry by one, for who doesn't drag. */
const SHORTCUTS = 'Alt+ArrowUp Alt+ArrowDown'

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
const drafts = ref<Attribute[]>([])
const fresh = ref(blank())

const wardrobe = computed(() => store.own?.id ?? '')
const editable = computed(() => store.canEdit(wardrobe.value))
const entries = computed(() => tree(store.categories.filter((category) => category.wardrobe === wardrobe.value), (a, b) => a.position - b.position))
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
		// Not shown: which layer an outfit starts with for its items. A new
		// category takes that of the one above it.
		default_layer: chosen.value === '' ? store.category(wardrobe.value, form.parent)?.default_layer ?? null : form.default_layer,
		body_zone: form.body_zone,
		wears_before_care: form.wears_before_care === '' ? null : Number(form.wears_before_care),
		icon: form.icon === '' ? null : form.icon,
	}, version.value), t('wardrobe', 'Saved.'))
	if (ok) {
		choose(id)
		done.value = t('wardrobe', 'Saved.')
	}
}

/** The categories, and the one in the form with them. */
const { move } = useMoves<Category>(store, task, {
	path: 'categories',
	find: (id) => store.category(wardrobe.value, id),
	placed(category, was) {
		if (category.id === chosen.value && form.parent === was.parent) {
			form.parent = category.parent
		}
	},
	written(category, was) {
		// The own move is no change of someone else.
		if (category.id === chosen.value && version.value === was) {
			version.value = category.etag
		}
	},
	ended: say,
})
const { dragged, over, take } = useDrag({
	name: 'category',
	allowed: () => editable.value,
	land: (id, target, part, side) => landing(entries.value, id, target, part, Math.floor(side / INDENT)),
	move: (id, to) => move(arrange(entries.value.map((entry) => entry.entity), id, to.id, to.where) ?? []),
})

/** The own attributes of the category in the form, and their forms. */
const { move: moveAttributes } = useMoves<Attribute>(store, task, {
	path: 'attributes',
	find: (id) => store.attributes.find((attribute) => attribute.id === id),
	placed(attribute) {
		const draft = drafts.value.find((candidate) => candidate.id === attribute.id)
		if (draft !== undefined) {
			draft.position = attribute.position
			drafts.value.sort((a, b) => a.position - b.position)
		}
	},
	written(attribute, was) {
		const draft = drafts.value.find((candidate) => candidate.id === attribute.id)
		if (draft?.etag === was) {
			draft.etag = attribute.etag
		}
	},
	ended: say,
})
/** The own attributes as a tree without branches, in their order. */
const flat = computed(() => drafts.value.map((attribute) => ({ entity: { id: attribute.id, parent: null, position: attribute.position }, depth: 0 })))
const { dragged: draggedAttribute, over: overAttribute, take: takeAttribute } = useDrag({
	name: 'attribute',
	byHandle: true,
	allowed: () => editable.value,
	// Nothing goes into an attribute, only before or after it.
	land: (id, target, part) => landing(flat.value, id, target, part < 0.5 ? 0 : 1, 0),
	move: (id, to) => placeAttribute(id, to.id, to.where),
})

/**
 * Says how a move ended; what failed is said already.
 *
 * @param ok whether it is written
 */
function say(ok: boolean): void {
	done.value = ok ? t('wardrobe', 'Moved.') : ''
}

/**
 * Puts an attribute next to another one.
 *
 * @param id the attribute
 * @param target the other one
 * @param where on which side of it
 */
function placeAttribute(id: string, target: string, where: Where): void {
	moveAttributes((arrange(flat.value.map((row) => row.entity), id, target, where) ?? []).map(({ id, position }) => ({ id, position })))
}

/**
 * Moves a category one place among those next to it: what dragging does,
 * on the keyboard.
 *
 * @param event the key, on the category
 * @param id the category
 * @param by -1 for up, 1 for down
 */
async function step(event: Event, id: string, by: -1 | 1): Promise<void> {
	const all = entries.value.map((entry) => entry.entity)
	const siblings = all.filter((category) => category.parent === store.category(wardrobe.value, id)?.parent)
	const next = siblings[siblings.findIndex((category) => category.id === id) + by]
	if (editable.value && next !== undefined) {
		move(arrange(all, id, next.id, by === -1 ? 'before' : 'after') ?? [])
		await keepFocus(event)
	}
}

/**
 * The same for an attribute.
 *
 * @param event the key, on the handle
 * @param id the attribute
 * @param by -1 for up, 1 for down
 */
async function stepAttribute(event: Event, id: string, by: -1 | 1): Promise<void> {
	const next = drafts.value[drafts.value.findIndex((attribute) => attribute.id === id) + by]
	if (next !== undefined) {
		placeAttribute(id, next.id, by === -1 ? 'before' : 'after')
		await keepFocus(event)
	}
}

/**
 * Something that moves in the page loses the focus; the next key is for
 * it, too.
 *
 * @param event the key that moved it
 */
async function keepFocus(event: Event): Promise<void> {
	const target = event.target as HTMLElement
	await nextTick()
	target.focus()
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
	// Its place and version are those of the list: it may have been moved
	// since its form was filled.
	const { position, etag } = drafts.value.find((draft) => draft.id === id) ?? attribute
	const ok = await change(() => store.api.put(`/attributes/${id}`, {
		wardrobe: wardrobe.value,
		category: chosen.value,
		key: attribute.key,
		label: attribute.label,
		type: attribute.type,
		options: choice ? (attribute.options ?? []).filter((option) => option.value !== '') : null,
		unit: (attribute.type === 'measurement' || attribute.type === 'number') && attribute.unit !== '' ? attribute.unit : null,
		position: create ? undefined : position,
	}, create ? null : etag), t('wardrobe', 'Saved.'))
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

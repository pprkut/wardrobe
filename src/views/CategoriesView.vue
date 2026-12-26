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
						@pointerdown="take($event, entry.entity.id)">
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
					{{ t('wardrobe', 'Drag a category to put it elsewhere. At the end of a branch, further left is further out.') }}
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
								<NcButton type="button" :disabled="(task.busy.value && !writing) || neighbour(-1) === undefined" @click="step(-1)">
									{{ t('wardrobe', 'Move up') }}
								</NcButton>
								<NcButton type="button" :disabled="(task.busy.value && !writing) || neighbour(1) === undefined" @click="step(1)">
									{{ t('wardrobe', 'Move down') }}
								</NcButton>
							</template>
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
import type { Landing, Where } from '../order.ts'

import { t } from '@nextcloud/l10n'
import { computed, nextTick, onBeforeUnmount, reactive, ref, watch } from 'vue'
import NcButton from '@nextcloud/vue/components/NcButton'
import AttributeForm from '../components/AttributeForm.vue'
import DeleteButton from '../components/DeleteButton.vue'
import { BODY_ZONES } from '../api/types.ts'
import { arrange, landing } from '../order.ts'
import { tree, useStore } from '../store.ts'
import { useTask } from '../task.ts'
import { labels } from '../text.ts'
import { newId } from '../uuid.ts'

/** How much further in a category is than the one above it, in pixels. */
const INDENT = 24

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
const over = ref<Landing | null>(null)
/** Where the pointer was put on a category, before it is a drag. */
let taken: { id: string, x: number, y: number } | null = null
/** Categories that were moved here and are not written yet. */
const moved = new Set<string>()
/** Where the server has the categories that are being moved. */
const stored = new Map<string, Pick<Category, 'parent' | 'position'>>()
const writing = ref(false)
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

/**
 * Puts a category somewhere else in the tree: here at once, and on the
 * server after that.
 *
 * @param id the category
 * @param target the category it is put next to, or into
 * @param where on which side
 */
function move(id: string, target: string, where: Where): void {
	if (task.busy.value && !writing.value) {
		// Something else is being written, and the lists are read after it.
		return
	}
	const own = store.categories.filter((category) => category.wardrobe === wardrobe.value)
	for (const { id: other, parent, position } of arrange(own, id, target, where) ?? []) {
		const category = store.category(wardrobe.value, other)!
		if (!stored.has(other)) {
			stored.set(other, { parent: category.parent, position: category.position })
		}
		if (other === chosen.value && form.parent === category.parent) {
			form.parent = parent
		}
		Object.assign(category, { parent, position })
		moved.add(other)
	}
	if (moved.size > 0 && !writing.value) {
		void write()
	}
}

/**
 * Writes the categories that were moved, one after the other, and what
 * is moved in the meantime too.
 */
async function write(): Promise<void> {
	writing.value = true
	tried.value = ''
	done.value = ''
	const ok = await task.run(async () => {
		for (let [id] = moved; id !== undefined; [id] = moved) {
			moved.delete(id)
			const category = store.category(wardrobe.value, id)
			if (category === undefined) {
				continue
			}
			const inForm = id === chosen.value && category.etag === version.value
			const { parent, position } = category
			const written = await store.api.put<Category>(`/categories/${id}`, { ...category }, category.etag)
			category.etag = written.etag
			stored.set(id, { parent, position })
			if (inForm && id === chosen.value) {
				// The own move is no change of someone else.
				version.value = written.etag
			}
		}
	})
	if (ok) {
		done.value = t('wardrobe', 'Moved.')
	} else {
		// Back to what the server has, as far as is known here, and then
		// as it says. What failed is still said.
		const failure = task.error.value
		moved.clear()
		for (const [id, place] of stored) {
			const category = store.category(wardrobe.value, id)
			if (category !== undefined) {
				if (id === chosen.value && form.parent === category.parent) {
					form.parent = place.parent
				}
				Object.assign(category, place)
			}
		}
		await task.run(() => store.load())
		task.error.value = failure
	}
	stored.clear()
	writing.value = false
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
function step(by: -1 | 1): void {
	const next = neighbour(by)
	if (next !== undefined && chosen.value !== null) {
		move(chosen.value, next.id, by === -1 ? 'before' : 'after')
	}
}

/**
 * The pointer goes down on a category. It is a drag once it moves; until
 * then it may be a press of the button. With a finger only the handle
 * drags, as the rest scrolls the page.
 *
 * Pointer events, not the browser's drag and drop: that knows no touch,
 * and Firefox doesn't start it on a button.
 *
 * @param event where it goes down
 * @param id the category
 */
function take(event: PointerEvent, id: string): void {
	const handle = (event.target as HTMLElement).closest('.wdr-tree__handle') !== null
	if (!editable.value || event.button > 0 || (event.pointerType === 'touch' && !handle)) {
		return
	}
	letGo()
	taken = { id, x: event.clientX, y: event.clientY }
	window.addEventListener('pointermove', drag)
	window.addEventListener('pointerup', drop)
	window.addEventListener('pointercancel', letGo)
	window.addEventListener('keydown', escape)
}

/**
 * Marks where it goes: next to the category under the pointer, or into it.
 *
 * @param event where the pointer is
 */
function drag(event: PointerEvent): void {
	if (taken === null || (dragged.value === null && Math.hypot(event.clientX - taken.x, event.clientY - taken.y) < 5)) {
		return
	}
	dragged.value = taken.id
	const entry = document.elementFromPoint(event.clientX, event.clientY)?.closest<HTMLElement>('[data-category]')
	const id = entry?.dataset.category
	if (!entry || id === undefined) {
		over.value = null
		return
	}
	const box = entry.getBoundingClientRect()
	const part = (event.clientY - box.top) / box.height
	const side = getComputedStyle(entry).direction === 'rtl' ? box.right - event.clientX : event.clientX - box.left
	over.value = landing(entries.value, taken.id, id, part, Math.floor(side / INDENT))
	// The tree may be longer than the window.
	entry.previousElementSibling?.scrollIntoView({ block: 'nearest' })
	entry.nextElementSibling?.scrollIntoView({ block: 'nearest' })
}

/**
 * Puts what is dragged where it is.
 */
function drop(): void {
	const [id, to] = [dragged.value, over.value]
	letGo()
	if (id === null) {
		return
	}
	// The end of a drag is no press of the button under it.
	const swallow = (event: Event) => {
		event.stopPropagation()
		event.preventDefault()
	}
	window.addEventListener('click', swallow, { capture: true, once: true })
	setTimeout(() => window.removeEventListener('click', swallow, { capture: true }))
	if (to !== null) {
		move(id, to.id, to.where)
	}
}

/**
 * Ends a drag without moving anything.
 */
function letGo(): void {
	taken = null
	dragged.value = null
	over.value = null
	window.removeEventListener('pointermove', drag)
	window.removeEventListener('pointerup', drop)
	window.removeEventListener('pointercancel', letGo)
	window.removeEventListener('keydown', escape)
}

/**
 * @param event a key that is pressed during a drag
 */
function escape(event: KeyboardEvent): void {
	if (event.key === 'Escape') {
		letGo()
	}
}

onBeforeUnmount(letGo)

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

<!--
SPDX-FileCopyrightText: Copyright 2026  Heinz Wiesinger, Amsterdam, The Netherlands
SPDX-License-Identifier: AGPL-3.0-or-later
-->

<template>
	<div class="wdr-page">
		<h2>{{ id === undefined ? t('wardrobe', 'New outfit') : t('wardrobe', 'Edit outfit') }}</h2>
		<p v-if="!ready" role="status" :class="{ 'wdr-error': task.error.value !== '' }">
			{{ task.error.value !== '' ? task.error.value : t('wardrobe', 'Loading …') }}
		</p>
		<form v-else class="wdr-outfit-edit" @submit.prevent="save">
			<div class="wdr-form">
				<div class="wdr-field">
					<label for="wdr-outfit-name">{{ t('wardrobe', 'Name') }}</label>
					<input
						id="wdr-outfit-name"
						v-model="form.name"
						required
						maxlength="255"
						:aria-invalid="errors.name !== undefined">
					<span v-if="errors.name" class="wdr-error">{{ errors.name }}</span>
				</div>
				<div class="wdr-field">
					<label for="wdr-outfit-tags">{{ t('wardrobe', 'Tags, separated by commas') }}</label>
					<input id="wdr-outfit-tags" v-model="form.tags" :aria-invalid="errors.tags !== undefined">
					<span v-if="errors.tags" class="wdr-error">{{ errors.tags }}</span>
				</div>
				<div class="wdr-field">
					<label for="wdr-outfit-note">{{ t('wardrobe', 'Note') }}</label>
					<textarea id="wdr-outfit-note" v-model="form.note" rows="3" />
				</div>
				<div class="wdr-field">
					<label class="wdr-check">
						<input v-model="form.listed" type="checkbox">
						{{ t('wardrobe', 'Show in the list of outfits (otherwise it is a building block for other outfits)') }}
					</label>
				</div>

				<fieldset class="wdr-group">
					<legend>{{ t('wardrobe', 'Add to it') }}</legend>
					<div class="wdr-row">
						<div class="wdr-field">
							<label for="wdr-outfit-add-item">{{ t('wardrobe', 'Item to add') }}</label>
							<select id="wdr-outfit-add-item" v-model="adding.item">
								<option value="">
									{{ t('wardrobe', 'Choose …') }}
								</option>
								<option v-for="item in freeItems" :key="`${item.wardrobe}/${item.id}`" :value="`${item.wardrobe}/${item.id}`">
									{{ itemLabel(item) }}
								</option>
							</select>
						</div>
						<NcButton :disabled="adding.item === ''" @click="addItem">
							{{ t('wardrobe', 'Add item') }}
						</NcButton>
					</div>
					<div class="wdr-row">
						<div class="wdr-field">
							<label for="wdr-outfit-add-combo">{{ t('wardrobe', 'Combo to add') }}</label>
							<select id="wdr-outfit-add-combo" v-model="adding.combo">
								<option value="">
									{{ t('wardrobe', 'Choose …') }}
								</option>
								<option v-for="combo in freeCombos" :key="`${combo.wardrobe}/${combo.id}`" :value="`${combo.wardrobe}/${combo.id}`">
									{{ combo.name }}
								</option>
							</select>
						</div>
						<NcButton :disabled="adding.combo === ''" @click="addCombo">
							{{ t('wardrobe', 'Add combo') }}
						</NcButton>
					</div>
					<div class="wdr-row">
						<div class="wdr-field">
							<label for="wdr-outfit-add-slot">{{ t('wardrobe', 'Category of an open slot') }}</label>
							<select id="wdr-outfit-add-slot" v-model="adding.slot">
								<option value="">
									{{ t('wardrobe', 'Choose …') }}
								</option>
								<option v-for="entry in categories" :key="entry.entity.id" :value="entry.entity.id">
									{{ entry.path.join(' › ') }}
								</option>
							</select>
						</div>
						<NcButton :disabled="adding.slot === ''" @click="addSlot">
							{{ t('wardrobe', 'Add slot') }}
						</NcButton>
					</div>
				</fieldset>
			</div>

			<fieldset class="wdr-group wdr-outfit-edit__pieces">
				<legend>{{ t('wardrobe', 'What it is made of') }}</legend>
				<p v-if="all.pieces.length === 0" class="wdr-hint">
					{{ t('wardrobe', 'Nothing yet. Add items, other combos, or a slot that is filled when the outfit is worn.') }}
				</p>
				<p v-else class="wdr-hint">
					{{ t('wardrobe', 'From the body outwards. Drag a piece into another layer, or between two layers to make a new one. On the keyboard, Alt with the arrow up or down moves it.') }}
				</p>
				<span v-if="errors.members" class="wdr-error">{{ errors.members }}</span>
				<div v-if="all.pieces.length > 0" class="wdr-levels">
					<template v-for="(group, index) in groups" :key="group.key">
						<div v-if="group.gap !== null" v-bind="gap(group.gap)">
							{{ dragged === null ? '' : t('wardrobe', 'A new layer') }}
						</div>
						<section v-if="group.name !== null" :aria-label="group.name">
							<strong
								class="wdr-levels__head"
								:class="{ 'wdr-tree__entry--inside': over?.row === group.key }"
								:data-piece="group.key">{{ group.name }}</strong>
							<ol :aria-label="group.name">
								<li
									v-for="{ member } in group.pieces"
									:key="member.id"
									class="wdr-tree__entry wdr-tree__entry--movable"
									:class="[
										over?.row === member.id ? `wdr-tree__entry--${over.side}` : '',
										{ 'wdr-tree__entry--dragged': dragged === member.id },
									]"
									:data-piece="member.id"
									@pointerdown="take($event, member.id)">
									<button
										type="button"
										class="wdr-tree__handle"
										:aria-label="t('wardrobe', 'Move {name}', { name: nameOf(member) })"
										:title="t('wardrobe', 'Drag, or press Alt with the arrow up or down')"
										aria-keyshortcuts="Alt+ArrowUp Alt+ArrowDown"
										@keydown.alt.up.prevent="moveBy(member.id, -1)"
										@keydown.alt.down.prevent="moveBy(member.id, 1)">
										⠿
									</button>
									<span class="wdr-levels__name">
										{{ nameOf(member) }}
										<span v-if="stateOf(member) === 'retired'" class="wdr-badge">{{ t('wardrobe', 'Retired') }}</span>
									</span>
									<NcButton
										v-if="member.placement !== null"
										variant="tertiary"
										:aria-label="t('wardrobe', 'Arrange {name} automatically', { name: nameOf(member) })"
										@click="member.placement = null">
										{{ t('wardrobe', 'Arrange automatically') }}
									</NcButton>
									<NcButton variant="tertiary" :aria-label="t('wardrobe', 'Take {name} out', { name: nameOf(member) })" @click="takeOut(all, member.id)">
										{{ t('wardrobe', 'Take out') }}
									</NcButton>
								</li>
							</ol>
							<p v-if="group.key === `group:${BLOCKS}` && index > 0" class="wdr-hint">
								{{ t('wardrobe', 'Drag one into a layer to wear all of it there.') }}
							</p>
						</section>
					</template>
				</div>
				<p class="wdr-hidden" role="status" aria-live="polite">
					{{ said }}
				</p>
			</fieldset>

			<div class="wdr-outfit-edit__end">
				<p role="status" aria-live="polite" :class="{ 'wdr-error': task.error.value !== '' }">
					{{ task.error.value }}
				</p>
				<div class="wdr-row">
					<NcButton type="submit" variant="primary" :disabled="task.busy.value">
						{{ t('wardrobe', 'Save') }}
					</NcButton>
					<NcButton :to="id === undefined ? { name: 'outfits' } : { name: 'outfit', params: { wardrobe, id } }">
						{{ t('wardrobe', 'Cancel') }}
					</NcButton>
				</div>
			</div>
		</form>
	</div>
</template>

<script setup lang="ts">
import type { Combo, ComboMember, FlatCombo, Item, Layer } from '../api/types.ts'
import type { Landing } from '../order.ts'
import type { Arrangement, Piece, Usual } from '../outfit/layers.ts'

import { computed, nextTick, onMounted, reactive, ref } from 'vue'
import { useRouter } from 'vue-router'
import NcButton from '@nextcloud/vue/components/NcButton'
import { useDrag } from '../drag.ts'
import { t } from '../l10n.ts'
import { add, BLOCKS, fits, LOOSE, piecesIn, plan, put, putNew, refresh, splits, step, take as takeOut } from '../outfit/layers.ts'
import { tree, useStore } from '../store.ts'
import { useTask } from '../task.ts'
import { itemName } from '../text.ts'
import { newId } from '../uuid.ts'

/** What is shown of the arrangement: a layer, or what is in none. */
interface Group {
	/** What a drag finds it by. */
	key: string
	/** Null for the place after the last layer, which is only a gap. */
	name: string | null
	pieces: Piece[]
	/** How many layers are further in than the new one made before it. */
	gap: number | null
}

const props = defineProps<{ wardrobe?: string, id?: string }>()

const store = useStore()
const router = useRouter()
const task = useTask()
const ready = ref(false)
const etag = ref<string | null>(null)
const items = ref<Item[]>([])
const combos = ref<Combo[]>([])
const form = reactive({ name: '', tags: '', note: '', listed: true })
const all = reactive<Arrangement>({ levels: [], pieces: [] })
const adding = reactive({ item: '', combo: '', slot: '' })
/** Where a piece went, for who can't see it. */
const said = ref('')

const errors = computed(() => task.fields.value)
/** The wardrobe the combo is in, or is made in. */
const home = computed(() => props.wardrobe ?? store.own?.id ?? '')
const layers = computed(() => store.layers.filter((layer) => layer.wardrobe === home.value))
/** The layers that things go to by themselves. */
const used = computed(() => new Set(store.categories.flatMap((category) => category.default_layer ?? [])))
const categories = computed(() => tree(store.categories.filter((category) => category.wardrobe === home.value), (a, b) => a.position - b.position))
const members = computed(() => all.pieces.map((piece) => piece.member))
const freeItems = computed(() => items.value.filter((item) => !members.value.some((member) => member.item === item.id)))
const freeCombos = computed(() => combos.value.filter((combo) => combo.id !== props.id && !members.value.some((member) => member.combo === combo.id)))
const groups = computed((): Group[] => {
	const outside = (place: string, name: string): Group[] => {
		const pieces = piecesIn(all, place)
		return pieces.length === 0 ? [] : [{ key: `group:${place}`, name, pieces, gap: null }]
	}
	return [
		...all.levels.map((level, index) => ({
			key: `group:${level.key}`,
			name: levelName(index),
			pieces: piecesIn(all, level.key),
			gap: index,
		})),
		{ key: 'end', name: null, pieces: [], gap: all.levels.length },
		...outside(BLOCKS, t('wardrobe', 'Combos that keep their own layers')),
		...outside(LOOSE, t('wardrobe', 'In no layer')),
	]
})

const { dragged, over, take } = useDrag({ name: 'piece', allowed: () => true, land, move: drop })

/**
 * @param index how many layers are further in
 */
function levelName(index: number): string {
	return t('wardrobe', 'Layer {number}', { number: index + 1 })
}

/**
 * The place between two layers.
 *
 * @param index how many layers are further in
 */
function gap(index: number) {
	const key = `new:${index}`
	return {
		class: ['wdr-levels__new', { 'wdr-levels__new--open': dragged.value !== null, 'wdr-tree__entry--inside': over.value?.row === key }],
		'data-piece': key,
	}
}

/**
 * Where a piece lands: next to another one, in a layer, or in a new one.
 *
 * @param id the piece
 * @param target what the pointer is over
 * @param part how far down that the pointer is
 */
function land(id: string, target: string, part: number): Landing | null {
	const piece = all.pieces.find((candidate) => candidate.member.id === id)
	if (piece === undefined || id === target) {
		return null
	}
	const [kind, rest = ''] = target.split(':')
	const inside: Landing = { id: target, where: 'inside', row: target, side: 'inside', depth: 0 }
	if (kind === 'new') {
		return splits(all, id, Number(rest)) ? inside : null
	}
	if (kind === 'group') {
		return fits(piece, rest) ? inside : null
	}
	const beside = all.pieces.find((candidate) => candidate.member.id === target)
	const side = part < 0.5 ? 'before' : 'after'
	return beside !== undefined && fits(piece, beside.place) ? { id: target, where: side, row: target, side, depth: 0 } : null
}

/**
 * @param id the piece
 * @param to where it was dropped
 */
function drop(id: string, to: Landing): void {
	const [kind, rest = ''] = to.id.split(':')
	if (kind === 'new') {
		putNew(all, id, Number(rest), layers.value, used.value)
	} else if (kind === 'group') {
		put(all, id, rest)
	} else {
		put(all, id, all.pieces.find((piece) => piece.member.id === to.id)!.place, to.id, to.where === 'after')
	}
	say(id)
}

/**
 * @param id the piece
 * @param by -1 towards the body, 1 away from it
 */
async function moveBy(id: string, by: -1 | 1): Promise<void> {
	step(all, id, by, layers.value, used.value)
	say(id)
	// What moves in the page loses the focus.
	await nextTick()
	document.querySelector<HTMLElement>(`[data-piece="${id}"] .wdr-tree__handle`)?.focus()
}

/**
 * Says where a piece is now.
 *
 * @param id the piece
 */
function say(id: string): void {
	const group = groups.value.find((candidate) => candidate.pieces.some((piece) => piece.member.id === id))
	const at = group?.pieces.findIndex((piece) => piece.member.id === id) ?? -1
	if (group !== undefined && group.name !== null) {
		said.value = t('wardrobe', '{name}: {layer}, {number} of {count}', { name: nameOf(group.pieces[at]!.member), layer: group.name, number: at + 1, count: group.pieces.length })
	}
}

/**
 * @param item an item
 */
function itemLabel(item: Item): string {
	return store.named(item.wardrobe, itemName(item, store.category(item.wardrobe, item.category)))
}

/**
 * @param member the member
 */
function itemOf(member: ComboMember): Item | undefined {
	return items.value.find((candidate) => candidate.id === member.item && candidate.wardrobe === (member.item_wardrobe ?? home.value))
}

/**
 * @param member the member
 */
function stateOf(member: ComboMember): string | null {
	return itemOf(member)?.state ?? null
}

/**
 * What a member is called in the list.
 *
 * @param member the member
 */
function nameOf(member: ComboMember): string {
	if (member.missing) {
		return member.type === 'combo' ? t('wardrobe', 'A combo that isn\'t shared with you any more') : t('wardrobe', 'An item that isn\'t shared with you any more')
	}
	if (member.type === 'item') {
		const item = itemOf(member)
		return item === undefined ? t('wardrobe', 'An item') : itemLabel(item)
	}
	if (member.type === 'combo') {
		return combos.value.find((candidate) => candidate.id === member.combo)?.name ?? t('wardrobe', 'A combo')
	}
	return t('wardrobe', 'Any of: {category}', { category: store.category(home.value, member.category)?.name ?? '' })
}

/**
 * The layer a member goes to when the combo names none.
 *
 * @param member the member
 */
function usualOf(member: ComboMember): Usual | null {
	const category = member.type === 'slot' ? store.category(home.value, member.category) : undefined
	const item = itemOf(member)
	const from = category ?? (item === undefined ? undefined : store.category(item.wardrobe, item.category))
	const layer = store.layers.find((candidate) => candidate.id === from?.default_layer && candidate.wardrobe === from.wardrobe)
	return layer === undefined ? null : { layer: layer.id, wardrobe: layer.wardrobe, position: layer.position }
}

/**
 * Adds a member where things like it go.
 *
 * @param fields what the new member is
 */
function addMember(fields: Partial<ComboMember> & Pick<ComboMember, 'type'>): void {
	const member: ComboMember = { id: newId(), missing: false, item: null, item_wardrobe: null, combo: null, combo_wardrobe: null, category: null, layer: null, keep_layers: true, placement: null, ...fields }
	add(all, member, usualOf(member))
	say(member.id)
}

/**
 * Adds the chosen item.
 */
function addItem(): void {
	const [wardrobe, id] = adding.item.split('/')
	addMember({ type: 'item', item: id, item_wardrobe: wardrobe })
	adding.item = ''
}

/**
 * Adds the chosen combo.
 */
function addCombo(): void {
	const [wardrobe, id] = adding.combo.split('/')
	addMember({ type: 'combo', combo: id, combo_wardrobe: wardrobe })
	adding.combo = ''
}

/**
 * Adds a slot for the chosen category.
 */
function addSlot(): void {
	addMember({ type: 'slot', category: adding.slot })
	adding.slot = ''
}

/**
 * Writes the layers of the wardrobe that the outfit needs, and says what
 * its members are then.
 */
async function writeLayers(): Promise<ComboMember[]> {
	const { shift, create, members } = plan(all, layers.value, newId)
	const ids = new Map<string, string>()
	for (const level of all.levels) {
		const layer = layers.value.find((candidate) => candidate.position === level.position)
		if (layer !== undefined) {
			ids.set(level.key, layer.id)
		}
	}
	try {
		for (const { layer, position } of shift) {
			Object.assign(layer, await store.api.put<Layer>(`/layers/${layer.id}`, { ...layer, position }, layer.etag))
		}
		for (const { id, position, level } of create) {
			// The web UI shows no names, but the API wants one.
			const made = await store.api.put<Layer>(`/layers/${id}`, { wardrobe: home.value, name: t('wardrobe', 'Layer {number}', { number: layers.value.length + 1 }), position }, null)
			store.layers.push(made)
			ids.set(level, id)
		}
	} finally {
		// Also if something failed: trying again goes on from here.
		refresh(all, ids, layers.value)
	}
	return members
}

/**
 * Stores the combo and shows it.
 */
async function save(): Promise<void> {
	const id = props.id ?? newId()
	const done = await task.run(async () => {
		await store.api.put<Combo>(`/combos/${id}`, {
			wardrobe: home.value,
			name: form.name.trim(),
			note: form.note.trim() === '' ? null : form.note,
			tags: form.tags.split(',').map((tag) => tag.trim()).filter((tag, index, tags) => tag !== '' && tags.indexOf(tag) === index),
			listed: form.listed,
			members: await writeLayers(),
		}, etag.value)
	})
	if (done) {
		await router.push({ name: 'outfit', params: { wardrobe: home.value, id } })
	}
}

/**
 * Puts the members of a stored combo into their layers.
 *
 * @param combo the combo
 * @param flat the same taken apart, with the layer of each piece
 */
function arrange(combo: Combo, flat: FlatCombo): void {
	for (const member of combo.members) {
		const entry = [...flat.items, ...flat.slots, ...flat.missing].find((candidate) => candidate.path[0] === member.id)
		const at = entry?.layer ?? null
		const own = store.layers.find((layer) => layer.id === member.layer && layer.wardrobe === home.value)
		// Without a layer of its own, where the server has it is where it
		// goes: for a combo worn in one layer, the one most of it is in.
		const usual = usualOf(member) ?? (member.layer === null && at !== null ? { layer: at.id, wardrobe: at.wardrobe, position: at.position } : null)
		add(all, { ...member }, usual, own?.position ?? null)
	}
}

onMounted(() => task.run(async () => {
	// What can be put into it: every item and combo the user may see.
	// A retired item that is in it stays in the list by its name.
	[items.value, combos.value] = await Promise.all([
		store.api.all<Item>('/items', { state: 'all', sort: 'name' }),
		store.api.all<Combo>('/combos'),
	])
	if (props.id !== undefined) {
		const [combo, flat] = await Promise.all([
			store.api.get<Combo>(`/combos/${props.id}`, { wardrobe: props.wardrobe }),
			store.api.get<FlatCombo>(`/combos/${props.id}/items`, { wardrobe: props.wardrobe }),
		])
		Object.assign(form, { name: combo.name, tags: combo.tags.join(', '), note: combo.note ?? '', listed: combo.listed })
		arrange(combo, flat)
		etag.value = combo.etag
	}
	ready.value = true
}))
</script>

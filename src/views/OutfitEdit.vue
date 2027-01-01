<!--
SPDX-FileCopyrightText: Copyright 2026  Heinz Wiesinger, Amsterdam, The Netherlands
SPDX-License-Identifier: AGPL-3.0-or-later
-->

<template>
	<div class="wdr-page">
		<template v-if="!ready">
			<h2>{{ title }}</h2>
			<p role="status" :class="{ 'wdr-error': task.error.value !== '' }">
				{{ task.error.value !== '' ? task.error.value : t('wardrobe', 'Loading …') }}
			</p>
		</template>
		<form v-else @submit.prevent="save">
			<header class="wdr-toolbar">
				<h2>{{ title }}</h2>
				<div class="wdr-row">
					<NcButton type="submit" variant="primary" :disabled="task.busy.value">
						{{ t('wardrobe', 'Save') }}
					</NcButton>
					<NcButton v-if="!task.busy.value" :to="id === undefined ? { name: 'outfits' } : { name: 'outfit', params: { wardrobe, id } }">
						{{ t('wardrobe', 'Cancel') }}
					</NcButton>
				</div>
			</header>
			<p role="status" aria-live="polite" class="wdr-error">
				{{ task.error.value || full }}
			</p>
			<!-- What is changed while it is saved would be lost. -->
			<div class="wdr-editor" :inert="task.busy.value">
				<div class="wdr-field wdr-editor__name">
					<label for="wdr-outfit-name">{{ t('wardrobe', 'Name') }}</label>
					<input
						id="wdr-outfit-name"
						v-model="form.name"
						:required="suggested === ''"
						:placeholder="suggested"
						maxlength="255"
						:aria-invalid="errors.name !== undefined">
					<span v-if="errors.name" class="wdr-error">{{ errors.name }}</span>
				</div>

				<OutfitPicker
					class="wdr-editor__picker"
					:items="offered"
					:combos="usable"
					:wardrobe="home"
					:taken
					@item="toggleItem"
					@combo="toggleCombo"
					@slot="addMember({ type: 'slot', category: $event })" />

				<div class="wdr-editor__picture">
					<OutfitPicture
						v-model:selected="selected"
						editable
						:label="t('wardrobe', 'Picture of the outfit')"
						:outfit="now.outfit"
						:hidden="hiddenPositions"
						:size="1024"
						@place="place" />
					<p v-if="all.pieces.length === 0" class="wdr-hint">
						{{ t('wardrobe', 'Nothing yet. Click the pictures of what belongs to it.') }}
					</p>
					<template v-else>
						<p class="wdr-hint">
							{{ t('wardrobe', 'Drag a piece to where it belongs, and its corner or the dot above it to scale or turn it. With the keyboard: Tab to a piece, the arrow keys to move it, + and - for its size, R to turn it, Delete to have it arranged automatically.') }}
						</p>
						<NcButton v-if="all.pieces.some((piece) => piece.member.placement !== null)" @click="arrangeAll">
							{{ t('wardrobe', 'Arrange everything automatically') }}
						</NcButton>
					</template>
				</div>

				<section
					ref="layerList"
					class="wdr-editor__layers"
					tabindex="-1"
					:aria-label="t('wardrobe', 'Layers')">
					<h3>{{ t('wardrobe', 'Layers') }}</h3>
					<p v-if="all.pieces.length > 0" class="wdr-hint">
						{{ t('wardrobe', 'From the outermost in. Drag a piece into another layer, or between two layers to make a new one. On the keyboard, Alt with the arrow up or down moves it. A layer that isn\'t ticked is hidden while you look.') }}
					</p>
					<span v-if="errors.members" class="wdr-error">{{ errors.members }}</span>
					<div v-if="all.pieces.length > 0" class="wdr-levels">
						<template v-for="group in groups" :key="group.key">
							<section v-if="group.name !== null" :aria-label="group.name">
								<div
									class="wdr-levels__head"
									:class="{ 'wdr-tree__entry--inside': over?.row === group.key }"
									:data-piece="group.key">
									<label v-if="group.level !== null" class="wdr-check">
										<!-- Enter would save the outfit, here as well as below. -->
										<input
											type="checkbox"
											:checked="!hidden.includes(group.level)"
											@keydown.enter.prevent
											@change="toggleLayer(group.level)">
										<strong>{{ group.name }}</strong>
									</label>
									<strong v-else>{{ group.name }}</strong>
								</div>
								<ol :aria-label="group.name">
									<li
										v-for="entry in group.entries"
										:key="entry.key"
										class="wdr-tree__entry"
										:class="[
											over?.row === entry.key ? `wdr-tree__entry--${over.side}` : '',
											{
												'wdr-tree__entry--movable': entry.member !== null,
												'wdr-tree__entry--dragged': entry.member !== null && dragged === entry.member.id,
												'wdr-levels__entry--inner': entry.member === null,
												'wdr-levels__entry--selected': selected === entry.owner,
											},
										]"
										:data-piece="entry.key"
										@click="selected = entry.owner"
										@pointerdown="entry.member !== null && take($event, entry.member.id)">
										<button
											v-if="entry.member !== null"
											type="button"
											class="wdr-tree__handle"
											:aria-label="t('wardrobe', 'Move {name}', { name: entry.name })"
											:title="t('wardrobe', 'Drag, or press Alt with the arrow up or down')"
											aria-keyshortcuts="Alt+ArrowUp Alt+ArrowDown"
											@keydown.alt.up.prevent="moveBy(entry.member.id, 1)"
											@keydown.alt.down.prevent="moveBy(entry.member.id, -1)">
											⠿
										</button>
										<span class="wdr-levels__picture" aria-hidden="true">
											<OutfitPicture v-if="entry.outfit !== null" :outfit="entry.outfit" :size="256" />
											<img
												v-else-if="entry.picture !== null"
												:src="entry.picture"
												alt=""
												draggable="false">
										</span>
										<span class="wdr-levels__name">
											{{ entry.name }}
											<span v-if="entry.hint !== ''" class="wdr-hint">{{ entry.hint }}</span>
										</span>
										<template v-if="entry.member !== null">
											<NcButton
												v-if="entry.member.placement !== null"
												variant="tertiary"
												:aria-label="t('wardrobe', 'Arrange {name} automatically', { name: entry.name })"
												:title="t('wardrobe', 'Arrange automatically')"
												@click="place(entry.member.id, null)">
												↺
											</NcButton>
											<NcButton
												variant="tertiary"
												:aria-label="t('wardrobe', 'Take {name} out', { name: entry.name })"
												:title="t('wardrobe', 'Take out')"
												@click="remove(entry.member.id)">
												✕
											</NcButton>
										</template>
									</li>
								</ol>
							</section>
							<div v-if="group.gap !== null" v-bind="gap(group.gap)">
								{{ dragged === null ? '' : t('wardrobe', 'A new layer') }}
							</div>
						</template>
					</div>
					<p class="wdr-hidden" role="status" aria-live="polite">
						{{ said }}
					</p>
				</section>

				<div class="wdr-form wdr-editor__more">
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
							<input v-model="form.listed" type="checkbox" @keydown.enter.prevent>
							{{ t('wardrobe', 'Show in the list of outfits (otherwise it is a building block for other outfits)') }}
						</label>
					</div>
				</div>
			</div>
		</form>
	</div>
</template>

<script setup lang="ts">
import type { Combo, ComboMember, Item, Layer, Placement } from '../api/types.ts'
import type { Landing } from '../order.ts'
import type { Arrangement, Level, Piece, Usual } from '../outfit/layers.ts'
import type { Leaf, Outfit } from '../outfit/load.ts'

import { computed, nextTick, onBeforeUnmount, onMounted, reactive, ref } from 'vue'
import { useRouter } from 'vue-router'
import NcButton from '@nextcloud/vue/components/NcButton'
import OutfitPicker from '../components/OutfitPicker.vue'
import OutfitPicture from '../components/OutfitPicture.vue'
import { ApiError } from '../api/api.ts'
import { useDrag } from '../drag.ts'
import { t } from '../l10n.ts'
import { draft, drawable, everything, inDrawnOrder, keepFirst, putBetween, settle } from '../outfit/draft.ts'
import { MAX_ENTRIES, tooLarge } from '../outfit/flat.ts'
import { add, agree, BLOCKS, fits, LOOSE, piecesIn, plan, put, refresh, splits, step, take as takeOut, within } from '../outfit/layers.ts'
import { layout } from '../outfit/layout.ts'
import { cutout } from '../photos.ts'
import { useStore } from '../store.ts'
import { useTask } from '../task.ts'
import { itemName } from '../text.ts'
import { newId } from '../uuid.ts'

/** A line of a layer: a piece, or what a combo that keeps its layers has there. */
interface Entry {
	/** What a drag finds it by. */
	key: string
	/** The member it belongs to. */
	owner: string
	/** Null for what is in a combo, which moves with it. */
	member: ComboMember | null
	name: string
	hint: string
	picture: string | null
	outfit: Outfit | null
}

/** What is shown of the arrangement: a layer, or what is in none. */
interface Group {
	/** What a drag finds it by. */
	key: string
	/** Null for the place over the outermost layer, which is only a gap. */
	name: string | null
	/** The key of the level, if it is one. */
	level: string | null
	entries: Entry[]
	/** How many layers are further in than the new one that is made below it. */
	gap: number | null
}

const props = defineProps<{ wardrobe?: string, id?: string }>()

const store = useStore()
const router = useRouter()
const task = useTask()
const ready = ref(false)
/** The id of the outfit, for a new one the same however often it is tried. */
const outfitId = props.id ?? newId()
const etag = ref<string | null>(null)
const items = ref<Item[]>([])
const combos = ref<Combo[]>([])
const form = reactive({ name: '', tags: '', note: '', listed: true })
const all = reactive<Arrangement>({ levels: [], pieces: [] })
/** The keys of the levels that are left out of the picture. */
const hidden = ref<string[]>([])
/** The member that is selected in the picture and in the list. */
const selected = ref<string | null>(null)
/** Why something wasn't added. */
const full = ref('')
/** Where a piece went, for who can't see it. */
const said = ref('')
const layerList = ref<HTMLElement | null>(null)
/** The save that runs, and whether the user wants to go somewhere else after it. */
let saving: Promise<boolean> | null = null
let leaving = false

const title = computed(() => (props.id === undefined ? t('wardrobe', 'New outfit') : t('wardrobe', 'Edit outfit')))
const errors = computed(() => task.fields.value)
/** The wardrobe the combo is in, or is made in. */
const home = computed(() => props.wardrobe ?? store.own?.id ?? '')
const layers = computed(() => store.layers.filter((layer) => layer.wardrobe === home.value))
/** The layers that things go to by themselves. */
const used = computed(() => new Set(store.categories.flatMap((category) => category.default_layer ?? [])))
const known = computed(() => everything(store, items.value, combos.value))
/** What is in the outfit, as it would be if it were saved now. */
const now = computed(() => draft(store, {
	id: outfitId,
	wardrobe: home.value,
	name: '',
	note: null,
	tags: [],
	listed: true,
	members: [],
	unavailable_items: 0,
	created_at: '',
	updated_at: '',
	etag: '',
}, all, known.value))
/** The paths of what is drawn, from the back to the front. */
const order = computed(() => layout(now.value.outfit.members).map((placed) => placed.path.join('/')))
/** Every combo with its picture. */
const pictures = computed(() => new Map(combos.value.map((combo) => [`${combo.wardrobe}/${combo.id}`, drawable(store, combo, known.value)])))
/** The combos that are this one, or have it in them at any depth. */
const holding = computed(() => {
	const found = new Set(combos.value.filter((combo) => combo.id === outfitId))
	for (let size = 0; size !== found.size;) {
		size = found.size
		for (const combo of combos.value) {
			if (!found.has(combo) && combo.members.some((member) => member.type === 'combo' && found.has(known.value.combo(member.combo_wardrobe ?? combo.wardrobe, member.combo ?? '')!))) {
				found.add(combo)
			}
		}
	}
	return found
})
/** The combos that can be in this one: not itself, nor one that holds it. */
const usable = computed(() => combos.value.filter((combo) => !holding.value.has(combo)).map((combo) => pictures.value.get(`${combo.wardrobe}/${combo.id}`)!))
/** What is in it, for who chooses more. */
const taken = computed(() => {
	const result = new Map<string, string | true>()
	for (const leaf of Object.values(now.value.outfit.leaves)) {
		const owner = all.pieces.find((piece) => piece.member.id === leaf.path[0])?.member
		if (leaf.item !== null && owner?.type === 'combo') {
			result.set(`${leaf.item.wardrobe}/${leaf.item.id}`, nameOf(owner))
		}
	}
	for (const { member } of all.pieces) {
		if (member.type !== 'slot' && !member.missing) {
			result.set(refOf(member), true)
		}
	}
	return result
})
const offered = computed(() => items.value.filter((item) => item.state !== 'retired' || taken.value.has(`${item.wardrobe}/${item.id}`)))
/**
 * What it is called without a name of its own: what it is made of. Things of
 * other wardrobes are left out, as who sees the outfit may not see those.
 */
const suggested = computed(() => all.pieces.filter(({ member }) => !member.missing && (member.type === 'slot' || refOf(member).startsWith(`${home.value}/`))).slice(0, 3).map((piece) => nameOf(piece.member)).join(', ').slice(0, 255))
const groups = computed((): Group[] => {
	const outside = (place: string, name: string, entries: Entry[]): Group[] => (entries.length === 0
		? []
		: [{ key: `group:${place}`, name, level: null, entries, gap: null }])
	const loose = all.pieces.flatMap((piece) => (piece.place === LOOSE ? [own(piece)] : innerOf(piece, null)))
	return [
		// What is in no layer is in front of everything.
		...outside(LOOSE, t('wardrobe', 'In no layer'), loose.reverse()),
		...outside(BLOCKS, t('wardrobe', 'Combos that keep their own layers'), piecesIn(all, BLOCKS).map(own).reverse()),
		{ key: 'end', name: null, level: null, entries: [], gap: all.levels.length },
		...all.levels.map((level, index) => ({
			key: `group:${level.key}`,
			name: t('wardrobe', 'Layer {number}', { number: index + 1 }),
			level: level.key,
			entries: within(all, level).flatMap((piece) => (piece.place === level.key ? [own(piece)] : innerOf(piece, level))).reverse(),
			gap: index,
		})).reverse(),
	]
})
/** Where the hidden layers are in the picture. */
const hiddenPositions = computed(() => all.levels.filter((level) => hidden.value.includes(level.key)).flatMap((level) => (
	Object.entries(now.value.outfit.leaves)
		.filter(([path, leaf]) => leaf.layer !== null && (path in now.value.spots
			? now.value.spots[path] === level.position
			: placeOf(leaf.path[0]!) === level.key))
		.map(([, leaf]) => leaf.layer!.position))))

const { dragged, over, take } = useDrag({ name: 'piece', allowed: () => !task.busy.value, land, move: drop })

/**
 * @param id a member
 */
function placeOf(id: string): string | undefined {
	return all.pieces.find((piece) => piece.member.id === id)?.place
}

/**
 * What a member is, as `wardrobe/id`.
 *
 * @param member an item or a combo
 */
function refOf(member: ComboMember): string {
	return member.type === 'item' ? `${member.item_wardrobe ?? home.value}/${member.item}` : `${member.combo_wardrobe ?? home.value}/${member.combo}`
}

/**
 * The line of a piece of the outfit itself.
 *
 * @param piece the piece
 */
function own(piece: Piece): Entry {
	const { member } = piece
	const item = itemOf(member)
	const inside = item === undefined || now.value.outfit.leaves[member.id] !== undefined
	return {
		key: member.id,
		owner: member.id,
		member,
		name: nameOf(member),
		hint: [
			item?.state === 'retired' ? t('wardrobe', 'Retired') : '',
			// An item is worn once, where it comes first.
			inside ? '' : t('wardrobe', 'Also in a combo, and shown there'),
		].filter((text) => text !== '').join(', '),
		picture: cutout(store.api, item ?? null, 128),
		outfit: member.type === 'combo' ? pictures.value.get(refOf(member)) ?? null : null,
	}
}

/**
 * The lines of what a combo that keeps its layers has in one of them.
 *
 * @param piece the piece; nothing for one that is no such combo
 * @param level the level, or null for what is in none
 */
function innerOf(piece: Piece, level: Level | null): Entry[] {
	if (piece.place !== BLOCKS) {
		return []
	}
	return order.value
		.map((path): [string, Leaf] => [path, now.value.outfit.leaves[path]!])
		.filter(([path, leaf]) => leaf.path[0] === piece.member.id && now.value.spots[path] === (level?.position ?? null))
		.map(([path, leaf]) => ({
			key: `inner:${level?.key ?? LOOSE}:${path}`,
			owner: piece.member.id,
			member: null,
			name: leaf.type === 'slot' ? t('wardrobe', 'Any of: {category}', { category: leaf.name }) : leaf.name,
			hint: t('wardrobe', 'In {name}', { name: nameOf(piece.member) }),
			picture: cutout(store.api, leaf.item, 128),
			outfit: null,
		}))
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
 * After every change: there is a layer for each that a combo brings along,
 * and nothing is left of what is gone.
 */
function tidy(): void {
	keepFirst(all, { id: outfitId, wardrobe: home.value }, known.value)
	settle(all, now.value.spots)
	hidden.value = hidden.value.filter((key) => all.levels.some((level) => level.key === key))
	if (selected.value !== null && placeOf(selected.value) === undefined) {
		selected.value = null
	}
}

/**
 * Where a piece lands: next to another one, in a layer, or in a new one.
 * What is further up in the list is further out.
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
	const [kind, rest = '', path = ''] = target.split(':')
	const inside: Landing = { id: target, where: 'inside', row: target, side: 'inside', depth: 0 }
	if (kind === 'new') {
		return splits(all, id, Number(rest)) ? inside : null
	}
	if (kind === 'group') {
		return fits(piece, rest) ? inside : null
	}
	const beside = kind === 'inner' ? path.split('/')[0]! : target
	const place = kind === 'inner' ? rest : placeOf(target)
	const up = part < 0.5
	return place !== undefined && beside !== id && fits(piece, place)
		? { id: target, where: up ? 'after' : 'before', row: target, side: up ? 'before' : 'after', depth: 0 }
		: null
}

/**
 * @param id the piece
 * @param to where it was dropped
 */
function drop(id: string, to: Landing): void {
	const [kind, rest = '', path = ''] = to.id.split(':')
	if (kind === 'new') {
		putBetween(all, id, Number(rest), null, layers.value, used.value, () => now.value)
	} else if (kind === 'group') {
		put(all, id, rest)
	} else if (kind === 'inner') {
		put(all, id, rest, path.split('/')[0]!, to.where === 'after')
	} else {
		put(all, id, placeOf(to.id)!, to.id, to.where === 'after')
	}
	tidy()
	say(id)
}

/**
 * @param id the piece
 * @param by -1 towards the body, 1 away from it
 */
async function moveBy(id: string, by: -1 | 1): Promise<void> {
	step(all, id, by, layers.value, used.value, (index) => putBetween(all, id, index, by, layers.value, used.value, () => now.value))
	tidy()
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
	const group = groups.value.find((candidate) => candidate.entries.some((entry) => entry.key === id))
	const at = group?.entries.findIndex((entry) => entry.key === id) ?? -1
	if (group !== undefined && group.name !== null) {
		said.value = t('wardrobe', '{name}: {layer}, {number} of {count}', { name: group.entries[at]!.name, layer: group.name, number: at + 1, count: group.entries.length })
	}
}

/**
 * @param member the member
 */
function itemOf(member: ComboMember): Item | undefined {
	return member.type === 'item' ? known.value.item(member.item_wardrobe ?? home.value, member.item ?? '') : undefined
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
		return item === undefined ? t('wardrobe', 'An item') : itemName(item, store.category(item.wardrobe, item.category))
	}
	if (member.type === 'combo') {
		return known.value.combo(member.combo_wardrobe ?? home.value, member.combo ?? '')?.name ?? t('wardrobe', 'A combo')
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
	// The server would refuse it, and the picture couldn't be drawn.
	full.value = tooLarge({ id: outfitId, wardrobe: home.value, members: [...all.pieces.map((piece) => piece.member), member] }, known.value)
		? t('wardrobe', 'An outfit can hold at most {count} things, counted through the combos in it.', { count: MAX_ENTRIES })
		: ''
	if (full.value !== '') {
		return
	}
	add(all, member, usualOf(member))
	tidy()
	// It would be in the outfit unseen.
	hidden.value = hidden.value.filter((key) => !all.levels.some((level) => level.key === key && within(all, level).some((piece) => piece.member.id === member.id)))
	selected.value = member.id
	say(member.id)
}

/**
 * Takes a member out.
 *
 * @param id the member
 */
function takeAway(id: string): void {
	const name = nameOf(all.pieces.find((piece) => piece.member.id === id)!.member)
	takeOut(all, id)
	tidy()
	full.value = ''
	said.value = t('wardrobe', '{name} is taken out', { name })
}

/**
 * The same from the list, where the button that was pressed is gone then.
 *
 * @param id the member
 */
async function remove(id: string): Promise<void> {
	takeAway(id)
	await nextTick()
	layerList.value?.focus()
}

/**
 * Puts a thing into the outfit, or takes it out if it is in it.
 *
 * @param fields what its member is
 */
function toggle(fields: Pick<ComboMember, 'type'> & Partial<ComboMember>): void {
	const wanted = refOf(fields as ComboMember)
	const there = all.pieces.find(({ member }) => member.type === fields.type && !member.missing && refOf(member) === wanted)
	if (there === undefined) {
		addMember(fields)
	} else {
		takeAway(there.member.id)
	}
}

/**
 * @param item the item that was clicked
 */
function toggleItem(item: Item): void {
	toggle({ type: 'item', item: item.id, item_wardrobe: item.wardrobe })
}

/**
 * @param combo the combo that was clicked
 */
function toggleCombo(combo: Combo): void {
	toggle({ type: 'combo', combo: combo.id, combo_wardrobe: combo.wardrobe })
}

/**
 * @param key the key of the level to show or to hide
 */
function toggleLayer(key: string): void {
	hidden.value = hidden.value.includes(key) ? hidden.value.filter((other) => other !== key) : [...hidden.value, key]
}

/**
 * @param id the member that was moved
 * @param placement where to, or null to let the picture arrange it
 */
function place(id: string, placement: Placement | null): void {
	const piece = all.pieces.find((candidate) => candidate.member.id === id)
	if (piece !== undefined) {
		piece.member.placement = placement
		if (placement === null) {
			agree(all)
		}
		tidy()
	}
}

/**
 * Gives every member back to the arrangement.
 */
function arrangeAll(): void {
	for (const { member } of all.pieces) {
		member.placement = null
	}
	agree(all)
	tidy()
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
		tidy()
	}
	return members
}

/**
 * Stores the combo, as it is in the picture.
 */
async function write(): Promise<void> {
	// The order within the layers, which is in the list and the placements.
	const placements = new Map(now.value.outfit.combo.members.map((member) => [member.id, member.placement]))
	const body = {
		wardrobe: home.value,
		name: form.name.trim() === '' ? suggested.value : form.name.trim(),
		note: form.note.trim() === '' ? null : form.note,
		tags: form.tags.split(',').map((tag) => tag.trim()).filter((tag, index, tags) => tag !== '' && tags.indexOf(tag) === index),
		listed: form.listed,
		members: [] as ComboMember[],
	}
	const members = new Map((await writeLayers()).map((member) => [member.id, member]))
	body.members = [...placements].map(([id, placement]) => ({ ...members.get(id)!, placement }))
	try {
		await store.api.put<Combo>(`/combos/${outfitId}`, body, etag.value)
	} catch (error) {
		if (props.id !== undefined || !(error instanceof ApiError) || error.code !== 'etag_mismatch') {
			throw error
		}
		// A new one is there already: the answer to an earlier try got lost.
		const made = await store.api.get<Combo>(`/combos/${outfitId}`, { wardrobe: home.value })
		await store.api.put<Combo>(`/combos/${outfitId}`, body, made.etag)
	}
}

/**
 * Saves the outfit and shows it. If that fails the page stays as it is.
 */
async function save(): Promise<void> {
	if (saving !== null) {
		return
	}
	leaving = false
	let done: boolean
	try {
		saving = task.run(write)
		done = await saving
	} finally {
		saving = null
	}
	if (done && !leaving) {
		await router.push({ name: 'outfit', params: { wardrobe: home.value, id: outfitId } })
	}
}

/**
 * Puts the members of a stored combo into their layers, in the order they
 * are drawn in.
 *
 * @param combo the combo
 */
function arrange(combo: Combo): void {
	const stored = drawable(store, combo, known.value)
	const { items: inItems, slots, missing } = stored.flat
	for (const member of inDrawnOrder(stored)) {
		const entry = [...inItems, ...slots, ...missing].find((candidate) => candidate.path[0] === member.id)
		const at = entry?.layer ?? null
		const named = store.layers.find((layer) => layer.id === member.layer && layer.wardrobe === home.value)
		// Without a layer of its own, where it is anyway is where it goes:
		// for a combo worn in one layer, the one most of it is in.
		const usual = usualOf(member) ?? (member.layer === null && at !== null ? { layer: at.id, wardrobe: at.wardrobe, position: at.position } : null)
		add(all, { ...member }, usual, named?.position ?? null)
	}
	keepFirst(all, combo, known.value, combo.members.map((member) => member.id))
	tidy()
}

/**
 * Who goes somewhere else during a save gets there when it is done. If it
 * fails they stay, as nobody would tell them on another page.
 */
const unguard = router.beforeEach(async () => {
	if (saving === null) {
		return true
	}
	leaving = true
	return await saving.catch(() => false)
})

/**
 * The same for closing the window, which the browser asks about.
 *
 * @param event the window is about to close
 */
function closing(event: BeforeUnloadEvent): void {
	if (saving !== null) {
		event.preventDefault()
	}
}

onMounted(() => {
	window.addEventListener('beforeunload', closing)
	return task.run(async () => {
		// What can be put into it: every item and combo the user may see.
		const [allItems, allCombos, combo] = await Promise.all([
			store.api.all<Item>('/items', { state: 'all', sort: 'name' }),
			store.api.all<Combo>('/combos'),
			props.id === undefined ? null : store.api.get<Combo>(`/combos/${props.id}`, { wardrobe: props.wardrobe }),
			// A layer that isn't known would be taken for none.
			store.loadLayers(),
		])
		items.value = allItems
		combos.value = allCombos
		if (combo !== null) {
			Object.assign(form, { name: combo.name, tags: combo.tags.join(', '), note: combo.note ?? '', listed: combo.listed })
			arrange(combo)
			etag.value = combo.etag
		}
		ready.value = true
	})
})
onBeforeUnmount(() => {
	unguard()
	window.removeEventListener('beforeunload', closing)
})
</script>

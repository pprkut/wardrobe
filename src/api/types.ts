// SPDX-FileCopyrightText: Copyright 2026  Heinz Wiesinger, Amsterdam, The Netherlands
// SPDX-License-Identifier: AGPL-3.0-or-later

// The entities of the API (api/openapi.yaml), as far as the web UI reads
// them.

export interface Entity {
	id: string
	wardrobe: string
	created_at: string
	updated_at: string
	etag: string
}

export interface User {
	id: string
	display_name: string
}

export interface Grantee extends User {
	type: 'user' | 'group'
}

export interface Grant {
	id: string
	wardrobe: string
	scope: 'wardrobe' | 'category' | 'item'
	scope_ref: string | null
	grantee: Grantee
	permission: 'view' | 'edit'
	etag: string
}

export interface ReceivedGrant {
	id: string
	wardrobe: { id: string, owner: User }
	scope: 'wardrobe' | 'category' | 'item'
	scope_ref: string | null
	grantee: Grantee
	permission: 'view' | 'edit'
	merged: boolean
}

export interface Settings {
	photo_folder: string
}

export interface ImportResult {
	empty: boolean
	created: Record<string, number>
	replaced: Record<string, number>
	skipped: Record<string, number>
	dropped_references: number
}

export interface Wardrobe {
	id: string
	owner: User
	permission: 'owner' | 'edit' | 'view'
	shared: boolean
	merged: boolean
}

export interface Layer extends Entity {
	name: string
	position: number
}

export interface StoragePlace extends Entity {
	name: string
	parent: string | null
	note: string | null
}

export interface CareKind extends Entity {
	name: string
	resets_wear_counter: boolean
	position: number
}

export const BODY_ZONES = ['head', 'top', 'bottom', 'feet', 'whole', 'hand', 'other'] as const

export interface Category extends Entity {
	name: string
	parent: string | null
	position: number
	default_layer: string | null
	wears_before_care: number | null
	icon: string | null
	body_zone: typeof BODY_ZONES[number] | null
}

export const ATTRIBUTE_TYPES = ['text', 'number', 'boolean', 'date', 'choice', 'choices', 'measurement'] as const
export type AttributeType = typeof ATTRIBUTE_TYPES[number]
export const UNITS = ['mm', 'cm', 'm', 'in', 'g', 'kg', 'oz', 'lb'] as const

export interface AttributeOption {
	value: string
	label: string
}

export interface Attribute extends Entity {
	category: string
	key: string
	label: string
	type: AttributeType
	options: AttributeOption[] | null
	unit: string | null
	position: number
}

export const ITEM_STATES = ['active', 'wearing', 'stored', 'in_care', 'at_repair', 'lent', 'wanted', 'retired'] as const
export type ItemStateName = typeof ITEM_STATES[number]
export const RETIRED_REASONS = ['sold', 'donated', 'discarded', 'other'] as const

export interface Colour {
	name: string
	rgb: string | null
}

export interface Material {
	material: string
	percentage: number | null
}

export interface Purchase {
	date: string | null
	price: number | null
	currency: string | null
	shop: string | null
	second_hand: boolean
}

export type AttributeValue = string | number | boolean | string[] | null

export interface ItemFields {
	name: string | null
	category: string
	quantity: number
	/** After how many wears it wants care; null for what its category says. */
	wears_before_care: number | null
	brand: string | null
	size_label: string | null
	colours: Colour[]
	materials: Material[]
	tags: string[]
	notes: string | null
	storage_place: string | null
	purchase: Purchase
	state: ItemStateName
	state_note: string | null
	retired_reason: typeof RETIRED_REASONS[number] | null
	state_since: string | null
	attributes: Record<string, AttributeValue>
	orphaned: Record<string, unknown>
}

export interface Item extends Entity, ItemFields {
	state_since: string
	open_conditions: number
	photo: { id: string, version: number, has_mask: boolean, has_pretty: boolean } | null
	wear_count: number
	last_worn: string | null
	wears_since_care: number
	care_due: boolean
	cost_per_wear: number | null
}

export interface ItemState {
	state: ItemStateName
	state_note: string | null
	retired_reason: string | null
	since: string
	recorded_at: string
}

export const CONDITION_KINDS = ['damaged', 'no_longer_fits', 'other'] as const

export interface Condition extends Entity {
	item: string
	kind: typeof CONDITION_KINDS[number]
	since: string
	note: string | null
	resolved_at: string | null
}

export const PHOTO_ROLES = ['main', 'label', 'detail', 'damage', 'worn'] as const

export interface Photo extends Entity {
	item: string
	condition: string | null
	role: typeof PHOTO_ROLES[number]
	position: number
	width: number | null
	height: number | null
	has_original: boolean
	has_mask: boolean
	has_pretty: boolean
	pretty_stale: boolean
	/** The colour of something white in the original, `#rrggbb`, that the colours are corrected with. */
	white: string | null
	missing: boolean
	displayed: 'original' | 'cutout' | 'pretty' | null
	version: number
}

export interface Prettifier {
	available: boolean
	monthly_limit: number
	used: number
	left: number
}

export interface PrettyAttempt {
	id: string
	wardrobe: string
	photo: string
	status: 'pending' | 'done' | 'failed'
	hint: string | null
	error: string | null
	stale: boolean
	accepted: boolean
	requested_by: string
	created_at: string
	finished_at: string | null
}

export interface PrettifierSettings {
	provider: string | null
	providers: Array<{ id: string, name: string, default_model: string, needs_key: boolean }>
	model: string | null
	has_key: boolean
	monthly_limit: number
	available: boolean
}

export interface Placement {
	x: number
	y: number
	scale: number
	rotation: number
	z: number
}

export interface ComboMember {
	id: string
	type: 'item' | 'combo' | 'slot'
	/** Whether it is a gap: something the user may not see any more. */
	missing: boolean
	item: string | null
	item_wardrobe: string | null
	combo: string | null
	combo_wardrobe: string | null
	category: string | null
	layer: string | null
	keep_layers: boolean
	placement: Placement | null
}

export interface Combo extends Entity {
	name: string
	note: string | null
	tags: string[]
	listed: boolean
	members: ComboMember[]
	unavailable_items: number
}

export interface LayerRef {
	id: string
	wardrobe: string
	name: string
	position: number
}

/** What `GET /combos/{id}/items` gives: a combo taken apart. */
export interface FlatCombo {
	items: Array<{ item: string, wardrobe: string, state: ItemStateName, layer: LayerRef | null, path: string[] }>
	slots: Array<{ category: string, wardrobe: string, layer: LayerRef | null, path: string[] }>
	missing: Array<{ layer: LayerRef | null, path: string[] }>
}

export interface WornItem {
	item: string
	item_wardrobe: string
	layer: string | null
}

export interface WearEvent extends Entity {
	date: string
	time: string | null
	status: 'planned' | 'worn'
	outfit: string | null
	outfit_wardrobe: string | null
	occasion: string | null
	note: string | null
	rating: number | null
	logged_by: string
	items: WornItem[]
	partial: boolean
}

export interface CareEvent extends Entity {
	kind: string
	date: string
	note: string | null
	logged_by: string
	items: string[]
}

export interface PackingMember {
	id: string
	type: 'item' | 'combo'
	item: string | null
	combo: string | null
	packed: boolean
}

export interface PackingList extends Entity {
	name: string
	from: string | null
	to: string | null
	note: string | null
	members: PackingMember[]
}

export interface ItemWears {
	item: Item
	wears: number
}

export interface ItemCost extends ItemWears {
	cost_per_wear: number
	currency: string | null
}

/** What `GET /statistics` gives. */
export interface Statistics {
	from: string | null
	to: string | null
	today: string
	not_worn_for: number
	totals: { items: number, wears: number, events: number, worn_items: number, not_worn_items: number }
	most_worn: ItemWears[]
	least_worn: ItemWears[]
	not_worn: Array<{ item: Item, last_worn: string | null }>
	cost_per_wear: { lowest: ItemCost[], highest: ItemCost[] }
	by_category: Array<{ category: string, wardrobe: string, name: string, wears: number, items: number }>
	by_layer: Array<{ layer: string | null, wardrobe: string | null, name: string | null, wears: number }>
	care: Array<{ kind: string, wardrobe: string, name: string, events: number, items: number }>
}

export interface Suggestion {
	value: string
	count: number
	rgb?: string | null
}

export interface Page<T> {
	items: T[]
	next_cursor: string | null
}

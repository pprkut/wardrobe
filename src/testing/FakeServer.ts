// SPDX-FileCopyrightText: Copyright 2026  Heinz Wiesinger, Amsterdam, The Netherlands
// SPDX-License-Identifier: AGPL-3.0-or-later

import type { Answer, Query, RequestOptions, Transport } from '../api/api.ts'
import type { Grantee, User } from '../api/types.ts'

type Row = Record<string, unknown> & { id: string, wardrobe: string, etag: string }

const COLLECTIONS = ['layers', 'storage-places', 'care-kinds', 'categories', 'attributes', 'items', 'conditions', 'photos', 'combos', 'wear-events', 'care-events', 'packing-lists'] as const
type Collection = typeof COLLECTIONS[number]

export const OWN = '00000000-0000-4000-8000-000000000001'

let counter = 0

/**
 * An id that is different each time, and readable in a failing test.
 */
export function id(): string {
	counter += 1
	return `00000000-0000-4000-9000-${String(counter).padStart(12, '0')}`
}

/**
 * The API in memory, for the tests of the views: what the server would
 * answer, as far as the web UI depends on it. The rules themselves (the
 * access check, validation) are the server's and are tested there; here
 * an error is whatever a test tells the fake to answer.
 */
export class FakeServer implements Transport {
	readonly rows: Record<Collection, Row[]> = {
		layers: [],
		'storage-places': [],
		'care-kinds': [],
		categories: [],
		attributes: [],
		items: [],
		conditions: [],
		photos: [],
		combos: [],
		'wear-events': [],
		'care-events': [],
		'packing-lists': [],
	}

	readonly wardrobes: Array<Record<string, unknown>> = [{ id: OWN, owner: { id: 'alice', display_name: 'Alice' }, permission: 'owner', shared: false, merged: false }]
	readonly states: Record<string, Array<Record<string, unknown>>> = {}
	readonly uploads: Array<{ path: string, type: string, size: number }> = []
	/** Every request that changed something, as `METHOD path`. */
	readonly writes: string[] = []
	/** Every request, with its query. */
	readonly requests: Array<{ method: string, path: string, query: Query, body: unknown, headers: Record<string, string> }> = []
	/** The prettifier as an administrator set it up, and what the user has used. */
	readonly prettifier = { provider: 'fake' as string | null, model: null as string | null, has_key: false, monthly_limit: 20, used: 0 }
	readonly attempts: Row[] = []
	/** What `/statistics` answers; a test puts in what it wants to see. */
	statistics: Record<string, unknown> = {
		from: null,
		to: null,
		today: '2026-01-01',
		not_worn_for: 180,
		totals: { items: 0, wears: 0, events: 0, worn_items: 0, not_worn_items: 0 },
		most_worn: [],
		least_worn: [],
		not_worn: [],
		cost_per_wear: { lowest: [], highest: [] },
		by_category: [],
		by_layer: [],
		care: [],
	}

	/** The grants the user made, and the ones they received. */
	readonly grants: Array<Record<string, unknown>> = []
	readonly received: Array<Record<string, unknown>> = []
	/** Who Nextcloud's search finds. */
	readonly people: Grantee[] = [
		{ type: 'user', id: 'bob', display_name: 'Bob' },
		{ type: 'user', id: 'carol', display_name: 'Carol' },
		{ type: 'group', id: 'family', display_name: 'Family' },
	]

	readonly userSettings = { photo_folder: 'Wardrobe' }
	/** What `/import` answers. */
	importResult: Record<string, unknown> = { empty: true, created: { items: 2, photos: 1 }, replaced: {}, skipped: {}, dropped_references: 0 }

	/** Whether the user is an administrator. */
	admin = false
	private readonly failures: Array<{ method: string, path: RegExp, answer: Answer, after: number }> = []
	private clock = Date.UTC(2026, 0, 1)

	/**
	 * Puts an entity into a list as if it had always been there.
	 *
	 * @param collection the list
	 * @param fields its fields; an id and the rest are filled in
	 */
	seed<T extends Record<string, unknown>>(collection: Collection, fields: T): T & Row {
		const row = this.complete(collection, { id: id(), wardrobe: OWN, ...fields }, null)
		this.rows[collection].push(row)
		return row as T & Row
	}

	/**
	 * Makes the next matching request fail, or a later one.
	 *
	 * @param method the method
	 * @param path which paths
	 * @param status the status of the answer
	 * @param data its body
	 * @param after how many matching requests work before that
	 */
	fail(method: string, path: RegExp, status: number, data: Record<string, unknown>, after = 0): void {
		this.failures.push({ method, path, answer: { status, data }, after })
	}

	/**
	 * What the last request of a kind sent.
	 *
	 * @param method the method
	 * @param path which paths
	 */
	sent(method: string, path: RegExp): { body: Record<string, unknown>, query: Query, headers: Record<string, string> } {
		const found = this.requests.filter((request) => request.method === method && path.test(request.path)).pop()
		if (found === undefined) {
			throw new Error(`No ${method} to ${String(path)}. There were: ${this.requests.map((request) => `${request.method} ${request.path}`).join(', ')}`)
		}
		return { body: found.body as Record<string, unknown>, query: found.query, headers: found.headers }
	}

	url(path: string, query: Query = {}): string {
		const params = Object.entries(query).map(([key, value]) => `${key}=${String(value)}`).join('&')
		return `/fake${path}?${params}`
	}

	async sharees(search: string): Promise<Grantee[]> {
		const wanted = search.toLowerCase()
		return this.people.filter((person) => person.id.includes(wanted) || person.display_name.toLowerCase().includes(wanted))
	}

	/**
	 * Shares someone's wardrobe with the user, as its owner would.
	 *
	 * @param owner whose wardrobe
	 * @param permission what the user may do in it
	 * @param grantee to whom the grant was made: the user, or a group they are in
	 */
	share(owner: User, permission: 'view' | 'edit' = 'view', grantee: Grantee = { type: 'user', id: 'alice', display_name: 'Alice' }): { wardrobe: string, grant: string } {
		const wardrobe = id()
		const grant = id()
		this.wardrobes.push({ id: wardrobe, owner, permission, shared: true, merged: false })
		this.received.push({ id: grant, wardrobe: { id: wardrobe, owner }, scope: 'wardrobe', scope_ref: null, grantee, permission, merged: false })
		return { wardrobe, grant }
	}

	private sharing(method: string, [first, second, third]: Array<string | undefined>, body: Record<string, unknown> | undefined): Answer {
		const missing = { status: 404, data: { code: 'not_found', message: 'Not found.' } }
		if (first === 'received-grants') {
			if (second === undefined) {
				return { status: 200, data: { items: this.received, next_cursor: null } }
			}
			const grant = this.received.find((candidate) => candidate.id === third && (candidate.wardrobe as { id: string }).id === second)
			if (grant === undefined) {
				return missing
			}
			if (method === 'PATCH') {
				grant.merged = body?.merged === true
				// The choice is per wardrobe: one merged grant merges it.
				const wardrobe = this.wardrobes.find((candidate) => candidate.id === second)
				if (wardrobe !== undefined) {
					wardrobe.merged = this.received.some((candidate) => (candidate.wardrobe as { id: string }).id === second && candidate.merged === true)
				}
			}
			return { status: 200, data: grant }
		}
		if (second === undefined) {
			return { status: 200, data: { items: this.grants, next_cursor: null } }
		}
		const index = this.grants.findIndex((candidate) => candidate.id === second)
		if (method === 'DELETE') {
			if (index < 0) {
				return missing
			}
			this.grants.splice(index, 1)
			return { status: 204, data: null }
		}
		if (method === 'PUT' && body !== undefined) {
			const wanted = body.grantee as { type: 'user' | 'group', id: string }
			const known = this.people.find((person) => person.type === wanted.type && person.id === wanted.id)
			if (known === undefined) {
				return { status: 422, data: { code: 'validation_failed', message: 'Invalid.', fields: { 'grantee.id': wanted.type === 'group' ? 'There is no such group.' : 'There is no such user.' } } }
			}
			const grant = { id: second, wardrobe: OWN, scope: body.scope, scope_ref: null, grantee: known, permission: body.permission, etag: this.etag() }
			if (index < 0) {
				this.grants.push(grant)
			} else {
				this.grants[index] = grant
			}
			return { status: index < 0 ? 201 : 200, data: grant }
		}
		return index < 0 ? missing : { status: 200, data: this.grants[index] }
	}

	async request(method: string, path: string, options: RequestOptions = {}): Promise<Answer> {
		const query = options.query ?? {}
		this.requests.push({ method, path, query, body: options.body, headers: options.headers ?? {} })
		const failing = this.failures.findIndex((failure) => failure.method === method && failure.path.test(path) && failure.after-- <= 0)
		if (failing >= 0) {
			return this.failures.splice(failing, 1)[0]!.answer
		}
		if (method !== 'GET') {
			this.writes.push(`${method} ${path}`)
		}
		const [, first, second, third] = path.split('/')
		if (first === 'wardrobes') {
			return { status: 200, data: { items: this.wardrobes, next_cursor: null } }
		}
		if (first === 'wardrobe') {
			return { status: 200, data: this.wardrobes[0] }
		}
		if (first === 'suggestions') {
			return { status: 200, data: { items: this.suggestions(String(query.field)), next_cursor: null } }
		}
		if (first === 'grants' || first === 'received-grants') {
			return this.sharing(method, [first, second, third], options.body as Record<string, unknown> | undefined)
		}
		if (first === 'settings') {
			if (method === 'PUT') {
				Object.assign(this.userSettings, options.body)
			}
			return { status: 200, data: { ...this.userSettings } }
		}
		if (first === 'export') {
			return { status: 200, data: new Blob(['an archive'], { type: 'application/zip' }) }
		}
		if (first === 'import') {
			const file = options.body as Blob
			this.uploads.push({ path, type: file.type, size: file.size })
			return { status: 200, data: this.importResult }
		}
		if (first === 'statistics') {
			return { status: 200, data: { ...this.statistics, from: query.from ?? null, to: query.to ?? null, not_worn_for: query.not_worn_for ?? 180 } }
		}
		if (first === 'prettifier' || first === 'pretty-attempts' || first === 'admin') {
			return this.pretty(method, [first, second, third], query, options.body as Record<string, unknown> | undefined)
		}
		if (!COLLECTIONS.includes(first as Collection)) {
			return { status: 404, data: { code: 'not_found', message: 'Not found.' } }
		}
		const collection = first as Collection
		const rows = this.rows[collection]
		if (second === undefined) {
			return { status: 200, data: { items: this.filter(collection, query).map((row) => this.present(collection, row)), next_cursor: null } }
		}
		const index = rows.findIndex((row) => row.id === second)
		const existing = rows[index]
		if (third === 'states') {
			return { status: 200, data: { items: this.states[second] ?? [], next_cursor: null } }
		}
		if (collection === 'combos' && third === 'items') {
			return existing === undefined
				? { status: 404, data: { code: 'not_found', message: 'Not found.' } }
				: this.size(existing) > 1000
					? { status: 409, data: { code: 'combo_too_large', message: 'The combo holds more than 1000 things, counted through the combos in it.' } }
					: { status: 200, data: this.flat(existing) }
		}
		if ((third === 'original' || third === 'mask') && method === 'PUT' && existing !== undefined) {
			const file = options.body as Blob
			this.uploads.push({ path, type: file.type, size: file.size })
			Object.assign(existing, third === 'original'
				? { has_original: true, displayed: 'original', width: 30, height: 40 }
				: { has_mask: true, displayed: existing.has_pretty === true ? 'pretty' : 'cutout', pretty_stale: existing.has_pretty })
			Object.assign(existing, { version: Number(existing.version) + 1, etag: this.etag() })
			return { status: 200, data: this.present(collection, existing) }
		}
		if (third === 'mask' && method === 'DELETE' && existing !== undefined) {
			Object.assign(existing, { has_mask: false, displayed: existing.has_pretty === true ? 'pretty' : 'original', pretty_stale: existing.has_pretty, version: Number(existing.version) + 1, etag: this.etag() })
			return { status: 200, data: this.present(collection, existing) }
		}
		if (third === 'white' && existing !== undefined) {
			Object.assign(existing, { white: method === 'PUT' ? (options.body as { white: string }).white : null, pretty_stale: existing.has_pretty, version: Number(existing.version) + 1, etag: this.etag() })
			return { status: 200, data: this.present(collection, existing) }
		}
		if (third === 'pretty' && method === 'DELETE' && existing !== undefined) {
			Object.assign(existing, path.endsWith('/stale')
				? { pretty_stale: false }
				: { has_pretty: false, pretty_stale: false, displayed: existing.has_mask === true ? 'cutout' : 'original' })
			Object.assign(existing, { version: Number(existing.version) + 1, etag: this.etag() })
			return { status: 200, data: this.present(collection, existing) }
		}
		if (method === 'GET') {
			return existing === undefined
				? { status: 404, data: { code: 'not_found', message: 'Not found.' } }
				: { status: 200, data: this.present(collection, existing) }
		}
		const sent = (options.headers?.['If-Match'] ?? '').replaceAll('"', '')
		if (existing !== undefined && (options.headers?.['If-None-Match'] === '*' || (sent !== '' && sent !== existing.etag))) {
			return { status: 412, data: { code: 'etag_mismatch', message: 'Changed by someone else.', current: existing } }
		}
		if (method === 'DELETE') {
			if (existing === undefined) {
				return { status: 404, data: { code: 'not_found', message: 'Not found.' } }
			}
			rows.splice(index, 1)
			return { status: 204, data: null }
		}
		if (method === 'PUT') {
			const row = this.complete(collection, { ...(options.body as Record<string, unknown>), id: second }, existing ?? null)
			if (existing === undefined) {
				rows.push(row)
			} else {
				rows[index] = row
			}
			return { status: existing === undefined ? 201 : 200, data: this.present(collection, row) }
		}
		return { status: 405, data: { code: 'method_not_allowed', message: '' } }
	}

	private now(): string {
		this.clock += 1000
		return new Date(this.clock).toISOString()
	}

	private etag(): string {
		counter += 1
		return counter.toString(16).padStart(32, '0')
	}

	private complete(collection: Collection, fields: Record<string, unknown> & { id: string }, existing: Row | null): Row {
		this.clock += 1000
		const now = new Date(this.clock).toISOString()
		const defaults: Record<string, unknown> = {
			layers: { position: this.rows.layers.length },
			'storage-places': { parent: null, note: null },
			'care-kinds': { resets_wear_counter: true, position: this.rows['care-kinds'].length },
			categories: { parent: null, position: this.rows.categories.length, default_layer: null, wears_before_care: null, icon: null, body_zone: null },
			attributes: { options: null, unit: null, position: this.rows.attributes.length },
			items: {
				name: null,
				quantity: 1,
				wears_before_care: null,
				brand: null,
				size_label: null,
				colours: [],
				materials: [],
				tags: [],
				notes: null,
				storage_place: null,
				state: 'active',
				state_note: null,
				retired_reason: null,
				attributes: {},
				orphaned: {},
				wear_count: 0,
				last_worn: null,
				wears_since_care: 0,
				care_due: false,
				cost_per_wear: null,
			},
			conditions: { since: now.slice(0, 10), note: null, resolved_at: null },
			photos: { condition: null, role: 'main', position: this.rows.photos.length, width: null, height: null, has_original: false, has_mask: false, has_pretty: false, pretty_stale: false, white: null, missing: false, displayed: null, version: 1 },
			combos: { note: null, tags: [], listed: false, members: [] },
			'wear-events': { time: null, status: 'worn', outfit: null, outfit_wardrobe: null, occasion: null, note: null, rating: null, logged_by: 'alice', items: [], partial: false },
			'care-events': { note: null, items: [], logged_by: 'alice' },
			'packing-lists': { from: null, to: null, note: null, members: [] },
		}[collection] as Record<string, unknown>
		const row = {
			wardrobe: OWN,
			...defaults,
			...(existing ?? {}),
			...Object.fromEntries(Object.entries(fields).filter(([, value]) => value !== undefined)),
			created_at: existing?.created_at ?? now,
			updated_at: now,
			etag: this.etag(),
		} as Row
		if (row.wardrobe === null) {
			row.wardrobe = OWN
		}
		if (collection === 'combos') {
			row.members = (row.members as Array<Record<string, unknown>>).map((member) => ({
				missing: false,
				item: null,
				item_wardrobe: null,
				combo: null,
				combo_wardrobe: null,
				category: null,
				layer: null,
				keep_layers: true,
				placement: null,
				...member,
				id: member.id ?? id(),
			}))
		}
		if (collection === 'packing-lists') {
			row.members = (row.members as Array<Record<string, unknown>>).map((member) => ({ item: null, combo: null, packed: false, ...member, id: member.id ?? id() }))
		}
		if (collection === 'wear-events') {
			row.items = (row.items as Array<Record<string, unknown> | string>).map((worn) => (typeof worn === 'string' ? worn : { layer: null, ...worn, item_wardrobe: worn.item_wardrobe ?? row.wardrobe }))
		}
		if (collection === 'items') {
			row.purchase = { date: null, price: null, currency: null, shop: null, second_hand: false, ...(row.purchase as object | null ?? {}) }
			row.orphaned = row.orphaned ?? {}
			if (existing === null || existing.state !== row.state) {
				row.state_since = fields.state_since ?? now.slice(0, 10)
				const history = this.states[row.id] ??= []
				history.push({ state: row.state, state_note: row.state_note, retired_reason: row.retired_reason, since: row.state_since, recorded_at: now })
			} else {
				row.state_since = row.state_since ?? existing.state_since
			}
		}
		return row
	}

	/**
	 * How many things a combo holds, counted through the combos in it, up
	 * to a little above the server's limit.
	 *
	 * @param combo the combo
	 * @param sizes of the combos that were counted already
	 */
	private size(combo: Row, sizes = new Map<unknown, number>()): number {
		if (!sizes.has(combo.id)) {
			sizes.set(combo.id, 0)
			const counts = (combo.members as Array<Record<string, unknown>>).map((member) => {
				const inner = this.rows.combos.find((row) => row.id === member.combo)
				return inner === undefined ? 1 : this.size(inner, sizes)
			})
			sizes.set(combo.id, Math.min(1001, counts.reduce((sum, count) => sum + count, 0)))
		}
		return sizes.get(combo.id)!
	}

	/**
	 * A combo taken apart, as the server does it: each item once, with
	 * the layer it is worn in.
	 *
	 * @param combo the combo
	 * @param once whether an item that is in it twice is there once
	 */
	private flat(combo: Row, once = true) {
		const items: Array<Record<string, unknown>> = []
		const slots: Array<Record<string, unknown>> = []
		const missing: Array<Record<string, unknown>> = []
		const ref = (layer: unknown) => {
			const found = this.rows.layers.find((row) => row.id === layer)
			return found === undefined ? null : { id: found.id, wardrobe: found.wardrobe, name: found.name, position: found.position }
		}
		const usual = (category: unknown): unknown => {
			const found = this.rows.categories.find((row) => row.id === category)
			return found === undefined ? null : found.default_layer
		}
		const most = (inner: Row): unknown => {
			const layers = this.flat(inner, false).items.flatMap((entry) => (entry.layer === null ? [] : [entry.layer as { id: string, position: number }]))
			const count = (layer: { id: string }) => layers.filter((other) => other.id === layer.id).length
			return layers.sort((a, b) => count(b) - count(a) || a.position - b.position)[0]?.id ?? null
		}
		const walk = (members: Array<Record<string, unknown>>, path: string[], forced: unknown, seen: string[]) => {
			for (const member of members) {
				const here = [...path, String(member.id)]
				if (member.missing === true) {
					missing.push({ layer: ref(forced ?? member.layer), path: here })
				} else if (member.type === 'item') {
					const item = this.rows.items.find((row) => row.id === member.item)
					if (item !== undefined && !(once && items.some((entry) => entry.item === item.id))) {
						items.push({ item: item.id, wardrobe: item.wardrobe, state: item.state, layer: ref(forced ?? member.layer ?? usual(item.category)), path: here })
					}
				} else if (member.type === 'slot') {
					slots.push({ category: member.category, wardrobe: this.rows.categories.find((row) => row.id === member.category)?.wardrobe, layer: ref(forced ?? member.layer ?? usual(member.category)), path: here })
				} else {
					const inner = this.rows.combos.find((row) => row.id === member.combo)
					if (inner !== undefined && !seen.includes(inner.id)) {
						walk(inner.members as Array<Record<string, unknown>>, here, forced ?? (member.keep_layers === false ? member.layer ?? most(inner) : null), [...seen, inner.id])
					}
				}
			}
		}
		walk(combo.members as Array<Record<string, unknown>>, [], null, [combo.id])
		return { items, slots, missing }
	}

	/**
	 * Ends an attempt that is pending, as the provider would.
	 *
	 * @param attempt its id
	 * @param error why it failed, or null if it is done
	 */
	finish(attempt: string, error: string | null = null): void {
		const row = this.attempts.find((candidate) => candidate.id === attempt)
		if (row === undefined) {
			throw new Error(`No attempt ${attempt}.`)
		}
		Object.assign(row, { status: error === null ? 'done' : 'failed', error, finished_at: this.now() })
		if (error !== null) {
			this.prettifier.used--
		}
	}

	private settings(): Record<string, unknown> {
		const { provider, model, has_key: hasKey, monthly_limit: limit } = this.prettifier
		return {
			provider,
			providers: [
				{ id: 'gemini', name: 'Google Gemini API', default_model: 'gemini-model', needs_key: true },
				{ id: 'fake', name: 'Fake', default_model: 'fake-1', needs_key: false },
			],
			model,
			has_key: hasKey,
			monthly_limit: limit,
			available: provider !== null && (provider === 'fake' || hasKey) && limit > 0,
		}
	}

	private pretty(method: string, [first, second, third]: Array<string | undefined>, query: Query, body: Record<string, unknown> | undefined): Answer {
		const missing = { status: 404, data: { code: 'not_found', message: 'Not found.' } }
		const { monthly_limit: limit, used } = this.prettifier
		const available = this.settings().available === true
		if (first === 'prettifier') {
			return { status: 200, data: { available, monthly_limit: limit, used, left: Math.max(0, limit - used) } }
		}
		if (first === 'admin') {
			if (!this.admin) {
				return { status: 403, data: { code: 'forbidden', message: 'Only an administrator may do this.' } }
			}
			if (method === 'PUT' && body !== undefined) {
				const { key, ...rest } = body
				Object.assign(this.prettifier, rest, typeof key === 'string' ? { has_key: key !== '' } : {})
			}
			return { status: 200, data: this.settings() }
		}
		if (second === undefined) {
			const items = this.attempts.filter((attempt) => attempt.photo === query.photo).reverse()
			return { status: 200, data: { items: items.map((attempt) => this.attempt(attempt)), next_cursor: null } }
		}
		const index = this.attempts.findIndex((attempt) => attempt.id === second)
		const existing = this.attempts[index]
		if (method === 'PUT' && existing === undefined) {
			const photo = this.rows.photos.find((candidate) => candidate.id === body?.photo)
			if (photo === undefined) {
				return missing
			}
			if (!available) {
				return { status: 409, data: { code: 'prettifier_not_configured', message: 'The prettifier is not set up on this server.' } }
			}
			if (photo.has_mask !== true) {
				return { status: 409, data: { code: 'no_cutout', message: 'The photo has no cut-out.' } }
			}
			if (used >= limit) {
				return { status: 429, data: { code: 'prettifier_limit_reached', message: 'Used up.', limit, used } }
			}
			this.prettifier.used++
			const row = { id: second, wardrobe: photo.wardrobe, photo: photo.id, status: 'pending', hint: body?.hint ?? null, error: null, stale: false, requested_by: 'alice', created_at: this.now(), finished_at: null, etag: '', updated_at: '' }
			this.attempts.push(row)
			return { status: 201, data: this.attempt(row) }
		}
		if (existing === undefined) {
			return missing
		}
		if (method === 'DELETE') {
			this.attempts.splice(index, 1)
			return { status: 204, data: null }
		}
		if (third === 'accept') {
			const photo = this.rows.photos.find((candidate) => candidate.id === existing.photo)
			if (existing.status !== 'done' || photo === undefined) {
				return { status: 409, data: { code: 'attempt_not_done', message: 'The attempt has no image.' } }
			}
			Object.assign(photo, { has_pretty: true, pretty_stale: existing.stale, pretty_attempt: existing.id, displayed: 'pretty', version: Number(photo.version) + 1, etag: this.etag() })
			return { status: 200, data: this.present('photos', photo) }
		}
		return { status: 200, data: this.attempt(existing) }
	}

	private attempt(row: Row): Record<string, unknown> {
		const photo = this.rows.photos.find((candidate) => candidate.id === row.photo)
		const rest: Record<string, unknown> = { ...row }
		delete rest.etag
		delete rest.updated_at
		return { ...rest, accepted: photo?.has_pretty === true && photo.pretty_attempt === row.id }
	}

	private present(collection: Collection, row: Row): Row {
		if (collection === 'combos') {
			const flat = this.size(row) > 1000 ? { items: [], missing: [] } : this.flat(row)
			return { ...row, unavailable_items: flat.items.filter((entry) => entry.state === 'retired').length + flat.missing.length }
		}
		if (collection !== 'items') {
			return row
		}
		const photo = this.rows.photos
			.filter((candidate) => candidate.item === row.id && candidate.role === 'main' && candidate.has_original === true)
			.sort((a, b) => Number(a.position) - Number(b.position))[0]
		return {
			...row,
			photo: photo === undefined ? null : { id: photo.id, version: photo.version, has_mask: photo.has_mask, has_pretty: photo.has_pretty },
			open_conditions: this.rows.conditions.filter((condition) => condition.item === row.id && condition.resolved_at === null).length,
		}
	}

	private below(collection: 'categories' | 'storage-places', top: string): string[] {
		const ids = [top]
		for (const current of ids) {
			ids.push(...this.rows[collection].filter((row) => row.parent === current).map((row) => row.id))
		}
		return ids
	}

	private filter(collection: Collection, query: Query): Row[] {
		let rows = [...this.rows[collection]]
		if (typeof query.wardrobe === 'string') {
			rows = rows.filter((row) => row.wardrobe === query.wardrobe)
		}
		if (query.mine === true) {
			rows = rows.filter((row) => this.wardrobes.some((wardrobe) => wardrobe.id === row.wardrobe && (wardrobe.shared !== true || wardrobe.merged === true)))
		}
		if (typeof query.item === 'string') {
			rows = rows.filter((row) => row.item === query.item || (Array.isArray(row.items) && row.items.some((worn) => worn === query.item || worn?.item === query.item)))
		}
		if (collection === 'attributes' && typeof query.category === 'string') {
			rows = rows.filter((row) => row.category === query.category)
		}
		if (collection === 'conditions' && query.open === true) {
			rows = rows.filter((row) => row.resolved_at === null)
		}
		if (collection === 'combos') {
			if (typeof query.listed === 'boolean') {
				rows = rows.filter((row) => row.listed === query.listed)
			}
			if (typeof query.tag === 'string') {
				rows = rows.filter((row) => (row.tags as string[]).includes(String(query.tag)))
			}
			rows.sort((a, b) => String(a.name).localeCompare(String(b.name), 'en'))
		}
		if (collection === 'wear-events') {
			rows = rows.filter((row) => (typeof query.from !== 'string' || String(row.date) >= query.from)
				&& (typeof query.to !== 'string' || String(row.date) <= query.to)
				&& (typeof query.status !== 'string' || row.status === query.status))
			rows.sort((a, b) => `${String(a.date)} ${String(a.time ?? '')}`.localeCompare(`${String(b.date)} ${String(b.time ?? '')}`))
		}
		if (collection === 'packing-lists') {
			rows.sort((a, b) => String(a.name).localeCompare(String(b.name), 'en'))
		}
		if (collection === 'photos') {
			rows.sort((a, b) => Number(a.position) - Number(b.position))
		}
		if (collection !== 'items') {
			return rows
		}
		const state = typeof query.state === 'string' ? query.state : ''
		if (state === '') {
			rows = rows.filter((row) => row.state !== 'retired')
		} else if (state !== 'all') {
			rows = rows.filter((row) => state.split(',').includes(String(row.state)))
		}
		if (typeof query.category === 'string') {
			const ids = this.below('categories', query.category)
			rows = rows.filter((row) => ids.includes(String(row.category)))
		}
		if (typeof query.storage_place === 'string') {
			const ids = this.below('storage-places', query.storage_place)
			rows = rows.filter((row) => ids.includes(String(row.storage_place)))
		}
		if (typeof query.q === 'string') {
			const words = query.q.toLowerCase().split(/\s+/).filter((word) => word !== '')
			rows = rows.filter((row) => words.every((word) => JSON.stringify([row.name, row.brand, row.notes, row.tags]).toLowerCase().includes(word)))
		}
		if (typeof query.tag === 'string') {
			rows = rows.filter((row) => (row.tags as string[]).includes(String(query.tag)))
		}
		if (typeof query.brand === 'string') {
			rows = rows.filter((row) => row.brand === query.brand)
		}
		if (typeof query.colour === 'string') {
			rows = rows.filter((row) => (row.colours as Array<{ name: string }>).some((colour) => colour.name === query.colour))
		}
		if (query.care_due === true) {
			rows = rows.filter((row) => row.care_due === true)
		}
		if (typeof query.condition === 'string') {
			const open = (row: Row) => this.rows.conditions.some((condition) => condition.item === row.id && condition.resolved_at === null)
			rows = rows.filter((row) => open(row) === (query.condition === 'open'))
		}
		const sort = typeof query.sort === 'string' ? query.sort : '-created_at'
		const column = sort.replace(/^-/, '')
		// Items without a value come last, whatever the direction.
		rows.sort((a, b) => {
			const [one, other] = [a[column] ?? null, b[column] ?? null]
			if (one === null || other === null) {
				return Number(one === null) - Number(other === null)
			}
			return String(one).localeCompare(String(other), 'en', { numeric: true }) * (sort.startsWith('-') ? -1 : 1)
		})
		return rows
	}

	private suggestions(field: string): Array<{ value: string, count: number }> {
		const values = this.rows.items.flatMap((row): string[] => {
			switch (field) {
				case 'brand': return row.brand === null ? [] : [String(row.brand)]
				case 'size_label': return row.size_label === null ? [] : [String(row.size_label)]
				case 'tag': return row.tags as string[]
				case 'colour': return (row.colours as Array<{ name: string }>).map((colour) => colour.name)
				case 'material': return (row.materials as Array<{ material: string }>).map((material) => material.material)
				case 'shop': return [(row.purchase as { shop: string | null }).shop].filter((shop): shop is string => shop !== null)
				default: return []
			}
		})
		return [...new Set(values)].sort().map((value) => ({ value, count: values.filter((other) => other === value).length }))
	}
}

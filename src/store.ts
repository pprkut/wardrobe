// SPDX-FileCopyrightText: Copyright 2026  Heinz Wiesinger, Amsterdam, The Netherlands
// SPDX-License-Identifier: AGPL-3.0-or-later

import type { InjectionKey } from 'vue'
import type { Api } from './api/api.ts'
import type { Attribute, CareKind, Category, Entity, Layer, StoragePlace, Wardrobe } from './api/types.ts'

import { inject, reactive } from 'vue'
import { t } from './l10n.ts'

export type Scope = 'all' | 'mine'

const SCOPE_KEY = 'wardrobe.scope'

/**
 * What the user chose in this browser the last time.
 */
function readScope(): Scope {
	try {
		return localStorage.getItem(SCOPE_KEY) === 'mine' ? 'mine' : 'all'
	} catch {
		return 'all'
	}
}

/**
 * What every view needs and what rarely changes: the wardrobes the user
 * may see and their lists. Loaded once, and again by whoever changes a
 * list.
 */
export class Store {
	wardrobes: Wardrobe[] = []
	layers: Layer[] = []
	places: StoragePlace[] = []
	careKinds: CareKind[] = []
	categories: Category[] = []
	attributes: Attribute[] = []
	loaded = false
	/** What the lists show: everything the user may see, or only their own and what they merged. */
	scope: Scope = readScope()

	constructor(readonly api: Api) {}

	/**
	 * Chooses what the lists show, and remembers it in this browser.
	 *
	 * @param scope everything, or only the user's own and merged things
	 */
	setScope(scope: Scope): void {
		this.scope = scope
		try {
			localStorage.setItem(SCOPE_KEY, scope)
		} catch {
			// Without storage the choice holds until the page is left.
		}
	}

	/** Whether there is anything to tell apart: a wardrobe of someone else that isn't merged. */
	get hasMarked(): boolean {
		return this.wardrobes.some((wardrobe) => wardrobe.shared && !wardrobe.merged)
	}

	/** For the query of a list that knows `mine`. */
	get mine(): true | null {
		return this.scope === 'mine' && this.hasMarked ? true : null
	}

	/**
	 * Whose wardrobe a thing is in, if it is to be marked: null for the
	 * user's own and for what they merged.
	 *
	 * @param wardrobe the wardrobe's id
	 */
	sharedBy(wardrobe: string): string | null {
		const found = this.wardrobes.find((candidate) => candidate.id === wardrobe)
		return found !== undefined && found.shared && !found.merged ? found.owner.display_name : null
	}

	/**
	 * A name for where there is no room for a mark, as in a list to
	 * choose from: with the owner, if the thing is someone else's.
	 *
	 * @param wardrobe the wardrobe the thing is in
	 * @param name what the thing is called
	 */
	named(wardrobe: string, name: string): string {
		const owner = this.sharedBy(wardrobe)
		return owner === null ? name : t('wardrobe', '{name} (shared by {owner})', { name, owner })
	}

	/**
	 * Whether the lists show the things of a wardrobe, as the user chose.
	 *
	 * @param wardrobe the wardrobe's id
	 */
	shows(wardrobe: string): boolean {
		return this.scope === 'all' || this.sharedBy(wardrobe) === null
	}

	async load(): Promise<void> {
		const [wardrobes, layers, places, careKinds, categories, attributes] = await Promise.all([
			this.api.all<Wardrobe>('/wardrobes'),
			this.api.all<Layer>('/layers'),
			this.api.all<StoragePlace>('/storage-places'),
			this.api.all<CareKind>('/care-kinds'),
			this.api.all<Category>('/categories'),
			this.api.all<Attribute>('/attributes'),
		])
		Object.assign(this, { wardrobes, layers, places, careKinds, categories, attributes, loaded: true })
	}

	/**
	 * Reads the layers and categories again, for who goes by them in what
	 * is written: others may have changed them since the app was loaded.
	 */
	async loadLayers(): Promise<void> {
		const [layers, categories] = await Promise.all([this.api.all<Layer>('/layers'), this.api.all<Category>('/categories')])
		Object.assign(this, { layers, categories })
	}

	/** The user's own wardrobe. */
	get own(): Wardrobe | undefined {
		return this.wardrobes.find((wardrobe) => wardrobe.permission === 'owner')
	}

	/**
	 * Whether the user may change what is in a wardrobe.
	 *
	 * @param wardrobe its id
	 */
	canEdit(wardrobe: string): boolean {
		const found = this.wardrobes.find((candidate) => candidate.id === wardrobe)
		return found !== undefined && found.permission !== 'view'
	}

	category(wardrobe: string, id: string | null): Category | undefined {
		return this.categories.find((category) => category.wardrobe === wardrobe && category.id === id)
	}

	/**
	 * The definitions that hold for the items of a category: its own and
	 * those of the categories above it, from the top down.
	 *
	 * @param wardrobe the wardrobe of the category
	 * @param id the category
	 */
	attributesFor(wardrobe: string, id: string | null): Attribute[] {
		const chain: string[] = []
		for (let category = this.category(wardrobe, id); category !== undefined && !chain.includes(category.id); category = this.category(wardrobe, category.parent)) {
			chain.unshift(category.id)
		}
		return chain.flatMap((category) => this.attributes
			.filter((attribute) => attribute.wardrobe === wardrobe && attribute.category === category)
			.sort((a, b) => a.position - b.position))
	}
}

export interface TreeEntry<T> {
	entity: T
	depth: number
	/** The names from the top down to this one. */
	path: string[]
}

/**
 * A list of things with a `parent` as a tree, in the order to show it.
 *
 * @param entities the things, of one wardrobe
 * @param order how siblings are ordered
 */
export function tree<T extends Entity & { name: string, parent: string | null }>(entities: T[], order: (a: T, b: T) => number): TreeEntry<T>[] {
	const result: TreeEntry<T>[] = []
	const ids = new Set(entities.map((entity) => entity.id))
	const walk = (parent: string | null, depth: number, path: string[]) => {
		for (const entity of entities.filter((candidate) => (candidate.parent !== null && ids.has(candidate.parent) ? candidate.parent : null) === parent).sort(order)) {
			if (result.some((entry) => entry.entity === entity)) {
				continue
			}
			result.push({ entity, depth, path: [...path, entity.name] })
			walk(entity.id, depth + 1, [...path, entity.name])
		}
	}
	walk(null, 0, [])
	return result
}

export const STORE: InjectionKey<Store> = Symbol('wardrobe store')

/**
 * The store of the app this component is in.
 */
export function useStore(): Store {
	const store = inject(STORE)
	if (store === undefined) {
		throw new Error('No store was provided.')
	}
	return store
}

/**
 * A store whose changes the views follow.
 *
 * @param api the API to read from
 */
export function createStore(api: Api): Store {
	return reactive(new Store(api)) as Store
}

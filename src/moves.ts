// SPDX-FileCopyrightText: Copyright 2026  Heinz Wiesinger, Amsterdam, The Netherlands
// SPDX-License-Identifier: AGPL-3.0-or-later

import type { Entity } from './api/types.ts'
import type { Store } from './store.ts'
import type { useTask } from './task.ts'

import { ref } from 'vue'

interface Placed extends Entity {
	parent?: string | null
	position: number
}

type Place = Pick<Placed, 'parent' | 'position'>

interface Options<T> {
	/** The path of the list in the API. */
	path: string
	find: (id: string) => T | undefined
	/** An entry is somewhere else now, here. */
	placed?: (entity: T, was: Place) => void
	/** An entry is written, and has a new version. */
	written?: (entity: T, was: string) => void
	/** Everything is written, or something failed and is back. */
	ended?: (ok: boolean) => void
}

/**
 * Puts entries of a list somewhere else: here at once, and on the server
 * after that, one after the other.
 *
 * @param store where the entries are
 * @param task what shows how the writing goes
 * @param options the list
 */
export function useMoves<T extends Placed>(store: Store, task: ReturnType<typeof useTask>, options: Options<T>) {
	/** Entries that were moved here and are not written yet. */
	const moved = new Set<string>()
	/** Where the server has the entries that are being moved. */
	const stored = new Map<string, Place>()
	const writing = ref(false)

	/**
	 * @param entity an entry
	 * @param place where it goes
	 */
	function put(entity: T, place: Place): void {
		const was = placeOf(entity)
		Object.assign(entity, place)
		options.placed?.(entity, was)
	}

	/**
	 * @param changes the entries that move, as they are to be
	 */
	function move(changes: (Place & { id: string })[]): void {
		if (task.busy.value && !writing.value) {
			// Something else is being written, and the lists are read after it.
			return
		}
		for (const change of changes) {
			const entity = options.find(change.id)
			if (entity === undefined) {
				continue
			}
			if (!stored.has(change.id)) {
				stored.set(change.id, placeOf(entity))
			}
			moved.add(change.id)
			put(entity, placeOf(change))
		}
		if (moved.size > 0 && !writing.value) {
			void write()
		}
	}

	/**
	 * Writes what was moved, and what is moved in the meantime too.
	 */
	async function write(): Promise<void> {
		writing.value = true
		const ok = await task.run(async () => {
			for (let [id] = moved; id !== undefined; [id] = moved) {
				moved.delete(id)
				const entity = options.find(id)
				if (entity === undefined) {
					continue
				}
				const place = placeOf(entity)
				const was = entity.etag
				const { etag } = await store.api.put<T>(`/${options.path}/${id}`, { ...entity }, was)
				entity.etag = etag
				stored.set(id, place)
				options.written?.(entity, was)
			}
		})
		if (!ok) {
			// Back to what the server has, as far as is known here, and then
			// as it says. What failed is still said.
			const failure = task.error.value
			moved.clear()
			for (const [id, place] of stored) {
				const entity = options.find(id)
				if (entity !== undefined) {
					put(entity, place)
				}
			}
			await task.run(() => store.load())
			task.error.value = failure
		}
		stored.clear()
		writing.value = false
		options.ended?.(ok)
	}

	return { move }
}

/**
 * @param entry an entry of a tree, or of a list, which has no parents
 */
function placeOf(entry: Place): Place {
	return entry.parent === undefined ? { position: entry.position } : { parent: entry.parent, position: entry.position }
}

// SPDX-FileCopyrightText: Copyright 2026  Heinz Wiesinger, Amsterdam, The Netherlands
// SPDX-License-Identifier: AGPL-3.0-or-later

import type { Item, ItemStateName } from './api/types.ts'

import { today } from './text.ts'

/**
 * Whether an item is out of the closet for a while and comes back when
 * someone puts it there: nothing does that by itself (decision 0015).
 *
 * @param item the item
 */
export function comesBack(item: Item): boolean {
	return item.state === 'wearing' || item.state === 'in_care'
}

/**
 * An item with another state: from today, and without what was noted
 * about the last one.
 *
 * @param item the item as it was read
 * @param state its new state
 */
export function withState(item: Item, state: ItemStateName): Item {
	return { ...item, state, state_since: today(), state_note: null, retired_reason: state === 'retired' ? 'other' : null }
}

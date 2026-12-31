// SPDX-FileCopyrightText: Copyright 2026  Heinz Wiesinger, Amsterdam, The Netherlands
// SPDX-License-Identifier: AGPL-3.0-or-later

import type { Category, Item } from './api/types.ts'

import { getCanonicalLocale } from '@nextcloud/l10n'
import { t } from './l10n.ts'

/**
 * What an item is called: its name, or else its brand and category.
 *
 * @param item the item
 * @param category its category, if known
 */
export function itemName(item: Pick<Item, 'name' | 'brand'>, category: Category | undefined): string {
	if (item.name !== null && item.name !== '') {
		return item.name
	}
	const parts = [item.brand, category?.name].filter((part): part is string => part !== null && part !== undefined && part !== '')
	return parts.length > 0 ? parts.join(' ') : t('wardrobe', 'Unnamed item')
}

/**
 * How many digits a currency has after the point.
 *
 * @param currency its ISO 4217 code
 */
export function minorDigits(currency: string | null): number {
	try {
		return new Intl.NumberFormat('en', { style: 'currency', currency: currency ?? 'EUR' }).resolvedOptions().maximumFractionDigits ?? 2
	} catch {
		return 2
	}
}

/**
 * An amount in minor units as people write it.
 *
 * @param amount in minor units
 * @param currency its ISO 4217 code
 */
export function money(amount: number, currency: string | null): string {
	const value = amount / 10 ** minorDigits(currency)
	try {
		return new Intl.NumberFormat(getCanonicalLocale(), { style: 'currency', currency: currency ?? 'EUR' }).format(value)
	} catch {
		return `${value.toFixed(minorDigits(currency))} ${currency ?? ''}`.trim()
	}
}

/**
 * A calendar date as people write it.
 *
 * @param date as YYYY-MM-DD
 */
export function day(date: string | null): string {
	if (date === null) {
		return ''
	}
	const parsed = new Date(`${date.slice(0, 10)}T00:00:00Z`)
	return Number.isNaN(parsed.getTime()) ? date : new Intl.DateTimeFormat(getCanonicalLocale(), { dateStyle: 'medium', timeZone: 'UTC' }).format(parsed)
}

/**
 * Today where the user is, as the server writes a date. The server can't
 * know that day: for hours around midnight it is another one there.
 */
export function today(): string {
	const now = new Date()
	return [String(now.getFullYear()).padStart(4, '0'), String(now.getMonth() + 1).padStart(2, '0'), String(now.getDate()).padStart(2, '0')].join('-')
}

/**
 * A day some days before or after another.
 *
 * @param date as YYYY-MM-DD
 * @param days how many days later; negative for earlier
 */
export function shiftDay(date: string, days: number): string {
	const shifted = new Date(`${date}T00:00:00Z`)
	shifted.setUTCDate(shifted.getUTCDate() + days)
	return shifted.toISOString().slice(0, 10)
}

/**
 * The names of the things the API names in English.
 */
export function labels(): Record<string, Record<string, string>> {
	return {
		state: {
			active: t('wardrobe', 'In my closet'),
			wearing: t('wardrobe', 'Wearing'),
			stored: t('wardrobe', 'In long-term storage'),
			in_care: t('wardrobe', 'In care'),
			at_repair: t('wardrobe', 'At repair'),
			lent: t('wardrobe', 'Lent'),
			wanted: t('wardrobe', 'Wanted'),
			retired: t('wardrobe', 'Retired'),
		},
		retired: {
			sold: t('wardrobe', 'Sold'),
			donated: t('wardrobe', 'Donated'),
			discarded: t('wardrobe', 'Discarded'),
			other: t('wardrobe', 'Other'),
		},
		condition: {
			damaged: t('wardrobe', 'Damaged'),
			no_longer_fits: t('wardrobe', 'No longer fits'),
			other: t('wardrobe', 'Other'),
		},
		role: {
			main: t('wardrobe', 'Main picture'),
			label: t('wardrobe', 'Label'),
			detail: t('wardrobe', 'Detail'),
			damage: t('wardrobe', 'Damage'),
			worn: t('wardrobe', 'Worn'),
		},
		zone: {
			head: t('wardrobe', 'Head'),
			top: t('wardrobe', 'Upper body'),
			bottom: t('wardrobe', 'Lower body'),
			feet: t('wardrobe', 'Feet'),
			whole: t('wardrobe', 'Whole body'),
			hand: t('wardrobe', 'Hands'),
			other: t('wardrobe', 'Elsewhere'),
		},
		type: {
			text: t('wardrobe', 'Text'),
			number: t('wardrobe', 'Number'),
			boolean: t('wardrobe', 'Yes or no'),
			date: t('wardrobe', 'Date'),
			choice: t('wardrobe', 'One of several'),
			choices: t('wardrobe', 'Several of several'),
			measurement: t('wardrobe', 'Measurement'),
		},
	}
}

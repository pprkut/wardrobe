// SPDX-FileCopyrightText: Copyright 2026  Heinz Wiesinger, Amsterdam, The Netherlands
// SPDX-License-Identifier: AGPL-3.0-or-later

import { n as plural, t as translate } from '@nextcloud/l10n'

type Values = Record<string, string | number>

/**
 * Nextcloud's functions escape what they fill in and clean the result,
 * for text that is put into a page as HTML. Vue puts text in as text, so
 * the name "Levi's" would be shown as "Levi&#39;s".
 */
const AS_TEXT = { escape: false, sanitize: false }

/**
 * A text in the user's language.
 *
 * @param app the app, whose name the texts are collected by
 * @param text the text in English
 * @param values what is filled in for `{name}`
 */
export function t(app: string, text: string, values: Values = {}): string {
	return translate(app, text, values, AS_TEXT)
}

/**
 * The same for a text that depends on a number, filled in for `%n`.
 *
 * @param app the app
 * @param one the text for one
 * @param many the text for any other number
 * @param number the number
 * @param values what is filled in for `{name}`
 */
export function n(app: string, one: string, many: string, number: number, values: Values = {}): string {
	return plural(app, one, many, number, values, AS_TEXT)
}

// SPDX-FileCopyrightText: Copyright 2026  Heinz Wiesinger, Amsterdam, The Netherlands
// SPDX-License-Identifier: AGPL-3.0-or-later

import type { Answer, Query, RequestOptions, Transport } from './api.ts'
import type { Grantee } from './types.ts'

import axios from '@nextcloud/axios'
import { generateOcsUrl, generateUrl } from '@nextcloud/router'

/**
 * A query without the values that say nothing.
 *
 * @param query the query
 */
function clean(query: Query = {}): Record<string, string> {
	const result: Record<string, string> = {}
	for (const [key, value] of Object.entries(query)) {
		if (value !== null && value !== undefined && value !== '') {
			result[key] = String(value)
		}
	}
	return result
}

/**
 * The API over HTTP, in the session of the browser: `@nextcloud/axios`
 * adds the request token.
 */
export class HttpTransport implements Transport {
	private readonly base = generateUrl('/apps/wardrobe/api/v1')

	async request(method: string, path: string, options: RequestOptions = {}): Promise<Answer> {
		const answer = axios.request({
			responseType: options.file === true ? 'blob' : 'json',
			method,
			url: this.base + path,
			params: clean(options.query),
			data: options.body,
			headers: options.headers,
			// An error of the API is an answer, not an exception.
			validateStatus: () => true,
		})
		let response
		try {
			response = await answer
		} catch {
			// What is still thrown is that no answer came.
			return { status: 0, data: null }
		}
		if (options.file === true && response.status >= 400) {
			// The error came as a file too.
			try {
				return { status: response.status, data: JSON.parse(await (response.data as Blob).text()) }
			} catch {
				return { status: response.status, data: null }
			}
		}
		return { status: response.status, data: response.data }
	}

	async sharees(search: string): Promise<Grantee[]> {
		// Share types 0 and 1 are users and groups (OCP\Share\IShare).
		const response = await axios.get(generateOcsUrl('core/autocomplete/get'), {
			params: { search, itemType: 'wardrobe', 'shareTypes[]': [0, 1], limit: 10, format: 'json' },
			validateStatus: () => true,
		})
		const found: unknown = response.data?.ocs?.data
		if (response.status >= 400 || !Array.isArray(found)) {
			// Without the search the id can still be typed.
			return []
		}
		return (found as Array<{ id: string, label: string, source: string }>)
			.filter((entry) => entry.source === 'users' || entry.source === 'groups')
			.map((entry) => ({ type: entry.source === 'groups' ? 'group' : 'user', id: entry.id, display_name: entry.label }))
	}

	url(path: string, query: Query = {}): string {
		const params = new URLSearchParams(clean(query)).toString()
		return this.base + path + (params === '' ? '' : '?' + params)
	}
}

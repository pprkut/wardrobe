// SPDX-FileCopyrightText: Copyright 2026  Heinz Wiesinger, Amsterdam, The Netherlands
// SPDX-License-Identifier: AGPL-3.0-or-later

import type { Answer, Query, Transport } from './api.ts'

import axios from '@nextcloud/axios'
import { generateUrl } from '@nextcloud/router'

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

	async request(method: string, path: string, options: { query?: Query, body?: unknown, headers?: Record<string, string> } = {}): Promise<Answer> {
		const answer = axios.request({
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
		return { status: response.status, data: response.data }
	}

	url(path: string, query: Query = {}): string {
		const params = new URLSearchParams(clean(query)).toString()
		return this.base + path + (params === '' ? '' : '?' + params)
	}
}

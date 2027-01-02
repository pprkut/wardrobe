// SPDX-FileCopyrightText: Copyright 2026  Heinz Wiesinger, Amsterdam, The Netherlands
// SPDX-License-Identifier: AGPL-3.0-or-later

import type { Grantee, Page } from './types.ts'

export type Query = Record<string, string | number | boolean | null | undefined>

export interface Answer {
	/** The HTTP status, or 0 if there was no answer. */
	status: number
	data: unknown
}

export interface RequestOptions {
	query?: Query
	body?: unknown
	headers?: Record<string, string>
	/** The answer is a file, and is wanted as it is. */
	file?: boolean
}

/**
 * What carries a request to the server. The web UI has one that speaks
 * HTTP (http.ts); the tests have one that keeps everything in memory
 * (testing/FakeServer.ts).
 */
export interface Transport {
	request(method: string, path: string, options?: RequestOptions): Promise<Answer>
	/**
	 * The users and groups of this Nextcloud that a search finds, as far
	 * as the server lets this user look them up. That is Nextcloud's own
	 * search, not a part of the app's API.
	 */
	sharees(search: string): Promise<Grantee[]>
	/** The address of something an element loads by itself, like an image. */
	url(path: string, query?: Query): string
}

/**
 * An answer of the API that is an error (api/openapi.yaml, `Error`).
 */
export class ApiError extends Error {
	constructor(
		readonly status: number,
		readonly code: string,
		message: string,
		readonly fields: Record<string, string> = {},
		readonly count: number | null = null,
		readonly limit: number | null = null,
	) {
		super(message)
	}
}

interface ErrorBody {
	code?: string
	message?: string
	fields?: Record<string, string>
	count?: number
	limit?: number
}

/**
 * The API as the views use it: lists, entities by id, writes that say
 * which version they change.
 */
export class Api {
	constructor(private readonly transport: Transport) {}

	private async ask<T>(method: string, path: string, options: RequestOptions = {}): Promise<T> {
		// A filter without a value is no filter.
		const query = Object.fromEntries(Object.entries(options.query ?? {}).filter(([, value]) => value !== null && value !== undefined && value !== ''))
		const answer = await this.transport.request(method, path, { ...options, query })
		if (answer.status === 0) {
			throw new ApiError(0, 'unreachable', '')
		}
		if (answer.status >= 400) {
			const body = (answer.data ?? {}) as ErrorBody
			throw new ApiError(answer.status, body.code ?? 'unknown', body.message ?? '', body.fields ?? {}, body.count ?? null, body.limit ?? null)
		}
		return answer.data as T
	}

	list<T>(path: string, query: Query = {}): Promise<Page<T>> {
		return this.ask<Page<T>>('GET', path, { query })
	}

	/**
	 * Every entry of a list, following the cursor.
	 *
	 * @param path the list
	 * @param query its filters
	 */
	async all<T>(path: string, query: Query = {}): Promise<T[]> {
		const items: T[] = []
		let cursor: string | null = null
		do {
			const page: Page<T> = await this.list<T>(path, { ...query, limit: 200, cursor })
			items.push(...page.items)
			cursor = page.next_cursor
		} while (cursor !== null)
		return items
	}

	get<T>(path: string, query: Query = {}): Promise<T> {
		return this.ask<T>('GET', path, { query })
	}

	/**
	 * Makes an entity, or changes the version the client has seen.
	 *
	 * @param path the path with the id
	 * @param body the entity
	 * @param etag the etag of the version that is changed; null to make one
	 */
	put<T>(path: string, body: unknown, etag: string | null): Promise<T> {
		const headers: Record<string, string> = etag === null ? { 'If-None-Match': '*' } : { 'If-Match': `"${etag}"` }
		return this.ask<T>('PUT', path, { body, headers })
	}

	/**
	 * A write to something that has no versions: a request that is sent
	 * again does the same.
	 *
	 * @param path the path
	 * @param body what to write
	 * @param query what else the path needs
	 */
	write<T>(path: string, body: unknown, query: Query = {}): Promise<T> {
		return this.ask<T>('PUT', path, { body, query })
	}

	post<T>(path: string, body: unknown): Promise<T> {
		return this.ask<T>('POST', path, { body })
	}

	/**
	 * Changes some fields of something.
	 *
	 * @param path the path
	 * @param body the fields
	 */
	patch<T>(path: string, body: unknown): Promise<T> {
		return this.ask<T>('PATCH', path, { body })
	}

	/**
	 * Reads a file the server makes, like an export.
	 *
	 * @param path the path
	 */
	download(path: string): Promise<Blob> {
		return this.ask<Blob>('GET', path, { file: true })
	}

	/**
	 * Sends a file to something that reads it, like the import.
	 *
	 * @param path where to
	 * @param file the file
	 * @param query what else the path needs
	 */
	send<T>(path: string, file: Blob, query: Query = {}): Promise<T> {
		return this.ask<T>('POST', path, { query, body: file, headers: { 'Content-Type': file.type !== '' ? file.type : 'application/zip' } })
	}

	sharees(search: string): Promise<Grantee[]> {
		return this.transport.sharees(search)
	}

	/**
	 * A request that takes something away and answers with what is left.
	 *
	 * @param path the path
	 * @param query what else the path needs
	 */
	take<T>(path: string, query: Query = {}): Promise<T> {
		return this.ask<T>('DELETE', path, { query })
	}

	async remove(path: string, entity: { wardrobe: string, etag: string }): Promise<void> {
		await this.ask('DELETE', path, { query: { wardrobe: entity.wardrobe }, headers: { 'If-Match': `"${entity.etag}"` } })
	}

	/**
	 * Sends a file as it is.
	 *
	 * @param path where to
	 * @param file the file
	 * @param query what else the path needs
	 */
	upload<T>(path: string, file: Blob, query: Query = {}): Promise<T> {
		return this.ask<T>('PUT', path, { query, body: file, headers: { 'Content-Type': file.type } })
	}

	/**
	 * The address of the image a photo is displayed with.
	 *
	 * @param photo the photo: its id, its wardrobe and the version to show
	 * @param photo.id its id
	 * @param photo.wardrobe its wardrobe
	 * @param photo.version its version, which makes the address cacheable
	 * @param size the longer side, in pixels
	 * @param file which of its files
	 */
	image(photo: { id: string, wardrobe: string, version: number }, size: 128 | 256 | 512 | 1024, file: 'displayed' | 'original' | 'mask' | 'cutout' | 'pretty' = 'displayed'): string {
		return this.transport.url(`/photos/${photo.id}/${file}`, { wardrobe: photo.wardrobe, size, v: photo.version })
	}

	/**
	 * The address of the image of an attempt of the prettifier.
	 *
	 * @param attempt its id
	 * @param size the longer side, in pixels
	 */
	attemptImage(attempt: string, size: 128 | 256 | 512 | 1024): string {
		return this.transport.url(`/pretty-attempts/${attempt}/image`, { size })
	}
}

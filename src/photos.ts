// SPDX-FileCopyrightText: Copyright 2026  Heinz Wiesinger, Amsterdam, The Netherlands
// SPDX-License-Identifier: AGPL-3.0-or-later

import type { Api } from './api/api.ts'
import type { Item, Photo } from './api/types.ts'

import { ApiError } from './api/api.ts'
import { newId } from './uuid.ts'

/**
 * The address of an item's picture as it is put on top of others: cut out,
 * if it is. Null without a photo.
 *
 * @param api the API
 * @param item the item
 * @param size the longer side, in pixels
 */
export function cutout(api: Api, item: Item | null, size: 128 | 256 | 512 | 1024): string | null {
	return item === null || item.photo === null
		? null
		: api.image({ ...item.photo, wardrobe: item.wardrobe }, size, item.photo.has_mask ? 'cutout' : 'displayed')
}

/** The kinds of image the server reads. */
export const IMAGE_TYPES = ['image/jpeg', 'image/png', 'image/webp']

/**
 * Adds a photo to an item: its record, then its file. If the file is
 * refused, the record goes too, as a photo without its image is of no use
 * to anyone; what is thrown is why the image was refused.
 *
 * An answer can get lost after the server did what it was asked. So what
 * is there is looked at before a failure is one, and a caller who tries
 * the same file again gives the same id: then it is never there twice.
 *
 * @param api the API
 * @param item the item
 * @param item.id its id
 * @param item.wardrobe its wardrobe
 * @param role what the photo shows
 * @param file the image
 * @param id the id of the photo
 */
export async function addPhoto(api: Api, item: { id: string, wardrobe: string }, role: string, file: Blob, id: string = newId()): Promise<void> {
	try {
		try {
			await api.put<Photo>(`/photos/${id}`, { wardrobe: item.wardrobe, item: item.id, role }, null)
		} catch (error) {
			// The record is there from an earlier try.
			if (!(error instanceof ApiError) || error.code !== 'etag_mismatch') {
				throw error
			}
		}
		// The same image again changes nothing.
		await api.upload(`/photos/${id}/original`, file, { wardrobe: item.wardrobe })
	} catch (error) {
		const left = await api.get<Photo>(`/photos/${id}`, { wardrobe: item.wardrobe }).catch(() => null)
		if (left?.has_original) {
			return
		}
		if (left !== null) {
			await api.remove(`/photos/${id}`, left).catch(() => {})
		}
		throw error
	}
}

/**
 * Takes back what a failed try may have left of a photo.
 *
 * @param api the API
 * @param wardrobe the wardrobe of the photo
 * @param id the id it was tried with
 */
export async function takeBack(api: Api, wardrobe: string, id: string): Promise<void> {
	try {
		await api.remove(`/photos/${id}`, await api.get<Photo>(`/photos/${id}`, { wardrobe }))
	} catch (error) {
		if (!(error instanceof ApiError) || error.code !== 'not_found') {
			throw error
		}
	}
}

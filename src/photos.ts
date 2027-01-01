// SPDX-FileCopyrightText: Copyright 2026  Heinz Wiesinger, Amsterdam, The Netherlands
// SPDX-License-Identifier: AGPL-3.0-or-later

import type { Api } from './api/api.ts'
import type { Photo } from './api/types.ts'

import { newId } from './uuid.ts'

/** The kinds of image the server reads. */
export const IMAGE_TYPES = ['image/jpeg', 'image/png', 'image/webp']

/**
 * Adds a photo to an item: its record, then its file. If the file is
 * refused, the record goes too, as a photo without its image is of no use
 * to anyone; what is thrown is why the image was refused.
 *
 * @param api the API
 * @param item the item
 * @param item.id its id
 * @param item.wardrobe its wardrobe
 * @param role what the photo shows
 * @param file the image
 */
export async function addPhoto(api: Api, item: { id: string, wardrobe: string }, role: string, file: Blob): Promise<void> {
	const id = newId()
	const photo = await api.put<Photo>(`/photos/${id}`, { wardrobe: item.wardrobe, item: item.id, role }, null)
	try {
		await api.upload(`/photos/${id}/original`, file, { wardrobe: item.wardrobe })
	} catch (error) {
		await api.remove(`/photos/${id}`, photo).catch(() => {})
		throw error
	}
}

// SPDX-FileCopyrightText: Copyright 2026  Heinz Wiesinger, Amsterdam, The Netherlands
// SPDX-License-Identifier: AGPL-3.0-or-later

import { ref } from 'vue'
import { ApiError } from './api/api.ts'
import { t } from './l10n.ts'

/**
 * What a view shows of a request it made: that it runs, and how it
 * failed. The message goes into a live region, the fields next to their
 * inputs.
 */
export function useTask() {
	const busy = ref(false)
	const error = ref('')
	const fields = ref<Record<string, string>>({})
	/** The status of the answer that failed, or 0. */
	const status = ref(0)

	/**
	 * Runs a request; false if it failed.
	 *
	 * @param work the request
	 */
	async function run(work: () => Promise<void>): Promise<boolean> {
		busy.value = true
		error.value = ''
		fields.value = {}
		status.value = 0
		try {
			await work()
			return true
		} catch (thrown) {
			if (!(thrown instanceof ApiError)) {
				throw thrown
			}
			fields.value = thrown.fields
			status.value = thrown.status
			error.value = describe(thrown)
			return false
		} finally {
			busy.value = false
		}
	}

	return { busy, error, fields, status, run }
}

/**
 * An error of the API in the user's words.
 *
 * @param error the error
 */
export function describe(error: ApiError): string {
	switch (error.code) {
		case 'unreachable':
			return t('wardrobe', 'The server can\'t be reached. Check the connection and try again.')
		case 'etag_mismatch':
			return t('wardrobe', 'Someone else changed this in the meantime. Reload and try again.')
		case 'in_use':
			return t('wardrobe', 'This is still in use ({count} times) and can\'t be deleted.', { count: error.count ?? 0 })
		case 'validation_failed':
			return t('wardrobe', 'Some values are not valid.')
		case 'not_found':
			return t('wardrobe', 'This doesn\'t exist, or is not shared with you.')
		case 'forbidden':
			return t('wardrobe', 'You may look at this wardrobe, but not change it.')
		case 'prettifier_not_configured':
			return t('wardrobe', 'Pretty images are not set up on this server. An administrator can do that.')
		case 'no_cutout':
			return t('wardrobe', 'The photo has no cut-out yet. Cut it out first.')
		case 'prettifier_limit_reached':
			return t('wardrobe', 'This month\'s {limit} attempts are used up.', { limit: error.limit ?? 0 })
		case 'not_an_archive':
			return t('wardrobe', 'The file is not an archive of a wardrobe.')
		case 'files_locked':
			return t('wardrobe', 'The files are in use at the moment. Wait a little and try again.')
		case 'image_too_large':
			return t('wardrobe', 'An image is too large.')
		case 'attempt_not_done':
			return t('wardrobe', 'This attempt has no image.')
		default:
			return error.message !== '' ? error.message : t('wardrobe', 'The server answered with an error ({status}).', { status: error.status })
	}
}

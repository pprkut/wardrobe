// SPDX-FileCopyrightText: Copyright 2026  Heinz Wiesinger, Amsterdam, The Netherlands
// SPDX-License-Identifier: AGPL-3.0-or-later

import { flushPromises } from '@vue/test-utils'
import { afterEach, expect, test, vi } from 'vitest'
import SettingsView from './SettingsView.vue'
import { button, cleanup, field, show, unnamed, world } from '../testing/mount.ts'

afterEach(() => {
	cleanup()
	vi.restoreAllMocks()
})

test('the folder for photos is shown and changed, and what is wrong with it is said', async () => {
	const w = world()
	const { wrapper } = await show(SettingsView, w.server)
	const folder = field(wrapper, 'Folder for photos in your files')
	expect((folder.element as HTMLInputElement).value).toBe('Wardrobe')
	expect(unnamed(wrapper)).toEqual([])

	await folder.setValue(' Photos/Clothes ')
	await wrapper.find('form').trigger('submit')
	await flushPromises()
	expect(w.server.sent('PUT', /^\/settings$/).body).toEqual({ photo_folder: 'Photos/Clothes' })
	expect(wrapper.find('[role="status"]').text()).toBe('Saved.')

	w.server.fail('PUT', /^\/settings$/, 422, { code: 'validation_failed', message: 'Invalid.', fields: { photo_folder: 'Must be a folder in your files, like Wardrobe or Photos/Wardrobe.' } })
	await folder.setValue('../elsewhere')
	await wrapper.find('form').trigger('submit')
	await flushPromises()
	expect(wrapper.find('#wdr-settings-folder-error').text()).toBe('Must be a folder in your files, like Wardrobe or Photos/Wardrobe.')
	expect(folder.attributes('aria-invalid')).toBe('true')
})

test('the wardrobe is exported as a file for the browser to keep', async () => {
	const w = world()
	const made = vi.fn<(blob: Blob) => string>(() => 'blob:archive')
	const revoked = vi.fn()
	vi.stubGlobal('URL', Object.assign(URL, { createObjectURL: made, revokeObjectURL: revoked }))
	const clicked: string[] = []
	vi.spyOn(HTMLAnchorElement.prototype, 'click').mockImplementation(function(this: HTMLAnchorElement) {
		clicked.push(`${this.getAttribute('href')} as ${this.download}`)
	})
	const { wrapper } = await show(SettingsView, w.server)
	await button(wrapper, 'Export my wardrobe').trigger('click')
	await flushPromises()
	expect(made.mock.calls[0]![0].type).toBe('application/zip')
	expect(clicked).toHaveLength(1)
	expect(clicked[0]).toMatch(/^blob:archive as wardrobe-\d{4}-\d{2}-\d{2}\.zip$/)
	expect(revoked).toHaveBeenCalledWith('blob:archive')
	expect(wrapper.find('[role="status"]').text()).toBe('The export is with your downloads.')

	w.server.fail('GET', /^\/export$/, 500, { code: 'internal', message: '' })
	await button(wrapper, 'Export my wardrobe').trigger('click')
	await flushPromises()
	expect(wrapper.find('[role="status"]').text()).toBe('The server answered with an error (500).')
	expect(clicked).toHaveLength(1)
})

test('an archive is imported with a choice for what is there already, and what was read is shown', async () => {
	const w = world()
	w.server.importResult = { empty: false, created: { items: 3, photos: 2, layers: 5 }, replaced: { items: 1 }, skipped: { categories: 4 }, dropped_references: 2 }
	const { wrapper, store } = await show(SettingsView, w.server)
	const picker = field(wrapper, 'Archive')
	const archive = new File(['zip'], 'wardrobe.zip', { type: 'application/zip' })
	Object.defineProperty(picker.element, 'files', { value: [archive], configurable: true })
	await picker.trigger('change')
	await field(wrapper, 'What is in the wardrobe already').setValue('replace')
	const loads = w.server.requests.length
	await wrapper.findAll('form')[1]!.trigger('submit')
	await flushPromises()

	const sent = w.server.sent('POST', /^\/import$/)
	expect(sent.query).toEqual({ mode: 'replace' })
	expect(sent.headers['Content-Type']).toBe('application/zip')
	expect(w.server.uploads).toEqual([{ path: '/import', type: 'application/zip', size: 3 }])
	expect(wrapper.find('[role="status"]').text()).toBe('The archive was read.')
	expect(wrapper.findAll('table tbody tr').map((row) => row.findAll('th, td').map((cell) => cell.text()))).toEqual([
		['Items', '3', '1', '0'],
		['Photos', '2', '0', '0'],
		['Categories', '0', '0', '4'],
	])
	expect(wrapper.text()).toContain('2 references to things the wardrobe doesn\'t have were left out.')
	// The lists of every view were read again.
	expect(w.server.requests.slice(loads).some((request) => request.path === '/categories')).toBe(true)
	expect(store.loaded).toBe(true)
	expect(unnamed(wrapper)).toEqual([])

	// What is not an archive is said in the user's words.
	Object.defineProperty(picker.element, 'files', { value: [new File(['text'], 'notes.txt', { type: 'text/plain' })], configurable: true })
	await picker.trigger('change')
	w.server.fail('POST', /^\/import$/, 422, { code: 'not_an_archive', message: 'The file is not an archive of a wardrobe.' })
	await wrapper.findAll('form')[1]!.trigger('submit')
	await flushPromises()
	expect(wrapper.find('[role="status"]').text()).toBe('The file is not an archive of a wardrobe.')
	expect(wrapper.find('table').exists()).toBe(false)

	// Nor is it the archive's fault if the files are in use.
	w.server.fail('POST', /^\/import$/, 423, { code: 'files_locked', message: 'The files are in use at the moment. Try again.' })
	await wrapper.findAll('form')[1]!.trigger('submit')
	await flushPromises()
	expect(wrapper.find('[role="status"]').text()).toBe('The files are in use at the moment. Wait a little and try again.')
})

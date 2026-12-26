// SPDX-FileCopyrightText: Copyright 2026  Heinz Wiesinger, Amsterdam, The Netherlands
// SPDX-License-Identifier: AGPL-3.0-or-later

import { flushPromises } from '@vue/test-utils'
import { afterEach, expect, test } from 'vitest'
import SharingView from './SharingView.vue'
import { button, cleanup, field, show, unnamed, world } from '../testing/mount.ts'

afterEach(cleanup)

test('a wardrobe is shared with a user or a group, and the grant is changed and taken away', async () => {
	const w = world()
	const { wrapper } = await show(SharingView, w.server)
	expect(wrapper.text()).toContain('You share your wardrobe with nobody.')
	expect(wrapper.text()).toContain('Nobody shares a wardrobe with you.')
	expect(unnamed(wrapper)).toEqual([])

	// Who the typed name could be is looked up, by the kind that is chosen.
	await field(wrapper, 'Account name').setValue('ca')
	await flushPromises()
	expect(wrapper.findAll('datalist option').map((option) => [option.attributes('value'), option.text()])).toEqual([['carol', 'Carol']])

	// A name nobody has is said next to the field.
	await field(wrapper, 'Account name').setValue('nobody')
	await wrapper.find('form').trigger('submit')
	await flushPromises()
	expect(wrapper.findAll('.wdr-error').map((error) => error.text()).filter((text) => text !== '')).toEqual(['Some values are not valid.', 'There is no such user.'])
	expect(field(wrapper, 'Account name').attributes('aria-invalid')).toBe('true')

	await field(wrapper, 'Account name').setValue('bob')
	await wrapper.find('form').trigger('submit')
	await flushPromises()
	let sent = w.server.sent('PUT', /^\/grants\//)
	expect(sent.headers['If-None-Match']).toBe('*')
	expect(sent.body).toEqual({ scope: 'wardrobe', grantee: { type: 'user', id: 'bob' }, permission: 'view' })
	expect(wrapper.find('[role="status"]').text()).toBe('Your wardrobe is now shared with Bob.')
	expect((field(wrapper, 'Account name').element as HTMLInputElement).value).toBe('')

	await field(wrapper, 'With').setValue('group')
	await field(wrapper, 'Name of the group').setValue('family')
	await field(wrapper, 'May').setValue('edit')
	await wrapper.find('form').trigger('submit')
	await flushPromises()
	expect(wrapper.findAll('tbody tr').map((row) => [row.find('th').text().replace(/\s+/g, ' '), (row.find('select').element as HTMLSelectElement).value])).toEqual([['Bob', 'view'], ['Family Group', 'edit']])
	expect(unnamed(wrapper)).toEqual([])

	const etag = w.server.grants[0]!.etag
	const may = wrapper.find('select[aria-label="What Bob may do"]')
	await may.setValue('edit')
	await flushPromises()
	sent = w.server.sent('PUT', /^\/grants\//)
	expect(sent.headers['If-Match']).toBe(`"${String(etag)}"`)
	expect(sent.body).toEqual({ scope: 'wardrobe', scope_ref: null, grantee: { type: 'user', id: 'bob' }, permission: 'edit' })
	expect(w.server.grants[0]!.permission).toBe('edit')

	// A change that fails is said, and the select shows what holds.
	w.server.fail('PUT', /^\/grants\//, 412, { code: 'etag_mismatch', message: 'Changed.' })
	await wrapper.find('select[aria-label="What Bob may do"]').setValue('view')
	await flushPromises()
	expect(wrapper.find('[role="status"]').text()).toBe('Someone else changed this in the meantime. Reload and try again.')
	expect((wrapper.find('select[aria-label="What Bob may do"]').element as HTMLSelectElement).value).toBe('edit')

	await button(wrapper, 'Stop sharing with Bob').trigger('click')
	await flushPromises()
	expect(w.server.grants.map((grant) => (grant.grantee as { id: string }).id)).toEqual(['family'])
	expect(wrapper.find('[role="status"]').text()).toBe('Your wardrobe is no longer shared with Bob.')
	expect(wrapper.findAll('tbody tr')).toHaveLength(1)
})

test('what was received is listed with who it came through, and merged by choice', async () => {
	const w = world()
	const bobs = w.server.share({ id: 'bob', display_name: 'Bob' }, 'edit')
	w.server.share({ id: 'carol', display_name: 'Carol' }, 'view', { type: 'group', id: 'family', display_name: 'Family' })
	const { wrapper, store } = await show(SharingView, w.server)
	const rows = () => wrapper.findAll('section:last-of-type tbody tr').map((row) => [
		...row.findAll('th, td').slice(0, 3).map((cell) => cell.text()),
		(row.find('input').element as HTMLInputElement).checked,
	])
	expect(rows()).toEqual([['Bob', 'Look and change', 'You', false], ['Carol', 'Look', 'The group Family', false]])
	expect(unnamed(wrapper)).toEqual([])
	expect(store.sharedBy(bobs.wardrobe)).toBe('Bob')

	const merge = field(wrapper, 'Show the things of Bob among my own')
	;(merge.element as HTMLInputElement).checked = true
	await merge.trigger('change')
	await flushPromises()
	expect(w.server.writes.at(-1)).toBe(`PATCH /received-grants/${bobs.wardrobe}/${bobs.grant}`)
	expect(rows().map((row) => row[3])).toEqual([true, false])
	// The other views learn of it through the store.
	expect(store.sharedBy(bobs.wardrobe)).toBeNull()
	expect(store.hasMarked).toBe(true)

	const again = field(wrapper, 'Show the things of Bob among my own')
	;(again.element as HTMLInputElement).checked = false
	await again.trigger('change')
	await flushPromises()
	expect(store.sharedBy(bobs.wardrobe)).toBe('Bob')
})

test('what the administrator doesn\'t allow is said in the server\'s words, and a grant shows what holds', async () => {
	const w = world()
	const { wrapper } = await show(SharingView, w.server)
	await field(wrapper, 'Account name').setValue('bob')
	await wrapper.find('form').trigger('submit')
	await flushPromises()

	w.server.fail('PUT', /^\/grants\//, 403, { code: 'sharing_restricted', message: 'Sharing is not allowed for you.' })
	await wrapper.find('select[aria-label="What Bob may do"]').setValue('edit')
	await flushPromises()
	expect(wrapper.find('[role="status"]').text()).toBe('Sharing is not allowed for you.')
	expect((wrapper.find('select[aria-label="What Bob may do"]').element as HTMLSelectElement).value).toBe('view')
})

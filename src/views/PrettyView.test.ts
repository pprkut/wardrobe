// SPDX-FileCopyrightText: Copyright 2026  Heinz Wiesinger, Amsterdam, The Netherlands
// SPDX-License-Identifier: AGPL-3.0-or-later

import { flushPromises } from '@vue/test-utils'
import { afterEach, beforeEach, expect, test, vi } from 'vitest'
import ItemView from './ItemView.vue'
import PrettyView from './PrettyView.vue'
import { button, cleanup, field, show, unnamed, world } from '../testing/mount.ts'

beforeEach(() => {
	vi.useFakeTimers()
})

afterEach(() => {
	cleanup()
	vi.useRealTimers()
})

/**
 * A wardrobe with an item whose photo has a cut-out.
 */
function pictured() {
	const w = world()
	const shirt = w.server.seed('items', { category: w.tops.id, name: 'Striped shirt' })
	const photo = w.server.seed('photos', { item: shirt.id, has_original: true, has_mask: true, displayed: 'cutout' })
	return { ...w, shirt, photo }
}

/**
 * Lets the time until the next question about a pending attempt pass.
 */
async function later(): Promise<void> {
	await vi.advanceTimersByTimeAsync(3000)
	await flushPromises()
}

test('an attempt is asked for, waited for and then used', async () => {
	const { server, photo } = pictured()
	const { wrapper } = await show(PrettyView, server, { wardrobe: photo.wardrobe, id: photo.id })

	expect(wrapper.text()).toContain('Only the cut-out and your hint are sent')
	expect(wrapper.text()).toContain('20 of 20 attempts left this month.')
	expect(wrapper.text()).toContain('No attempts yet.')
	expect(wrapper.find('img[alt="The cut-out, which is what is sent"]').attributes('src')).toContain(`/photos/${photo.id}/cutout`)
	expect(unnamed(wrapper)).toEqual([])

	await field(wrapper, 'A hint, if you like (for instance: keep the print exactly)').setValue('  Keep the stripes.  ')
	await wrapper.find('form').trigger('submit')
	await flushPromises()

	const sent = server.sent('PUT', /^\/pretty-attempts\//)
	expect(sent.body).toEqual({ photo: photo.id, wardrobe: photo.wardrobe, hint: 'Keep the stripes.' })
	expect(wrapper.text()).toContain('Being made …')
	expect(wrapper.text()).toContain('Hint: Keep the stripes.')
	expect(wrapper.text()).toContain('19 of 20 attempts left this month.')
	expect(wrapper.find('[role="status"]').text()).toContain('Asked for.')
	const attempt = server.attempts[0]!.id

	// Nothing yet; then the provider answers.
	await later()
	expect(wrapper.text()).toContain('Being made …')
	server.finish(attempt)
	await later()
	expect(wrapper.text()).not.toContain('Being made …')
	expect(wrapper.find('[role="status"]').text()).toBe('An attempt is ready.')
	expect(wrapper.find('img[alt="Attempt 1"]').attributes('src')).toContain(`/pretty-attempts/${attempt}/image`)
	// Nobody is waiting any more: no more questions.
	const asked = server.requests.length
	await later()
	expect(server.requests.length).toBe(asked)

	await button(wrapper, 'Use attempt 1').trigger('click')
	await flushPromises()
	expect(server.writes).toContain(`POST /pretty-attempts/${attempt}/accept`)
	expect(wrapper.text()).toContain('In use')
	expect(wrapper.find('img[alt="The pretty image in use"]').attributes('src')).toContain(`/photos/${photo.id}/pretty`)
	expect(wrapper.findAll('button').map((found) => found.attributes('aria-label'))).not.toContain('Use attempt 1')
	expect(unnamed(wrapper)).toEqual([])

	// Discarding the attempt leaves the photo its image.
	await button(wrapper, 'Discard attempt 1').trigger('click')
	await flushPromises()
	expect(wrapper.text()).toContain('No attempts yet.')
	expect(wrapper.find('img[alt="The pretty image in use"]').exists()).toBe(true)

	await button(wrapper, 'Stop using it').trigger('click')
	await flushPromises()
	expect(server.writes).toContain(`DELETE /photos/${photo.id}/pretty`)
	expect(wrapper.find('img[alt="The pretty image in use"]').exists()).toBe(false)
})

test('a failed attempt says why, in words', async () => {
	const { server, photo } = pictured()
	const { wrapper } = await show(PrettyView, server, { wardrobe: photo.wardrobe, id: photo.id })
	const failures: Record<string, string> = {
		provider_refused: 'The service would not make an image of this.',
		provider_rejected_key: 'The service does not accept the server\'s key.',
		provider_busy: 'The service is busy.',
		provider_failed: 'Something went wrong on the way.',
		not_configured: 'Pretty images were switched off in the meantime.',
		photo_gone: 'The photo or its cut-out was no longer there.',
	}

	for (const [error, words] of Object.entries(failures)) {
		await wrapper.find('form').trigger('submit')
		await flushPromises()
		server.finish(server.attempts.at(-1)!.id, error)
		await later()
		expect(wrapper.find('[role="status"]').text()).toContain(words)
		expect(wrapper.find('ol li').text()).toContain(words)
		expect(wrapper.find('ol li').text()).toContain('It did not count.')
	}
	expect(wrapper.text()).toContain('20 of 20 attempts left this month.')
	expect(wrapper.findAll('button').some((found) => (found.attributes('aria-label') ?? '').startsWith('Use attempt'))).toBe(false)
})

test('what stands in the way is said before anything is asked', async () => {
	const { server, photo, shirt } = pictured()

	server.prettifier.provider = null
	let shown = await show(PrettyView, server, { wardrobe: photo.wardrobe, id: photo.id })
	expect(shown.wrapper.text()).toContain('Pretty images are not set up on this server.')
	expect(button(shown.wrapper, 'Ask for a pretty image').attributes('disabled')).toBeDefined()
	cleanup()

	server.prettifier.provider = 'fake'
	server.prettifier.used = 20
	shown = await show(PrettyView, server, { wardrobe: photo.wardrobe, id: photo.id })
	expect(shown.wrapper.text()).toContain('This month\'s 20 attempts are used up.')
	expect(shown.wrapper.text()).toContain('0 of 20 attempts left this month.')
	expect(button(shown.wrapper, 'Ask for a pretty image').attributes('disabled')).toBeDefined()
	cleanup()

	server.prettifier.used = 0
	const plain = server.seed('photos', { item: shirt.id, has_original: true, displayed: 'original' })
	shown = await show(PrettyView, server, { wardrobe: plain.wardrobe, id: plain.id })
	expect(shown.wrapper.text()).toContain('The photo has no cut-out yet.')
	expect(button(shown.wrapper, 'Ask for a pretty image').attributes('disabled')).toBeDefined()
	expect(button(shown.wrapper, 'Cut out').exists()).toBe(true)
	expect(server.writes).toEqual([])
})

test('the server\'s refusal is shown in the user\'s words', async () => {
	const { server, photo } = pictured()
	const { wrapper } = await show(PrettyView, server, { wardrobe: photo.wardrobe, id: photo.id })

	// Used up by another device since the page was read.
	server.prettifier.used = 20
	await wrapper.find('form').trigger('submit')
	await flushPromises()
	expect(wrapper.find('[role="status"]').text()).toBe('This month\'s 20 attempts are used up.')
	expect(wrapper.find('[role="status"]').classes()).toContain('wdr-error')
	expect(server.attempts).toEqual([])

	server.prettifier.used = 0
	server.fail('PUT', /^\/pretty-attempts\//, 422, { code: 'validation_failed', message: 'Not valid.', fields: { hint: 'Must be one line.' } })
	await wrapper.find('form').trigger('submit')
	await flushPromises()
	expect(wrapper.find('#wdr-pretty-hint-error').text()).toBe('Must be one line.')
	expect(field(wrapper, 'A hint, if you like (for instance: keep the print exactly)').attributes('aria-describedby')).toBe('wdr-pretty-hint-error')
})

test('an image that is older than the cut-out is marked, and the mark can be dismissed', async () => {
	const { server, photo } = pictured()
	Object.assign(photo, { has_pretty: true, pretty_stale: true, displayed: 'pretty' })
	const { wrapper } = await show(PrettyView, server, { wardrobe: photo.wardrobe, id: photo.id })

	expect(wrapper.text()).toContain('The cut-out was changed after this image was made.')
	await button(wrapper, 'It still fits').trigger('click')
	await flushPromises()
	expect(server.writes).toEqual([`DELETE /photos/${photo.id}/pretty/stale`])
	expect(wrapper.text()).not.toContain('The cut-out was changed after this image was made.')
	expect(wrapper.find('img[alt="The pretty image in use"]').exists()).toBe(true)
})

test.each(['view', 'edit'] as const)('who is not the owner sees the image and no attempts (%s)', async (permission) => {
	const { server, photo } = pictured()
	Object.assign(photo, { has_pretty: true, displayed: 'pretty' })
	server.wardrobes[0]!.permission = permission
	const { wrapper } = await show(PrettyView, server, { wardrobe: photo.wardrobe, id: photo.id })

	expect(wrapper.find('img[alt="The pretty image in use"]').exists()).toBe(true)
	expect(wrapper.find('form').exists()).toBe(false)
	expect(wrapper.text()).toContain('Only the owner of the item can have pretty images made.')
	expect(server.requests.some((request) => request.path.startsWith('/pretty-attempts'))).toBe(false)
	expect(wrapper.findAll('button').map((found) => found.text())).not.toContain('Stop using it')
})

test.each([['owner', true], ['edit', false]] as const)('pretty images are offered to the owner alone (%s)', async (permission, offered) => {
	const { server, photo, shirt } = pictured()
	server.wardrobes[0]!.permission = permission
	const { wrapper } = await show(ItemView, server, { wardrobe: shirt.wardrobe, id: shirt.id })

	const labels = wrapper.findAll('a, button').map((found) => found.attributes('aria-label'))
	expect(photo.has_original).toBe(true)
	expect(labels).toContain('Cut out photo 1')
	expect(labels.includes('Pretty image of photo 1')).toBe(offered)
})

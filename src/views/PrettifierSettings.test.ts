// SPDX-FileCopyrightText: Copyright 2026  Heinz Wiesinger, Amsterdam, The Netherlands
// SPDX-License-Identifier: AGPL-3.0-or-later

import { flushPromises } from '@vue/test-utils'
import { afterEach, expect, test } from 'vitest'
import PrettifierSettings from './PrettifierSettings.vue'
import { button, cleanup, field, show, unnamed, world } from '../testing/mount.ts'

afterEach(cleanup)

test('an administrator chooses the service, gives its key and sets the limit', async () => {
	const { server } = world()
	server.admin = true
	server.prettifier.provider = null
	const { wrapper } = await show(PrettifierSettings, server)

	expect(wrapper.text()).toContain('Pretty images are switched off.')
	expect(wrapper.text()).toContain('Only the cut-out and a short hint of the user are sent')
	// Without a service there is nothing to say about a model or a key.
	expect(wrapper.find('#wdr-prettifier-key').exists()).toBe(false)
	expect(unnamed(wrapper)).toEqual([])

	await field(wrapper, 'Service').setValue('gemini')
	expect(wrapper.text()).toContain('Model (empty for the default, gemini-model)')
	const key = field(wrapper, 'Key of the service')
	expect(key.attributes('type')).toBe('password')
	expect(key.attributes('autocomplete')).toBe('off')
	await key.setValue('an-invented-key')
	await field(wrapper, 'Attempts per user and month').setValue('5')
	await wrapper.find('form').trigger('submit')
	await flushPromises()

	expect(server.sent('PUT', /^\/admin\/prettifier$/).body).toEqual({ provider: 'gemini', model: null, monthly_limit: 5, key: 'an-invented-key' })
	expect(wrapper.text()).toContain('Pretty images are switched on.')
	expect(wrapper.find('[role="status"]').text()).toBe('Saved.')
	// The key is gone from the page, and nothing brings it back.
	expect(field(wrapper, 'A new key (a key is stored; empty keeps it)').element.value).toBe('')
	expect(wrapper.html()).not.toContain('an-invented-key')
	expect(unnamed(wrapper)).toEqual([])

	// Saving again leaves the key alone.
	await field(wrapper, 'Model (empty for the default, gemini-model)').setValue(' other-model ')
	await wrapper.find('form').trigger('submit')
	await flushPromises()
	expect(server.sent('PUT', /^\/admin\/prettifier$/).body).toEqual({ provider: 'gemini', model: 'other-model', monthly_limit: 5 })
	expect(server.prettifier.has_key).toBe(true)

	await button(wrapper, 'Remove the stored key').trigger('click')
	await flushPromises()
	expect(server.sent('PUT', /^\/admin\/prettifier$/).body).toEqual({ key: '' })
	expect(wrapper.text()).toContain('Pretty images are switched off.')
	expect(wrapper.find('[role="status"]').text()).toBe('The key was removed.')
})

test('what the server refuses is shown next to its field', async () => {
	const { server } = world()
	server.admin = true
	const { wrapper } = await show(PrettifierSettings, server)

	server.fail('PUT', /^\/admin\/prettifier$/, 422, { code: 'validation_failed', message: 'Not valid.', fields: { model: 'Must be the name of a model.' } })
	await wrapper.find('form').trigger('submit')
	await flushPromises()
	expect(wrapper.text()).toContain('Must be the name of a model.')
	expect(wrapper.find('[role="status"]').classes()).toContain('wdr-error')
})

test('for anyone else there is nothing here', async () => {
	const { server } = world()
	const { wrapper } = await show(PrettifierSettings, server)

	expect(wrapper.text()).toContain('Only an administrator can set this up.')
	expect(wrapper.find('form').exists()).toBe(false)
})

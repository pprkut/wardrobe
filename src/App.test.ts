// SPDX-FileCopyrightText: Copyright 2026  Heinz Wiesinger, Amsterdam, The Netherlands
// SPDX-License-Identifier: AGPL-3.0-or-later

import { flushPromises } from '@vue/test-utils'
import { afterEach, expect, test } from 'vitest'
import App from './App.vue'
import { cleanup, show, unnamed, world } from './testing/mount.ts'

afterEach(cleanup)

test('the app has a way to every view, and starts with the items', async () => {
	const w = world()
	w.server.seed('items', { name: 'A coat', category: w.clothing.id })
	const { wrapper, router } = await show(App, w.server)
	await router.push('/')
	await flushPromises()
	const links = wrapper.findAll('nav a, .app-navigation a').map((link) => [link.text(), link.attributes('href')])
	expect(links).toEqual([
		['Items', '/items'],
		['Outfits', '/outfits'],
		['Calendar', '/calendar'],
		['Packing lists', '/packing-lists'],
		['Statistics', '/statistics'],
		['Categories', '/categories'],
		['Storage places', '/storage-places'],
		['Kinds of care', '/care-kinds'],
	])
	expect(router.currentRoute.value.name).toBe('items')
	expect(wrapper.text()).toContain('A coat')

	for (const [path, heading] of [['/packing-lists', 'Packing lists'], ['/statistics', 'Statistics'], ['/calendar/new', 'Log or plan what is worn'], ['/categories', 'Categories'], ['/storage-places', 'Storage places'], ['/care-kinds', 'Kinds of care'], ['/items/new', 'New item']] as const) {
		await router.push(path)
		await flushPromises()
		expect(wrapper.find('h2').text()).toBe(heading)
		expect(unnamed(wrapper)).toEqual([])
	}
})

test('an error on loading is said, not swallowed', async () => {
	const w = world()
	const { wrapper } = await show(App, w.server, {}, () => {
		w.server.fail('GET', /^\/layers$/, 500, { code: 'internal', message: '' })
	})
	expect(wrapper.find('.notecard').text()).toBe('The server answered with an error (500).')
	expect(wrapper.find('h2').exists()).toBe(false)
})

test('going from one outfit to another shows the other', async () => {
	const w = world()
	const one = w.server.seed('combos', { name: 'Monday', listed: true })
	const other = w.server.seed('combos', { name: 'Tuesday', listed: true })
	const { wrapper, router } = await show(App, w.server)
	await router.push(`/outfits/${one.wardrobe}/${one.id}`)
	await flushPromises()
	expect(wrapper.find('h2').text()).toBe('Monday')
	await router.push(`/outfits/${other.wardrobe}/${other.id}`)
	await flushPromises()
	expect(wrapper.find('h2').text()).toBe('Tuesday')
})

test('an administrator is offered the settings of the prettifier, nobody else is', async () => {
	const w = world()
	w.server.admin = true
	// What the server's page says about the user (Nextcloud's initial state).
	document.body.insertAdjacentHTML('beforeend', `<input type="hidden" id="initial-state-wardrobe-admin" value="${btoa('true')}">`)
	try {
		const { wrapper, router } = await show(App, w.server)
		const links = wrapper.findAll('nav a, .app-navigation a').map((link) => link.text())
		expect(links.at(-1)).toBe('Pretty images (administration)')
		await router.push('/admin/prettifier')
		await flushPromises()
		expect(wrapper.find('h2').text()).toBe('Pretty images')
		expect(unnamed(wrapper)).toEqual([])
	} finally {
		document.getElementById('initial-state-wardrobe-admin')?.remove()
	}
})

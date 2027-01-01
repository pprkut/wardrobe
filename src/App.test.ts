// SPDX-FileCopyrightText: Copyright 2026  Heinz Wiesinger, Amsterdam, The Netherlands
// SPDX-License-Identifier: AGPL-3.0-or-later

import { flushPromises } from '@vue/test-utils'
import { afterEach, beforeEach, expect, test, vi } from 'vitest'
import App from './App.vue'
import { cleanup, dressed, field, show, unnamed, world } from './testing/mount.ts'

beforeEach(() => {
	vi.useFakeTimers({ toFake: ['Date'] })
	vi.setSystemTime(new Date(Date.UTC(2026, 2, 14, 9, 30)))
})

afterEach(() => {
	cleanup()
	vi.useRealTimers()
})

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
		['Sharing', '/sharing'],
		['Settings', '/settings'],
	])
	// Nothing is shared with the user: nothing to choose.
	expect(wrapper.find('#wdr-scope').exists()).toBe(false)
	expect(router.currentRoute.value.name).toBe('items')
	expect(wrapper.text()).toContain('A coat')

	for (const [path, heading] of [['/packing-lists', 'Packing lists'], ['/statistics', 'Statistics'], ['/calendar/new', 'Log or plan what is worn'], ['/categories', 'Categories'], ['/storage-places', 'Storage places'], ['/care-kinds', 'Kinds of care'], ['/items/new', 'Add item'], ['/sharing', 'Sharing'], ['/settings', 'Settings']] as const) {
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

test('another choice of what to show leaves every form as it is', async () => {
	const w = dressed()
	w.server.share({ id: 'bob', display_name: 'Bob' })
	const own = w.shirt.wardrobe
	const photo = w.server.rows.photos[0]!
	const wear = w.server.seed('wear-events', { date: '2026-03-11', items: [{ item: w.shirt.id }] })
	const bag = w.server.seed('packing-lists', { name: 'Gym bag' })
	const { wrapper, router } = await show(App, w.server)
	for (const path of [
		'/items/new',
		`/items/${own}/${w.shirt.id}`,
		`/items/${own}/${w.shirt.id}/edit`,
		`/photos/${own}/${photo.id}/mask`,
		`/photos/${own}/${photo.id}/pretty`,
		'/outfits/new',
		`/outfits/${own}/${w.outfit.id}`,
		`/outfits/${own}/${w.outfit.id}/edit`,
		`/outfits/${own}/${w.outfit.id}/wear`,
		'/calendar/new',
		`/calendar/${own}/${wear.id}`,
		`/packing-lists/${own}/${bag.id}`,
		'/categories',
		'/storage-places',
		'/care-kinds',
		'/sharing',
		'/settings',
		'/admin/prettifier',
	]) {
		await router.push(path)
		await flushPromises()
		const page = wrapper.find('.wdr-page').element
		const scope = field(wrapper, 'Show')
		await scope.setValue(scope.element.value === 'mine' ? 'all' : 'mine')
		await flushPromises()
		expect(wrapper.find('.wdr-page').element === page, path).toBe(true)
	}

	// What was entered is there, and not only the page.
	await router.push(`/items/${own}/${w.shirt.id}/edit`)
	await flushPromises()
	await field(wrapper, 'Name').setValue('Checked shirt')
	await field(wrapper, 'Show').setValue('mine')
	await field(wrapper, 'Show').setValue('all')
	await flushPromises()
	expect(field(wrapper, 'Name').element.value).toBe('Checked shirt')
})

test('another choice of what to show is followed at once by the lists', async () => {
	const w = dressed()
	w.server.share({ id: 'bob', display_name: 'Bob' })
	const { wrapper, router } = await show(App, w.server)
	for (const [path, asked] of [['/items', /^\/items$/], ['/outfits', /^\/combos$/], ['/calendar', /^\/wear-events$/], ['/packing-lists', /^\/packing-lists$/], ['/statistics', /^\/statistics$/]] as const) {
		await field(wrapper, 'Show').setValue('all')
		await router.push(path)
		await flushPromises()
		expect(w.server.sent('GET', asked).query.mine, path).toBeUndefined()
		await field(wrapper, 'Show').setValue('mine')
		await flushPromises()
		expect(w.server.sent('GET', asked).query.mine, path).toBe(true)
	}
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

test('what is shared with a user is marked in every view, can be left out, and is among their own once merged', async () => {
	const w = dressed()
	const { wardrobe: theirs } = w.server.share({ id: 'bob', display_name: 'Bob' })
	const hats = w.server.seed('categories', { wardrobe: theirs, name: 'Hats' })
	const hat = w.server.seed('items', { wardrobe: theirs, name: 'Felt hat', category: hats.id })
	const look = w.server.seed('combos', { wardrobe: theirs, name: 'Sunday best', listed: true, members: [{ id: 'm1', type: 'item', item: hat.id, item_wardrobe: theirs }] })
	w.server.seed('wear-events', { wardrobe: theirs, date: '2026-03-10', logged_by: 'bob', items: [{ item: hat.id, item_wardrobe: theirs }] })
	w.server.seed('wear-events', { date: '2026-03-11', items: [{ item: w.shirt.id }] })
	const bag = w.server.seed('packing-lists', { wardrobe: theirs, name: 'Trip of bob' })
	w.server.seed('packing-lists', { name: 'Gym bag' })
	Object.assign(w.server.statistics, { most_worn: [{ item: hat, wears: 4 }, { item: w.shirt, wears: 2 }] })
	const { wrapper, router } = await show(App, w.server)

	const marks = () => wrapper.findAll('.wdr-shared').map((mark) => mark.text())
	const VIEWS = [
		['/items', 'Felt hat', 'Striped shirt'],
		[`/items/${theirs}/${hat.id}`, 'Felt hat', null],
		['/outfits', 'Sunday best', 'Walk in the rain'],
		[`/outfits/${theirs}/${look.id}`, 'Sunday best', null],
		['/calendar', 'Felt hat', 'Striped shirt'],
		['/packing-lists', 'Trip of bob', 'Gym bag'],
		[`/packing-lists/${theirs}/${bag.id}`, 'Trip of bob', null],
		['/statistics', 'Felt hat', 'Striped shirt'],
	] as const
	for (const [path, shared, own] of VIEWS) {
		await router.push(path)
		await flushPromises()
		expect(wrapper.text(), path).toContain(shared)
		expect(marks(), path).toEqual(['Shared by Bob'])
		// In the calendar the mark says who, once.
		if (path === '/calendar') {
			expect(wrapper.text()).not.toContain('by bob')
		}
		if (own !== null) {
			expect(wrapper.text(), path).toContain(own)
		}
		expect(unnamed(wrapper), path).toEqual([])
	}

	// Left out of every list, and the choice is remembered.
	await field(wrapper, 'Show').setValue('mine')
	await flushPromises()
	expect(localStorage.getItem('wardrobe.scope')).toBe('mine')
	for (const [path, shared, own] of VIEWS) {
		if (own === null) {
			continue
		}
		await router.push(path)
		await flushPromises()
		expect(wrapper.text(), path).toContain(own)
		// The fake's statistics are what the test put in: there the question is what counts.
		if (path === '/statistics') {
			expect(w.server.sent('GET', /^\/statistics$/).query.mine).toBe(true)
			continue
		}
		expect(wrapper.text(), path).not.toContain(shared)
		expect(marks(), path).toEqual([])
	}
	// By its address, a shared thing is still there, and marked.
	await router.push(`/items/${theirs}/${hat.id}`)
	await flushPromises()
	expect(marks()).toEqual(['Shared by Bob'])

	// Merged: among the user's own, without a mark, and nothing left to choose.
	await router.push('/sharing')
	await flushPromises()
	const merge = field(wrapper, 'Show the things of Bob among my own')
	;(merge.element as HTMLInputElement).checked = true
	await merge.trigger('change')
	await flushPromises()
	expect(w.server.sent('PATCH', /^\/received-grants\//).body).toEqual({ merged: true })
	expect(wrapper.find('#wdr-scope').exists()).toBe(false)
	for (const [path, shared, own] of VIEWS) {
		await router.push(path)
		await flushPromises()
		expect(wrapper.text(), path).toContain(shared)
		if (own !== null) {
			expect(wrapper.text(), path).toContain(own)
		}
		expect(marks(), path).toEqual([])
		// Without a mark, the calendar still says who wore it.
		if (path === '/calendar') {
			expect(wrapper.text()).toContain('by bob')
		}
	}
})

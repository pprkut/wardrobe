// SPDX-FileCopyrightText: Copyright 2026  Heinz Wiesinger, Amsterdam, The Netherlands
// SPDX-License-Identifier: AGPL-3.0-or-later

import { flushPromises } from '@vue/test-utils'
import { afterEach, beforeEach, expect, test, vi } from 'vitest'
import App from '../App.vue'
import { OWN } from '../testing/FakeServer.ts'
import { button, cleanup, dressed, field, show, unnamed } from '../testing/mount.ts'

beforeEach(() => {
	vi.useFakeTimers({ toFake: ['Date'] })
	vi.setSystemTime(new Date(Date.UTC(2026, 2, 14, 9, 30)))
})

afterEach(() => {
	cleanup()
	vi.useRealTimers()
})

/**
 * The app at the calendar, with something worn and something planned.
 *
 * @param address where in the calendar
 */
async function calendar(address = '/calendar') {
	const w = dressed()
	const worn = w.server.seed('wear-events', { date: '2026-03-10', time: '08:15', outfit: w.outfit.id, outfit_wardrobe: OWN, items: [{ item: w.shirt.id }, { item: w.trousers.id }] })
	const planned = w.server.seed('wear-events', { date: '2026-03-20', status: 'planned', items: [{ item: w.shirt.id }] })
	const earlier = w.server.seed('wear-events', { date: '2026-03-02', items: [{ item: w.shirt.id }, { item: w.trousers.id }, { item: w.jacket.id }] })
	const shown = await show(App, w.server)
	await shown.router.push(address)
	await flushPromises()
	return { ...w, ...shown, worn, planned, earlier }
}

test('a month shows what was worn and what is planned, day by day', async () => {
	const { wrapper, server, worn, planned, shirt } = await calendar()
	expect(wrapper.find('h2').text()).toBe('March 2026')
	expect(unnamed(wrapper)).toEqual([])
	// Whole weeks: here they begin on Sunday, and March 2026 does too.
	expect(server.sent('GET', /^\/wear-events$/).query).toMatchObject({ from: '2026-03-01', to: '2026-04-04' })
	expect(wrapper.findAll('thead th')).toHaveLength(7)
	expect(wrapper.findAll('tbody tr')).toHaveLength(5)
	expect(wrapper.find('[role="status"]').text()).toBe('2 times worn, 1 planned')
	expect(wrapper.find('td[aria-current="date"]').text()).toContain('Mar 14, 2026')

	// An event is called by its outfit, or else by what was worn.
	const links = wrapper.findAll('.wdr-calendar__events a')
	expect(links.map((link) => link.text())).toEqual(['Striped shirt and 2 more', 'Walk in the rain', 'Striped shirt'])
	expect(links[1]!.attributes('href')).toBe(`/calendar/${OWN}/${worn.id}`)
	expect(wrapper.findAll('.wdr-calendar__events .wdr-badge').map((badge) => badge.text())).toEqual(['Planned'])
	expect(wrapper.find('.wdr-calendar').text()).not.toContain('by alice')
	// Each day has a way to log or plan for it.
	expect(button(wrapper, 'Log or plan for Mar 20, 2026').attributes('href')).toBe('/calendar/new?date=2026-03-20')

	// What was planned is marked as worn where it stands.
	await button(wrapper, 'Mark Striped shirt on Mar 20, 2026 as worn').trigger('click')
	await flushPromises()
	const sent = server.sent('PUT', /^\/wear-events\//)
	expect(sent.headers['If-Match']).toBe(`"${planned.etag}"`)
	expect(sent.body).toMatchObject({ date: '2026-03-20', status: 'worn', items: [{ item: shirt.id }] })
	expect(wrapper.findAll('.wdr-calendar__events .wdr-badge')).toHaveLength(0)
	expect(wrapper.find('[role="status"]').text()).toBe('3 times worn, 0 planned')
})

test('a week is a list of its days, and the calendar moves by weeks and months', async () => {
	const { wrapper, server, router } = await calendar()
	const view = field(wrapper, 'Show')
	;(view.element as unknown as HTMLSelectElement).value = 'week'
	await view.trigger('change')
	await flushPromises()
	expect(router.currentRoute.value.query).toMatchObject({ view: 'week' })
	expect(wrapper.find('h2').text()).toBe('Week from Mar 8, 2026')
	expect(server.sent('GET', /^\/wear-events$/).query).toMatchObject({ from: '2026-03-08', to: '2026-03-14' })
	expect(wrapper.findAll('.wdr-week > li h3').map((heading) => heading.text())).toEqual([
		'Sunday, March 8',
		'Monday, March 9',
		'Tuesday, March 10',
		'Wednesday, March 11',
		'Thursday, March 12',
		'Friday, March 13',
		'Saturday, March 14',
	])
	expect(wrapper.findAll('.wdr-week > li')[2]!.text()).toContain('08:15')
	expect(wrapper.findAll('.wdr-week > li')[0]!.text()).toContain('Nothing logged or planned.')
	expect(unnamed(wrapper)).toEqual([])

	await button(wrapper, 'Next week').trigger('click')
	await flushPromises()
	expect(wrapper.find('h2').text()).toBe('Week from Mar 15, 2026')
	expect(wrapper.findAll('.wdr-calendar__events a').map((link) => link.text())).toEqual(['Striped shirt'])
	await button(wrapper, 'Previous week').trigger('click')
	await flushPromises()
	await button(wrapper, 'Previous week').trigger('click')
	await flushPromises()
	expect(router.currentRoute.value.query).toMatchObject({ day: '2026-03-07' })

	await router.push('/calendar?day=2026-01-31')
	await flushPromises()
	expect(wrapper.find('h2').text()).toBe('January 2026')
	await button(wrapper, 'Next month').trigger('click')
	await flushPromises()
	expect(wrapper.find('h2').text()).toBe('February 2026')
	await button(wrapper, 'Previous month').trigger('click')
	await flushPromises()
	await button(wrapper, 'Previous month').trigger('click')
	await flushPromises()
	expect(wrapper.find('h2').text()).toBe('December 2025')
	await button(wrapper, 'Today').trigger('click')
	await flushPromises()
	expect(wrapper.find('h2').text()).toBe('March 2026')
})

test('an event that is only known by an item is shown, and can\'t be opened or marked', async () => {
	const w = dressed()
	w.server.seed('wear-events', { wardrobe: '00000000-0000-4000-8000-000000000002', date: '2026-03-12', status: 'planned', partial: true, logged_by: 'bob', items: [{ item: w.shirt.id, item_wardrobe: OWN }] })
	const { wrapper, router } = await show(App, w.server)
	w.server.fail('GET', /^\/wear-events$/, 500, { code: 'internal', message: '' })
	await router.push('/calendar')
	await flushPromises()
	expect(wrapper.find('[role="status"]').text()).toBe('The server answered with an error (500).')

	await router.push('/calendar?view=week')
	await flushPromises()
	expect(wrapper.find('.wdr-calendar__events').text()).toContain('Striped shirt')
	// Whose it is is said, as it isn't the user's own.
	expect(wrapper.find('.wdr-calendar__events').text()).toContain('by bob')
	expect(wrapper.find('.wdr-calendar__events a').exists()).toBe(false)
	expect(wrapper.find('.wdr-calendar__events button').exists()).toBe(false)
})

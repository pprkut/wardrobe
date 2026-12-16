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
 * @param control a select
 */
function chosen(control: { element: Element }): string {
	return (control.element as HTMLSelectElement).value
}

test('planning a day: an outfit gives its items, and they can be changed', async () => {
	const w = dressed()
	const { wrapper, router } = await show(App, w.server)
	await router.push('/calendar/new?date=2026-12-24')
	await flushPromises()
	expect(wrapper.find('h2').text()).toBe('Log or plan what is worn')
	expect(unnamed(wrapper)).toEqual([])
	// A day that is still to come is planned.
	expect([chosen(field(wrapper, 'Day')), chosen(field(wrapper, 'Status'))]).toEqual(['2026-12-24', 'planned'])

	await field(wrapper, 'Outfit (optional)').setValue(`${OWN}/${w.outfit.id}`)
	await button(wrapper, 'Take its items').trigger('click')
	await flushPromises()
	expect(wrapper.findAll('.wdr-worn__name').map((name) => name.text())).toEqual(['Striped shirt', 'Grey trousers', 'Rain jacket'])
	// Each in the layer the outfit has it in.
	expect(chosen(field(wrapper, 'Layer of Rain jacket'))).toBe(w.outer.id)

	await button(wrapper, 'Take Grey trousers out').trigger('click')
	const adding = field(wrapper, 'Something to add')
	// What is in it already is not offered again.
	expect(adding.findAll('option').map((option) => option.text())).toEqual(['Choose\u00a0…', 'Grey trousers', 'Plain shirt', 'Walking boots'])
	await adding.setValue(`${OWN}/${w.pair.id}`)
	await button(wrapper, 'Add').trigger('click')
	await field(wrapper, 'Layer of Walking boots').setValue(w.outer.id)
	await field(wrapper, 'Layer of Rain jacket').setValue('')
	await field(wrapper, 'Occasion').setValue(' Dinner ')
	expect(unnamed(wrapper)).toEqual([])
	await wrapper.find('form').trigger('submit')
	await flushPromises()

	const sent = w.server.sent('PUT', /^\/wear-events\//)
	expect(sent.headers['If-None-Match']).toBe('*')
	expect(sent.body).toEqual({
		wardrobe: OWN,
		date: '2026-12-24',
		time: null,
		status: 'planned',
		outfit: w.outfit.id,
		outfit_wardrobe: OWN,
		occasion: 'Dinner',
		rating: null,
		note: null,
		items: [
			{ item: w.shirt.id, item_wardrobe: OWN, layer: w.main.id },
			{ item: w.jacket.id, item_wardrobe: OWN, layer: null },
			{ item: w.pair.id, item_wardrobe: OWN, layer: w.outer.id },
		],
	})
	// Back at the day in the calendar.
	expect(router.currentRoute.value).toMatchObject({ name: 'calendar', query: { day: '2026-12-24' } })
})

test('what was planned is changed, said to have been worn, or deleted', async () => {
	const w = dressed()
	const planned = w.server.seed('wear-events', { date: '2026-03-13', time: '19:00', status: 'planned', occasion: 'Concert', note: 'If it is dry.', rating: null, items: [{ item: w.shirt.id, layer: w.main.id }] })
	const { wrapper, router } = await show(App, w.server)
	await router.push(`/calendar/${OWN}/${planned.id}`)
	await flushPromises()
	expect(wrapper.find('h2').text()).toBe('What is worn on Mar 13, 2026')
	expect([chosen(field(wrapper, 'Time (optional)')), chosen(field(wrapper, 'Status')), chosen(field(wrapper, 'Occasion')), chosen(field(wrapper, 'Note'))])
		.toEqual(['19:00', 'planned', 'Concert', 'If it is dry.'])
	expect(chosen(field(wrapper, 'Layer of Striped shirt'))).toBe(w.main.id)

	// The server says what is wrong; nothing is lost.
	w.server.fail('PUT', /^\/wear-events\//, 422, { code: 'validation_failed', message: 'Invalid.', fields: { date: 'Must be a date.' } })
	await field(wrapper, 'Status').setValue('worn')
	await wrapper.find('form').trigger('submit')
	await flushPromises()
	expect(wrapper.findAll('.wdr-error').map((error) => error.text()).filter((text) => text !== '')).toEqual(['Must be a date.', 'Some values are not valid.'])

	await wrapper.find('form').trigger('submit')
	await flushPromises()
	const sent = w.server.sent('PUT', /^\/wear-events\//)
	expect(sent.headers['If-Match']).toBe(`"${planned.etag}"`)
	expect(sent.body).toMatchObject({ date: '2026-03-13', time: '19:00', status: 'worn', note: 'If it is dry.', items: [{ item: w.shirt.id, layer: w.main.id }] })
	expect(router.currentRoute.value).toMatchObject({ name: 'calendar', query: { day: '2026-03-13' } })

	await router.push(`/calendar/${OWN}/${planned.id}`)
	await flushPromises()
	await button(wrapper, 'Delete').trigger('click')
	expect(w.server.rows['wear-events']).toHaveLength(1)
	await button(wrapper, 'Delete it').trigger('click')
	await flushPromises()
	expect(w.server.rows['wear-events']).toHaveLength(0)
	expect(router.currentRoute.value.name).toBe('calendar')
})

test('an entry of a wardrobe that is shared to look at can be read and not changed', async () => {
	const w = dressed()
	const theirs = '00000000-0000-4000-8000-000000000002'
	w.server.wardrobes.push({ id: theirs, owner: 'bob', permission: 'view', shared: true, merged: false })
	const hat = w.server.seed('items', { wardrobe: theirs, category: w.tops.id, name: 'Sun hat' })
	const event = w.server.seed('wear-events', { wardrobe: theirs, date: '2026-03-01', items: [{ item: hat.id }] })
	const { wrapper, router } = await show(App, w.server)
	await router.push(`/calendar/${theirs}/${event.id}`)
	await flushPromises()
	expect(wrapper.find('.notecard').text()).toBe('You may look at this, but not change it.')
	expect(wrapper.find('fieldset').attributes('disabled')).toBeDefined()
	expect(wrapper.findAll('.wdr-worn__name').map((name) => name.text())).toEqual(['Sun hat'])
	expect(wrapper.findAll('button[type="submit"]')).toHaveLength(0)
	expect(button(wrapper, 'Back to the calendar').attributes('href')).toBe('/calendar?day=2026-03-01')

	// And one that doesn't exist says so.
	await router.push(`/calendar/${OWN}/00000000-0000-4000-9000-999999999999`)
	await flushPromises()
	expect(wrapper.find('[role="status"]').text()).toBe('This doesn\'t exist, or is not shared with you.')
})

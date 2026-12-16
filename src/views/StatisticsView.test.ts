// SPDX-FileCopyrightText: Copyright 2026  Heinz Wiesinger, Amsterdam, The Netherlands
// SPDX-License-Identifier: AGPL-3.0-or-later

import { flushPromises } from '@vue/test-utils'
import { afterEach, beforeEach, expect, test, vi } from 'vitest'
import StatisticsView from './StatisticsView.vue'
import { OWN } from '../testing/FakeServer.ts'
import { cleanup, dressed, field, show, unnamed } from '../testing/mount.ts'

beforeEach(() => {
	vi.useFakeTimers({ toFake: ['Date'] })
	vi.setSystemTime(new Date(Date.UTC(2026, 2, 14, 9, 30)))
})

afterEach(() => {
	cleanup()
	vi.useRealTimers()
})

test('the numbers are shown as tables, for the wardrobe and the period that are chosen', async () => {
	const w = dressed()
	const theirs = '00000000-0000-4000-8000-000000000002'
	w.server.wardrobes.push({ id: theirs, owner: 'bob', permission: 'view', shared: true, merged: false })
	Object.assign(w.server.statistics, {
		totals: { items: 5, wears: 9, events: 4, worn_items: 3, not_worn_items: 2 },
		most_worn: [{ item: w.shirt, wears: 5 }, { item: w.jacket, wears: 3 }],
		least_worn: [{ item: w.other, wears: 0 }],
		not_worn: [{ item: w.other, last_worn: null }, { item: w.pair, last_worn: '2025-06-01' }],
		cost_per_wear: {
			lowest: [{ item: w.shirt, wears: 5, cost_per_wear: 600, currency: 'EUR' }],
			highest: [{ item: w.jacket, wears: 3, cost_per_wear: 4000, currency: 'EUR' }],
		},
		by_category: [{ category: w.tops.id, wardrobe: OWN, name: 'Tops', wears: 6, items: 2 }, { category: w.jackets.id, wardrobe: OWN, name: 'Jackets', wears: 3, items: 1 }],
		by_layer: [{ layer: w.main.id, wardrobe: OWN, name: 'Main', wears: 8 }, { layer: null, wardrobe: null, name: null, wears: 1 }],
		care: [{ kind: w.washed.id, wardrobe: OWN, name: 'Washed', events: 2, items: 3 }],
	})
	const { wrapper } = await show(StatisticsView, w.server)
	expect(unnamed(wrapper)).toEqual([])
	expect(w.server.sent('GET', /^\/statistics$/).query).toEqual({ today: '2026-03-14', not_worn_for: 180, limit: 10 })
	expect(wrapper.find('[role="status"]').text()).toBe('All that was ever logged')
	expect(wrapper.findAll('.wdr-totals td').map((value) => value.text())).toEqual(['5', '3', '9', '4', '2'])
	expect(wrapper.find('.wdr-totals').text()).toContain('Not worn for 180 days or longer')

	const tables = Object.fromEntries(wrapper.findAll('section').map((section) => [
		section.find('h3').text(),
		section.findAll('tbody tr').map((row) => row.findAll('th, td').map((cell) => cell.text().replace(/\s+/g, ' '))),
	]))
	expect(tables).toEqual({
		'Worn most': [['Striped shirt', '5'], ['Rain jacket', '3']],
		'Worn least': [['Plain shirt', '0']],
		'Not worn for a long time': [['Plain shirt', 'Never'], ['Walking boots', 'Jun 1, 2025']],
		'Lowest cost per wear': [['Striped shirt', '€6.00']],
		'Highest cost per wear': [['Rain jacket', '€40.00']],
		'Wears by category': [['Tops', '6', '67 %'], ['Jackets', '3', '33 %']],
		'Wears by layer': [['Main', '8', '89 %'], ['No layer', '1', '11 %']],
		Care: [['Washed', '3', '100 %']],
	})
	// A table is named by its heading, and an item leads to its page.
	const first = wrapper.find('section table')
	expect(wrapper.find(`[id="${first.attributes('aria-labelledby')}"]`).text()).toBe('Worn most')
	expect(first.find('a').attributes('href')).toBe(`/items/${OWN}/${w.shirt.id}`)

	await field(wrapper, 'Wardrobe').setValue(theirs)
	await field(wrapper, 'From (optional)').setValue('2026-01-01')
	await field(wrapper, 'Until (optional)').setValue('2026-01-31')
	await field(wrapper, 'Not worn for (days)').setValue('30')
	await wrapper.find('form').trigger('submit')
	await flushPromises()
	expect(w.server.sent('GET', /^\/statistics$/).query).toEqual({ wardrobe: theirs, from: '2026-01-01', to: '2026-01-31', today: '2026-03-14', not_worn_for: 30, limit: 10 })
	expect(wrapper.find('[role="status"]').text()).toBe('From Jan 1, 2026 to Jan 31, 2026')
	expect(wrapper.find('.wdr-totals').text()).toContain('Not worn for 30 days or longer')
})

test('with nothing logged the tables say so, and an error is said', async () => {
	const w = dressed()
	const { wrapper } = await show(StatisticsView, w.server)
	// One wardrobe: nothing to choose between.
	expect(wrapper.find('#wdr-stats-wardrobe').exists()).toBe(false)
	expect(wrapper.findAll('section table')).toHaveLength(0)
	expect(wrapper.findAll('section .wdr-hint').map((hint) => hint.text())).toEqual(Array.from({ length: 8 }, () => 'Nothing to show.'))

	w.server.fail('GET', /^\/statistics$/, 400, { code: 'bad_request', message: 'to can\'t be before from.' })
	await wrapper.find('form').trigger('submit')
	await flushPromises()
	expect(wrapper.find('[role="status"]').text()).toBe('to can\'t be before from.')
})

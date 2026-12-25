// SPDX-FileCopyrightText: Copyright 2026  Heinz Wiesinger, Amsterdam, The Netherlands
// SPDX-License-Identifier: AGPL-3.0-or-later

import { afterEach, expect, test, vi } from 'vitest'
import { today } from './text.ts'
import { newId } from './uuid.ts'

const zone = process.env.TZ

afterEach(() => {
	vi.useRealTimers()
	vi.unstubAllGlobals()
	if (zone === undefined) {
		delete process.env.TZ
	} else {
		process.env.TZ = zone
	}
})

test('today is the day where the user is', () => {
	vi.useFakeTimers()
	process.env.TZ = 'Pacific/Auckland'
	vi.setSystemTime('2026-06-30T20:00:00Z')
	expect(today()).toBe('2026-07-01')
	process.env.TZ = 'America/New_York'
	vi.setSystemTime('2026-07-01T02:00:00Z')
	expect(today()).toBe('2026-06-30')
})

test('an id is made without what only a secure page has', () => {
	const real = globalThis.crypto
	vi.stubGlobal('crypto', { getRandomValues: real.getRandomValues.bind(real) })
	const ids = Array.from({ length: 50 }, newId)
	expect(new Set(ids).size).toBe(50)
	for (const id of ids) {
		expect(id).toMatch(/^[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/)
	}
})

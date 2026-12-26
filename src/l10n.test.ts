// SPDX-FileCopyrightText: Copyright 2026  Heinz Wiesinger, Amsterdam, The Netherlands
// SPDX-License-Identifier: AGPL-3.0-or-later

import { register } from '@nextcloud/l10n'
import { expect, test } from 'vitest'
import { n, t } from './l10n.ts'

test('names are shown as they were typed', () => {
	expect(t('wardrobe', 'Delete {name}', { name: 'Levi\'s & <b>co</b> < 5' })).toBe('Delete Levi\'s & <b>co</b> < 5')
	expect(n('wardrobe', '%n of {name}', '%n of {name}', 1, { name: '"A"' })).toBe('1 of "A"')
	expect(n('wardrobe', '%n item', '%n items', 3)).toBe('3 items')
	expect(t('wardrobe', 'Nothing to fill in')).toBe('Nothing to fill in')
})

test('texts are translated', () => {
	register('wardrobe', { 'Keep {name}': '{name} behalten', '_%n item_::_%n items_': ['%n Teil', '%n Teile'] })
	expect(t('wardrobe', 'Keep {name}', { name: 'Levi\'s' })).toBe('Levi\'s behalten')
	expect(n('wardrobe', '%n item', '%n items', 1)).toContain('Teil')
})

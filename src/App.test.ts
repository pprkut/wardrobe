// SPDX-FileCopyrightText: Copyright 2026  Heinz Wiesinger, Amsterdam, The Netherlands
// SPDX-License-Identifier: AGPL-3.0-or-later

import { mount } from '@vue/test-utils'
import { expect, test } from 'vitest'
import App from './App.vue'

test('the empty page says that nothing is here yet', () => {
	const wrapper = mount(App)
	expect(wrapper.text()).toContain('Nothing here yet')
})

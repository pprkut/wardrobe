// SPDX-FileCopyrightText: Copyright 2026  Heinz Wiesinger, Amsterdam, The Netherlands
// SPDX-License-Identifier: CC0-1.0

import { recommended } from '@nextcloud/eslint-config'

export default [
	{
		ignores: ['js/**', 'css/**', 'vendor/**', 'build/**', 'l10n/**'],
	},
	...recommended,
]

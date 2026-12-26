// SPDX-FileCopyrightText: Copyright 2026  Heinz Wiesinger, Amsterdam, The Netherlands
// SPDX-License-Identifier: CC0-1.0

import { recommended } from '@nextcloud/eslint-config'

export default [
	{
		ignores: ['js/**', 'css/**', 'vendor/**', 'build/**', 'l10n/**'],
	},
	...recommended,
	{
		files: ['src/**'],
		ignores: ['src/l10n.ts'],
		rules: {
			'no-restricted-imports': ['error', {
				paths: [{
					name: '@nextcloud/l10n',
					importNames: ['t', 'n', 'translate', 'translatePlural'],
					message: 'Use src/l10n.ts: these escape names for HTML, and Vue does it again.',
				}],
			}],
		},
	},
]

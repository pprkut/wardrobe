// SPDX-FileCopyrightText: Copyright 2026  Heinz Wiesinger, Amsterdam, The Netherlands
// SPDX-License-Identifier: CC0-1.0

import vue from '@vitejs/plugin-vue'
import { readFileSync } from 'node:fs'
import { defineConfig } from 'vitest/config'

const { version } = JSON.parse(readFileSync(new URL('./package.json', import.meta.url), 'utf8')) as { version: string }

// One entry, loaded by templates/main.php through Nextcloud's script and
// style loaders: js/wardrobe-main.mjs and css/wardrobe-main.css.
export default defineConfig({
	plugins: [vue()],
	define: {
		// Read by some dependencies at build time; @nextcloud/vue wants to
		// know which app it is used in.
		'process.env.NODE_ENV': JSON.stringify(process.env.NODE_ENV ?? 'production'),
		appName: JSON.stringify('wardrobe'),
		appVersion: JSON.stringify(version),
	},
	build: {
		outDir: '.',
		emptyOutDir: false,
		cssCodeSplit: false,
		sourcemap: false,
		target: 'es2022',
		rollupOptions: {
			input: { 'wardrobe-main': 'src/main.ts' },
			output: {
				entryFileNames: 'js/[name].mjs',
				chunkFileNames: 'js/wardrobe-[name]-[hash].mjs',
				assetFileNames: (asset) => (asset.names.some((name) => name.endsWith('.css'))
					? 'css/wardrobe-main.css'
					: 'js/assets/[name]-[hash][extname]'),
			},
		},
	},
	test: {
		environment: 'happy-dom',
		include: ['src/**/*.test.ts'],
		server: {
			deps: {
				// Ships CSS imports that Node can't load by itself.
				inline: [/@nextcloud\/vue/],
			},
		},
	},
})

#!/usr/bin/env node
// SPDX-FileCopyrightText: Copyright 2026  Heinz Wiesinger, Amsterdam, The Netherlands
// SPDX-License-Identifier: AGPL-3.0-or-later

// The translations of the app (l10n/<language>.json, in Nextcloud's
// format) against the texts in the code.
//
//   scripts/l10n.mjs check       placeholders are kept, and the .js file
//                                Nextcloud loads says the same; texts without
//                                a translation (shown in English) and left-over
//                                ones are only named
//   scripts/l10n.mjs write       writes the .js files from the .json files
//   scripts/l10n.mjs texts       prints the texts of the code, as JSON

import { readdirSync, readFileSync, statSync, writeFileSync } from 'node:fs'
import { join } from 'node:path'
import process from 'node:process'

const root = new URL('..', import.meta.url).pathname
const STRING = String.raw`'((?:[^'\\]|\\.)*)'`
const PATTERNS = {
	// t('wardrobe', '…') and n('wardrobe', '…', '…', count) of @nextcloud/l10n.
	web: new RegExp(String.raw`\b([tn])\(\s*'wardrobe',\s*${STRING}(?:,\s*${STRING})?`, 'g'),
	// $l->t('…') and $l->n('…', '…', $count) of OCP\IL10N.
	php: new RegExp(String.raw`->([tn])\(\s*${STRING}(?:,\s*${STRING})?`, 'g'),
}

/**
 * The files below a folder, by ending.
 *
 * @param {string} folder the folder, from the root
 * @param {string[]} endings the endings wanted
 * @return {string[]}
 */
function files(folder, endings) {
	const found = []
	for (const name of readdirSync(join(root, folder))) {
		const path = join(folder, name)
		if (statSync(join(root, path)).isDirectory()) {
			found.push(...files(path, endings))
		} else if (endings.some((ending) => name.endsWith(ending)) && !name.includes('.test.')) {
			found.push(path)
		}
	}
	return found
}

/**
 * The text a literal of the code stands for.
 *
 * @param {string} literal what is between the quotes
 * @return {string}
 */
function unescape(literal) {
	return literal.replace(/\\(u[0-9a-fA-F]{4}|.)/g, (_, escaped) => {
		if (escaped.startsWith('u') && escaped.length === 5) {
			return String.fromCharCode(parseInt(escaped.slice(1), 16))
		}
		return escaped === 'n' ? '\n' : escaped
	})
}

/**
 * Every text of the code, by its key in a translation file, with where
 * it is used.
 *
 * @return {Map<string, string>}
 */
function texts() {
	const found = new Map()
	const sources = [
		...files('src', ['.vue', '.ts']).filter((path) => !path.startsWith('src/testing/')).map((path) => [path, PATTERNS.web]),
		...files('lib', ['.php']).map((path) => [path, PATTERNS.php]),
	]
	for (const [path, pattern] of sources) {
		const source = readFileSync(join(root, path), 'utf8')
		for (const match of source.matchAll(pattern)) {
			const [, kind, first, second] = match
			if (kind === 'n' && second === undefined) {
				throw new Error(`${path}: a plural without its second form: ${match[0]}`)
			}
			const key = kind === 'n' ? `_${unescape(first)}_::_${unescape(second)}_` : unescape(first)
			if (!found.has(key)) {
				found.set(key, path)
			}
		}
	}
	return found
}

/**
 * The placeholders of a text, sorted.
 *
 * @param {string} text the text
 * @return {string}
 */
function placeholders(text) {
	return [...new Set(text.match(/\{[a-zA-Z]+\}|%n|%s/g) ?? [])].sort().join(' ')
}

/**
 * The file Nextcloud loads in the browser, from a translation.
 *
 * @param {{translations: object, pluralForm: string}} translation the translation
 * @return {string}
 */
function script(translation) {
	return `OC.L10N.register(\n    "wardrobe",\n    ${JSON.stringify(translation.translations, null, 4).replace(/\n/g, '\n    ')},\n${JSON.stringify(translation.pluralForm)});\n`
}

const command = process.argv[2] ?? 'check'
const languages = readdirSync(join(root, 'l10n')).filter((name) => name.endsWith('.json')).map((name) => name.slice(0, -5))

if (command === 'texts') {
	process.stdout.write(JSON.stringify([...texts().keys()], null, '\t') + '\n')
} else if (command === 'write') {
	for (const language of languages) {
		writeFileSync(join(root, 'l10n', `${language}.js`), script(JSON.parse(readFileSync(join(root, 'l10n', `${language}.json`), 'utf8'))))
	}
} else if (command === 'check') {
	const wanted = texts()
	const problems = []
	const notes = []
	if (languages.length === 0) {
		problems.push('There is no translation in l10n/.')
	}
	for (const language of languages) {
		const translation = JSON.parse(readFileSync(join(root, 'l10n', `${language}.json`), 'utf8'))
		const has = translation.translations
		for (const [key, path] of wanted) {
			const translated = has[key]
			if (translated === undefined) {
				notes.push(`${language}: not translated (${path}): ${key}`)
				continue
			}
			const plural = key.startsWith('_') && key.includes('_::_')
			const forms = plural ? translated : [translated]
			if (!Array.isArray(forms) || forms.length === 0 || forms.some((form) => typeof form !== 'string' || form.trim() === '') || (plural && forms.length !== 2)) {
				problems.push(`${language}: not a translation: ${key}`)
				continue
			}
			for (const form of forms) {
				// A singular may leave the number out ("one item").
				const kept = placeholders(form)
				if (kept !== placeholders(key) && !(plural && form === forms[0] && kept === placeholders(key.replaceAll('%n', '')))) {
					problems.push(`${language}: other placeholders than the text: ${key} -> ${form}`)
				}
			}
		}
		for (const key of Object.keys(has)) {
			if (!wanted.has(key)) {
				notes.push(`${language}: translated, but not in the code any more: ${key}`)
			}
		}
		let loaded = ''
		try {
			loaded = readFileSync(join(root, 'l10n', `${language}.js`), 'utf8')
		} catch {
			// Said below.
		}
		if (loaded !== script(translation)) {
			problems.push(`${language}: l10n/${language}.js is not what l10n/${language}.json says. Run: just l10n-write`)
		}
	}
	if (notes.length > 0) {
		process.stdout.write(notes.join('\n') + '\n')
	}
	if (problems.length > 0) {
		process.stderr.write(problems.join('\n') + '\n')
		process.exit(1)
	}
	process.stdout.write(`${wanted.size} texts, languages: ${languages.join(', ')}\n`)
} else {
	process.stderr.write('Usage: scripts/l10n.mjs check|write|texts\n')
	process.exit(2)
}

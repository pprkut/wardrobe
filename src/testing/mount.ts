// SPDX-FileCopyrightText: Copyright 2026  Heinz Wiesinger, Amsterdam, The Netherlands
// SPDX-License-Identifier: AGPL-3.0-or-later

import type { DOMWrapper, VueWrapper } from '@vue/test-utils'
import type { Component } from 'vue'

import { flushPromises, mount } from '@vue/test-utils'
import { createMemoryHistory } from 'vue-router'
import { Api } from '../api/api.ts'
import { makeRouter } from '../router.ts'
import { createStore, STORE } from '../store.ts'
import { FakeServer, id } from './FakeServer.ts'

const mounted: VueWrapper[] = []

/**
 * A wardrobe with what the seed gives one, roughly: two layers, a place
 * inside another, a kind of care, and categories with attributes of
 * every type.
 */
export function world() {
	const server = new FakeServer()
	const main = server.seed('layers', { name: 'Main' })
	const outer = server.seed('layers', { name: 'Outerwear' })
	const hall = server.seed('storage-places', { name: 'Hall' })
	const shelf = server.seed('storage-places', { name: 'Shelf', parent: hall.id })
	const washed = server.seed('care-kinds', { name: 'Washed' })
	const clothing = server.seed('categories', { name: 'Clothing', default_layer: main.id })
	const tops = server.seed('categories', { name: 'Tops', parent: clothing.id, wears_before_care: 2, body_zone: 'top', icon: 'tshirt-crew' })
	const shoes = server.seed('categories', { name: 'Shoes', body_zone: 'feet' })
	server.seed('attributes', { category: clothing.id, key: 'fit', label: 'Fit', type: 'choice', options: [{ value: 'slim', label: 'Slim' }, { value: 'loose', label: 'Loose' }] })
	server.seed('attributes', { category: tops.id, key: 'sleeve', label: 'Sleeve length', type: 'measurement', unit: 'cm' })
	server.seed('attributes', { category: tops.id, key: 'lined', label: 'Lined', type: 'boolean' })
	server.seed('attributes', { category: tops.id, key: 'care', label: 'Care symbols', type: 'choices', options: [{ value: 'wash30', label: 'Wash at 30' }, { value: 'no_dryer', label: 'No dryer' }] })
	server.seed('attributes', { category: tops.id, key: 'model', label: 'Model', type: 'text' })
	server.seed('attributes', { category: tops.id, key: 'made', label: 'Made on', type: 'date' })
	server.seed('attributes', { category: tops.id, key: 'pockets', label: 'Pockets', type: 'number' })
	return { server, main, outer, hall, shelf, washed, clothing, tops, shoes }
}

/**
 * The wardrobe of `world()` with clothes in it and an outfit made of
 * them: an item, a slot, and a building block with two more items, one
 * of them in another layer.
 */
export function dressed() {
	const w = world()
	const { server } = w
	// A category has a layer or none; it takes none from the one above.
	w.tops.default_layer = w.main.id
	const bottoms = server.seed('categories', { name: 'Bottoms', parent: w.clothing.id, body_zone: 'bottom', default_layer: w.main.id })
	const jackets = server.seed('categories', { name: 'Jackets', parent: w.clothing.id, body_zone: 'top', default_layer: w.outer.id })
	// Without a zone of its own: it has the one of the category above.
	const boots = server.seed('categories', { name: 'Boots', parent: w.shoes.id })
	const shirt = server.seed('items', { category: w.tops.id, name: 'Striped shirt' })
	const other = server.seed('items', { category: w.tops.id, name: 'Plain shirt' })
	const trousers = server.seed('items', { category: bottoms.id, name: 'Grey trousers' })
	const jacket = server.seed('items', { category: jackets.id, name: 'Rain jacket' })
	const pair = server.seed('items', { category: boots.id, name: 'Walking boots' })
	server.seed('photos', { item: shirt.id, has_original: true, displayed: 'original' })
	const block = server.seed('combos', {
		name: 'Rainy basics',
		members: [
			{ id: id(), type: 'item', item: trousers.id },
			{ id: id(), type: 'item', item: jacket.id },
		],
	})
	const outfit = server.seed('combos', {
		name: 'Walk in the rain',
		listed: true,
		tags: ['outdoors'],
		note: 'With an umbrella.',
		members: [
			{ id: id(), type: 'item', item: shirt.id },
			{ id: id(), type: 'combo', combo: block.id },
			{ id: id(), type: 'slot', category: w.shoes.id },
		],
	})
	return { ...w, bottoms, jackets, boots, shirt, other, trousers, jacket, pair, block, outfit }
}

/**
 * Mounts a view in an app like the real one, with the fake server
 * behind it and the lists loaded.
 *
 * @param component the view
 * @param server the fake server
 * @param props the props the route would give
 * @param beforeMount what happens after the lists were read and before the view asks
 */
export async function show(component: Component, server: FakeServer, props: Record<string, unknown> = {}, beforeMount: () => void = () => {}) {
	const store = createStore(new Api(server))
	await store.load()
	const router = makeRouter(createMemoryHistory())
	// What Nextcloud's page has around an app, and its components look for.
	if (document.getElementById('skip-actions') === null) {
		document.body.insertAdjacentHTML('afterbegin', '<div id="skip-actions"></div>')
	}
	beforeMount()
	const wrapper = mount(component, {
		props,
		attachTo: document.body,
		global: { plugins: [router], provide: { [STORE as symbol]: store } },
	})
	mounted.push(wrapper)
	await flushPromises()
	return { wrapper, router, store }
}

/**
 * Takes down what the test put up.
 */
export function cleanup(): void {
	for (const wrapper of mounted.splice(0)) {
		wrapper.unmount()
	}
	document.body.innerHTML = ''
	localStorage.clear()
}

/**
 * The control that a label names.
 *
 * @param wrapper where to look
 * @param text the label's text, exactly
 */
export function field(wrapper: VueWrapper, text: string): DOMWrapper<HTMLInputElement> {
	const label = wrapper.findAll('label').find((candidate) => candidate.text().replace(/\s+/g, ' ') === text)
	if (label === undefined) {
		throw new Error(`No label "${text}". There are: ${wrapper.findAll('label').map((candidate) => candidate.text().replace(/\s+/g, ' ')).join(' | ')}`)
	}
	const target = label.attributes('for')
	const control = target === undefined ? label.find('input, select, textarea') : wrapper.find(`[id="${target}"]`)
	if (!control.exists()) {
		throw new Error(`The label "${text}" names no control.`)
	}
	return control as DOMWrapper<HTMLInputElement>
}

/**
 * The button with a name, by its text or its label.
 *
 * @param wrapper where to look
 * @param name what it is called
 */
export function button(wrapper: VueWrapper, name: string): DOMWrapper<Element> {
	const found = wrapper.findAll('button, a').find((candidate) => (candidate.attributes('aria-label') ?? candidate.text().replace(/\s+/g, ' ')) === name)
	if (found === undefined) {
		throw new Error(`No button "${name}". There are: ${wrapper.findAll('button, a').map((candidate) => candidate.attributes('aria-label') ?? candidate.text().replace(/\s+/g, ' ')).join(' | ')}`)
	}
	return found
}

/**
 * What a screen reader would have no name for: controls without a label,
 * buttons and links without text, images without an alternative.
 *
 * @param wrapper where to look
 */
export function unnamed(wrapper: VueWrapper): string[] {
	const problems: string[] = []
	for (const control of wrapper.findAll('input, select, textarea')) {
		const id = control.attributes('id')
		const labelled = control.attributes('aria-label') !== undefined
			|| (id !== undefined && wrapper.find(`label[for="${id}"]`).exists())
			|| control.element.closest('label') !== null
		if (!labelled && control.attributes('type') !== 'hidden') {
			problems.push(control.html())
		}
	}
	for (const pressable of wrapper.findAll('button, a')) {
		if ((pressable.attributes('aria-label') ?? pressable.text()).trim() === '') {
			problems.push(pressable.html())
		}
	}
	for (const image of wrapper.findAll('img')) {
		if (image.attributes('alt') === undefined) {
			problems.push(image.html())
		}
	}
	const ids = wrapper.findAll('[id]').map((element) => element.attributes('id'))
	for (const id of ids) {
		if (ids.filter((other) => other === id).length > 1 && !problems.includes(`duplicate id ${id}`)) {
			problems.push(`duplicate id ${id}`)
		}
	}
	return problems
}

/**
 * Holds the answer to a request until it is let go.
 *
 * @param server the server
 * @param path which request
 */
export function hold(server: FakeServer, path: RegExp): () => Promise<void> {
	const request = server.request.bind(server)
	let release = () => {}
	const gate = new Promise<void>((resolve) => {
		release = resolve
	})
	server.request = async (method, to, options) => {
		if (method === 'PUT' && path.test(to)) {
			await gate
		}
		return request(method, to, options)
	}
	return async () => {
		release()
		await flushPromises()
	}
}

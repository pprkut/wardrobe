// SPDX-FileCopyrightText: Copyright 2026  Heinz Wiesinger, Amsterdam, The Netherlands
// SPDX-License-Identifier: AGPL-3.0-or-later

import type { RouteRecordRaw, RouterHistory } from 'vue-router'

import { createRouter } from 'vue-router'
import CategoriesView from './views/CategoriesView.vue'
import ItemEdit from './views/ItemEdit.vue'
import ItemsView from './views/ItemsView.vue'
import ItemView from './views/ItemView.vue'
import SimpleListView from './views/SimpleListView.vue'

export const routes: RouteRecordRaw[] = [
	{ path: '/', redirect: { name: 'items' } },
	{ path: '/items', name: 'items', component: ItemsView },
	{ path: '/items/new', name: 'item-new', component: ItemEdit },
	{ path: '/items/:wardrobe/:id', name: 'item', component: ItemView, props: true },
	{ path: '/items/:wardrobe/:id/edit', name: 'item-edit', component: ItemEdit, props: true },
	{ path: '/categories', name: 'categories', component: CategoriesView },
	{ path: '/layers', name: 'layers', component: SimpleListView, props: { kind: 'layers' } },
	{ path: '/storage-places', name: 'storage-places', component: SimpleListView, props: { kind: 'storage-places' } },
	{ path: '/care-kinds', name: 'care-kinds', component: SimpleListView, props: { kind: 'care-kinds' } },
]

/**
 * The router of the app.
 *
 * @param history where the address is kept: the browser's, or memory in a test
 */
export function makeRouter(history: RouterHistory) {
	return createRouter({ history, routes })
}

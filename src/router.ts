// SPDX-FileCopyrightText: Copyright 2026  Heinz Wiesinger, Amsterdam, The Netherlands
// SPDX-License-Identifier: AGPL-3.0-or-later

import type { RouteRecordRaw, RouterHistory } from 'vue-router'

import { createRouter } from 'vue-router'
import CalendarView from './views/CalendarView.vue'
import CategoriesView from './views/CategoriesView.vue'
import ItemAdd from './views/ItemAdd.vue'
import ItemEdit from './views/ItemEdit.vue'
import ItemsView from './views/ItemsView.vue'
import ItemView from './views/ItemView.vue'
import MaskEdit from './views/MaskEdit.vue'
import OutfitEdit from './views/OutfitEdit.vue'
import OutfitsView from './views/OutfitsView.vue'
import OutfitView from './views/OutfitView.vue'
import PackingListsView from './views/PackingListsView.vue'
import PackingListView from './views/PackingListView.vue'
import PrettifierSettings from './views/PrettifierSettings.vue'
import PrettyView from './views/PrettyView.vue'
import SettingsView from './views/SettingsView.vue'
import SharingView from './views/SharingView.vue'
import SimpleListView from './views/SimpleListView.vue'
import StatisticsView from './views/StatisticsView.vue'
import WearEdit from './views/WearEdit.vue'
import WearOutfit from './views/WearOutfit.vue'

declare module 'vue-router' {
	interface RouteMeta {
		/**
		 * The view lists what the user chose to see (`store.mine`), so
		 * another choice puts it up anew. The others stay as they are,
		 * with what was entered.
		 */
		followsScope?: boolean
	}
}

export const routes: RouteRecordRaw[] = [
	{ path: '/', redirect: { name: 'items' } },
	{ path: '/items', name: 'items', component: ItemsView, meta: { followsScope: true } },
	{ path: '/items/new', name: 'item-new', component: ItemAdd },
	{ path: '/items/:wardrobe/:id', name: 'item', component: ItemView, props: true },
	{ path: '/items/:wardrobe/:id/edit', name: 'item-edit', component: ItemEdit, props: true },
	{ path: '/photos/:wardrobe/:id/mask', name: 'photo-mask', component: MaskEdit, props: true },
	{ path: '/photos/:wardrobe/:id/pretty', name: 'photo-pretty', component: PrettyView, props: true },
	{ path: '/outfits', name: 'outfits', component: OutfitsView, meta: { followsScope: true } },
	{ path: '/outfits/new', name: 'outfit-new', component: OutfitEdit },
	{ path: '/outfits/:wardrobe/:id', name: 'outfit', component: OutfitView, props: true },
	{ path: '/outfits/:wardrobe/:id/edit', name: 'outfit-edit', component: OutfitEdit, props: true },
	{ path: '/outfits/:wardrobe/:id/wear', name: 'outfit-wear', component: WearOutfit, props: true },
	{ path: '/calendar', name: 'calendar', component: CalendarView, meta: { followsScope: true } },
	{ path: '/calendar/new', name: 'wear-new', component: WearEdit },
	{ path: '/calendar/:wardrobe/:id', name: 'wear-edit', component: WearEdit, props: true },
	{ path: '/packing-lists', name: 'packing-lists', component: PackingListsView, meta: { followsScope: true } },
	{ path: '/packing-lists/:wardrobe/:id', name: 'packing-list', component: PackingListView, props: true },
	{ path: '/statistics', name: 'statistics', component: StatisticsView, meta: { followsScope: true } },
	{ path: '/categories', name: 'categories', component: CategoriesView },
	{ path: '/storage-places', name: 'storage-places', component: SimpleListView, props: { kind: 'storage-places' } },
	{ path: '/care-kinds', name: 'care-kinds', component: SimpleListView, props: { kind: 'care-kinds' } },
	{ path: '/sharing', name: 'sharing', component: SharingView },
	{ path: '/settings', name: 'settings', component: SettingsView },
	{ path: '/admin/prettifier', name: 'admin-prettifier', component: PrettifierSettings },
]

/**
 * The router of the app.
 *
 * @param history where the address is kept: the browser's, or memory in a test
 */
export function makeRouter(history: RouterHistory) {
	return createRouter({ history, routes })
}

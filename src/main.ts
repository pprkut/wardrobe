// SPDX-FileCopyrightText: Copyright 2026  Heinz Wiesinger, Amsterdam, The Netherlands
// SPDX-License-Identifier: AGPL-3.0-or-later

import { createApp } from 'vue'
import { createWebHashHistory } from 'vue-router'
import App from './App.vue'
import { Api } from './api/api.ts'
import { HttpTransport } from './api/http.ts'
import { makeRouter } from './router.ts'
import { createStore, STORE } from './store.ts'

import './style.css'

// The address after the # is the app's own: the server knows one page.
createApp(App)
	.provide(STORE, createStore(new Api(new HttpTransport())))
	.use(makeRouter(createWebHashHistory()))
	.mount('#wardrobe')

<!--
SPDX-FileCopyrightText: Copyright 2026  Heinz Wiesinger, Amsterdam, The Netherlands
SPDX-License-Identifier: AGPL-3.0-or-later
-->

<template>
	<div class="wdr-page">
		<h2>{{ t('wardrobe', 'Sharing') }}</h2>
		<p role="status" aria-live="polite" :class="{ 'wdr-error': task.error.value !== '' }">
			{{ status }}
		</p>

		<section aria-labelledby="wdr-sharing-made">
			<h3 id="wdr-sharing-made">
				{{ t('wardrobe', 'Shared by you') }}
			</h3>
			<p v-if="loaded && grants.length === 0">
				{{ t('wardrobe', 'You share your wardrobe with nobody.') }}
			</p>
			<table v-else-if="loaded" class="wdr-table" aria-labelledby="wdr-sharing-made">
				<thead>
					<tr>
						<th scope="col">
							{{ t('wardrobe', 'With') }}
						</th>
						<th scope="col">
							{{ t('wardrobe', 'May') }}
						</th>
						<th scope="col">
							<span class="wdr-hidden">{{ t('wardrobe', 'Actions') }}</span>
						</th>
					</tr>
				</thead>
				<tbody>
					<tr v-for="grant in grants" :key="grant.id">
						<th scope="row">
							{{ grant.grantee.display_name }}
							<span v-if="grant.grantee.type === 'group'" class="wdr-badge">{{ t('wardrobe', 'Group') }}</span>
						</th>
						<td>
							<select
								:value="grant.permission"
								:disabled="task.busy.value"
								:aria-label="t('wardrobe', 'What {name} may do', { name: grant.grantee.display_name })"
								@change="change(grant, ($event.target as HTMLSelectElement).value)">
								<option v-for="permission in PERMISSIONS" :key="permission" :value="permission">
									{{ permissions[permission] }}
								</option>
							</select>
						</td>
						<td>
							<NcButton
								size="small"
								:disabled="task.busy.value"
								:aria-label="t('wardrobe', 'Stop sharing with {name}', { name: grant.grantee.display_name })"
								@click="stop(grant)">
								{{ t('wardrobe', 'Stop sharing') }}
							</NcButton>
						</td>
					</tr>
				</tbody>
			</table>

			<form class="wdr-form" @submit.prevent="share">
				<h4>{{ t('wardrobe', 'Share your wardrobe') }}</h4>
				<p>
					{{ t('wardrobe', '"Look" is for borrowing: they see your items, photos and outfits, how often something was worn and whether it needs care, and can log that they wore or washed it. "Look and change" is for owning things together: they also see who wore what and when, and can change everything, but not share, export or delete it.') }}
				</p>
				<div class="wdr-row">
					<div class="wdr-field">
						<label for="wdr-share-type">{{ t('wardrobe', 'With') }}</label>
						<select id="wdr-share-type" v-model="fresh.type" @change="suggest">
							<option value="user">
								{{ t('wardrobe', 'A user') }}
							</option>
							<option value="group">
								{{ t('wardrobe', 'A group') }}
							</option>
						</select>
					</div>
					<div class="wdr-field">
						<label for="wdr-share-id">{{ fresh.type === 'group' ? t('wardrobe', 'Name of the group') : t('wardrobe', 'Account name') }}</label>
						<input
							id="wdr-share-id"
							v-model.trim="fresh.id"
							type="text"
							required
							autocomplete="off"
							list="wdr-share-found"
							:aria-invalid="task.fields.value['grantee.id'] !== undefined"
							aria-describedby="wdr-share-id-error"
							@input="suggest">
						<datalist id="wdr-share-found">
							<option v-for="person in found" :key="person.id" :value="person.id">
								{{ person.display_name }}
							</option>
						</datalist>
						<span id="wdr-share-id-error" class="wdr-error">{{ task.fields.value['grantee.id'] }}</span>
					</div>
					<div class="wdr-field">
						<label for="wdr-share-permission">{{ t('wardrobe', 'May') }}</label>
						<select id="wdr-share-permission" v-model="fresh.permission">
							<option v-for="permission in PERMISSIONS" :key="permission" :value="permission">
								{{ permissions[permission] }}
							</option>
						</select>
					</div>
					<NcButton type="submit" variant="primary" :disabled="task.busy.value">
						{{ t('wardrobe', 'Share') }}
					</NcButton>
				</div>
			</form>
		</section>

		<section aria-labelledby="wdr-sharing-received">
			<h3 id="wdr-sharing-received">
				{{ t('wardrobe', 'Shared with you') }}
			</h3>
			<p v-if="loaded && received.length === 0">
				{{ t('wardrobe', 'Nobody shares a wardrobe with you.') }}
			</p>
			<template v-else-if="loaded">
				<p>
					{{ t('wardrobe', 'Things of others are marked with their owner, and "Only my own" in the navigation leaves them out. What you show among your own is not marked and stays. That is your choice alone: the owner doesn\'t see it.') }}
				</p>
				<table class="wdr-table" aria-labelledby="wdr-sharing-received">
					<thead>
						<tr>
							<th scope="col">
								{{ t('wardrobe', 'Wardrobe of') }}
							</th>
							<th scope="col">
								{{ t('wardrobe', 'You may') }}
							</th>
							<th scope="col">
								{{ t('wardrobe', 'Shared with') }}
							</th>
							<th scope="col">
								{{ t('wardrobe', 'Among my own') }}
							</th>
						</tr>
					</thead>
					<tbody>
						<tr v-for="grant in received" :key="`${grant.wardrobe.id}/${grant.id}`">
							<th scope="row">
								{{ grant.wardrobe.owner.display_name }}
							</th>
							<td>{{ permissions[grant.permission] }}</td>
							<td>{{ grant.grantee.type === 'group' ? t('wardrobe', 'The group {name}', { name: grant.grantee.display_name }) : t('wardrobe', 'You') }}</td>
							<td>
								<label>
									<input
										type="checkbox"
										:checked="grant.merged"
										:disabled="task.busy.value"
										@change="merge(grant, ($event.target as HTMLInputElement).checked)">
									<span class="wdr-hidden">{{ t('wardrobe', 'Show the things of {owner} among my own', { owner: grant.wardrobe.owner.display_name }) }}</span>
								</label>
							</td>
						</tr>
					</tbody>
				</table>
			</template>
		</section>
	</div>
</template>

<script setup lang="ts">
import type { Grant, Grantee, ReceivedGrant } from '../api/types.ts'

import { computed, onMounted, reactive, ref } from 'vue'
import NcButton from '@nextcloud/vue/components/NcButton'
import { t } from '../l10n.ts'
import { useStore } from '../store.ts'
import { useTask } from '../task.ts'
import { newId } from '../uuid.ts'

const PERMISSIONS = ['view', 'edit'] as const
type Permission = typeof PERMISSIONS[number]

const store = useStore()
const task = useTask()
const grants = ref<Grant[]>([])
const received = ref<ReceivedGrant[]>([])
const found = ref<Grantee[]>([])
const loaded = ref(false)
const done = ref('')
const fresh = reactive({ type: 'user' as Grantee['type'], id: '', permission: 'view' as Permission })

const permissions = computed<Record<Permission, string>>(() => ({
	view: t('wardrobe', 'Look'),
	edit: t('wardrobe', 'Look and change'),
}))

const status = computed(() => {
	if (task.error.value !== '') {
		return task.error.value
	}
	return loaded.value ? done.value : t('wardrobe', 'Loading …')
})

/**
 * Reads the grants the user made and the ones they received.
 */
async function load(): Promise<void> {
	await task.run(async () => {
		const [made, got] = await Promise.all([
			store.api.all<Grant>('/grants'),
			store.api.all<ReceivedGrant>('/received-grants'),
		])
		grants.value = made
		received.value = got
		loaded.value = true
	})
}

let asked = 0

/**
 * Looks up who the typed name could be. Nextcloud decides who can be
 * found; a name that isn't found can still be typed in full.
 */
async function suggest(): Promise<void> {
	const mine = ++asked
	const people = fresh.id.length < 2 ? [] : await store.api.sharees(fresh.id)
	if (mine === asked) {
		found.value = people.filter((person) => person.type === fresh.type)
	}
}

/**
 * Shares the wardrobe with the user or group of the form.
 */
async function share(): Promise<void> {
	done.value = ''
	const made = await task.run(async () => {
		const grant = await store.api.put<Grant>(`/grants/${newId()}`, {
			scope: 'wardrobe',
			grantee: { type: fresh.type, id: fresh.id },
			permission: fresh.permission,
		}, null)
		grants.value.push(grant)
		done.value = t('wardrobe', 'Your wardrobe is now shared with {name}.', { name: grant.grantee.display_name })
	})
	if (made) {
		fresh.id = ''
		found.value = []
	}
}

/**
 * Changes what a grantee may do.
 *
 * @param grant the grant
 * @param permission what they may do from now on
 */
async function change(grant: Grant, permission: string): Promise<void> {
	done.value = ''
	const changed = await task.run(async () => {
		const saved = await store.api.put<Grant>(`/grants/${grant.id}`, {
			scope: grant.scope,
			scope_ref: grant.scope_ref,
			grantee: { type: grant.grantee.type, id: grant.grantee.id },
			permission,
		}, grant.etag)
		grants.value = grants.value.map((other) => other.id === grant.id ? saved : other)
		done.value = t('wardrobe', 'Saved.')
	})
	if (!changed) {
		// The select shows what holds, not what was tried.
		grants.value = [...grants.value]
	}
}

/**
 * Takes a grant away.
 *
 * @param grant the grant
 */
async function stop(grant: Grant): Promise<void> {
	done.value = ''
	await task.run(async () => {
		await store.api.remove(`/grants/${grant.id}`, grant)
		grants.value = grants.value.filter((other) => other.id !== grant.id)
		done.value = t('wardrobe', 'Your wardrobe is no longer shared with {name}.', { name: grant.grantee.display_name })
	})
}

/**
 * Shows the things of a received grant among the user's own, or marked.
 *
 * @param grant the grant
 * @param merged whether its things are shown among the user's own
 */
async function merge(grant: ReceivedGrant, merged: boolean): Promise<void> {
	done.value = ''
	await task.run(async () => {
		const saved = await store.api.patch<ReceivedGrant>(`/received-grants/${grant.wardrobe.id}/${grant.id}`, { merged })
		received.value = received.value.map((other) => other.id === grant.id && other.wardrobe.id === grant.wardrobe.id ? saved : other)
		// Every view marks and filters by what the store knows.
		await store.load()
		done.value = t('wardrobe', 'Saved.')
	})
}

onMounted(load)
</script>

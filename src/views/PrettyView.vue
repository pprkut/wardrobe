<!--
SPDX-FileCopyrightText: Copyright 2026  Heinz Wiesinger, Amsterdam, The Netherlands
SPDX-License-Identifier: AGPL-3.0-or-later
-->

<template>
	<div class="wdr-page">
		<h2>{{ t('wardrobe', 'Pretty image') }}</h2>
		<p v-if="photo === null" role="status" :class="{ 'wdr-error': task.error.value !== '' }">
			{{ task.error.value !== '' ? task.error.value : t('wardrobe', 'Loading …') }}
		</p>
		<template v-else>
			<p class="wdr-hint">
				{{ t('wardrobe', 'A service outside this server makes an image in the style of a shop photo from the cut-out. Only the cut-out and your hint are sent to it, nothing else about the item. Each attempt costs something, so their number per month is limited.') }}
			</p>

			<section :aria-label="t('wardrobe', 'The photo now')">
				<h3>{{ t('wardrobe', 'The photo now') }}</h3>
				<ul class="wdr-photos">
					<li>
						<img :src="store.api.image(photo, 512, 'original')" :alt="t('wardrobe', 'The photo as it was taken')">
						<span>{{ t('wardrobe', 'The photo as it was taken') }}</span>
					</li>
					<li v-if="photo.has_mask">
						<img :src="store.api.image(photo, 512, 'cutout')" :alt="t('wardrobe', 'The cut-out, which is what is sent')">
						<span>{{ t('wardrobe', 'The cut-out, which is what is sent') }}</span>
					</li>
					<li v-if="photo.has_pretty">
						<img :src="store.api.image(photo, 512, 'pretty')" :alt="t('wardrobe', 'The pretty image in use')">
						<span>{{ t('wardrobe', 'The pretty image in use') }}</span>
						<NcNoteCard v-if="photo.pretty_stale" type="warning">
							{{ t('wardrobe', 'The cut-out was changed after this image was made.') }}
						</NcNoteCard>
						<div v-if="editable" class="wdr-row">
							<NcButton v-if="photo.pretty_stale" :disabled="task.busy.value" @click="keep">
								{{ t('wardrobe', 'It still fits') }}
							</NcButton>
							<NcButton :disabled="task.busy.value" @click="takeAway">
								{{ t('wardrobe', 'Stop using it') }}
							</NcButton>
						</div>
					</li>
				</ul>
			</section>

			<form v-if="editable" class="wdr-form" @submit.prevent="ask">
				<h3>{{ t('wardrobe', 'A new attempt') }}</h3>
				<NcNoteCard v-if="blocked !== ''" type="info">
					{{ blocked }}
				</NcNoteCard>
				<p v-if="status !== null && status.available" class="wdr-hint">
					{{ n('wardrobe', '{left} of {limit} attempt left this month.', '{left} of {limit} attempts left this month.', status.left, { left: status.left, limit: status.monthly_limit }) }}
				</p>
				<div class="wdr-field">
					<label for="wdr-pretty-hint">{{ t('wardrobe', 'A hint, if you like (for instance: keep the print exactly)') }}</label>
					<input
						id="wdr-pretty-hint"
						v-model="hint"
						type="text"
						maxlength="300"
						:aria-describedby="task.fields.value.hint ? 'wdr-pretty-hint-error' : undefined">
					<span v-if="task.fields.value.hint" id="wdr-pretty-hint-error" class="wdr-error">{{ task.fields.value.hint }}</span>
				</div>
				<div class="wdr-row">
					<NcButton variant="primary" type="submit" :disabled="blocked !== '' || task.busy.value">
						{{ t('wardrobe', 'Ask for a pretty image') }}
					</NcButton>
					<NcButton v-if="!photo.has_mask && photo.has_original" :to="{ name: 'photo-mask', params: { wardrobe: photo.wardrobe, id: photo.id } }">
						{{ t('wardrobe', 'Cut out') }}
					</NcButton>
				</div>
			</form>
			<NcNoteCard v-else type="info">
				{{ t('wardrobe', 'Only the owner of the item can have pretty images made.') }}
			</NcNoteCard>

			<section v-if="editable" :aria-label="t('wardrobe', 'Attempts')">
				<h3>{{ t('wardrobe', 'Attempts') }}</h3>
				<p v-if="attempts.length === 0" class="wdr-hint">
					{{ t('wardrobe', 'No attempts yet. They are kept until you discard them.') }}
				</p>
				<ol class="wdr-photos">
					<li v-for="(attempt, index) in attempts" :key="attempt.id">
						<img
							v-if="attempt.status === 'done'"
							:src="store.api.attemptImage(attempt.id, 512)"
							:alt="t('wardrobe', 'Attempt {number}', { number: attempts.length - index })">
						<span v-else class="wdr-card__picture" :class="{ 'wdr-error': attempt.status === 'failed' }">
							{{ attempt.status === 'pending' ? t('wardrobe', 'Being made …') : failure(attempt.error) }}
						</span>
						<span>
							{{ t('wardrobe', 'Attempt {number}, {when}', { number: attempts.length - index, when: day(attempt.created_at.slice(0, 10)) }) }}
							<template v-if="attempt.requested_by !== ''">
								({{ attempt.requested_by }})
							</template>
						</span>
						<span v-if="attempt.hint !== null" class="wdr-hint">{{ t('wardrobe', 'Hint: {hint}', { hint: attempt.hint }) }}</span>
						<span v-if="attempt.accepted"><strong>{{ t('wardrobe', 'In use') }}</strong></span>
						<span v-if="attempt.stale && attempt.status === 'done'" class="wdr-hint">{{ t('wardrobe', 'Made from an earlier cut-out.') }}</span>
						<div class="wdr-row">
							<NcButton
								v-if="attempt.status === 'done' && !attempt.accepted"
								:disabled="task.busy.value"
								:aria-label="t('wardrobe', 'Use attempt {number}', { number: attempts.length - index })"
								@click="accept(attempt)">
								{{ t('wardrobe', 'Use this one') }}
							</NcButton>
							<NcButton
								:disabled="task.busy.value"
								:aria-label="t('wardrobe', 'Discard attempt {number}', { number: attempts.length - index })"
								@click="discard(attempt)">
								{{ t('wardrobe', 'Discard') }}
							</NcButton>
						</div>
					</li>
				</ol>
			</section>

			<p role="status" aria-live="polite" :class="{ 'wdr-error': task.error.value !== '' }">
				{{ task.error.value !== '' ? task.error.value : said }}
			</p>
			<div class="wdr-row">
				<NcButton :to="{ name: 'item', params: { wardrobe: photo.wardrobe, id: photo.item } }">
					{{ t('wardrobe', 'Back to the item') }}
				</NcButton>
			</div>
		</template>
	</div>
</template>

<script setup lang="ts">
import type { Photo, Prettifier, PrettyAttempt } from '../api/types.ts'

import { computed, onBeforeUnmount, onMounted, ref } from 'vue'
import NcButton from '@nextcloud/vue/components/NcButton'
import NcNoteCard from '@nextcloud/vue/components/NcNoteCard'
import { n, t } from '../l10n.ts'
import { useStore } from '../store.ts'
import { useTask } from '../task.ts'
import { day } from '../text.ts'
import { newId } from '../uuid.ts'

const props = defineProps<{ wardrobe: string, id: string }>()

/** How long until a pending attempt is asked about again. */
const POLL_MS = 3000

const store = useStore()
const task = useTask()
const photo = ref<Photo | null>(null)
const status = ref<Prettifier | null>(null)
const attempts = ref<PrettyAttempt[]>([])
const hint = ref('')
/** What happened last, for the live region. */
const said = ref('')
let timer: ReturnType<typeof setTimeout> | null = null

/** Pretty images are the owner's to make, also where others may edit. */
const editable = computed(() => props.wardrobe === store.own?.id)

/** Why nothing can be asked for now, or '' if it can. */
const blocked = computed((): string => {
	if (photo.value === null || status.value === null) {
		return ''
	}
	if (!status.value.available) {
		return t('wardrobe', 'Pretty images are not set up on this server. An administrator can do that.')
	}
	if (!photo.value.has_mask) {
		return t('wardrobe', 'The photo has no cut-out yet. Cut it out first.')
	}
	if (status.value.left <= 0) {
		return t('wardrobe', 'This month\'s {limit} attempts are used up.', { limit: status.value.monthly_limit })
	}
	return ''
})

/**
 * Why an attempt failed, in the user's words.
 *
 * @param error the code of the API
 */
function failure(error: string | null): string {
	switch (error) {
		case 'provider_refused':
			return t('wardrobe', 'The service would not make an image of this. It did not count.')
		case 'provider_rejected_key':
			return t('wardrobe', 'The service does not accept the server\'s key. An administrator has to look. It did not count.')
		case 'provider_busy':
			return t('wardrobe', 'The service is busy. Try again later. It did not count.')
		case 'not_configured':
			return t('wardrobe', 'Pretty images were switched off in the meantime. It did not count.')
		case 'photo_gone':
			return t('wardrobe', 'The photo or its cut-out was no longer there. It did not count.')
		default:
			return t('wardrobe', 'Something went wrong on the way. It did not count.')
	}
}

/**
 * Reads the attempts and what is left, and comes back while one is
 * being made.
 */
async function refresh(): Promise<void> {
	const before = attempts.value
	const [list, state] = await Promise.all([
		store.api.list<PrettyAttempt>('/pretty-attempts', { photo: props.id, wardrobe: props.wardrobe }),
		store.api.get<Prettifier>('/prettifier'),
	])
	attempts.value = list.items
	status.value = state
	for (const attempt of list.items) {
		const was = before.find((candidate) => candidate.id === attempt.id)
		if (was?.status === 'pending' && attempt.status !== 'pending') {
			said.value = attempt.status === 'done' ? t('wardrobe', 'An attempt is ready.') : failure(attempt.error)
		}
	}
	watch()
}

/**
 * Asks again later if something is being made.
 */
function watch(): void {
	if (timer !== null) {
		clearTimeout(timer)
		timer = null
	}
	if (attempts.value.some((attempt) => attempt.status === 'pending')) {
		timer = setTimeout(() => {
			timer = null
			// A request that fails while nobody asked for anything is
			// tried again with the next one.
			refresh().catch(() => watch())
		}, POLL_MS)
	}
}

/**
 * Asks for an attempt.
 */
async function ask(): Promise<void> {
	const id = newId()
	const done = await task.run(async () => {
		await store.api.write(`/pretty-attempts/${id}`, { photo: props.id, wardrobe: props.wardrobe, hint: hint.value.trim() === '' ? null : hint.value.trim() })
	})
	if (done) {
		said.value = t('wardrobe', 'Asked for. This can take a minute; you can leave this page.')
	}
	const failed = task.error.value
	await refresh()
	task.error.value = failed
}

/**
 * @param attempt the attempt whose image the photo is shown with from now on
 */
async function accept(attempt: PrettyAttempt): Promise<void> {
	await task.run(async () => {
		photo.value = await store.api.post<Photo>(`/pretty-attempts/${attempt.id}/accept`, undefined)
		said.value = t('wardrobe', 'The photo is shown with this image now.')
		await refresh()
	})
}

/**
 * @param attempt the attempt to delete
 */
async function discard(attempt: PrettyAttempt): Promise<void> {
	await task.run(async () => {
		await store.api.take(`/pretty-attempts/${attempt.id}`)
		said.value = t('wardrobe', 'Discarded.')
		await refresh()
	})
}

/**
 * Dismisses the mark that the image is older than the cut-out.
 */
async function keep(): Promise<void> {
	await task.run(async () => {
		photo.value = await store.api.take<Photo>(`/photos/${props.id}/pretty/stale`, { wardrobe: props.wardrobe })
	})
}

/**
 * Shows the photo with its cut-out again.
 */
async function takeAway(): Promise<void> {
	await task.run(async () => {
		photo.value = await store.api.take<Photo>(`/photos/${props.id}/pretty`, { wardrobe: props.wardrobe })
		said.value = t('wardrobe', 'The photo is shown with its cut-out again.')
		await refresh()
	})
}

onMounted(async () => {
	await task.run(async () => {
		const loaded = await store.api.get<Photo>(`/photos/${props.id}`, { wardrobe: props.wardrobe })
		if (editable.value) {
			await refresh()
		}
		photo.value = loaded
	})
})

onBeforeUnmount(() => {
	if (timer !== null) {
		clearTimeout(timer)
	}
})
</script>

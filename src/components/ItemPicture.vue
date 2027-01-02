<!--
SPDX-FileCopyrightText: Copyright 2026  Heinz Wiesinger, Amsterdam, The Netherlands
SPDX-License-Identifier: AGPL-3.0-or-later
-->

<template>
	<span v-if="cutout" class="wdr-on-white">
		<img :src="src" :alt="alt" loading="lazy">
	</span>
	<img
		v-else
		class="wdr-card__picture"
		:src="src"
		:alt="alt"
		loading="lazy">
</template>

<script setup lang="ts">
/**
 * The picture of one item. A cut-out is drawn on white with a soft shadow,
 * the same for every item; the numbers are in docs/item-pictures.md.
 */
defineProps<{ src: string, alt: string, cutout: boolean }>()
</script>

<style>
.wdr-on-white {
	display: block;
	box-sizing: border-box;
	width: 100%;
	aspect-ratio: 3 / 4;
	background: #fff;
	container-type: inline-size;
	overflow: hidden;
}

.wdr-on-white img {
	display: block;
	box-sizing: border-box;
	width: 100%;
	height: 100%;
	padding: 6cqw;
	object-fit: contain;
	background: none;
	border-radius: 0;
	filter: drop-shadow(0 1cqw 0.75cqw rgb(0 0 0 / 28%));
}
</style>

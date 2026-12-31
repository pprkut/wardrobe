<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: Copyright 2026  Heinz Wiesinger, Amsterdam, The Netherlands
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Wardrobe\Seed;

use OCP\IL10N;

/**
 * The starting set of a new wardrobe (docs/spec.md §4). This is data: the
 * only place in the code that names a category, a layer or a kind of
 * care. It is PHP so that the names are translated with the app; the
 * seeder gives them to the wardrobe in the language of its owner, once,
 * and from then on they are the user's to rename and delete.
 *
 * Layers and categories refer to each other by the keys used here, which
 * exist only in this file.
 */
final class SeedData {
	/**
	 * @return list<array{key: string, name: string}> from the body outwards
	 */
	public static function layers(IL10N $l): array {
		return [
			['key' => 'underwear', 'name' => $l->t('Underwear')],
			['key' => 'main', 'name' => $l->t('Main')],
			['key' => 'outerwear', 'name' => $l->t('Outerwear')],
			['key' => 'accessories', 'name' => $l->t('Accessories')],
		];
	}

	/**
	 * @return list<array{name: string, resets_wear_counter: bool}>
	 */
	public static function careKinds(IL10N $l): array {
		return [
			['name' => $l->t('Washed'), 'resets_wear_counter' => true],
			['name' => $l->t('Dry-cleaned'), 'resets_wear_counter' => true],
			['name' => $l->t('Repaired'), 'resets_wear_counter' => false],
		];
	}

	/**
	 * The tree of categories. A category without a layer, a body zone or a
	 * number of wears takes none; nothing is inherited. A category is one
	 * kind of thing: what belongs together has a category above it.
	 *
	 * @return list<array{key: string, name: string, layer?: string, zone?: string, icon?: string, wears?: int, children?: list<array<string, mixed>>}>
	 */
	public static function categories(IL10N $l): array {
		return [
			['key' => 'clothing', 'name' => $l->t('Clothing'), 'layer' => 'main', 'icon' => 'hanger', 'children' => [
				['key' => 'tops', 'name' => $l->t('Tops'), 'layer' => 'main', 'zone' => 'top', 'icon' => 'tshirt-crew', 'wears' => 2, 'children' => [
					['key' => 'tshirts', 'name' => $l->t('T-shirts'), 'layer' => 'main', 'zone' => 'top', 'icon' => 'tshirt-crew', 'wears' => 1],
					['key' => 'shirts', 'name' => $l->t('Shirts'), 'layer' => 'main', 'zone' => 'top', 'icon' => 'tshirt-v', 'wears' => 2],
					['key' => 'blouses', 'name' => $l->t('Blouses'), 'layer' => 'main', 'zone' => 'top', 'icon' => 'tshirt-v', 'wears' => 2],
					['key' => 'knitwear', 'name' => $l->t('Knitwear'), 'layer' => 'main', 'zone' => 'top', 'icon' => 'tshirt-crew', 'wears' => 5, 'children' => [
						['key' => 'jumpers', 'name' => $l->t('Jumpers'), 'layer' => 'main', 'zone' => 'top', 'icon' => 'tshirt-crew', 'wears' => 5],
						['key' => 'cardigans', 'name' => $l->t('Cardigans'), 'layer' => 'main', 'zone' => 'top', 'icon' => 'tshirt-crew', 'wears' => 5],
					]],
				]],
				['key' => 'bottoms', 'name' => $l->t('Bottoms'), 'layer' => 'main', 'zone' => 'bottom', 'icon' => 'human-male', 'wears' => 5, 'children' => [
					['key' => 'trousers', 'name' => $l->t('Trousers'), 'layer' => 'main', 'zone' => 'bottom', 'icon' => 'human-male', 'wears' => 5],
					['key' => 'shorts', 'name' => $l->t('Shorts'), 'layer' => 'main', 'zone' => 'bottom', 'icon' => 'human-male', 'wears' => 3],
					['key' => 'skirts', 'name' => $l->t('Skirts'), 'layer' => 'main', 'zone' => 'bottom', 'icon' => 'human-female', 'wears' => 5],
				]],
				['key' => 'one_pieces', 'name' => $l->t('One-pieces'), 'layer' => 'main', 'zone' => 'whole', 'icon' => 'human-female', 'wears' => 2, 'children' => [
					['key' => 'dresses', 'name' => $l->t('Dresses'), 'layer' => 'main', 'zone' => 'whole', 'icon' => 'human-female', 'wears' => 2],
					['key' => 'jumpsuits', 'name' => $l->t('Jumpsuits'), 'layer' => 'main', 'zone' => 'whole', 'icon' => 'human-female', 'wears' => 2],
				]],
				['key' => 'outerwear', 'name' => $l->t('Outerwear'), 'layer' => 'outerwear', 'zone' => 'top', 'icon' => 'coat-rack', 'children' => [
					['key' => 'jackets', 'name' => $l->t('Jackets'), 'layer' => 'outerwear', 'zone' => 'top', 'icon' => 'coat-rack'],
					['key' => 'coats', 'name' => $l->t('Coats'), 'layer' => 'outerwear', 'zone' => 'top', 'icon' => 'coat-rack'],
				]],
				['key' => 'underwear', 'name' => $l->t('Underwear'), 'layer' => 'underwear', 'icon' => 'tshirt-crew-outline', 'wears' => 1, 'children' => [
					['key' => 'undershirts', 'name' => $l->t('Undershirts'), 'layer' => 'underwear', 'zone' => 'top', 'wears' => 1],
					['key' => 'bras', 'name' => $l->t('Bras'), 'layer' => 'underwear', 'zone' => 'top', 'wears' => 1],
					['key' => 'underpants', 'name' => $l->t('Underpants'), 'layer' => 'underwear', 'zone' => 'bottom', 'wears' => 1],
					['key' => 'socks', 'name' => $l->t('Socks'), 'layer' => 'underwear', 'zone' => 'feet', 'icon' => 'shoe-print', 'wears' => 1],
					['key' => 'tights', 'name' => $l->t('Tights'), 'layer' => 'underwear', 'zone' => 'feet', 'icon' => 'shoe-print', 'wears' => 1],
				]],
				['key' => 'headwear', 'name' => $l->t('Headwear'), 'layer' => 'accessories', 'zone' => 'head', 'icon' => 'hat-fedora', 'children' => [
					['key' => 'hats', 'name' => $l->t('Hats'), 'layer' => 'accessories', 'zone' => 'head', 'icon' => 'hat-fedora'],
					['key' => 'caps', 'name' => $l->t('Caps'), 'layer' => 'accessories', 'zone' => 'head', 'icon' => 'hat-fedora'],
				]],
				['key' => 'scarves', 'name' => $l->t('Scarves'), 'layer' => 'accessories', 'zone' => 'other', 'icon' => 'scarf'],
				['key' => 'gloves', 'name' => $l->t('Gloves'), 'layer' => 'accessories', 'zone' => 'other'],
			]],
			['key' => 'shoes', 'name' => $l->t('Shoes'), 'layer' => 'main', 'zone' => 'feet', 'icon' => 'shoe-formal'],
			['key' => 'bags', 'name' => $l->t('Bags'), 'layer' => 'accessories', 'zone' => 'hand', 'icon' => 'bag-personal'],
			['key' => 'jewellery', 'name' => $l->t('Jewellery'), 'layer' => 'accessories', 'zone' => 'other', 'icon' => 'diamond-stone'],
		];
	}

	/**
	 * The attribute definitions, each on a category of the tree above.
	 *
	 * @return list<array{category: string, key: string, label: string, type: string, unit?: string, options?: list<array{value: string, label: string}>}>
	 */
	public static function attributes(IL10N $l): array {
		$measurement = static fn (string $category, string $key, string $label): array => [
			'category' => $category, 'key' => $key, 'label' => $label, 'type' => 'measurement', 'unit' => 'cm',
		];
		return [
			['category' => 'clothing', 'key' => 'pattern', 'label' => $l->t('Pattern'), 'type' => 'choice', 'options' => [
				['value' => 'plain', 'label' => $l->t('Plain')],
				['value' => 'striped', 'label' => $l->t('Striped')],
				['value' => 'checked', 'label' => $l->t('Checked')],
				['value' => 'dotted', 'label' => $l->t('Dotted')],
				['value' => 'floral', 'label' => $l->t('Floral')],
				['value' => 'printed', 'label' => $l->t('Printed')],
				['value' => 'other', 'label' => $l->t('Other')],
			]],
			['category' => 'clothing', 'key' => 'season', 'label' => $l->t('Season'), 'type' => 'choices', 'options' => [
				['value' => 'spring', 'label' => $l->t('Spring')],
				['value' => 'summer', 'label' => $l->t('Summer')],
				['value' => 'autumn', 'label' => $l->t('Autumn')],
				['value' => 'winter', 'label' => $l->t('Winter')],
			]],
			['category' => 'clothing', 'key' => 'formality', 'label' => $l->t('Formality'), 'type' => 'choice', 'options' => [
				['value' => 'casual', 'label' => $l->t('Casual')],
				['value' => 'smart_casual', 'label' => $l->t('Smart casual')],
				['value' => 'business', 'label' => $l->t('Business')],
				['value' => 'formal', 'label' => $l->t('Formal')],
			]],
			['category' => 'clothing', 'key' => 'warmth', 'label' => $l->t('Warmth'), 'type' => 'choice', 'options' => [
				['value' => 'light', 'label' => $l->t('Light')],
				['value' => 'medium', 'label' => $l->t('Medium')],
				['value' => 'warm', 'label' => $l->t('Warm')],
			]],
			$measurement('tops', 'chest_width', $l->t('Chest width')),
			$measurement('tops', 'body_length', $l->t('Length')),
			$measurement('tops', 'sleeve_length', $l->t('Sleeve length')),
			$measurement('bottoms', 'waist_width', $l->t('Waist width')),
			$measurement('bottoms', 'inseam', $l->t('Inside leg')),
			$measurement('one_pieces', 'dress_length', $l->t('Length')),
			$measurement('outerwear', 'coat_chest_width', $l->t('Chest width')),
			$measurement('outerwear', 'coat_length', $l->t('Length')),
			$measurement('outerwear', 'coat_sleeve_length', $l->t('Sleeve length')),
		];
	}
}

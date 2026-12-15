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
	 * number of wears takes none; nothing is inherited.
	 *
	 * @return list<array{key: string, name: string, layer?: string, zone?: string, icon?: string, wears?: int, children?: list<array<string, mixed>>}>
	 */
	public static function categories(IL10N $l): array {
		return [
			['key' => 'clothing', 'name' => $l->t('Clothing'), 'layer' => 'main', 'icon' => 'hanger', 'children' => [
				['key' => 'tops', 'name' => $l->t('Tops'), 'layer' => 'main', 'zone' => 'top', 'icon' => 'tshirt-crew', 'wears' => 2, 'children' => [
					['key' => 'tshirts', 'name' => $l->t('T-shirts'), 'layer' => 'main', 'zone' => 'top', 'icon' => 'tshirt-crew', 'wears' => 1],
					['key' => 'shirts', 'name' => $l->t('Shirts and blouses'), 'layer' => 'main', 'zone' => 'top', 'icon' => 'tshirt-v', 'wears' => 2],
					['key' => 'knitwear', 'name' => $l->t('Jumpers and cardigans'), 'layer' => 'main', 'zone' => 'top', 'icon' => 'tshirt-crew', 'wears' => 5],
				]],
				['key' => 'bottoms', 'name' => $l->t('Bottoms'), 'layer' => 'main', 'zone' => 'bottom', 'icon' => 'human-male', 'wears' => 5, 'children' => [
					['key' => 'trousers', 'name' => $l->t('Trousers'), 'layer' => 'main', 'zone' => 'bottom', 'icon' => 'human-male', 'wears' => 5],
					['key' => 'shorts', 'name' => $l->t('Shorts'), 'layer' => 'main', 'zone' => 'bottom', 'icon' => 'human-male', 'wears' => 3],
					['key' => 'skirts', 'name' => $l->t('Skirts'), 'layer' => 'main', 'zone' => 'bottom', 'icon' => 'human-female', 'wears' => 5],
				]],
				['key' => 'dresses', 'name' => $l->t('Dresses and jumpsuits'), 'layer' => 'main', 'zone' => 'whole', 'icon' => 'human-female', 'wears' => 2],
				['key' => 'outerwear', 'name' => $l->t('Jackets and coats'), 'layer' => 'outerwear', 'zone' => 'top', 'icon' => 'coat-rack'],
				['key' => 'underwear', 'name' => $l->t('Underwear'), 'layer' => 'underwear', 'icon' => 'tshirt-crew-outline', 'wears' => 1, 'children' => [
					['key' => 'undershirts', 'name' => $l->t('Undershirts and bras'), 'layer' => 'underwear', 'zone' => 'top', 'wears' => 1],
					['key' => 'underpants', 'name' => $l->t('Underpants'), 'layer' => 'underwear', 'zone' => 'bottom', 'wears' => 1],
					['key' => 'socks', 'name' => $l->t('Socks and tights'), 'layer' => 'underwear', 'zone' => 'feet', 'icon' => 'shoe-print', 'wears' => 1],
				]],
				['key' => 'headwear', 'name' => $l->t('Hats and caps'), 'layer' => 'accessories', 'zone' => 'head', 'icon' => 'hat-fedora'],
				['key' => 'scarves', 'name' => $l->t('Scarves and gloves'), 'layer' => 'accessories', 'zone' => 'other', 'icon' => 'scarf'],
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
			$measurement('dresses', 'dress_length', $l->t('Length')),
			$measurement('outerwear', 'coat_chest_width', $l->t('Chest width')),
			$measurement('outerwear', 'coat_length', $l->t('Length')),
			$measurement('outerwear', 'coat_sleeve_length', $l->t('Sleeve length')),
		];
	}
}

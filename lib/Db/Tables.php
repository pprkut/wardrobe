<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: Copyright 2026  Heinz Wiesinger, Amsterdam, The Netherlands
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Wardrobe\Db;

/**
 * The names of the app's tables. With the server's prefix a name may be 30
 * characters at most, so they are short.
 */
final class Tables {
	public const WARDROBES = 'wdr_wardrobes';
	public const GRANTS = 'wdr_grants';
	public const GRANT_PREFS = 'wdr_grant_prefs';
	public const CHANGES = 'wdr_changes';
	public const COUNTERS = 'wdr_counters';
	public const LAYERS = 'wdr_layers';
	public const STORAGE_PLACES = 'wdr_storage_places';
	public const CARE_KINDS = 'wdr_care_kinds';
	public const CATEGORIES = 'wdr_categories';
	public const ATTRIBUTES = 'wdr_attributes';
	public const ITEMS = 'wdr_items';
	public const ITEM_STATES = 'wdr_item_states';
	public const CONDITIONS = 'wdr_conditions';
	public const PHOTOS = 'wdr_photos';
	public const COMBOS = 'wdr_combos';
	public const COMBO_MEMBERS = 'wdr_combo_members';
	public const WEARS = 'wdr_wears';
	public const WEAR_ITEMS = 'wdr_wear_items';
	public const CARES = 'wdr_cares';
	public const CARE_ITEMS = 'wdr_care_items';
	public const PRETTY = 'wdr_pretty';
	public const PACKING = 'wdr_packing';
	public const PACKING_MEMBERS = 'wdr_packing_members';

	/**
	 * The tables whose rows belong to one wardrobe, by their column
	 * `wardrobe_id`. Deleting a wardrobe empties them for it; a new table
	 * of that kind is added here.
	 */
	public const OF_A_WARDROBE = [
		self::GRANTS,
		self::CHANGES,
		self::LAYERS,
		self::STORAGE_PLACES,
		self::CARE_KINDS,
		self::CATEGORIES,
		self::ATTRIBUTES,
		self::ITEMS,
		self::ITEM_STATES,
		self::CONDITIONS,
		self::PHOTOS,
		self::PRETTY,
		self::COMBOS,
		self::COMBO_MEMBERS,
		self::WEARS,
		self::WEAR_ITEMS,
		self::CARES,
		self::CARE_ITEMS,
		self::PACKING,
		self::PACKING_MEMBERS,
	];

	/**
	 * Where rows are referred to by their database id: table => the
	 * columns of other tables that point at it. What is in use can't be
	 * deleted; a new reference is added here.
	 *
	 * @var array<string, list<array{string, string}>>
	 */
	public const USED_BY = [
		self::LAYERS => [
			[self::CATEGORIES, 'default_layer_id'],
			[self::COMBO_MEMBERS, 'layer_id'],
			[self::WEAR_ITEMS, 'layer_id'],
		],
		self::STORAGE_PLACES => [
			[self::STORAGE_PLACES, 'parent_id'],
			[self::ITEMS, 'storage_place_id'],
		],
		self::CARE_KINDS => [
			[self::CARES, 'kind_id'],
		],
		self::CATEGORIES => [
			[self::CATEGORIES, 'parent_id'],
			[self::ITEMS, 'category_id'],
			[self::COMBO_MEMBERS, 'category_id'],
		],
	];
}

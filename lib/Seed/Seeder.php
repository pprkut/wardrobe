<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: Copyright 2026  Heinz Wiesinger, Amsterdam, The Netherlands
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Wardrobe\Seed;

use OCA\Wardrobe\Db\Db;
use OCA\Wardrobe\Db\Tables;
use OCA\Wardrobe\Service\ChangeLog;
use OCA\Wardrobe\Util\Time;
use OCA\Wardrobe\Util\Uuid;
use OCP\IUserManager;
use OCP\L10N\IFactory;

/**
 * Gives a new wardrobe its starting set, in the language of its owner.
 * Called once, when the wardrobe is made, and never for a wardrobe that
 * exists.
 */
class Seeder {
	public function __construct(
		private readonly Db $db,
		private readonly ChangeLog $changes,
		private readonly Time $time,
		private readonly IFactory $l10nFactory,
		private readonly IUserManager $userManager,
	) {
	}

	public function seed(int $wardrobeId, string $owner): void {
		$l = $this->l10nFactory->get('wardrobe', $this->l10nFactory->getUserLanguage($this->userManager->get($owner)));

		$layers = [];
		foreach (SeedData::layers($l) as $position => $layer) {
			$layers[$layer['key']] = $this->insert($wardrobeId, Tables::LAYERS, 'layer', [
				'name' => $layer['name'],
				'position' => $position,
			]);
		}

		foreach (SeedData::careKinds($l) as $position => $kind) {
			$this->insert($wardrobeId, Tables::CARE_KINDS, 'care_kind', [
				'name' => $kind['name'],
				'resets_wear_counter' => $kind['resets_wear_counter'],
				'position' => $position,
			]);
		}

		$categories = [];
		$this->seedCategories($wardrobeId, SeedData::categories($l), null, $layers, $categories);

		foreach (SeedData::attributes($l) as $position => $attribute) {
			$this->insert($wardrobeId, Tables::ATTRIBUTES, 'attribute', [
				'category_id' => $categories[$attribute['category']],
				'attr_key' => $attribute['key'],
				'label' => $attribute['label'],
				'type' => $attribute['type'],
				'options' => isset($attribute['options'])
					? json_encode($attribute['options'], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)
					: null,
				'unit' => $attribute['unit'] ?? null,
				'position' => $position,
			]);
		}
	}

	/**
	 * @param list<array<string, mixed>> $nodes
	 * @param array<string, int> $layers
	 * @param array<string, int> $categories filled with key => id
	 */
	private function seedCategories(int $wardrobeId, array $nodes, ?int $parentId, array $layers, array &$categories): void {
		foreach ($nodes as $position => $node) {
			$id = $this->insert($wardrobeId, Tables::CATEGORIES, 'category', [
				'name' => (string)$node['name'],
				'parent_id' => $parentId,
				'position' => $position,
				'default_layer_id' => isset($node['layer']) ? $layers[(string)$node['layer']] : null,
				'wears_before_care' => isset($node['wears']) ? (int)$node['wears'] : null,
				'icon' => isset($node['icon']) ? (string)$node['icon'] : null,
				'body_zone' => isset($node['zone']) ? (string)$node['zone'] : null,
			]);
			$categories[(string)$node['key']] = $id;
			/** @var list<array<string, mixed>> $children */
			$children = $node['children'] ?? [];
			$this->seedCategories($wardrobeId, $children, $id, $layers, $categories);
		}
	}

	/**
	 * @param array<string, scalar|null> $values
	 */
	private function insert(int $wardrobeId, string $table, string $kind, array $values): int {
		$now = $this->time->nowMs();
		$uuid = Uuid::random();
		$id = $this->db->insert($table, $values + [
			'wardrobe_id' => $wardrobeId,
			'uuid' => $uuid,
			'etag' => bin2hex(random_bytes(16)),
			'created_at' => $now,
			'updated_at' => $now,
		]);
		$this->changes->changed($wardrobeId, $kind, $uuid);
		return $id;
	}
}

<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: Copyright 2026  Heinz Wiesinger, Amsterdam, The Netherlands
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Wardrobe\Service;

use OCA\Wardrobe\Access\WardrobeAccess;
use OCA\Wardrobe\Db\Tables;
use OCA\Wardrobe\Util\Input;

/**
 * Categories: a tree per wardrobe (docs/spec.md §4). Nothing here knows
 * what a category is for; the names come from the user or the seed.
 */
class CategoryService extends EntityService {
	/** Where on the body the things of a category are worn; the outfit's picture arranges by it. */
	public const BODY_ZONES = ['head', 'top', 'bottom', 'feet', 'whole', 'hand', 'other'];

	public function __construct(
		\OCA\Wardrobe\Db\Db $db,
		\OCA\Wardrobe\Access\AccessService $access,
		\OCA\Wardrobe\Db\Refs $refs,
		ChangeLog $changes,
		\OCA\Wardrobe\Util\Time $time,
		private readonly ItemEvents $events,
	) {
		parent::__construct($db, $access, $refs, $changes, $time);
	}

	/**
	 * Whether care is due for the items of the category follows it.
	 */
	#[\Override]
	protected function afterPut(array $row, ?array $existing, WardrobeAccess $wardrobe, Input $input): void {
		if ($existing !== null && $existing['wears_before_care'] != $row['wears_before_care']) {
			$this->events->categoryChanged((int)$row['id']);
		}
	}

	#[\Override]
	public function kind(): string {
		return 'category';
	}

	#[\Override]
	protected function table(): string {
		return Tables::CATEGORIES;
	}

	#[\Override]
	protected function validate(WardrobeAccess $wardrobe, Input $input, ?array $existing): array {
		$parentId = null;
		$parent = $input->uuid('parent');
		if ($parent !== null) {
			$parentId = $this->refs->id(Tables::CATEGORIES, $wardrobe->id, $parent);
			if ($parentId === null) {
				$input->error('parent', 'There is no such category.');
			}
			$this->checkNoCycle($input, 'parent', $parentId, $existing);
		}

		$layerId = null;
		$layer = $input->uuid('default_layer');
		if ($layer !== null) {
			$layerId = $this->refs->id(Tables::LAYERS, $wardrobe->id, $layer);
			if ($layerId === null) {
				$input->error('default_layer', 'There is no such layer.');
			}
		}

		$icon = $input->string('icon', false, 64);
		if ($icon !== null && preg_match('/^[a-z0-9]+(-[a-z0-9]+)*$/', $icon) !== 1) {
			$input->error('icon', 'Must be the name of an icon: lower-case words joined by hyphens.');
		}

		return [
			'name' => $input->string('name', true),
			'parent_id' => $parentId,
			'position' => $input->int('position', 0, 1_000_000)
				?? ($existing === null ? $this->nextPosition($wardrobe) : (int)$existing['position']),
			'default_layer_id' => $layerId,
			'wears_before_care' => $input->int('wears_before_care', 1, 10_000),
			'icon' => $icon,
			'body_zone' => $input->enum('body_zone', self::BODY_ZONES),
		];
	}

	#[\Override]
	protected function fields(array $row, WardrobeAccess $wardrobe): array {
		return [
			'name' => (string)$row['name'],
			'parent' => $this->refs->uuid(Tables::CATEGORIES, $wardrobe->id, $row['parent_id']),
			'position' => (int)$row['position'],
			'default_layer' => $this->refs->uuid(Tables::LAYERS, $wardrobe->id, $row['default_layer_id']),
			'wears_before_care' => $row['wears_before_care'] === null ? null : (int)$row['wears_before_care'],
			'icon' => $row['icon'] === null ? null : (string)$row['icon'],
			'body_zone' => $row['body_zone'] === null ? null : (string)$row['body_zone'],
		];
	}

	/**
	 * The attribute definitions of a category go with it. Values that
	 * items of other categories hold for them stay, as orphans.
	 */
	#[\Override]
	protected function afterDelete(array $row, WardrobeAccess $wardrobe): void {
		foreach ($this->db->select(Tables::ATTRIBUTES, ['category_id' => (int)$row['id']]) as $attribute) {
			$this->db->delete(Tables::ATTRIBUTES, ['id' => (int)$attribute['id']]);
			$this->changes->deleted($wardrobe->id, 'attribute', (string)$attribute['uuid']);
		}
		$this->refs->forget(Tables::ATTRIBUTES);
	}

	/**
	 * A category and those above it, the nearest first, as database ids.
	 *
	 * @return list<int>
	 */
	public function withAncestors(int $categoryId): array {
		$ids = [];
		$current = $categoryId;
		while ($current !== null && !in_array($current, $ids, true)) {
			$ids[] = $current;
			$row = $this->db->selectOne(Tables::CATEGORIES, ['id' => $current]);
			$current = $row === null || $row['parent_id'] === null ? null : (int)$row['parent_id'];
		}
		return $ids;
	}

	/**
	 * A row of a tree (categories, storage places) and all below it, as
	 * database ids.
	 *
	 * @return list<int>
	 */
	public function below(string $table, int $wardrobeId, int $id): array {
		$children = [];
		$qb = $this->db->qb();
		$qb->select('id', 'parent_id')->from($table);
		$this->db->where($qb, ['wardrobe_id' => $wardrobeId]);
		foreach ($this->db->rows($qb) as $row) {
			if ($row['parent_id'] !== null) {
				$children[(int)$row['parent_id']][] = (int)$row['id'];
			}
		}
		$ids = [];
		$queue = [$id];
		while ($queue !== []) {
			$next = array_shift($queue);
			if (in_array($next, $ids, true)) {
				continue;
			}
			$ids[] = $next;
			array_push($queue, ...($children[$next] ?? []));
		}
		return $ids;
	}
}

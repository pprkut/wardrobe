<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: Copyright 2026  Heinz Wiesinger, Amsterdam, The Netherlands
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Wardrobe\Service;

use OCA\Wardrobe\Access\AccessService;
use OCA\Wardrobe\Access\WardrobeAccess;
use OCA\Wardrobe\Db\Db;
use OCA\Wardrobe\Db\Refs;
use OCA\Wardrobe\Db\Tables;
use OCA\Wardrobe\Util\Input;
use OCA\Wardrobe\Util\Time;
use OCP\DB\QueryBuilder\IQueryBuilder;

/**
 * Attribute definitions: the fields a category defines for its items and
 * those of its subcategories (docs/spec.md §4).
 */
class AttributeService extends EntityService {
	public function __construct(
		Db $db,
		AccessService $access,
		Refs $refs,
		ChangeLog $changes,
		Time $time,
		private readonly CategoryService $categories,
	) {
		parent::__construct($db, $access, $refs, $changes, $time);
	}

	#[\Override]
	public function kind(): string {
		return 'attribute';
	}

	#[\Override]
	protected function table(): string {
		return Tables::ATTRIBUTES;
	}

	#[\Override]
	protected function validate(WardrobeAccess $wardrobe, Input $input, ?array $existing): array {
		$categoryId = null;
		$category = $input->uuid('category', true);
		if ($category !== null) {
			$categoryId = $this->refs->id(Tables::CATEGORIES, $wardrobe->id, $category);
			if ($categoryId === null) {
				$input->error('category', 'There is no such category.');
			}
		}

		$key = $input->string('key', true, 64);
		if ($key !== null) {
			if (preg_match('/^[a-z][a-z0-9_]{0,63}$/', $key) !== 1) {
				$input->error('key', 'Starts with a lower-case letter, then lower-case letters, digits and underscores.');
			} elseif ($existing !== null && $existing['attr_key'] !== $key) {
				$input->error('key', 'The key of an attribute can\'t be changed.');
			} elseif ($existing === null && $this->db->count(Tables::ATTRIBUTES, ['wardrobe_id' => $wardrobe->id, 'attr_key' => $key]) > 0) {
				$input->error('key', 'Another attribute of this wardrobe has this key.');
			}
		}

		$type = $input->enum('type', AttributeTypes::TYPES, true);
		$options = null;
		$unit = null;
		if ($type !== null) {
			if ($existing !== null && $existing['type'] !== $type) {
				$input->error('type', 'The type of an attribute can\'t be changed.');
			}
			$rawOptions = $input->raw('options');
			$wrong = AttributeTypes::checkOptions($type, $rawOptions);
			if ($wrong !== null) {
				$input->error('options', $wrong);
			} elseif (is_array($rawOptions) && $rawOptions !== []) {
				$options = json_encode(array_map(
					static fn (array $option): array => ['value' => $option['value'], 'label' => trim($option['label'])],
					$rawOptions,
				), JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
			}
			$rawUnit = $input->raw('unit');
			$wrong = AttributeTypes::checkUnit($type, $rawUnit);
			if ($wrong !== null) {
				$input->error('unit', $wrong);
			} elseif (is_string($rawUnit)) {
				$unit = $rawUnit;
			}
		}

		return [
			'category_id' => $categoryId,
			'attr_key' => $key,
			'label' => $input->string('label', true),
			'type' => $type,
			'options' => $options,
			'unit' => $unit,
			'position' => $input->int('position', 0, 1_000_000)
				?? ($existing === null ? $this->nextPosition($wardrobe) : (int)$existing['position']),
		];
	}

	#[\Override]
	protected function fields(array $row, WardrobeAccess $wardrobe): array {
		return [
			'category' => $this->refs->uuid(Tables::CATEGORIES, $wardrobe->id, $row['category_id']),
			'key' => (string)$row['attr_key'],
			'label' => (string)$row['label'],
			'type' => (string)$row['type'],
			'options' => self::options($row),
			'unit' => $row['unit'] === null ? null : (string)$row['unit'],
			'position' => (int)$row['position'],
		];
	}

	/**
	 * `category` narrows to the definitions of one category;
	 * `inherited=true` adds those of the categories above it.
	 */
	#[\Override]
	protected function filter(IQueryBuilder $qb, array $query, array $wardrobes): void {
		$category = $query['category'] ?? null;
		if ($category === null || $category === '') {
			return;
		}
		$ids = [];
		foreach ($wardrobes as $wardrobe) {
			$id = $this->refs->id(Tables::CATEGORIES, $wardrobe->id, $category);
			if ($id !== null) {
				$inherited = in_array($query['inherited'] ?? null, ['true', '1', true], true);
				array_push($ids, ...($inherited ? $this->categories->withAncestors($id) : [$id]));
			}
		}
		$this->db->where($qb, ['category_id' => $ids]);
	}

	/**
	 * The definitions that apply to the items of a category: its own and
	 * those of the categories above it, as rows.
	 *
	 * @return list<array<string, mixed>>
	 */
	public function definitionsFor(int $categoryId): array {
		return $this->db->select(
			Tables::ATTRIBUTES,
			['category_id' => $this->categories->withAncestors($categoryId)],
			['position' => 'ASC', 'id' => 'ASC'],
		);
	}

	/**
	 * @param array<string, mixed> $row
	 * @return list<array{value: string, label: string}>|null
	 */
	public static function options(array $row): ?array {
		if ($row['options'] === null) {
			return null;
		}
		/** @var list<array{value: string, label: string}> $options */
		$options = json_decode((string)$row['options'], true, 8, JSON_THROW_ON_ERROR);
		return $options;
	}
}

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
 * Storage places: where things are kept (docs/spec.md §4).
 */
class StoragePlaceService extends EntityService {
	#[\Override]
	public function kind(): string {
		return 'storage_place';
	}

	#[\Override]
	protected function table(): string {
		return Tables::STORAGE_PLACES;
	}

	#[\Override]
	protected function order(): array {
		return ['name' => 'ASC', 'id' => 'ASC'];
	}

	#[\Override]
	protected function validate(WardrobeAccess $wardrobe, Input $input, ?array $existing): array {
		$parentId = null;
		$parent = $input->uuid('parent');
		if ($parent !== null) {
			$parentId = $this->refs->id(Tables::STORAGE_PLACES, $wardrobe->id, $parent);
			if ($parentId === null) {
				$input->error('parent', 'There is no such storage place.');
			}
			$this->checkNoCycle($input, 'parent', $parentId, $existing);
		}
		return [
			'name' => $input->string('name', true),
			'parent_id' => $parentId,
			'note' => $input->string('note', false, 10_000),
		];
	}

	#[\Override]
	protected function fields(array $row, WardrobeAccess $wardrobe): array {
		return [
			'name' => (string)$row['name'],
			'parent' => $this->refs->uuid(Tables::STORAGE_PLACES, $wardrobe->id, $row['parent_id']),
			'note' => $row['note'] === null ? null : (string)$row['note'],
		];
	}
}

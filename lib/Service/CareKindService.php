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
 * Kinds of care: washed, repaired and whatever else the user defines
 * (docs/spec.md §4).
 */
class CareKindService extends EntityService {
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
	 * The items cared for with the kind are counted anew.
	 */
	#[\Override]
	protected function afterPut(array $row, ?array $existing, WardrobeAccess $wardrobe, Input $input): void {
		if ($existing !== null && (bool)$existing['resets_wear_counter'] !== (bool)$row['resets_wear_counter']) {
			$this->events->kindChanged((int)$row['id']);
		}
	}

	#[\Override]
	public function kind(): string {
		return 'care_kind';
	}

	#[\Override]
	protected function table(): string {
		return Tables::CARE_KINDS;
	}

	#[\Override]
	protected function validate(WardrobeAccess $wardrobe, Input $input, ?array $existing): array {
		return [
			'name' => $input->string('name', true),
			'resets_wear_counter' => $input->bool('resets_wear_counter'),
			'position' => $input->int('position', 0, 1_000_000)
				?? ($existing === null ? $this->nextPosition($wardrobe) : (int)$existing['position']),
		];
	}

	#[\Override]
	protected function fields(array $row, WardrobeAccess $wardrobe): array {
		return [
			'name' => (string)$row['name'],
			'resets_wear_counter' => (bool)$row['resets_wear_counter'],
			'position' => (int)$row['position'],
		];
	}
}

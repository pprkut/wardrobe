<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: Copyright 2026  Heinz Wiesinger, Amsterdam, The Netherlands
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Wardrobe\Service;

use OCA\Wardrobe\Db\Db;
use OCA\Wardrobe\Db\Tables;

/**
 * Which wardrobes somebody has to see, beside a combo's own, for the
 * combo to exist for them: those of its items, of the categories of its
 * slots and of the combos nested in it, at any depth (docs/spec.md §9).
 *
 * The same rule as ComboService::visibility(), told without a viewer, for
 * the change feed: it has to know who may have seen a combo that is
 * hidden or gone now.
 */
final class ComboNeeds {
	public function __construct(
		private readonly Db $db,
	) {
	}

	/**
	 * @return list<int> ids of wardrobes, in ascending order
	 */
	public function of(int $comboId, int $wardrobeId): array {
		$wardrobes = [];
		$seen = [$comboId => true];
		$queue = [$comboId];
		while ($queue !== []) {
			$items = [];
			$categories = [];
			$children = [];
			foreach (array_chunk($queue, 500) as $chunk) {
				foreach ($this->db->select(Tables::COMBO_MEMBERS, ['combo_id' => $chunk]) as $member) {
					if ($member['item_id'] !== null) {
						$items[(int)$member['item_id']] = true;
					}
					if ($member['category_id'] !== null) {
						$categories[(int)$member['category_id']] = true;
					}
					if ($member['child_combo_id'] !== null && !isset($seen[(int)$member['child_combo_id']])) {
						$seen[(int)$member['child_combo_id']] = true;
						$children[] = (int)$member['child_combo_id'];
					}
				}
			}
			foreach ([Tables::ITEMS => array_keys($items), Tables::CATEGORIES => array_keys($categories), Tables::COMBOS => $children] as $table => $ids) {
				foreach (array_chunk($ids, 500) as $chunk) {
					foreach ($this->db->select($table, ['id' => $chunk]) as $row) {
						$wardrobes[(int)$row['wardrobe_id']] = true;
					}
				}
			}
			$queue = $children;
		}
		unset($wardrobes[$wardrobeId]);
		$wardrobes = array_keys($wardrobes);
		sort($wardrobes);
		return $wardrobes;
	}
}

<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: Copyright 2026  Heinz Wiesinger, Amsterdam, The Netherlands
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Wardrobe\Service;

use OCA\Wardrobe\Db\Db;
use OCA\Wardrobe\Db\Tables;
use OCA\Wardrobe\Util\Time;

/**
 * What happens to combos when something they contain goes or changes.
 * Combos reach across wardrobes, so this works on whatever combo holds
 * the thing, whoever owns it; it is called by the service that has
 * already decided that the thing itself may be deleted or changed.
 */
class ComboMembers {
	public function __construct(
		private readonly Db $db,
		private readonly ChangeLog $changes,
		private readonly Time $time,
		private readonly ItemEvents $events,
	) {
	}

	/**
	 * An item that is deleted leaves the combos it is in.
	 */
	public function removeItem(int $itemId): void {
		$this->remove(['item_id' => $itemId]);
	}

	/**
	 * A combo that is deleted leaves the combos it is nested in.
	 */
	public function removeCombo(int $comboId): void {
		$this->remove(['child_combo_id' => $comboId]);
	}

	/**
	 * A wardrobe that is deleted takes its items and combos out of the
	 * combos of other wardrobes.
	 */
	public function removeWardrobe(int $wardrobeId): void {
		foreach ([[Tables::ITEMS, 'item_id'], [Tables::COMBOS, 'child_combo_id']] as [$table, $column]) {
			$qb = $this->db->qb();
			$qb->select('id')->from($table);
			$this->db->where($qb, ['wardrobe_id' => $wardrobeId]);
			$ids = array_map(static fn (array $row): int => (int)$row['id'], $this->db->rows($qb));
			foreach (array_chunk($ids, 500) as $chunk) {
				$this->remove([$column => $chunk]);
			}
		}
	}

	/**
	 * The combos an item is in are shown with whether it can be worn:
	 * they change when its state does. Nothing is written to them: the
	 * state is in their etag for those who see the item, and the others
	 * must not be able to tell.
	 */
	public function itemChanged(int $itemId): void {
		$comboIds = array_map(
			static fn (array $member): int => (int)$member['combo_id'],
			$this->db->select(Tables::COMBO_MEMBERS, ['item_id' => $itemId]),
		);
		foreach (array_unique($comboIds) as $comboId) {
			$combo = $this->db->selectOne(Tables::COMBOS, ['id' => $comboId]);
			if ($combo !== null) {
				$this->changes->changed((int)$combo['wardrobe_id'], 'combo', (string)$combo['uuid']);
			}
		}
	}

	/**
	 * @param array<string, int|list<int>> $where
	 */
	private function remove(array $where): void {
		$members = $this->db->select(Tables::COMBO_MEMBERS, $where);
		if ($members === []) {
			return;
		}
		$this->db->delete(Tables::COMBO_MEMBERS, $where);
		$this->touch(array_map(static fn (array $member): int => (int)$member['combo_id'], $members));
	}

	/**
	 * A combo whose members changed: the combos it is nested in, at any
	 * depth, show other items now, and may exist for other users.
	 */
	public function comboChanged(int $comboId): void {
		$this->tellWears($comboId);
		$this->touchAbove([$comboId]);
	}

	/**
	 * A wear event names the outfit it started from only to those the
	 * outfit exists for, and that may have changed with the outfit.
	 */
	private function tellWears(int $comboId): void {
		foreach ($this->db->select(Tables::WEARS, ['combo_id' => $comboId]) as $wear) {
			$this->changes->changed((int)$wear['wardrobe_id'], 'wear_event', (string)$wear['uuid']);
			$this->events->tellWear($wear, false);
		}
	}

	/**
	 * The combos that hold what changed are no longer what was sent;
	 * those above them are only shown differently.
	 *
	 * @param list<int> $comboIds
	 */
	private function touch(array $comboIds): void {
		$comboIds = array_values(array_unique($comboIds));
		$this->mark($comboIds, true);
		$this->touchAbove($comboIds);
	}

	/**
	 * @param list<int> $comboIds
	 */
	private function touchAbove(array $comboIds): void {
		$seen = array_fill_keys($comboIds, true);
		$above = [];
		$queue = $comboIds;
		while ($queue !== []) {
			$next = [];
			foreach (array_chunk($queue, 500) as $chunk) {
				foreach ($this->db->select(Tables::COMBO_MEMBERS, ['child_combo_id' => $chunk]) as $member) {
					$parent = (int)$member['combo_id'];
					if (!isset($seen[$parent])) {
						$seen[$parent] = true;
						$above[] = $parent;
						$next[] = $parent;
					}
				}
			}
			$queue = $next;
		}
		$this->mark($above, false);
	}

	/**
	 * @param list<int> $comboIds
	 */
	private function mark(array $comboIds, bool $membersChanged): void {
		foreach ($comboIds as $comboId) {
			$combo = $this->db->selectOne(Tables::COMBOS, ['id' => $comboId]);
			if ($combo === null) {
				continue;
			}
			$this->db->update(Tables::COMBOS, [
				'etag' => bin2hex(random_bytes(16)),
				'updated_at' => $this->time->nowMs(),
			] + ($membersChanged ? ['members_hash' => null] : []), ['id' => $comboId]);
			$this->changes->changed((int)$combo['wardrobe_id'], 'combo', (string)$combo['uuid']);
			$this->tellWears($comboId);
		}
	}
}

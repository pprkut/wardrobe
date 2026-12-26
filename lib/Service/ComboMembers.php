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
		$item = $this->db->selectOne(Tables::ITEMS, ['id' => $itemId]);
		if ($item !== null) {
			$this->tell($this->with($this->holding($itemId)), [(int)$item['wardrobe_id']], false);
		}
	}

	/**
	 * An item that is in another wardrobe now: the combos it is in, at any
	 * depth, may exist for other users than before.
	 */
	public function itemMoved(int $itemId, int $fromId, int $toId): void {
		$this->tell($this->with($this->holding($itemId)), [$fromId, $toId], true);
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
		$combo = $this->db->selectOne(Tables::COMBOS, ['id' => $comboId]);
		if ($combo === null) {
			return;
		}
		$causes = [(int)$combo['wardrobe_id']];
		$this->tellUsers($comboId, $causes);
		$this->tell(array_values(array_diff($this->with([$comboId]), [$comboId])), $causes, true);
	}

	/**
	 * Something these combos show changed in other wardrobes. That is told
	 * to those who see one of these, and to nobody else: for someone who
	 * sees none of them, nothing that they may see is different, and that
	 * something happened to what is hidden from them is not theirs to know.
	 *
	 * @param list<int> $comboIds
	 * @param list<int> $causes the wardrobes in which something changed
	 * @param bool $visibility whether the combos may exist for others now
	 */
	private function tell(array $comboIds, array $causes, bool $visibility): void {
		foreach ($comboIds as $comboId) {
			$combo = $this->db->selectOne(Tables::COMBOS, ['id' => $comboId]);
			if ($combo === null) {
				continue;
			}
			$this->tellOf($combo, 'combo', $causes);
			if ($visibility) {
				$this->tellUsers($comboId, $causes);
			}
		}
	}

	/**
	 * A wear event names the outfit it started from, and a packing list
	 * the combos on it, only to those they exist for, and that may have
	 * changed with the combo.
	 *
	 * @param list<int> $causes
	 */
	private function tellUsers(int $comboId, array $causes): void {
		foreach ($this->db->select(Tables::WEARS, ['combo_id' => $comboId]) as $wear) {
			$this->tellOf($wear, 'wear_event', $causes);
		}
		foreach ($this->db->select(Tables::PACKING_MEMBERS, ['combo_id' => $comboId]) as $member) {
			$list = $this->db->selectOne(Tables::PACKING, ['id' => (int)$member['packing_id']]);
			if ($list !== null) {
				$this->tellOf($list, 'packing_list', $causes);
			}
		}
	}

	/**
	 * @param array<string, mixed> $row of the combo, the wear event or the packing list
	 * @param list<int> $causes
	 */
	private function tellOf(array $row, string $kind, array $causes): void {
		$wardrobeId = (int)$row['wardrobe_id'];
		if (in_array($wardrobeId, $causes, true)) {
			$this->changes->changed($wardrobeId, $kind, (string)$row['uuid']);
		}
		$home = $this->db->selectOne(Tables::WARDROBES, ['id' => $wardrobeId]);
		foreach ($causes as $cause) {
			if ($cause !== $wardrobeId && $home !== null) {
				$this->changes->told($cause, $kind, (string)$row['uuid'], (string)$home['uuid'], false);
			}
		}
	}

	/**
	 * The combos an item is a member of.
	 *
	 * @return list<int>
	 */
	private function holding(int $itemId): array {
		return array_map(
			static fn (array $member): int => (int)$member['combo_id'],
			$this->db->select(Tables::COMBO_MEMBERS, ['item_id' => $itemId]),
		);
	}

	/**
	 * Combos, and those they are nested in at any depth.
	 *
	 * @param list<int> $comboIds
	 * @return list<int> each once
	 */
	private function with(array $comboIds): array {
		$seen = array_fill_keys($comboIds, true);
		$queue = array_keys($seen);
		while ($queue !== []) {
			$next = [];
			foreach (array_chunk($queue, 500) as $chunk) {
				foreach ($this->db->select(Tables::COMBO_MEMBERS, ['child_combo_id' => $chunk]) as $member) {
					$parent = (int)$member['combo_id'];
					if (!isset($seen[$parent])) {
						$seen[$parent] = true;
						$next[] = $parent;
					}
				}
			}
			$queue = $next;
		}
		return array_keys($seen);
	}

	/**
	 * Combos that lost a member: they are no longer what was sent.
	 *
	 * @param list<int> $comboIds
	 */
	private function touch(array $comboIds): void {
		foreach (array_unique($comboIds) as $comboId) {
			$combo = $this->db->selectOne(Tables::COMBOS, ['id' => $comboId]);
			if ($combo === null) {
				continue;
			}
			$this->db->update(Tables::COMBOS, [
				'etag' => bin2hex(random_bytes(16)),
				'updated_at' => $this->time->nowMs(),
				'members_hash' => null,
			], ['id' => $comboId]);
			$this->changes->changed((int)$combo['wardrobe_id'], 'combo', (string)$combo['uuid']);
			$this->comboChanged($comboId);
		}
	}
}

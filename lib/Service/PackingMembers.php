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
 * What happens to packing lists when something on them goes or moves. It
 * is called by the service that has already decided that the thing itself
 * may be deleted or moved.
 */
class PackingMembers {
	public function __construct(
		private readonly Db $db,
		private readonly ChangeLog $changes,
		private readonly Time $time,
	) {
	}

	/**
	 * An item that is deleted, or moves to another wardrobe, leaves the
	 * lists it is on: a list holds things of its own wardrobe only.
	 */
	public function removeItem(int $itemId): void {
		$this->remove(['item_id' => $itemId]);
	}

	/**
	 * A combo that is deleted leaves the lists it is on.
	 */
	public function removeCombo(int $comboId): void {
		$this->remove(['combo_id' => $comboId]);
	}

	/**
	 * @param array<string, int> $where
	 */
	private function remove(array $where): void {
		$members = $this->db->select(Tables::PACKING_MEMBERS, $where);
		if ($members === []) {
			return;
		}
		$this->db->delete(Tables::PACKING_MEMBERS, $where);
		$this->touch(array_map(static fn (array $member): int => (int)$member['packing_id'], $members));
	}

	/**
	 * @param list<int> $listIds
	 */
	private function touch(array $listIds): void {
		foreach (array_unique($listIds) as $listId) {
			$list = $this->db->selectOne(Tables::PACKING, ['id' => $listId]);
			if ($list === null) {
				continue;
			}
			$this->db->update(Tables::PACKING, [
				'etag' => bin2hex(random_bytes(16)),
				'updated_at' => $this->time->nowMs(),
				// The members are no longer what was sent.
				'members_hash' => null,
			], ['id' => $listId]);
			$this->changes->changed((int)$list['wardrobe_id'], 'packing_list', (string)$list['uuid']);
		}
	}
}

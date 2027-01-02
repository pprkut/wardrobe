<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: Copyright 2026  Heinz Wiesinger, Amsterdam, The Netherlands
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Wardrobe\Service;

use OCA\Wardrobe\Db\Db;
use OCA\Wardrobe\Db\Tables;
use OCA\Wardrobe\Photo\PhotoFiles;
use OCA\Wardrobe\Seed\Seeder;
use OCA\Wardrobe\Util\Time;
use OCA\Wardrobe\Util\Uuid;

/**
 * Makes a user's wardrobe on first use, with its starting set, and
 * deletes it. No access check
 * here: the callers know whose wardrobe they mean.
 */
class WardrobeProvisioner {
	public function __construct(
		private readonly Db $db,
		private readonly Time $time,
		private readonly Seeder $seeder,
		private readonly PhotoFiles $files,
		private readonly ComboMembers $comboMembers,
		private readonly ItemEvents $events,
	) {
	}

	/**
	 * The row of a user's own wardrobe, made if there is none yet.
	 *
	 * @return array<string, mixed>
	 */
	public function ensure(string $userId): array {
		$row = $this->db->selectOne(Tables::WARDROBES, ['owner' => $userId]);
		if ($row !== null) {
			return $row;
		}
		$now = $this->time->nowMs();
		try {
			$this->db->transaction(function () use ($userId, $now): void {
				$id = $this->db->insert(Tables::WARDROBES, [
					'uuid' => Uuid::random(),
					'owner' => $userId,
					'etag' => bin2hex(random_bytes(16)),
					'created_at' => $now,
					'updated_at' => $now,
				]);
				// The starting set, in the same transaction: a wardrobe is
				// never seen without it, and never seeded twice.
				$this->seeder->seed($id, $userId);
			});
		} catch (\Throwable $e) {
			// Two first requests at once: the other one made it.
			if (!Db::isUniqueViolation($e)) {
				throw $e;
			}
		}
		$row = $this->db->selectOne(Tables::WARDROBES, ['owner' => $userId]);
		if ($row === null) {
			throw new \RuntimeException('The wardrobe could not be made.');
		}
		return $row;
	}

	/**
	 * Deletes a user's wardrobe with everything in it and every grant on
	 * it. Does nothing if there is none.
	 */
	public function delete(string $userId): void {
		$row = $this->db->selectOne(Tables::WARDROBES, ['owner' => $userId]);
		if ($row === null) {
			return;
		}
		$id = (int)$row['id'];
		$photos = $this->db->select(Tables::PHOTOS, ['wardrobe_id' => $id]);
		$items = array_column($this->db->select(Tables::ITEMS, ['wardrobe_id' => $id]), 'uuid', 'id');
		$this->db->transaction(function () use ($id): void {
			$this->comboMembers->removeWardrobe($id);
			$this->events->removeWardrobe($id);
			$grantIds = array_map(
				static fn (array $grant): int => (int)$grant['id'],
				$this->db->select(Tables::GRANTS, ['wardrobe_id' => $id]),
			);
			$this->db->delete(Tables::GRANT_PREFS, ['grant_id' => $grantIds]);
			foreach (Tables::OF_A_WARDROBE as $table) {
				$this->db->delete($table, ['wardrobe_id' => $id]);
			}
			$this->db->delete(Tables::WARDROBES, ['id' => $id]);
		});
		// The files the app wrote for the photos go with the wardrobe, and
		// after it: who is storing one meanwhile finds the photo gone, and
		// takes theirs away themselves.
		foreach ($photos as $photo) {
			$this->files->deletePhoto($userId, (string)($items[(int)$photo['item_id']] ?? ''), $photo);
			$this->files->forgetThumbnails((int)$photo['id']);
		}
	}
}

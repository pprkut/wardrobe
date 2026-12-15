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
 * The server-wide sequence of changes (docs/spec.md §10). Every service
 * that creates, changes or deletes an entity says so here, in the same
 * transaction; the change feed reads it.
 *
 * It keeps one row per entity: the last change, or the deletion as a
 * tombstone.
 */
class ChangeLog {
	public function __construct(
		private readonly Db $db,
		private readonly Time $time,
	) {
	}

	public function changed(int $wardrobeId, string $kind, string $uuid): void {
		$this->record($wardrobeId, $kind, $uuid, false);
	}

	public function deleted(int $wardrobeId, string $kind, string $uuid): void {
		$this->record($wardrobeId, $kind, $uuid, true);
	}

	private function record(int $wardrobeId, string $kind, string $uuid, bool $deleted): void {
		$this->db->delete(Tables::CHANGES, ['wardrobe_id' => $wardrobeId, 'kind' => $kind, 'uuid' => $uuid]);
		$this->db->insert(Tables::CHANGES, [
			'wardrobe_id' => $wardrobeId,
			'kind' => $kind,
			'uuid' => $uuid,
			'deleted' => $deleted,
			'changed_at' => $this->time->nowMs(),
		]);
	}
}

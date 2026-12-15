<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: Copyright 2026  Heinz Wiesinger, Amsterdam, The Netherlands
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Wardrobe\Db;

/**
 * Entities refer to each other by UUID in the API and by the database's
 * id in the tables. This translates between the two, within one
 * wardrobe, and remembers what it read for the rest of the request.
 */
class Refs {
	/** @var array<string, array<int, string>> "table/wardrobe" => id => uuid */
	private array $maps = [];

	public function __construct(
		private readonly Db $db,
	) {
	}

	public function uuid(string $table, int $wardrobeId, mixed $id): ?string {
		if ($id === null) {
			return null;
		}
		return $this->map($table, $wardrobeId)[(int)$id] ?? null;
	}

	public function id(string $table, int $wardrobeId, mixed $uuid): ?int {
		if (!is_string($uuid)) {
			return null;
		}
		$id = array_search($uuid, $this->map($table, $wardrobeId), true);
		return $id === false ? null : $id;
	}

	/**
	 * After a write to a table.
	 */
	public function forget(string $table): void {
		foreach (array_keys($this->maps) as $key) {
			if (str_starts_with($key, $table . '/')) {
				unset($this->maps[$key]);
			}
		}
	}

	/**
	 * @return array<int, string>
	 */
	private function map(string $table, int $wardrobeId): array {
		$key = $table . '/' . $wardrobeId;
		if (!isset($this->maps[$key])) {
			$qb = $this->db->qb();
			$qb->select('id', 'uuid')->from($table);
			$this->db->where($qb, ['wardrobe_id' => $wardrobeId]);
			$map = [];
			foreach ($this->db->rows($qb) as $row) {
				$map[(int)$row['id']] = (string)$row['uuid'];
			}
			$this->maps[$key] = $map;
		}
		return $this->maps[$key];
	}
}

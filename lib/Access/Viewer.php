<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: Copyright 2026  Heinz Wiesinger, Amsterdam, The Netherlands
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Wardrobe\Access;

/**
 * A user, and everything that decides what they may see: their own
 * wardrobe and the grants that apply to them. Made by the AccessService,
 * once per request, and handed to whatever builds a query.
 *
 * The rules themselves are here, without a database, so that they can be
 * tested as they are (tests/Unit/Access).
 */
final class Viewer {
	/** @var array<int, WardrobeAccess> by the wardrobe's database id, the own one first */
	private array $wardrobes = [];
	private readonly WardrobeAccess $own;

	/**
	 * @param array<string, mixed> $ownRow the row of the viewer's own wardrobe
	 * @param list<AppliedGrant> $grants the grants that apply to the viewer
	 * @param array<int, array<string, mixed>> $rows the rows of the wardrobes those grants are on, by id
	 */
	public function __construct(
		public readonly string $userId,
		array $ownRow,
		private readonly array $grants,
		array $rows,
	) {
		$ownId = (int)$ownRow['id'];
		$this->own = new WardrobeAccess(
			$ownId, (string)$ownRow['uuid'], $userId, Permission::Owner, false, $ownRow,
		);
		$this->wardrobes[$ownId] = $this->own;
		$shared = [];
		foreach ($grants as $grant) {
			// A grant on the viewer's own wardrobe (to a group they are in)
			// gives them nothing they don't have. Scopes other than the
			// whole wardrobe don't make the wardrobe itself visible: what
			// they cover is decided where items are checked.
			if ($grant->wardrobeId === $ownId || $grant->scope !== Scope::Wardrobe || !isset($rows[$grant->wardrobeId])) {
				continue;
			}
			$known = $shared[$grant->wardrobeId] ?? null;
			$shared[$grant->wardrobeId] = [
				$known === null ? $grant->permission : $known[0]->stronger($grant->permission),
				($known[1] ?? false) || $grant->merged,
			];
		}
		ksort($shared);
		foreach ($shared as $id => [$permission, $merged]) {
			$row = $rows[$id];
			$this->wardrobes[$id] = new WardrobeAccess(
				$id, (string)$row['uuid'], (string)$row['owner'], $permission, $merged, $row,
			);
		}
	}

	public function own(): WardrobeAccess {
		return $this->own;
	}

	/**
	 * The wardrobes the viewer may see as a whole, the own one first.
	 *
	 * @return list<WardrobeAccess>
	 */
	public function wardrobes(): array {
		return array_values($this->wardrobes);
	}

	/**
	 * @return list<int>
	 */
	public function wardrobeIds(?Permission $needed = null): array {
		$ids = [];
		foreach ($this->wardrobes as $id => $access) {
			if ($needed === null || $access->permission->allows($needed)) {
				$ids[] = $id;
			}
		}
		return $ids;
	}

	public function wardrobe(int $id): ?WardrobeAccess {
		return $this->wardrobes[$id] ?? null;
	}

	public function wardrobeByUuid(string $uuid): ?WardrobeAccess {
		foreach ($this->wardrobes as $access) {
			if ($access->uuid === $uuid) {
				return $access;
			}
		}
		return null;
	}

	/**
	 * How the viewer may see an item, or null if they may not. Every
	 * query for items, and for what hangs on an item, asks here.
	 *
	 * Today an item is seen with its wardrobe. A grant on a category or
	 * on an item (docs/spec.md §9) would be decided here, and nowhere
	 * else; until those scopes are implemented they cover nothing.
	 *
	 * @param array<string, mixed> $item the item's row
	 */
	public function item(array $item): ?WardrobeAccess {
		return $this->wardrobes[(int)$item['wardrobe_id']] ?? null;
	}

	/**
	 * Whether the viewer may see what was logged in a wardrobe, or about
	 * an item of it: that something was worn or cared for, when and by
	 * whom. Who may edit is a co-owner and sees all of it. Who may only
	 * look borrows: they see what they logged themselves, and of the rest
	 * what the item says (docs/decisions/0014).
	 *
	 * @param ?string $loggedBy who logged it, or null for what others did
	 */
	public function history(WardrobeAccess $access, ?string $loggedBy = null): bool {
		return $access->permission->allows(Permission::Edit) || $loggedBy === $this->userId;
	}

	/**
	 * @return list<AppliedGrant>
	 */
	public function grants(): array {
		return $this->grants;
	}
}

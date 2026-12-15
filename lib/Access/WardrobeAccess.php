<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: Copyright 2026  Heinz Wiesinger, Amsterdam, The Netherlands
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Wardrobe\Access;

/**
 * A wardrobe a viewer may see as a whole: their own, or one that a grant
 * of the scope `wardrobe` covers.
 */
final class WardrobeAccess {
	/**
	 * @param array<string, mixed> $row the wardrobe's row
	 */
	public function __construct(
		public readonly int $id,
		public readonly string $uuid,
		public readonly string $owner,
		public readonly Permission $permission,
		public readonly bool $merged,
		public readonly array $row,
	) {
	}

	public function isOwn(): bool {
		return $this->permission === Permission::Owner;
	}

	public function canEdit(): bool {
		return $this->permission->allows(Permission::Edit);
	}
}

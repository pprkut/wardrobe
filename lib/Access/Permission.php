<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: Copyright 2026  Heinz Wiesinger, Amsterdam, The Netherlands
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Wardrobe\Access;

/**
 * What a user may do with something they can see.
 */
enum Permission: string {
	case View = 'view';
	case Edit = 'edit';
	case Owner = 'owner';

	public function rank(): int {
		return match ($this) {
			self::View => 1,
			self::Edit => 2,
			self::Owner => 3,
		};
	}

	public function allows(self $needed): bool {
		return $this->rank() >= $needed->rank();
	}

	public function stronger(self $other): self {
		return $this->rank() >= $other->rank() ? $this : $other;
	}
}

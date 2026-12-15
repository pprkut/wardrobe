<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: Copyright 2026  Heinz Wiesinger, Amsterdam, The Netherlands
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Wardrobe\Access;

/**
 * What of a wardrobe a grant covers (docs/spec.md §9).
 */
enum Scope: string {
	case Wardrobe = 'wardrobe';
	case Category = 'category';
	case Item = 'item';

	/** How the scope of a whole wardrobe is written in the column scope_ref. */
	public const NO_REF = '-';

	/**
	 * The scopes that can be granted. The others are in the schema and
	 * in the access check, and are refused when a grant is made.
	 *
	 * @return list<self>
	 */
	public static function implemented(): array {
		return [self::Wardrobe];
	}

	public function isImplemented(): bool {
		return in_array($this, self::implemented(), true);
	}
}

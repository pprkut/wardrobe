<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: Copyright 2026  Heinz Wiesinger, Amsterdam, The Netherlands
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Wardrobe\Db;

/**
 * The names of the app's tables. With the server's prefix a name may be 30
 * characters at most, so they are short.
 */
final class Tables {
	public const WARDROBES = 'wdr_wardrobes';
	public const GRANTS = 'wdr_grants';
	public const GRANT_PREFS = 'wdr_grant_prefs';
	public const CHANGES = 'wdr_changes';

	/**
	 * The tables whose rows belong to one wardrobe, by their column
	 * `wardrobe_id`. Deleting a wardrobe empties them for it; a new table
	 * of that kind is added here.
	 */
	public const OF_A_WARDROBE = [
		self::GRANTS,
		self::CHANGES,
	];
}

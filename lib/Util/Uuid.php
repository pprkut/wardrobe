<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: Copyright 2026  Heinz Wiesinger, Amsterdam, The Netherlands
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Wardrobe\Util;

use OCA\Wardrobe\Http\ApiException;

/**
 * Ids are UUIDs made by whoever creates an entity (docs/spec.md §3).
 */
final class Uuid {
	public static function isValid(mixed $value): bool {
		return is_string($value)
			&& preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/D', $value) === 1;
	}

	/**
	 * Refuses an id a client wants to give a new entity if it isn't one.
	 */
	public static function require(string $value): void {
		if (!self::isValid($value)) {
			throw ApiException::badRequest('The id must be a UUID, in lower case.');
		}
	}

	/**
	 * A random UUID (version 4), for what the server itself creates.
	 */
	public static function random(): string {
		$bytes = random_bytes(16);
		$bytes[6] = chr((ord($bytes[6]) & 0x0f) | 0x40);
		$bytes[8] = chr((ord($bytes[8]) & 0x3f) | 0x80);
		return vsprintf('%s%s-%s-%s-%s-%s%s%s', str_split(bin2hex($bytes), 4));
	}

	/**
	 * A UUID that follows from a name (version 5), for what must get the
	 * same id every time it is made, like the entities of the seed.
	 */
	public static function named(string $namespace, string $name): string {
		$hash = sha1(hex2bin(str_replace('-', '', $namespace)) . $name);
		return sprintf(
			'%s-%s-5%s-%x%s-%s',
			substr($hash, 0, 8),
			substr($hash, 8, 4),
			substr($hash, 13, 3),
			(hexdec($hash[16]) & 0x3) | 0x8,
			substr($hash, 17, 3),
			substr($hash, 20, 12),
		);
	}
}

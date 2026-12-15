<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: Copyright 2026  Heinz Wiesinger, Amsterdam, The Netherlands
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Wardrobe\Util;

use OCA\Wardrobe\Http\ApiException;

/**
 * Paging with a cursor (docs/spec.md §10). The cursor is opaque to
 * clients: it holds where the next page starts.
 */
final class Page {
	public const DEFAULT_LIMIT = 100;
	public const MAX_LIMIT = 500;

	/**
	 * The `limit` of a request.
	 */
	public static function limit(mixed $value): int {
		if ($value === null || $value === '') {
			return self::DEFAULT_LIMIT;
		}
		if (!is_numeric($value) || (int)$value != $value || (int)$value < 1 || (int)$value > self::MAX_LIMIT) {
			throw ApiException::badRequest('limit must be a number from 1 to ' . self::MAX_LIMIT . '.');
		}
		return (int)$value;
	}

	/**
	 * @param array<array-key, mixed> $position
	 */
	public static function encode(array $position): string {
		return rtrim(strtr(base64_encode(json_encode($position, JSON_THROW_ON_ERROR)), '+/', '-_'), '=');
	}

	/**
	 * The position a cursor holds, or null without a cursor.
	 *
	 * @return array<array-key, mixed>|null
	 */
	public static function decode(mixed $cursor): ?array {
		if ($cursor === null || $cursor === '') {
			return null;
		}
		$json = is_string($cursor) ? base64_decode(strtr($cursor, '-_', '+/'), true) : false;
		$position = $json === false ? null : json_decode($json, true);
		if (!is_array($position)) {
			throw ApiException::badRequest('cursor is not a cursor of this server.');
		}
		return $position;
	}

	/**
	 * A page of a list that is short enough to be held whole.
	 *
	 * @template T
	 * @param list<T> $all
	 * @return array{items: list<T>, next_cursor: ?string}
	 */
	public static function slice(array $all, mixed $limit, mixed $cursor): array {
		$limit = self::limit($limit);
		$position = self::decode($cursor);
		$offset = 0;
		if ($position !== null) {
			if (!is_int($position['o'] ?? null) || $position['o'] < 0) {
				throw ApiException::badRequest('cursor is not a cursor of this server.');
			}
			$offset = $position['o'];
		}
		$items = array_slice($all, $offset, $limit);
		$next = $offset + $limit < count($all) ? self::encode(['o' => $offset + $limit]) : null;
		return ['items' => $items, 'next_cursor' => $next];
	}
}

<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: Copyright 2026  Heinz Wiesinger, Amsterdam, The Netherlands
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Wardrobe\Util;

use OCP\AppFramework\Utility\ITimeFactory;

/**
 * Timestamps are UTC, kept as milliseconds since the epoch and written as
 * ISO 8601 with milliseconds (docs/spec.md §3). The clock is the server's
 * ITimeFactory, so a test can put another one in its place.
 */
final class Time {
	public function __construct(
		private readonly ITimeFactory $clock,
	) {
	}

	public function nowMs(): int {
		return (int)$this->clock->now()->format('Uv');
	}

	/**
	 * The calendar date it is now in a time zone.
	 */
	public function dayIn(\DateTimeZone $zone): string {
		return (new \DateTimeImmutable('@' . intdiv($this->nowMs(), 1000)))->setTimezone($zone)->format('Y-m-d');
	}

	public static function format(int $ms): string {
		$seconds = intdiv($ms, 1000);
		return gmdate('Y-m-d\TH:i:s', $seconds) . sprintf('.%03dZ', $ms % 1000);
	}

	/**
	 * A timestamp as a client wrote it, or null if it isn't one.
	 */
	public static function parse(mixed $value): ?int {
		if (!is_string($value) || preg_match('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}(\.\d{1,6})?(Z|[+-]\d{2}:\d{2})$/D', $value) !== 1) {
			return null;
		}
		try {
			$date = new \DateTimeImmutable($value);
		} catch (\Exception) {
			return null;
		}
		return (int)$date->format('Uv');
	}

	/**
	 * Whether a value is a calendar date as the API writes it: 2026-12-15.
	 */
	public static function isDate(mixed $value): bool {
		if (!is_string($value) || preg_match('/^(\d{4})-(\d{2})-(\d{2})$/D', $value, $m) !== 1) {
			return false;
		}
		return checkdate((int)$m[2], (int)$m[3], (int)$m[1]);
	}
}

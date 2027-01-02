<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: Copyright 2026  Heinz Wiesinger, Amsterdam, The Netherlands
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Wardrobe\Photo;

/**
 * The correction of a photo's colours from something white in it
 * (docs/item-pictures.md, decision 0017). What is kept with the photo is
 * the colour the white thing has in the original, as `#rrggbb`; here it
 * becomes a table for each of red, green and blue.
 *
 * The web UI computes the same in `src/outfit/white.ts`; the examples in
 * `api/fixtures/white.json` hold the two together.
 */
final class White {
	/** What the white thing gets: paper isn't the brightest there is. */
	private const PAPER = 240;
	/** Darker than this, its colour is mostly noise. */
	private const DARKEST = 64;
	/** From here on, a part may have been brighter than the camera could tell. */
	private const CLIPPED = 253;
	/** The weakest part must have this much of the strongest. */
	private const COLOURED = 0.35;

	/**
	 * @return array{int, int, int}|null red, green and blue, or null if it is no such text
	 */
	public static function parse(mixed $white): ?array {
		if (!is_string($white) || preg_match('/^#[0-9a-f]{6}$/D', $white) !== 1) {
			return null;
		}
		return [(int)hexdec(substr($white, 1, 2)), (int)hexdec(substr($white, 3, 2)), (int)hexdec(substr($white, 5, 2))];
	}

	/**
	 * Why a colour can't be something white, or null if it can:
	 * `too_dark`, `too_bright` or `coloured`.
	 *
	 * @param array{int, int, int} $white
	 */
	public static function problem(array $white): ?string {
		$strongest = max($white);
		$weakest = min($white);
		return match (true) {
			$strongest < self::DARKEST => 'too_dark',
			$strongest >= self::CLIPPED && $weakest < self::CLIPPED => 'too_bright',
			$weakest < self::COLOURED * $strongest => 'coloured',
			default => null,
		};
	}

	/**
	 * What becomes of each value of red, green and blue.
	 *
	 * @param array{int, int, int} $white
	 * @return array{list<int>, list<int>, list<int>}
	 */
	public static function tables(array $white): array {
		$goal = self::light(max(self::PAPER, ...$white));
		$table = static function (int $part) use ($goal): array {
			$factor = $goal / self::light($part);
			$values = [];
			for ($value = 0; $value < 256; $value++) {
				$values[] = self::value(min(1.0, self::light($value) * $factor));
			}
			return $values;
		};
		return [$table($white[0]), $table($white[1]), $table($white[2])];
	}

	/** How much light a value of sRGB stands for, from 0 to 1. */
	private static function light(int $value): float {
		$part = $value / 255;
		return $part <= 0.04045 ? $part / 12.92 : (($part + 0.055) / 1.055) ** 2.4;
	}

	private static function value(float $light): int {
		$part = $light <= 0.0031308 ? $light * 12.92 : 1.055 * $light ** (1 / 2.4) - 0.055;
		return (int)floor($part * 255 + 0.5);
	}
}

<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: Copyright 2026  Heinz Wiesinger, Amsterdam, The Netherlands
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Wardrobe\Tests\Unit\Photo;

use OCA\Wardrobe\Photo\Images;
use OCA\Wardrobe\Photo\White;
use OCA\Wardrobe\Tests\Support\Pictures;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * The correction of colours (docs/item-pictures.md), by the examples the
 * web UI is held to as well.
 */
final class WhiteTest extends TestCase {
	/** How far a corrected value may be from the true one. */
	private const TOLERANCE = 4;

	/**
	 * @return iterable<string, array{array<string, mixed>}>
	 */
	public static function examples(): iterable {
		/** @var list<array<string, mixed>> $examples */
		$examples = json_decode((string)file_get_contents(__DIR__ . '/../../../api/fixtures/white.json'), true, 512, JSON_THROW_ON_ERROR);
		foreach ($examples as $example) {
			yield (string)$example['name'] => [$example];
		}
	}

	/**
	 * @param array<string, mixed> $example
	 */
	#[DataProvider('examples')]
	public function testAnExample(array $example): void {
		$white = White::parse($example['white']);
		self::assertNotNull($white);
		self::assertSame($example['problem'], White::problem($white));
		foreach ($example['colours'] ?? [] as [$before, $after]) {
			$colour = White::parse($before);
			self::assertNotNull($colour);
			$tables = White::tables($white);
			self::assertSame(White::parse($after), [$tables[0][$colour[0]], $tables[1][$colour[1]], $tables[2][$colour[2]]], $before);
		}
	}

	public function testWhatIsNoColourIsNone(): void {
		foreach ([null, 7, '', 'c8a478', '#c8a47', '#C8A478', "#c8a478\n", '#c8a47g'] as $value) {
			self::assertNull(White::parse($value));
		}
	}

	/**
	 * Light of a colour and a strength put on a picture, with paper in it:
	 * after the correction the colours are back, in the cut-out and in
	 * what is shown without one.
	 *
	 * @return iterable<string, array{array{float, float, float}}>
	 */
	public static function lights(): iterable {
		yield 'a warm lamp' => [[0.75, 0.5, 0.25]];
		yield 'a blue sky' => [[0.45, 0.6, 0.85]];
		yield 'little light' => [[0.35, 0.33, 0.3]];
	}

	/**
	 * @param array{float, float, float} $light
	 */
	#[DataProvider('lights')]
	public function testACastIsGoneAfterTheCorrection(array $light): void {
		$true = [[180, 40, 50], [60, 90, 140], [200, 190, 160], [90, 90, 90]];
		$image = imagecreatetruecolor(50, 20);
		self::assertNotFalse($image);
		$lit = static function (array $colour) use ($light): array {
			$values = [];
			foreach ($colour as $part => $value) {
				$linear = $value <= 10 ? $value / 255 / 12.92 : (($value / 255 + 0.055) / 1.055) ** 2.4;
				$values[] = (int)round((1.055 * ($linear * $light[$part]) ** (1 / 2.4) - 0.055) * 255);
			}
			return $values;
		};
		$paper = $lit([240, 240, 240]);
		foreach ([...array_map($lit, $true), $paper] as $at => [$red, $green, $blue]) {
			imagefilledrectangle($image, $at * 10, 0, $at * 10 + 9, 19, ($red << 16) | ($green << 8) | $blue);
		}
		ob_start();
		imagepng($image);
		$original = (string)ob_get_clean();
		/** @var array{int, int, int} $paper */
		$shown = Images::inTrueColours($original, 256, $paper)['data'];
		$cutout = Images::cutout($original, Pictures::mask(50, 20, [0, 0, 49, 19]), $paper);
		foreach ($true as $at => $colour) {
			foreach (['what is shown' => $shown, 'the cut-out' => $cutout] as $name => $data) {
				$pixel = Pictures::pixel($data, $at * 10 + 5, 10);
				foreach (['red', 'green', 'blue'] as $part => $key) {
					// What is shown is compressed, which costs a little more.
					self::assertEqualsWithDelta($colour[$part], $pixel[$key], $name === 'the cut-out' ? self::TOLERANCE : self::TOLERANCE * 3, "$name, $key of colour $at");
				}
			}
		}
	}
}

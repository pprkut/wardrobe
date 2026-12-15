<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: Copyright 2026  Heinz Wiesinger, Amsterdam, The Netherlands
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Wardrobe\Tests\Support;

use PHPUnit\Framework\Assert;

/**
 * Invented pictures for the tests: plain shapes, made here, with
 * metadata that only says what the tests look for.
 */
final class Pictures {
	/** A text in the metadata of a JPEG, which no derived file may carry. */
	public const MARKER = 'wardrobe-test-metadata-marker';

	/**
	 * A picture with a coloured rectangle in the middle of a grey ground.
	 */
	public static function image(int $width, int $height): \GdImage {
		$image = imagecreatetruecolor(max(1, $width), max(1, $height));
		Assert::assertNotFalse($image);
		imagefilledrectangle($image, 0, 0, $width - 1, $height - 1, 0x808080);
		imagefilledrectangle($image, intdiv($width, 4), intdiv($height, 4), intdiv($width * 3, 4), intdiv($height * 3, 4), 0x2060C0);
		// A corner that tells which way is up.
		imagefilledrectangle($image, 0, 0, intdiv($width, 8), intdiv($height, 8), 0xC02020);
		return $image;
	}

	/**
	 * A JPEG with metadata: a description, and an orientation.
	 */
	public static function jpeg(int $width, int $height, int $orientation = 1): string {
		ob_start();
		imagejpeg(self::image($width, $height), null, 90);
		$jpeg = (string)ob_get_clean();

		$description = self::MARKER . "\0";
		// A TIFF with one directory of two entries, then the text.
		$tiff = 'II' . pack('v', 42) . pack('V', 8)
			. pack('v', 2)
			. pack('vvVV', 0x010E, 2, strlen($description), 8 + 2 + 24 + 4)
			. pack('vvVvv', 0x0112, 3, 1, $orientation, 0)
			. pack('V', 0)
			. $description;
		$payload = "Exif\0\0" . $tiff;
		$segment = "\xFF\xE1" . pack('n', strlen($payload) + 2) . $payload;
		return substr($jpeg, 0, 2) . $segment . substr($jpeg, 2);
	}

	public static function png(int $width, int $height): string {
		ob_start();
		imagepng(self::image($width, $height));
		return (string)ob_get_clean();
	}

	/**
	 * A mask: black, with a white rectangle that is kept.
	 *
	 * @param array{int, int, int, int}|null $keep left, top, right, bottom; null hides everything
	 */
	public static function mask(int $width, int $height, ?array $keep): string {
		$image = imagecreatetruecolor(max(1, $width), max(1, $height));
		Assert::assertNotFalse($image);
		imagefilledrectangle($image, 0, 0, $width - 1, $height - 1, 0x000000);
		if ($keep !== null) {
			imagefilledrectangle($image, $keep[0], $keep[1], $keep[2], $keep[3], 0xFFFFFF);
		}
		imagefilter($image, IMG_FILTER_GRAYSCALE);
		ob_start();
		imagepng($image);
		return (string)ob_get_clean();
	}

	/**
	 * @return array{int, int, string} width, height, type
	 */
	public static function describe(string $data): array {
		$info = getimagesizefromstring($data);
		Assert::assertIsArray($info, 'Not an image.');
		return [$info[0], $info[1], $info['mime']];
	}

	/**
	 * The colour of a pixel with its transparency: 0 opaque, 127 clear.
	 *
	 * @return array{red: int, green: int, blue: int, alpha: int}
	 */
	public static function pixel(string $data, int $x, int $y): array {
		$image = imagecreatefromstring($data);
		Assert::assertNotFalse($image);
		if (!imageistruecolor($image)) {
			imagepalettetotruecolor($image);
		}
		$colour = imagecolorat($image, $x, $y);
		Assert::assertIsInt($colour);
		return ['red' => ($colour >> 16) & 0xFF, 'green' => ($colour >> 8) & 0xFF, 'blue' => $colour & 0xFF, 'alpha' => ($colour >> 24) & 0x7F];
	}

	/**
	 * Whether a file carries metadata: the marker, or any Exif at all.
	 */
	public static function hasMetadata(string $data): bool {
		return str_contains($data, self::MARKER) || str_contains($data, 'Exif') || str_contains($data, 'EXIF');
	}
}

<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: Copyright 2026  Heinz Wiesinger, Amsterdam, The Netherlands
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Wardrobe\Tests\Unit\Photo;

use OCA\Wardrobe\Http\ApiException;
use OCA\Wardrobe\Photo\Images;
use OCA\Wardrobe\Photo\PhotoFiles;
use OCA\Wardrobe\Tests\Support\Pictures;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class ImagesTest extends TestCase {
	public function testAnImageIsProbedWithoutBeingDecoded(): void {
		self::assertSame(
			['mime' => 'image/jpeg', 'width' => 80, 'height' => 60, 'orientation' => 1],
			Images::probe(Pictures::jpeg(80, 60)),
		);
		self::assertSame(['mime' => 'image/png', 'width' => 8, 'height' => 6, 'orientation' => 1], Images::probe(Pictures::png(8, 6)));
		// Turned on its side, its width is its height.
		self::assertSame(
			['mime' => 'image/jpeg', 'width' => 60, 'height' => 80, 'orientation' => 8],
			Images::probe(Pictures::jpeg(80, 60, 8)),
		);
	}

	/**
	 * Where the red corner of the picture (top left as stored) is seen
	 * for each orientation, as fractions of the width and height.
	 *
	 * @return iterable<string, array{int, float, float}>
	 */
	public static function orientations(): iterable {
		yield 'as stored' => [1, 0.03, 0.03];
		yield 'mirrored' => [2, 0.97, 0.03];
		yield 'upside down' => [3, 0.97, 0.97];
		yield 'flipped' => [4, 0.03, 0.97];
		yield 'transposed' => [5, 0.03, 0.03];
		yield 'a quarter clockwise' => [6, 0.97, 0.03];
		yield 'transversed' => [7, 0.97, 0.97];
		yield 'a quarter anticlockwise' => [8, 0.03, 0.97];
	}

	#[DataProvider('orientations')]
	public function testAnImageIsTurnedAsItsMetadataSays(int $orientation, float $x, float $y): void {
		$image = Images::load(Pictures::jpeg(80, 60, $orientation));

		$turned = $orientation >= 5;
		self::assertSame($turned ? [60, 80] : [80, 60], [imagesx($image), imagesy($image)]);
		$colour = imagecolorat($image, (int)(imagesx($image) * $x), (int)(imagesy($image) * $y));
		self::assertGreaterThan(150, ($colour >> 16) & 0xFF, 'The corner is not where it belongs.');
		self::assertLessThan(90, $colour & 0xFF);
	}

	public function testWhatIsNotAnImageIsRefused(): void {
		foreach ([
			['', 415, 'unsupported_image'],
			['not an image', 415, 'unsupported_image'],
			[substr(Pictures::png(40, 30), 0, 60), 422, 'invalid_image'],
		] as [$data, $status, $code]) {
			try {
				Images::load($data);
				self::fail('Accepted.');
			} catch (ApiException $e) {
				self::assertSame([$status, $code], [$e->getStatus(), $e->getErrorCode()]);
			}
		}
	}

	public function testTheCutOutKeepsWhatIsWhiteAndForgetsWhatIsBlack(): void {
		$cutout = Images::cutout(Pictures::jpeg(80, 60), Pictures::mask(80, 60, [20, 15, 59, 44]));

		self::assertSame([40, 30, 'image/png'], Pictures::describe($cutout));
		self::assertSame(0, Pictures::pixel($cutout, 5, 5)['alpha']);
		self::assertFalse(Pictures::hasMetadata($cutout));
	}

	public function testGreyInTheMaskIsHalfTransparent(): void {
		$mask = imagecreatetruecolor(40, 30);
		self::assertNotFalse($mask);
		imagefilledrectangle($mask, 0, 0, 39, 29, 0x808080);
		imagefilledrectangle($mask, 0, 0, 9, 29, 0x000000);
		ob_start();
		imagepng($mask);
		$cutout = Images::cutout(Pictures::png(40, 30), (string)ob_get_clean());

		// The black column is trimmed away; the rest is half there.
		self::assertSame([30, 30, 'image/png'], Pictures::describe($cutout));
		self::assertEqualsWithDelta(63, Pictures::pixel($cutout, 10, 10)['alpha'], 2);
	}

	public function testAMaskThatHidesEverythingOrDoesNotFitIsRefused(): void {
		foreach ([
			[Pictures::mask(40, 30, null), 'mask_empty'],
			[Pictures::mask(30, 40, [0, 0, 5, 5]), 'mask_size_mismatch'],
		] as [$mask, $code]) {
			try {
				Images::cutout(Pictures::png(40, 30), $mask);
				self::fail('Accepted.');
			} catch (ApiException $e) {
				self::assertSame($code, $e->getErrorCode());
			}
		}
		try {
			Images::checkMask(Pictures::jpeg(40, 30), 40, 30);
			self::fail('Accepted.');
		} catch (ApiException $e) {
			self::assertSame('unsupported_image', $e->getErrorCode());
		}
		Images::checkMask(Pictures::mask(40, 30, null), 40, 30);
	}

	public function testALargePhotoGivesACutOutOfBoundedSize(): void {
		$cutout = Images::cutout(Pictures::jpeg(3200, 2400), Pictures::mask(3200, 2400, [0, 0, 3199, 2399]));

		self::assertSame([Images::CUTOUT_SIDE, 1200], array_slice(Pictures::describe($cutout), 0, 2));
	}

	public function testAThumbnailFitsItsSizeAndIsNeverLarger(): void {
		$photo = Pictures::jpeg(400, 300);

		$small = Images::thumbnail($photo, 128);
		self::assertSame([128, 96], array_slice(Pictures::describe($small['data']), 0, 2));
		self::assertSame($small['mime'], Pictures::describe($small['data'])[2]);
		self::assertFalse(Pictures::hasMetadata($small['data']));
		self::assertSame([400, 300], array_slice(Pictures::describe(Images::thumbnail($photo, 1024)['data']), 0, 2));
		// Of a picture that stands, the height is the longer side.
		self::assertSame([96, 128], array_slice(Pictures::describe(Images::thumbnail(Pictures::jpeg(400, 300, 6), 128)['data']), 0, 2));
	}

	public function testTheFolderOfThePhotosStaysInTheUsersFiles(): void {
		foreach (['Wardrobe', 'Pictures/Clothes', 'Ä b/c d'] as $folder) {
			self::assertTrue(PhotoFiles::isFolderName($folder), $folder);
		}
		foreach (['', '/', '..', 'a/..', '../a', 'a/./b', 'a//b', '/a', 'a/', 'a\\b', ' a', "a\0b", str_repeat('a', 256)] as $folder) {
			self::assertFalse(PhotoFiles::isFolderName($folder), $folder);
		}
	}
}

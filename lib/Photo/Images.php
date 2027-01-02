<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: Copyright 2026  Heinz Wiesinger, Amsterdam, The Netherlands
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Wardrobe\Photo;

use OCA\Wardrobe\Http\ApiException;
use OCP\AppFramework\Http;

/**
 * What is done to the pixels of a photo (docs/spec.md §6): reading an
 * original, applying a mask, making thumbnails. With GD, which every
 * Nextcloud server has.
 *
 * Everything made here is drawn anew from pixels, so no derived file
 * carries the metadata of its original.
 */
final class Images {
	/** The largest original, in bytes. */
	public const MAX_BYTES = 32 * 1024 * 1024;
	/** The largest original, in pixels: what GD can hold in a usual memory limit. */
	public const MAX_PIXELS = 50_000_000;
	/** The longer side of a cut-out. */
	public const CUTOUT_SIDE = 1600;
	/** The longer sides a thumbnail can have. */
	public const SIZES = [128, 256, 512, 1024];
	/** The types an original can have, with the ending of its file. */
	public const TYPES = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'];
	/** Below this a pixel of the mask is hidden when the cut-out is trimmed. */
	private const VISIBLE = 8;

	/**
	 * What an image is, without decoding it: its type and its size as it
	 * is looked at, after the orientation its metadata gives.
	 *
	 * @return array{mime: string, width: int, height: int, orientation: int}
	 */
	public static function probe(string $data): array {
		if (strlen($data) > self::MAX_BYTES) {
			throw new ApiException(Http::STATUS_REQUEST_ENTITY_TOO_LARGE, 'image_too_large', 'The image is larger than 32 MB.');
		}
		$info = $data === '' ? false : @getimagesizefromstring($data);
		if ($info === false || !isset(self::TYPES[$info['mime']])) {
			throw new ApiException(Http::STATUS_UNSUPPORTED_MEDIA_TYPE, 'unsupported_image', 'The image must be a JPEG, PNG or WebP file.');
		}
		[$width, $height] = $info;
		if ($width < 1 || $height < 1) {
			throw new ApiException(Http::STATUS_UNPROCESSABLE_ENTITY, 'invalid_image', 'The image can\'t be read.');
		}
		if ($width * $height > self::MAX_PIXELS) {
			throw new ApiException(Http::STATUS_REQUEST_ENTITY_TOO_LARGE, 'image_too_large', 'The image has more than 50 megapixels.');
		}
		$orientation = $info['mime'] === 'image/jpeg' ? self::orientation($data) : 1;
		if ($orientation >= 5) {
			[$width, $height] = [$height, $width];
		}
		return ['mime' => $info['mime'], 'width' => $width, 'height' => $height, 'orientation' => $orientation];
	}

	private static function orientation(string $data): int {
		if (!function_exists('exif_read_data')) {
			return 1;
		}
		$stream = fopen('php://memory', 'r+');
		if ($stream === false) {
			return 1;
		}
		fwrite($stream, $data);
		rewind($stream);
		$exif = @exif_read_data($stream);
		fclose($stream);
		$orientation = is_array($exif) ? (int)($exif['Orientation'] ?? 1) : 1;
		return $orientation >= 1 && $orientation <= 8 ? $orientation : 1;
	}

	/**
	 * The image as it is looked at: decoded and turned as its metadata
	 * says. With a side, scaled down so that its longer side is at most
	 * that, before anything else is done with it: a decoded image takes
	 * four bytes a pixel, and turning it needs a second one.
	 */
	public static function load(string $data, ?int $side = null): \GdImage {
		$probe = self::probe($data);
		$image = @imagecreatefromstring($data);
		if ($image === false) {
			throw new ApiException(Http::STATUS_UNPROCESSABLE_ENTITY, 'invalid_image', 'The image can\'t be read.');
		}
		if (!imageistruecolor($image)) {
			imagepalettetotruecolor($image);
		}
		if ($side !== null) {
			$image = self::scaled($image, ...self::fit(imagesx($image), imagesy($image), $side));
		}
		$orientation = $probe['orientation'];
		if (in_array($orientation, [2, 4, 5, 7], true)) {
			imageflip($image, $orientation === 4 ? IMG_FLIP_VERTICAL : IMG_FLIP_HORIZONTAL);
		}
		$angle = match ($orientation) {
			3 => 180,
			5, 8 => 90,
			6, 7 => 270,
			default => 0,
		};
		if ($angle !== 0) {
			$turned = imagerotate($image, $angle, 0);
			if ($turned === false) {
				throw new \RuntimeException('The image could not be turned.');
			}
			$image = $turned;
		}
		imagealphablending($image, false);
		imagesavealpha($image, true);
		return $image;
	}

	/**
	 * Refuses a mask that is not a PNG of the size of its original.
	 */
	public static function checkMask(string $mask, int $width, int $height): void {
		$info = self::probe($mask);
		if ($info['mime'] !== 'image/png') {
			throw new ApiException(Http::STATUS_UNSUPPORTED_MEDIA_TYPE, 'unsupported_image', 'The mask must be a PNG file.');
		}
		if ($info['width'] !== $width || $info['height'] !== $height) {
			throw new ApiException(
				Http::STATUS_UNPROCESSABLE_ENTITY,
				'mask_size_mismatch',
				'The mask must have the size of the photo.',
				[],
				['width' => $width, 'height' => $height],
			);
		}
	}

	/**
	 * The original with the mask applied: what is white in the mask is
	 * kept, what is black is transparent and carries no colour of the
	 * original, grey is in between. Trimmed to what is kept, as a PNG.
	 *
	 * @param array{int, int, int}|null $white what the colours are corrected with
	 */
	public static function cutout(string $original, string $mask, ?array $white = null): string {
		$size = self::probe($original);
		$maskSize = self::probe($mask);
		if ($maskSize['width'] !== $size['width'] || $maskSize['height'] !== $size['height']) {
			throw new ApiException(Http::STATUS_UNPROCESSABLE_ENTITY, 'mask_size_mismatch', 'The mask must have the size of the photo.');
		}
		// One after the other, so that only one is in memory in full.
		$source = self::load($original, self::CUTOUT_SIDE);
		$cover = self::load($mask, self::CUTOUT_SIDE);
		$width = imagesx($source);
		$height = imagesy($source);
		$tables = $white === null ? null : White::tables($white);

		$left = $width;
		$top = $height;
		$right = -1;
		$bottom = -1;
		for ($y = 0; $y < $height; $y++) {
			for ($x = 0; $x < $width; $x++) {
				// The blue channel of a grey pixel is its grey.
				$grey = imagecolorat($cover, $x, $y) & 0xFF;
				if ($grey < self::VISIBLE) {
					// Fully transparent, and black: nothing of what is
					// hidden stays in the file.
					imagesetpixel($source, $x, $y, 0x7F000000);
					continue;
				}
				if ($tables !== null) {
					imagesetpixel($source, $x, $y, self::corrected((int)imagecolorat($source, $x, $y), $tables));
				}
				if ($grey < 255) {
					$colour = imagecolorat($source, $x, $y);
					$alpha = max(($colour >> 24) & 0x7F, 127 - ($grey >> 1));
					imagesetpixel($source, $x, $y, ($alpha << 24) | ($colour & 0xFFFFFF));
				}
				if ($x < $left) {
					$left = $x;
				}
				if ($x > $right) {
					$right = $x;
				}
				if ($y < $top) {
					$top = $y;
				}
				$bottom = $y;
			}
		}
		if ($right < 0) {
			throw new ApiException(Http::STATUS_UNPROCESSABLE_ENTITY, 'mask_empty', 'The mask hides the whole photo.');
		}
		$trimmed = imagecrop($source, ['x' => $left, 'y' => $top, 'width' => $right - $left + 1, 'height' => $bottom - $top + 1]);
		if ($trimmed === false) {
			throw new \RuntimeException('The cut-out could not be trimmed.');
		}
		imagealphablending($trimmed, false);
		imagesavealpha($trimmed, true);
		return self::encode($trimmed, 'image/png');
	}

	/**
	 * @param array{list<int>, list<int>, list<int>} $tables
	 */
	private static function corrected(int $colour, array $tables): int {
		return ($colour & 0x7F000000)
			| ($tables[0][($colour >> 16) & 0xFF] << 16)
			| ($tables[1][($colour >> 8) & 0xFF] << 8)
			| $tables[2][$colour & 0xFF];
	}

	/**
	 * A rendition of an original with its colours corrected, its longer
	 * side at most $side.
	 *
	 * @param array{int, int, int} $white
	 * @return array{data: string, mime: string}
	 */
	public static function inTrueColours(string $original, int $side, array $white): array {
		$image = self::load($original, $side);
		$tables = White::tables($white);
		$width = imagesx($image);
		$height = imagesy($image);
		for ($y = 0; $y < $height; $y++) {
			for ($x = 0; $x < $width; $x++) {
				imagesetpixel($image, $x, $y, self::corrected((int)imagecolorat($image, $x, $y), $tables));
			}
		}
		$mime = function_exists('imagewebp') ? 'image/webp' : 'image/png';
		return ['data' => self::encode($image, $mime), 'mime' => $mime];
	}

	/**
	 * An image from elsewhere as a PNG of the app's own making: the
	 * pixels, and no metadata.
	 */
	public static function clean(string $data): string {
		return self::encode(self::load($data), 'image/png');
	}

	/**
	 * A smaller rendition of an image, its longer side at most $side.
	 *
	 * @return array{data: string, mime: string}
	 */
	public static function thumbnail(string $data, int $side): array {
		$image = self::load($data, $side);
		$mime = function_exists('imagewebp') ? 'image/webp' : 'image/png';
		return ['data' => self::encode($image, $mime), 'mime' => $mime];
	}

	/**
	 * @return array{int, int}
	 */
	private static function fit(int $width, int $height, int $side): array {
		$longer = max($width, $height);
		if ($longer <= $side) {
			return [$width, $height];
		}
		return [max(1, (int)round($width * $side / $longer)), max(1, (int)round($height * $side / $longer))];
	}

	private static function scaled(\GdImage $image, int $width, int $height): \GdImage {
		if (imagesx($image) === $width && imagesy($image) === $height) {
			return $image;
		}
		$scaled = imagecreatetruecolor(max(1, $width), max(1, $height));
		if ($scaled === false) {
			throw new \RuntimeException('No memory for the image.');
		}
		imagealphablending($scaled, false);
		imagesavealpha($scaled, true);
		imagecopyresampled($scaled, $image, 0, 0, 0, 0, $width, $height, imagesx($image), imagesy($image));
		return $scaled;
	}

	private static function encode(\GdImage $image, string $mime): string {
		ob_start();
		try {
			$done = match ($mime) {
				'image/webp' => imagewebp($image, null, 82),
				default => imagepng($image, null, 6),
			};
		} finally {
			$data = ob_get_clean();
		}
		if (!$done || !is_string($data) || $data === '') {
			throw new \RuntimeException('The image could not be written.');
		}
		return $data;
	}
}

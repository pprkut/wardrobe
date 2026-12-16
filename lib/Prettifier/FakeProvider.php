<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: Copyright 2026  Heinz Wiesinger, Amsterdam, The Netherlands
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Wardrobe\Prettifier;

/**
 * A provider that calls nobody, for the tests and for trying the app
 * without a key. It is offered only where the server's config.php says
 * `'wardrobe.prettifier_fake' => true`.
 *
 * It answers with the cut-out on a white background. A hint that names
 * a failure makes it fail that way, so that every failure can be tested
 * through the API.
 */
class FakeProvider implements Provider {
	public const ID = 'fake';
	/** What it writes into its images, where metadata goes. */
	public const COMMENT = 'made by a fake';

	#[\Override]
	public function id(): string {
		return self::ID;
	}

	#[\Override]
	public function name(): string {
		return 'Fake (for tests; calls nobody)';
	}

	#[\Override]
	public function defaultModel(): string {
		return 'fake-1';
	}

	#[\Override]
	public function needsKey(): bool {
		return false;
	}

	#[\Override]
	public function prettify(string $key, string $model, string $cutout, string $instruction): string {
		foreach ([
			'fake:refused' => ProviderException::REFUSED,
			'fake:key' => ProviderException::REJECTED_KEY,
			'fake:busy' => ProviderException::BUSY,
			'fake:failed' => ProviderException::FAILED,
		] as $marker => $kind) {
			if (str_contains($instruction, $marker)) {
				throw new ProviderException($kind);
			}
		}
		if (str_contains($instruction, 'fake:leak')) {
			// What a careless provider or library might do: put what it
			// was given into its error.
			throw new \RuntimeException('The request with the key ' . $key . ' failed: ' . $instruction);
		}
		if (str_contains($instruction, 'fake:garbage')) {
			return 'This is not an image.';
		}
		$source = @imagecreatefromstring($cutout);
		if ($source === false) {
			throw new ProviderException(ProviderException::FAILED, 'the cut-out is no image');
		}
		$width = imagesx($source);
		$height = imagesy($source);
		$image = imagecreatetruecolor($width, $height);
		if ($image === false) {
			throw new ProviderException(ProviderException::FAILED, 'no canvas');
		}
		imagefilledrectangle($image, 0, 0, $width - 1, $height - 1, 0xFFFFFF);
		imagealphablending($image, true);
		imagecopy($image, $source, 0, 0, 0, 0, $width, $height);
		ob_start();
		// A JPEG with a comment in it, as an image from elsewhere may
		// come with metadata: the app has to take it out.
		imagejpeg($image, null, 90);
		$data = (string)ob_get_clean();
		return substr($data, 0, 2) . "\xFF\xFE" . pack('n', strlen(self::COMMENT) + 2) . self::COMMENT . substr($data, 2);
	}
}

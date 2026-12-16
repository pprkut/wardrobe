<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: Copyright 2026  Heinz Wiesinger, Amsterdam, The Netherlands
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Wardrobe\Tests\Unit\Prettifier;

use OCA\Wardrobe\Photo\Images;
use OCA\Wardrobe\Prettifier\FakeProvider;
use OCA\Wardrobe\Prettifier\GeminiProvider;
use OCA\Wardrobe\Prettifier\ProviderException;
use OCA\Wardrobe\Prettifier\Providers;
use OCA\Wardrobe\Tests\Support\Pictures;
use OCP\Http\Client\IClientService;
use OCP\IConfig;
use PHPUnit\Framework\TestCase;

final class FakeProviderTest extends TestCase {
	public function testItAnswersWithAnImageThatCarriesMetadataForTheAppToTakeOut(): void {
		$answer = (new FakeProvider())->prettify('', 'fake-1', Pictures::png(40, 30), 'Make it pretty.');

		self::assertSame([40, 30, 'image/jpeg'], Pictures::describe($answer));
		self::assertStringContainsString(FakeProvider::COMMENT, $answer);
		$clean = Images::clean($answer);
		self::assertSame([40, 30, 'image/png'], Pictures::describe($clean));
		self::assertStringNotContainsString(FakeProvider::COMMENT, $clean);
	}

	public function testAHintMakesItFail(): void {
		foreach (['fake:refused' => ProviderException::REFUSED, 'fake:key' => ProviderException::REJECTED_KEY, 'fake:busy' => ProviderException::BUSY, 'fake:failed' => ProviderException::FAILED] as $hint => $kind) {
			try {
				(new FakeProvider())->prettify('', 'fake-1', Pictures::png(4, 3), 'Make it pretty. ' . $hint);
				self::fail('No exception.');
			} catch (ProviderException $e) {
				self::assertSame($kind, $e->kind);
			}
		}
	}

	public function testItIsOfferedOnlyWhereTheServersConfigurationSaysSo(): void {
		$gemini = new GeminiProvider($this->createStub(IClientService::class));
		$off = $this->createStub(IConfig::class);
		$off->method('getSystemValueBool')->willReturnArgument(1);
		$on = $this->createStub(IConfig::class);
		$on->method('getSystemValueBool')->willReturn(true);

		$without = new Providers($gemini, new FakeProvider(), $off);
		self::assertSame(['gemini'], array_map(static fn ($provider): string => $provider->id(), $without->all()));
		self::assertNull($without->get('fake'));
		self::assertNull($without->get(null));
		$with = new Providers($gemini, new FakeProvider(), $on);
		self::assertSame(['gemini', 'fake'], array_map(static fn ($provider): string => $provider->id(), $with->all()));
	}
}

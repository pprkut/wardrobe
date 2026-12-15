<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: Copyright 2026  Heinz Wiesinger, Amsterdam, The Netherlands
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Wardrobe\Tests\Api;

use OCA\Wardrobe\Tests\Support\ApiTestCase;

/**
 * The page the web UI is loaded into. What the UI does is tested in src/.
 */
final class PageTest extends ApiTestCase {
	public function testTheAppHasAPageThatLoadsTheFrontend(): void {
		$response = self::as('alice')->page('/');

		self::assertSame(200, $response->status);
		self::assertStringContainsString('<div id="wardrobe"></div>', $response->body);
		self::assertMatchesRegularExpression('#<script[^>]+type="module"[^>]+/apps/wardrobe/js/wardrobe-main\.mjs#', $response->body);
		self::assertStringContainsString('/apps/wardrobe/css/wardrobe-main.css', $response->body);
	}

	public function testThePageIsNotShownWithoutLogin(): void {
		$response = self::anonymous()->page('/');

		self::assertNotSame(200, $response->status);
		self::assertStringNotContainsString('id="wardrobe"', $response->body);
	}
}

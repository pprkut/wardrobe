<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: Copyright 2026  Heinz Wiesinger, Amsterdam, The Netherlands
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Wardrobe\Tests\Api;

use OCA\Wardrobe\Tests\Support\ApiTestCase;

final class CapabilitiesTest extends ApiTestCase {
	public function testAUserGetsTheCapabilities(): void {
		$response = self::as('alice')->get('/capabilities');

		self::assertSame(200, $response->status);
		$body = $response->json();
		self::assertSame('1.0.0', $body['api_version']);
		self::assertMatchesRegularExpression('/^\d+\.\d+\.\d+/', $body['app_version']);
		self::assertSame(['wardrobe'], $body['grant_scopes']);
		self::assertSame(['available' => false, 'attempts_left' => 20], $body['prettifier']);
	}

	public function testWithoutCredentialsTheAnswerIsAnError(): void {
		$response = self::anonymous()->get('/capabilities');

		self::assertError(401, 'unauthorised', $response);
	}

	public function testAWrongAppPasswordIsRefused(): void {
		$client = new \OCA\Wardrobe\Tests\Support\Client(self::server()->baseUrl(), 'alice', 'not-the-password');

		// The server refuses this itself, before the app is asked.
		self::assertSame(401, $client->get('/capabilities')->status);
	}

	public function testWithoutTheHeaderOfApiClientsTheRequestIsRefused(): void {
		// Nextcloud's check against requests forged in a browser: the app
		// keeps it for its API, so a client says what it is.
		$response = self::as('alice')->get('/capabilities', [], ['OCS-APIRequest' => '']);

		self::assertError(412, 'precondition_failed', $response);
	}
}

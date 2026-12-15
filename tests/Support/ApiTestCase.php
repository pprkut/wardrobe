<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: Copyright 2026  Heinz Wiesinger, Amsterdam, The Netherlands
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Wardrobe\Tests\Support;

use PHPUnit\Framework\TestCase;

/**
 * The base of the API tests: real HTTP against the installed server, as
 * users with app passwords, every response checked against the contract.
 */
abstract class ApiTestCase extends TestCase {
	protected static function server(): Server {
		return Server::get();
	}

	protected static function as(string $user): Client {
		return Server::get()->as($user);
	}

	protected static function anonymous(): Client {
		return Server::get()->anonymous();
	}

	/**
	 * Asserts the shape and code of an error.
	 */
	protected static function assertError(int $status, string $code, Response $response): void {
		self::assertSame($status, $response->status, $response->body);
		self::assertSame($code, $response->json()['code'] ?? null, $response->body);
	}
}

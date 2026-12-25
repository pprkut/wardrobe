<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: Copyright 2026  Heinz Wiesinger, Amsterdam, The Netherlands
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Wardrobe\Tests\Api;

use OCA\Wardrobe\Tests\Support\ApiTestCase;
use OCA\Wardrobe\Tests\Support\SyncClient;

final class PrincipalDeletedTest extends ApiTestCase {
	public function testADeletedUsersWardrobeAndTheGrantsToThemAreGone(): void {
		$zoe = self::as('wardrobe-zoe');
		$wardrobe = $zoe->get('/wardrobe')->json()['id'];
		self::grant('wardrobe-zoe', 'user', 'alice');
		self::grant('bob', 'user', 'wardrobe-zoe');
		self::assertSame(200, self::as('alice')->get("/wardrobes/$wardrobe")->status);

		self::server()->deleteUser('wardrobe-zoe');

		self::assertError(404, 'not_found', self::as('alice')->get("/wardrobes/$wardrobe"));
		self::assertSame([], self::all(self::as('alice'), '/received-grants'));
		self::assertSame([], self::all(self::as('bob'), '/grants'));
	}

	public function testAGroupOfTheSameNameMadeLaterInheritsNothing(): void {
		self::addToGroup('carol', 'wardrobe-friends');
		$wardrobe = self::wardrobeId('alice');
		self::grant('alice', 'group', 'wardrobe-friends');
		self::assertSame(200, self::as('carol')->get("/wardrobes/$wardrobe")->status);

		$alice = new SyncClient(self::as('alice'), 500);
		$alice->sync();
		$grants = static fn (): array => array_filter(array_keys($alice->state), static fn (string $key): bool => str_starts_with($key, 'grant '));
		self::assertCount(1, $grants());

		self::server()->deleteGroup('wardrobe-friends');
		// The owner is told that the grant went with the group.
		$alice->sync();
		self::assertSame([[], 0], [$grants(), $alice->resets]);
		self::addToGroup('carol', 'wardrobe-friends');

		self::assertError(404, 'not_found', self::as('carol')->get("/wardrobes/$wardrobe"));
		self::assertSame([], self::all(self::as('alice'), '/grants'));
	}
}

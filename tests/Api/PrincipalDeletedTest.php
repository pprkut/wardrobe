<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: Copyright 2026  Heinz Wiesinger, Amsterdam, The Netherlands
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Wardrobe\Tests\Api;

use OCA\Wardrobe\Tests\Support\ApiTestCase;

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

		self::server()->deleteGroup('wardrobe-friends');
		self::addToGroup('carol', 'wardrobe-friends');

		self::assertError(404, 'not_found', self::as('carol')->get("/wardrobes/$wardrobe"));
		self::assertSame([], self::all(self::as('alice'), '/grants'));
	}
}

<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: Copyright 2026  Heinz Wiesinger, Amsterdam, The Netherlands
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Wardrobe\Tests\Api;

use OCA\Wardrobe\Tests\Support\ApiTestCase;

final class WardrobeTest extends ApiTestCase {
	public function testAUserHasAWardrobeFromTheFirstRequest(): void {
		$response = self::as('alice')->get('/wardrobe');

		self::assertSame(200, $response->status);
		$wardrobe = $response->json();
		self::assertSame('alice', $wardrobe['owner']['id']);
		self::assertSame('owner', $wardrobe['permission']);
		self::assertFalse($wardrobe['shared']);
		self::assertFalse($wardrobe['merged']);
		self::assertSame('"' . $wardrobe['etag'] . '"', $response->header('ETag'));
		self::assertMatchesRegularExpression('/^\d{4}-\d\d-\d\dT\d\d:\d\d:\d\d\.\d{3}Z$/', $wardrobe['created_at']);
	}

	public function testTheWardrobeIsMadeOnce(): void {
		$first = self::as('alice')->get('/wardrobe')->json();
		$second = self::as('alice')->get('/wardrobe')->json();

		self::assertSame($first, $second);
	}

	public function testEachUserHasTheirOwn(): void {
		self::assertNotSame(self::wardrobeId('alice'), self::wardrobeId('bob'));
	}

	public function testTheListHasTheOwnWardrobeAlone(): void {
		$items = self::all(self::as('alice'), '/wardrobes');

		self::assertSame([self::wardrobeId('alice')], self::ids($items));
	}

	public function testTheOwnWardrobeCanBeReadById(): void {
		$id = self::wardrobeId('alice');

		$response = self::as('alice')->get("/wardrobes/$id");

		self::assertSame(200, $response->status);
		self::assertSame($id, $response->json()['id']);
	}

	public function testAnotherUsersWardrobeDoesNotExist(): void {
		$id = self::wardrobeId('alice');

		self::assertError(404, 'not_found', self::as('bob')->get("/wardrobes/$id"));
		self::assertError(404, 'not_found', self::as('bob')->get('/wardrobes/not-an-id'));
	}

	public function testDeletingTheWardrobeGivesANewOne(): void {
		$before = self::wardrobeId('alice');
		self::grant('alice', 'user', 'bob');

		self::assertSame(204, self::as('alice')->delete('/wardrobe')->status);

		self::assertNotSame($before, self::wardrobeId('alice'));
		self::assertSame([], self::all(self::as('alice'), '/grants'));
		self::assertSame([], self::all(self::as('bob'), '/received-grants'));
		self::assertError(404, 'not_found', self::as('bob')->get("/wardrobes/$before"));
	}

	public function testTheListIsPaged(): void {
		self::grant('bob', 'user', 'alice');
		self::grant('carol', 'user', 'alice');

		$first = self::as('alice')->get('/wardrobes', ['limit' => 2]);
		self::assertCount(2, $first->json()['items']);
		self::assertNotNull($first->json()['next_cursor']);
		$second = self::as('alice')->get('/wardrobes', ['limit' => 2, 'cursor' => $first->json()['next_cursor']]);
		self::assertCount(1, $second->json()['items']);
		self::assertNull($second->json()['next_cursor']);

		self::assertSame(
			[self::wardrobeId('alice'), self::wardrobeId('bob'), self::wardrobeId('carol')],
			self::ids(self::all(self::as('alice'), '/wardrobes', ['limit' => 1])),
		);
	}

	public function testABadLimitOrCursorIsRefused(): void {
		self::assertError(400, 'bad_request', self::as('alice')->get('/wardrobes', ['limit' => 0]));
		self::assertError(400, 'bad_request', self::as('alice')->get('/wardrobes', ['limit' => 501]));
		self::assertError(400, 'bad_request', self::as('alice')->get('/wardrobes', ['limit' => 'many']));
		self::assertError(400, 'bad_request', self::as('alice')->get('/wardrobes', ['cursor' => 'nonsense']));
	}
}

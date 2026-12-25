<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: Copyright 2026  Heinz Wiesinger, Amsterdam, The Netherlands
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Wardrobe\Tests\Api;

use OCA\Wardrobe\Tests\Support\ApiTestCase;

final class GrantTest extends ApiTestCase {
	private const BODY = [
		'scope' => 'wardrobe',
		'grantee' => ['type' => 'user', 'id' => 'bob'],
		'permission' => 'view',
	];

	public function testAGrantToAUserLetsThemSeeTheWardrobe(): void {
		$wardrobe = self::wardrobeId('alice');
		self::assertError(404, 'not_found', self::as('bob')->get("/wardrobes/$wardrobe"));

		$id = self::uuid();
		$response = self::as('alice')->put("/grants/$id", self::BODY);

		self::assertSame(201, $response->status);
		$grant = $response->json();
		self::assertSame($id, $grant['id']);
		self::assertSame($wardrobe, $grant['wardrobe']);
		self::assertSame('wardrobe', $grant['scope']);
		self::assertNull($grant['scope_ref']);
		self::assertSame(['type' => 'user', 'id' => 'bob', 'display_name' => 'bob'], $grant['grantee']);
		self::assertSame('"' . $grant['etag'] . '"', $response->header('ETag'));

		$seen = self::as('bob')->get("/wardrobes/$wardrobe")->json();
		self::assertSame('view', $seen['permission']);
		self::assertTrue($seen['shared']);
		self::assertFalse($seen['merged']);
		self::assertSame('alice', $seen['owner']['id']);
		self::assertSame(
			[self::wardrobeId('bob'), $wardrobe],
			self::ids(self::all(self::as('bob'), '/wardrobes')),
		);
	}

	public function testAGrantCanGiveThePermissionToEdit(): void {
		self::grant('alice', 'user', 'bob', 'edit');

		$wardrobe = self::wardrobeId('alice');
		self::assertSame('edit', self::as('bob')->get("/wardrobes/$wardrobe")->json()['permission']);
	}

	public function testAGrantToAGroupReachesItsMembers(): void {
		self::addToGroup('carol', 'wardrobe-family');
		$wardrobe = self::wardrobeId('alice');

		self::grant('alice', 'group', 'wardrobe-family', 'edit');

		self::assertSame('edit', self::as('carol')->get("/wardrobes/$wardrobe")->json()['permission']);
		self::assertError(404, 'not_found', self::as('dave')->get("/wardrobes/$wardrobe"));
	}

	public function testJoiningAndLeavingAGroupTakesEffectAtOnce(): void {
		self::server()->ensureGroup('wardrobe-family');
		$wardrobe = self::wardrobeId('alice');
		self::grant('alice', 'group', 'wardrobe-family');
		self::assertError(404, 'not_found', self::as('carol')->get("/wardrobes/$wardrobe"));

		self::addToGroup('carol', 'wardrobe-family');
		self::assertSame(200, self::as('carol')->get("/wardrobes/$wardrobe")->status);
		self::assertCount(1, self::all(self::as('carol'), '/received-grants'));

		self::removeFromGroup('carol', 'wardrobe-family');
		self::assertError(404, 'not_found', self::as('carol')->get("/wardrobes/$wardrobe"));
		self::assertSame([], self::all(self::as('carol'), '/received-grants'));
		self::assertSame([self::wardrobeId('carol')], self::ids(self::all(self::as('carol'), '/wardrobes')));
	}

	public function testRemovingAGrantTakesEffectAtOnce(): void {
		$wardrobe = self::wardrobeId('alice');
		$id = self::grant('alice', 'user', 'bob');
		self::assertSame(200, self::as('bob')->get("/wardrobes/$wardrobe")->status);

		self::assertSame(204, self::as('alice')->delete("/grants/$id")->status);

		self::assertError(404, 'not_found', self::as('bob')->get("/wardrobes/$wardrobe"));
		self::assertSame([], self::all(self::as('bob'), '/received-grants'));
		self::assertError(404, 'not_found', self::as('alice')->get("/grants/$id"));
		self::assertError(404, 'not_found', self::as('alice')->delete("/grants/$id"));
	}

	public function testTheStrongerOfTwoGrantsCounts(): void {
		self::addToGroup('bob', 'wardrobe-family');
		$wardrobe = self::wardrobeId('alice');
		self::grant('alice', 'user', 'bob', 'view');
		$viaGroup = self::grant('alice', 'group', 'wardrobe-family', 'edit');

		self::assertSame('edit', self::as('bob')->get("/wardrobes/$wardrobe")->json()['permission']);
		self::assertCount(2, self::all(self::as('bob'), '/received-grants'));
		self::assertCount(2, self::all(self::as('bob'), '/wardrobes'));

		self::as('alice')->delete("/grants/$viaGroup");
		self::assertSame('view', self::as('bob')->get("/wardrobes/$wardrobe")->json()['permission']);
	}

	public function testAGrantToAGroupTheOwnerIsInChangesNothingForTheOwner(): void {
		self::addToGroup('alice', 'wardrobe-family');
		self::grant('alice', 'group', 'wardrobe-family', 'view');

		self::assertSame('owner', self::as('alice')->get('/wardrobe')->json()['permission']);
		self::assertCount(1, self::all(self::as('alice'), '/wardrobes'));
		self::assertSame([], self::all(self::as('alice'), '/received-grants'));
	}

	public function testTheOwnerListsAndReadsTheGrantsTheyMade(): void {
		$first = self::grant('alice', 'user', 'bob');
		$second = self::grant('alice', 'user', 'carol', 'edit');

		self::assertSame([$first, $second], self::ids(self::all(self::as('alice'), '/grants')));
		self::assertSame('carol', self::as('alice')->get("/grants/$second")->json()['grantee']['id']);
		// The grantee doesn't see it among the grants they made.
		self::assertSame([], self::all(self::as('bob'), '/grants'));
		self::assertError(404, 'not_found', self::as('bob')->get("/grants/$first"));
	}

	public function testAGrantCanBeReplaced(): void {
		$id = self::grant('alice', 'user', 'bob', 'view');
		$before = self::as('alice')->get("/grants/$id")->json();

		$response = self::as('alice')->put("/grants/$id", ['permission' => 'edit'] + self::BODY);

		self::assertSame(200, $response->status);
		$after = $response->json();
		self::assertSame('edit', $after['permission']);
		self::assertNotSame($before['etag'], $after['etag']);
		self::assertSame($before['created_at'], $after['created_at']);
		self::assertSame('edit', self::as('bob')->get('/wardrobes/' . self::wardrobeId('alice'))->json()['permission']);
	}

	public function testSendingTheSameAgainChangesNothing(): void {
		$id = self::uuid();
		$first = self::as('alice')->put("/grants/$id", self::BODY);
		// A client that didn't get the answer tries again.
		$second = self::as('alice')->put("/grants/$id", self::BODY);

		self::assertSame(201, $first->status);
		self::assertSame(200, $second->status);
		self::assertSame($first->json(), $second->json());
		self::assertCount(1, self::all(self::as('alice'), '/grants'));
	}

	public function testAGrantAsItWasReadCanBeSentBack(): void {
		$id = self::grant('alice', 'user', 'bob');
		$read = self::as('alice')->get("/grants/$id")->json();

		$response = self::as('alice')->put("/grants/$id", $read);

		self::assertSame(200, $response->status);
		self::assertSame($read, $response->json());
	}

	public function testAStaleIfMatchIsAnsweredWithTheCurrentState(): void {
		$id = self::grant('alice', 'user', 'bob', 'view');
		$stale = self::as('alice')->get("/grants/$id")->json()['etag'];
		$current = self::as('alice')->put("/grants/$id", ['permission' => 'edit'] + self::BODY)->json();

		$response = self::as('alice')->put("/grants/$id", self::BODY, ['If-Match' => '"' . $stale . '"']);

		self::assertError(412, 'etag_mismatch', $response);
		self::assertSame($current, $response->json()['current']);
		self::assertSame($current, self::as('alice')->get("/grants/$id")->json());

		$retry = self::as('alice')->put("/grants/$id", self::BODY, ['If-Match' => '"' . $current['etag'] . '"']);
		self::assertSame(200, $retry->status);
		self::assertSame('view', $retry->json()['permission']);
	}

	public function testIfMatchOnAGrantThatDoesNotExistFails(): void {
		$response = self::as('alice')->put('/grants/' . self::uuid(), self::BODY, ['If-Match' => '"abc"']);

		self::assertError(412, 'etag_mismatch', $response);
		self::assertNull($response->json()['current']);
		self::assertSame([], self::all(self::as('alice'), '/grants'));
	}

	public function testIfNoneMatchCreatesOnly(): void {
		$id = self::uuid();
		self::assertSame(201, self::as('alice')->put("/grants/$id", self::BODY, ['If-None-Match' => '*'])->status);

		$response = self::as('alice')->put("/grants/$id", ['permission' => 'edit'] + self::BODY, ['If-None-Match' => '*']);

		self::assertError(412, 'etag_mismatch', $response);
		self::assertSame('view', $response->json()['current']['permission']);
	}

	public function testDeleteHonoursIfMatch(): void {
		$id = self::grant('alice', 'user', 'bob');

		self::assertError(412, 'etag_mismatch', self::as('alice')->delete("/grants/$id", ['If-Match' => '"stale"']));
		self::assertSame(200, self::as('alice')->get("/grants/$id")->status);

		$etag = self::as('alice')->get("/grants/$id")->json()['etag'];
		self::assertSame(204, self::as('alice')->delete("/grants/$id", ['If-Match' => '"' . $etag . '"'])->status);
	}

	public function testTheScopesThatAreNotImplementedAreRefusedWithTheirOwnCode(): void {
		foreach (['category', 'item'] as $scope) {
			$response = self::as('alice')->put('/grants/' . self::uuid(), ['scope' => $scope, 'scope_ref' => self::uuid()] + self::BODY);

			self::assertError(422, 'scope_not_implemented', $response);
		}
		self::assertSame([], self::all(self::as('alice'), '/grants'));
		self::assertSame([], self::all(self::as('bob'), '/received-grants'));
	}

	public function testWhatIsNotValidIsRefusedFieldByField(): void {
		$cases = [
			'scope' => ['scope' => 'everything'],
			'scope_ref' => ['scope_ref' => self::uuid()],
			'grantee.type' => ['grantee' => ['type' => 'circle', 'id' => 'bob']],
			'grantee.id' => ['grantee' => ['type' => 'user', 'id' => 'nobody-of-that-name']],
			'permission' => ['permission' => 'own'],
		];
		foreach ($cases as $field => $change) {
			$response = self::as('alice')->put('/grants/' . self::uuid(), $change + self::BODY);

			self::assertError(422, 'validation_failed', $response);
			self::assertSame([$field], array_keys($response->json()['fields']), $response->body);
		}

		$response = self::as('alice')->put('/grants/' . self::uuid(), []);
		self::assertError(422, 'validation_failed', $response);
		self::assertSame(['scope', 'grantee.type', 'grantee.id', 'permission'], array_keys($response->json()['fields']));

		self::assertError(422, 'validation_failed', self::as('alice')->put('/grants/' . self::uuid(), ['grantee' => ['type' => 'group', 'id' => 'no-such-group']] + self::BODY));
		self::assertSame([], self::all(self::as('alice'), '/grants'));
	}

	public function testAWardrobeCanNotBeGrantedToItsOwner(): void {
		$response = self::as('alice')->put('/grants/' . self::uuid(), ['grantee' => ['type' => 'user', 'id' => 'alice']] + self::BODY);

		self::assertError(422, 'validation_failed', $response);
	}

	public function testTheCaseOfAUserIdDoesNotMatter(): void {
		// The server finds a user whatever the case of the id.
		$response = self::as('alice')->put('/grants/' . self::uuid(), ['grantee' => ['type' => 'user', 'id' => 'BOB']] + self::BODY);

		self::assertSame(201, $response->status, $response->body);
		self::assertSame('bob', $response->json()['grantee']['id']);
		self::assertSame(200, self::as('bob')->get('/wardrobes/' . self::wardrobeId('alice'))->status);
		self::assertError(409, 'grant_exists', self::as('alice')->put('/grants/' . self::uuid(), self::BODY));
		self::assertError(422, 'validation_failed', self::as('alice')->put('/grants/' . self::uuid(), ['grantee' => ['type' => 'user', 'id' => 'ALICE']] + self::BODY));
	}

	public function testASecondGrantForTheSameGranteeIsRefused(): void {
		self::grant('alice', 'user', 'bob');

		$response = self::as('alice')->put('/grants/' . self::uuid(), ['permission' => 'edit'] + self::BODY);

		self::assertError(409, 'grant_exists', $response);
		self::assertCount(1, self::all(self::as('alice'), '/grants'));
	}

	public function testABodyThatIsNotJsonIsRefused(): void {
		$response = self::as('alice')->upload('PUT', '/grants/' . self::uuid(), '{not json', 'application/json');

		self::assertError(400, 'bad_request', $response);
	}

	public function testAnIdThatIsNotAUuidIsRefused(): void {
		self::assertError(400, 'bad_request', self::as('alice')->put('/grants/my-grant', self::BODY));
		self::assertError(400, 'bad_request', self::as('alice')->put('/grants/' . strtoupper(self::uuid()), self::BODY));
		self::assertError(400, 'bad_request', self::as('alice')->put('/grants/' . self::uuid() . '%0A', self::BODY));
		self::assertError(404, 'not_found', self::as('alice')->get('/grants/my-grant'));
	}

	public function testTheGranteeSeesTheGrantTheyReceived(): void {
		$id = self::grant('alice', 'user', 'bob', 'edit');
		$wardrobe = self::wardrobeId('alice');

		$received = self::all(self::as('bob'), '/received-grants');

		self::assertCount(1, $received);
		self::assertSame($id, $received[0]['id']);
		self::assertSame($wardrobe, $received[0]['wardrobe']['id']);
		self::assertSame('alice', $received[0]['wardrobe']['owner']['id']);
		self::assertSame('edit', $received[0]['permission']);
		self::assertFalse($received[0]['merged']);
		self::assertSame($received[0], self::as('bob')->get("/received-grants/$wardrobe/$id")->json());
	}

	public function testMergedIsTheGranteesChoiceAndTheOwnerCanNotSeeIt(): void {
		$id = self::grant('alice', 'user', 'bob');
		$wardrobe = self::wardrobeId('alice');
		$asOwnerBefore = self::as('alice')->get("/grants/$id")->json();

		$response = self::as('bob')->patch("/received-grants/$wardrobe/$id", ['merged' => true]);

		self::assertSame(200, $response->status);
		self::assertTrue($response->json()['merged']);
		self::assertTrue(self::as('bob')->get("/wardrobes/$wardrobe")->json()['merged']);
		// Nothing the owner can read changed, not even an etag.
		self::assertSame($asOwnerBefore, self::as('alice')->get("/grants/$id")->json());
		self::assertFalse(self::as('alice')->get('/wardrobe')->json()['merged']);

		self::assertFalse(self::as('bob')->patch("/received-grants/$wardrobe/$id", ['merged' => false])->json()['merged']);
		self::assertFalse(self::as('bob')->get("/wardrobes/$wardrobe")->json()['merged']);
	}

	public function testEachMemberOfAGroupChoosesForThemselves(): void {
		self::addToGroup('bob', 'wardrobe-family');
		self::addToGroup('carol', 'wardrobe-family');
		$id = self::grant('alice', 'group', 'wardrobe-family');
		$wardrobe = self::wardrobeId('alice');

		self::as('bob')->patch("/received-grants/$wardrobe/$id", ['merged' => true]);

		self::assertTrue(self::as('bob')->get("/wardrobes/$wardrobe")->json()['merged']);
		self::assertFalse(self::as('carol')->get("/wardrobes/$wardrobe")->json()['merged']);
	}

	public function testOnlyTheGranteeCanChooseMerged(): void {
		$id = self::grant('alice', 'user', 'bob');
		$wardrobe = self::wardrobeId('alice');

		self::assertError(404, 'not_found', self::as('alice')->patch("/received-grants/$wardrobe/$id", ['merged' => true]));
		self::assertError(404, 'not_found', self::as('carol')->patch("/received-grants/$wardrobe/$id", ['merged' => true]));
		self::assertError(422, 'validation_failed', self::as('bob')->patch("/received-grants/$wardrobe/$id", ['merged' => 'yes']));
		self::assertFalse(self::as('bob')->get("/wardrobes/$wardrobe")->json()['merged']);
	}

	public function testAChoiceDoesNotOutliveItsGrant(): void {
		$id = self::grant('alice', 'user', 'bob');
		$wardrobe = self::wardrobeId('alice');
		self::as('bob')->patch("/received-grants/$wardrobe/$id", ['merged' => true]);

		self::as('alice')->delete("/grants/$id");
		self::as('alice')->put("/grants/$id", self::BODY);

		self::assertFalse(self::as('bob')->get("/wardrobes/$wardrobe")->json()['merged']);
	}
}

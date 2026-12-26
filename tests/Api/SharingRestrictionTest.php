<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: Copyright 2026  Heinz Wiesinger, Amsterdam, The Netherlands
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Wardrobe\Tests\Api;

use OCA\Wardrobe\Tests\Support\ApiTestCase;
use OCA\Wardrobe\Tests\Support\Response;
use OCA\Wardrobe\Tests\Support\SyncClient;

/**
 * What an administrator restricts for sharing holds for grants, too
 * (decision 0013).
 */
final class SharingRestrictionTest extends ApiTestCase {
	/** @var array<string, true> */
	private static array $set = [];

	#[\Override]
	protected function tearDown(): void {
		foreach (array_keys(self::$set) as $key) {
			self::server()->occ(['config:app:delete', 'core', $key]);
		}
		self::$set = [];
		parent::tearDown();
	}

	private static function restrict(string $key, string $value): void {
		self::$set[$key] = true;
		self::server()->occ(['config:app:set', 'core', $key, '--value', $value]);
	}

	private static function share(string $owner, string $type, string $grantee, string $permission = 'view', ?string $id = null): Response {
		return self::as($owner)->put('/grants/' . ($id ?? self::uuid()), [
			'scope' => 'wardrobe',
			'grantee' => ['type' => $type, 'id' => $grantee],
			'permission' => $permission,
		]);
	}

	public function testWithinOwnGroupsOnly(): void {
		self::addToGroup('alice', 'wardrobe-family');
		self::addToGroup('bob', 'wardrobe-family');
		self::addToGroup('carol', 'wardrobe-friends');
		self::restrict('shareapi_only_share_with_group_members', 'yes');

		self::assertSame(201, self::share('alice', 'user', 'bob')->status);
		self::assertSame(201, self::share('alice', 'group', 'wardrobe-family')->status);
		self::assertError(403, 'sharing_restricted', self::share('alice', 'user', 'carol'));
		self::assertError(403, 'sharing_restricted', self::share('alice', 'group', 'wardrobe-friends'));
		self::assertCount(2, self::all(self::as('alice'), '/grants'));
		self::assertSame([], self::all(self::as('carol'), '/received-grants'));

		// A group that everyone is in may be set not to count.
		self::restrict('shareapi_only_share_with_group_members_exclude_group_list', '["wardrobe-family"]');
		self::assertError(403, 'sharing_restricted', self::share('bob', 'user', 'alice'));
	}

	public function testLeavingTheLastCommonGroupEndsAGrant(): void {
		foreach (['alice', 'bob', 'carol'] as $user) {
			self::addToGroup($user, 'wardrobe-family');
		}
		self::addToGroup('alice', 'wardrobe-friends');
		self::addToGroup('carol', 'wardrobe-friends');
		$wardrobe = self::wardrobeId('alice');
		self::restrict('shareapi_only_share_with_group_members', 'yes');
		$toBob = self::grant('alice', 'user', 'bob');
		$toCarol = self::grant('alice', 'user', 'carol');
		self::grant('bob', 'user', 'carol');
		$alice = new SyncClient(self::as('alice'), 500);
		$alice->sync();
		self::assertArrayHasKey("grant $wardrobe $toBob", $alice->state);

		// Bob has no group with the others any more, alice and carol still have one.
		self::removeFromGroup('bob', 'wardrobe-family');
		self::removeFromGroup('carol', 'wardrobe-family');

		self::assertError(404, 'not_found', self::as('bob')->get("/wardrobes/$wardrobe"));
		self::assertSame(200, self::as('carol')->get("/wardrobes/$wardrobe")->status);
		self::assertSame([$toCarol], self::ids(self::all(self::as('alice'), '/grants')));
		// What bob shared ended, too.
		self::assertSame([], self::all(self::as('bob'), '/grants'));
		self::assertSame([$toCarol], self::ids(self::all(self::as('carol'), '/received-grants')));
		// The owner's clients are told.
		$alice->sync();
		self::assertArrayNotHasKey("grant $wardrobe $toBob", $alice->state);
		self::assertSame(0, $alice->resets);
	}

	public function testLeavingAGroupEndsNothingWithoutTheRestriction(): void {
		self::addToGroup('alice', 'wardrobe-family');
		self::addToGroup('bob', 'wardrobe-family');
		$id = self::grant('alice', 'user', 'bob');

		self::removeFromGroup('bob', 'wardrobe-family');

		self::assertSame([$id], self::ids(self::all(self::as('alice'), '/grants')));
	}

	public function testWithoutSharingWithGroups(): void {
		self::restrict('shareapi_allow_group_sharing', 'no');

		self::assertError(403, 'sharing_restricted', self::share('alice', 'group', 'wardrobe-family'));
		self::assertSame(201, self::share('alice', 'user', 'bob')->status);
	}

	public function testWhoMayNotShareCanOnlyTakeBack(): void {
		$wardrobe = self::wardrobeId('alice');
		$view = self::grant('alice', 'user', 'bob');
		$edit = self::grant('alice', 'user', 'carol', 'edit');
		self::addToGroup('alice', 'wardrobe-family');
		self::restrict('shareapi_exclude_groups', 'yes');
		self::restrict('shareapi_exclude_groups_list', '["wardrobe-family"]');

		// Nothing new, nothing more, and nobody else instead.
		self::assertError(403, 'sharing_restricted', self::share('alice', 'user', 'dave'));
		self::assertError(403, 'sharing_restricted', self::share('alice', 'user', 'bob', 'edit', $view));
		self::assertError(403, 'sharing_restricted', self::share('alice', 'user', 'dave', 'view', $view));
		self::assertSame('view', self::as('bob')->get("/wardrobes/$wardrobe")->json()['permission']);

		// What was granted before stays, can be sent again, lowered and removed.
		self::assertSame(200, self::share('alice', 'user', 'bob', 'view', $view)->status);
		self::assertSame(200, self::share('alice', 'user', 'carol', 'view', $edit)->status);
		self::assertSame('view', self::as('carol')->get("/wardrobes/$wardrobe")->json()['permission']);
		self::assertSame(204, self::as('alice')->delete("/grants/$view")->status);

		// Others may still share, also with alice.
		self::assertSame(201, self::share('bob', 'user', 'alice')->status);
	}

	public function testWithSharingSwitchedOff(): void {
		self::restrict('shareapi_enabled', 'no');

		self::assertError(403, 'sharing_restricted', self::share('alice', 'user', 'bob'));
	}
}

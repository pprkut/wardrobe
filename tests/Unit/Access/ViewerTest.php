<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: Copyright 2026  Heinz Wiesinger, Amsterdam, The Netherlands
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Wardrobe\Tests\Unit\Access;

use OCA\Wardrobe\Access\AppliedGrant;
use OCA\Wardrobe\Access\Permission;
use OCA\Wardrobe\Access\Scope;
use OCA\Wardrobe\Access\Viewer;
use PHPUnit\Framework\TestCase;

/**
 * The rules of visibility, without a database.
 */
final class ViewerTest extends TestCase {
	/**
	 * @return array<string, mixed>
	 */
	private static function row(int $id, string $owner): array {
		return ['id' => $id, 'uuid' => "uuid-$id", 'owner' => $owner, 'etag' => 'e', 'created_at' => 0, 'updated_at' => 0];
	}

	private static function grant(int $id, int $wardrobe, Permission $permission, bool $merged = false, Scope $scope = Scope::Wardrobe): AppliedGrant {
		return new AppliedGrant($id, "grant-$id", $wardrobe, $scope, $scope === Scope::Wardrobe ? null : 'ref', $permission, $merged);
	}

	public function testWithoutGrantsAViewerSeesTheirOwnWardrobeOnly(): void {
		$viewer = new Viewer('alice', self::row(1, 'alice'), [], []);

		self::assertSame([1], $viewer->wardrobeIds());
		self::assertSame(Permission::Owner, $viewer->own()->permission);
		self::assertTrue($viewer->own()->isOwn());
		self::assertNull($viewer->wardrobe(2));
		self::assertNull($viewer->wardrobeByUuid('uuid-2'));
	}

	public function testAGrantOnAWholeWardrobeMakesItVisible(): void {
		$viewer = new Viewer('alice', self::row(1, 'alice'), [self::grant(10, 2, Permission::View)], [2 => self::row(2, 'bob')]);

		self::assertSame([1, 2], $viewer->wardrobeIds());
		$shared = $viewer->wardrobeByUuid('uuid-2');
		self::assertNotNull($shared);
		self::assertSame('bob', $shared->owner);
		self::assertSame(Permission::View, $shared->permission);
		self::assertFalse($shared->canEdit());
		self::assertFalse($shared->isOwn());
		self::assertSame([1], $viewer->wardrobeIds(Permission::Edit));
	}

	public function testTheStrongerOfSeveralGrantsCountsAndOneMergedIsEnough(): void {
		$viewer = new Viewer('alice', self::row(1, 'alice'), [
			self::grant(10, 2, Permission::View, true),
			self::grant(11, 2, Permission::Edit, false),
		], [2 => self::row(2, 'bob')]);

		$shared = $viewer->wardrobe(2);
		self::assertNotNull($shared);
		self::assertSame(Permission::Edit, $shared->permission);
		self::assertTrue($shared->merged);
		self::assertSame([1, 2], $viewer->wardrobeIds(Permission::Edit));
		self::assertSame([1], $viewer->wardrobeIds(Permission::Owner));
	}

	public function testWhoMayOnlyLookSeesOfWhatWasLoggedOnlyTheirOwn(): void {
		$viewer = new Viewer(
			'alice',
			self::row(1, 'alice'),
			[self::grant(10, 2, Permission::View), self::grant(11, 3, Permission::Edit)],
			[2 => self::row(2, 'bob'), 3 => self::row(3, 'carol')],
		);

		foreach ([1 => true, 2 => false, 3 => true] as $id => $sees) {
			$access = $viewer->wardrobe($id);
			self::assertNotNull($access);
			self::assertSame([$sees, $sees, true], [$viewer->history($access), $viewer->history($access, 'dave'), $viewer->history($access, 'alice')], "wardrobe $id");
		}
	}

	public function testAGrantOnTheOwnWardrobeChangesNothing(): void {
		$viewer = new Viewer('alice', self::row(1, 'alice'), [self::grant(10, 1, Permission::View, true)], [1 => self::row(1, 'alice')]);

		self::assertCount(1, $viewer->wardrobes());
		self::assertSame(Permission::Owner, $viewer->own()->permission);
		self::assertFalse($viewer->own()->merged);
	}

	public function testAGrantOfANarrowerScopeDoesNotOpenTheWardrobe(): void {
		// Nothing may assume that a grant covers a whole wardrobe.
		foreach ([Scope::Category, Scope::Item] as $scope) {
			$viewer = new Viewer('alice', self::row(1, 'alice'), [self::grant(10, 2, Permission::Edit, false, $scope)], [2 => self::row(2, 'bob')]);

			self::assertSame([1], $viewer->wardrobeIds());
			self::assertNull($viewer->wardrobe(2));
			self::assertCount(1, $viewer->grants());
		}
	}

	public function testAGrantWhoseWardrobeIsGoneGivesNothing(): void {
		$viewer = new Viewer('alice', self::row(1, 'alice'), [self::grant(10, 2, Permission::Edit)], []);

		self::assertSame([1], $viewer->wardrobeIds());
	}

	public function testTheOwnWardrobeComesFirstAndTheOthersInAFixedOrder(): void {
		$viewer = new Viewer('alice', self::row(5, 'alice'), [
			self::grant(10, 9, Permission::View),
			self::grant(11, 2, Permission::View),
		], [9 => self::row(9, 'carol'), 2 => self::row(2, 'bob')]);

		self::assertSame([5, 2, 9], $viewer->wardrobeIds());
	}

	public function testPermissionsAreOrdered(): void {
		self::assertTrue(Permission::Owner->allows(Permission::Edit));
		self::assertTrue(Permission::Edit->allows(Permission::View));
		self::assertTrue(Permission::Edit->allows(Permission::Edit));
		self::assertFalse(Permission::View->allows(Permission::Edit));
		self::assertFalse(Permission::Edit->allows(Permission::Owner));
		self::assertSame(Permission::Edit, Permission::View->stronger(Permission::Edit));
	}

	public function testOnlyTheScopeOfAWholeWardrobeCanBeGranted(): void {
		self::assertSame([Scope::Wardrobe], Scope::implemented());
		self::assertFalse(Scope::Category->isImplemented());
		self::assertFalse(Scope::Item->isImplemented());
	}
}

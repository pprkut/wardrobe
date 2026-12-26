<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: Copyright 2026  Heinz Wiesinger, Amsterdam, The Netherlands
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Wardrobe\Tests\Unit\Listener;

use OCA\Wardrobe\Access\AccessService;
use OCA\Wardrobe\Db\Db;
use OCA\Wardrobe\Listener\PrincipalDeletedListener;
use OCA\Wardrobe\Service\ChangeLog;
use OCA\Wardrobe\Service\GrantService;
use OCA\Wardrobe\Service\Principals;
use OCA\Wardrobe\Service\SharingRules;
use OCA\Wardrobe\Service\WardrobeProvisioner;
use OCA\Wardrobe\Util\Time;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\EventDispatcher\Event;
use OCP\Group\Events\GroupDeletedEvent;
use OCP\IGroup;
use OCP\IUser;
use OCP\User\Events\UserDeletedEvent;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class PrincipalDeletedListenerTest extends TestCase {
	/**
	 * @return array<string, array{string}>
	 */
	public static function principals(): array {
		return ['a user' => ['user'], 'a group' => ['group']];
	}

	#[DataProvider('principals')]
	public function testTheOwnersOfTheGrantsAreToldThatTheyAreGone(string $type): void {
		$db = $this->createStub(Db::class);
		$db->method('transaction')->willReturnCallback(static fn (callable $work): mixed => $work());
		$db->method('select')->willReturn([
			['id' => 1, 'wardrobe_id' => 10, 'uuid' => 'first'],
			['id' => 2, 'wardrobe_id' => 20, 'uuid' => 'second'],
		]);
		$told = [];
		$changes = $this->createStub(ChangeLog::class);
		$changes->method('deleted')->willReturnCallback(
			function (int $wardrobeId, string $kind, string $uuid) use (&$told): void {
				$told[] = [$wardrobeId, $kind, $uuid];
			},
		);
		$grants = new GrantService(
			$db,
			$this->createStub(AccessService::class),
			$this->createStub(Principals::class),
			$changes,
			$this->createStub(SharingRules::class),
			new Time($this->createStub(ITimeFactory::class)),
		);
		$listener = new PrincipalDeletedListener($db, $this->createStub(WardrobeProvisioner::class), $grants);

		$listener->handle($this->event($type));

		self::assertSame([[10, 'grant', 'first'], [20, 'grant', 'second']], $told);
	}

	private function event(string $type): Event {
		if ($type === 'group') {
			$group = $this->createStub(IGroup::class);
			$group->method('getGID')->willReturn('family');
			return new GroupDeletedEvent($group);
		}
		$user = $this->createStub(IUser::class);
		$user->method('getUID')->willReturn('zoe');
		return new UserDeletedEvent($user);
	}
}

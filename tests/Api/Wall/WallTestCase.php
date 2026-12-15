<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: Copyright 2026  Heinz Wiesinger, Amsterdam, The Netherlands
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Wardrobe\Tests\Api\Wall;

use OCA\Wardrobe\Tests\Support\ApiTestCase;
use OCA\Wardrobe\Tests\Support\Wall;

/**
 * The world of the wall tests: one wardrobe with one of everything, and
 * users on both sides of the wall.
 *
 * - alice owns the wardrobe.
 * - bob may view it, by a grant to him.
 * - carol may edit it, by a grant to a group she is in.
 * - dave never had anything to do with it.
 * - erin had a grant, which was removed.
 *
 * dave and erin are the outsiders: for them nothing of alice's may exist.
 * A milestone that adds an entity makes one in build() and names it in
 * $things, and adds its paths to Wall::SURVEY and Wall::BY_ID.
 */
abstract class WallTestCase extends ApiTestCase {
	protected const OWNER = 'alice';
	protected const VIEWER = 'bob';
	protected const EDITOR = 'carol';
	protected const OUTSIDERS = ['dave', 'erin'];
	protected const GROUP = 'wardrobe-family';

	/** The wardrobe of the owner. */
	protected string $wardrobe;

	/**
	 * What exists in the owner's wardrobe: kind => ids.
	 *
	 * @var array<string, list<string>>
	 */
	protected array $things = [];

	/**
	 * What each outsider saw before anything existed.
	 *
	 * @var array<string, array<string, string>>
	 */
	protected array $before = [];

	#[\Override]
	protected function setUp(): void {
		parent::setUp();
		self::addToGroup(self::EDITOR, self::GROUP);
		$this->wardrobe = self::wardrobeId(self::OWNER);
		foreach (self::OUTSIDERS as $outsider) {
			// Their own wardrobe exists before the survey, as it will after.
			self::wardrobeId($outsider);
		}
		$formerGrant = self::grant(self::OWNER, 'user', 'erin', 'edit');
		self::assertSame(204, self::as(self::OWNER)->delete("/grants/$formerGrant")->status);
		foreach (self::OUTSIDERS as $outsider) {
			$this->before[$outsider] = Wall::survey(self::as($outsider));
		}

		$this->things = ['wardrobe' => [$this->wardrobe]];
		$this->things['grant'] = [
			self::grant(self::OWNER, 'user', self::VIEWER, 'view'),
			self::grant(self::OWNER, 'group', self::GROUP, 'edit'),
			$formerGrant,
		];
		$this->build();
	}

	/**
	 * Makes one of everything a later milestone added, in the owner's
	 * wardrobe, and records it in $things.
	 */
	protected function build(): void {
	}
}

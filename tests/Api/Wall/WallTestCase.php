<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: Copyright 2026  Heinz Wiesinger, Amsterdam, The Netherlands
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Wardrobe\Tests\Api\Wall;

use OCA\Wardrobe\Tests\Support\ApiTestCase;
use OCA\Wardrobe\Tests\Support\Pictures;
use OCA\Wardrobe\Tests\Support\Prettifier;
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
		// Set up before the survey: what an administrator does is seen
		// by everyone, and is not behind the wall.
		Prettifier::setUp();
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

	/** Into how many tests the questions about every single thing are split. */
	private const PARTS = 4;

	/**
	 * @param list<string> $users
	 * @return iterable<string, array{string, int}>
	 */
	protected static function inParts(array $users): iterable {
		foreach ($users as $user) {
			for ($part = 0; $part < self::PARTS; $part++) {
				yield $user . ', part ' . ($part + 1) => [$user, $part];
			}
		}
	}

	/**
	 * A part of all the things there are. Together the parts are
	 * everything, whatever kinds there are, and can be asked about side by
	 * side.
	 *
	 * @return list<array{string, string}> kind and id
	 */
	protected function thingsOfPart(int $part): array {
		$all = [];
		foreach ($this->things as $kind => $ids) {
			foreach ($ids as $id) {
				$all[] = [$kind, $id];
			}
		}
		return array_values(array_filter($all, static fn (int $i): bool => $i % self::PARTS === $part, ARRAY_FILTER_USE_KEY));
	}

	#[\Override]
	protected function tearDown(): void {
		Prettifier::switchOff();
		parent::tearDown();
	}

	/**
	 * Makes one of everything a later milestone added, in the owner's
	 * wardrobe, and records it in $things.
	 */
	protected function build(): void {
		// What the wardrobe was seeded with, and one more of each.
		foreach (Wall::ENTITIES as $kind => $path) {
			$this->things[$kind] = self::ids(self::all(self::as(self::OWNER), $path));
		}
		$this->things['layer'][] = $layer = self::make('/layers', ['name' => 'Rain']);
		$this->things['care_kind'][] = self::make('/care-kinds', ['name' => 'Aired']);
		$this->things['storage_place'][] = $place = self::make('/storage-places', ['name' => 'Hall cupboard', 'note' => 'Behind the coats']);
		$this->things['storage_place'][] = self::make('/storage-places', ['name' => 'Top shelf', 'parent' => $place]);
		$this->things['category'][] = $category = self::make('/categories', ['name' => 'Sport', 'default_layer' => $layer]);
		$this->things['attribute'][] = self::make('/attributes', ['category' => $category, 'key' => 'club', 'label' => 'Club', 'type' => 'text']);

		$this->things['item'] = [
			$item = self::item([
				'category' => $category, 'name' => 'A blue jacket', 'brand' => 'Northwind', 'size_label' => 'M', 'storage_place' => $place,
				'tags' => ['rain'], 'colours' => [['name' => 'Blue', 'rgb' => '#2060c0']], 'materials' => [['material' => 'Wool']],
				'purchase' => ['shop' => 'Corner shop', 'price' => 100, 'currency' => 'EUR'], 'attributes' => ['club' => 'Harriers'],
			]),
			self::item(['category' => $category, 'state' => 'retired', 'name' => 'A cap']),
		];
		$this->things['condition'] = [
			$condition = self::make('/conditions', ['item' => $item, 'kind' => 'damaged', 'note' => 'A seam is open.']),
			self::make('/conditions', ['item' => $item, 'kind' => 'other', 'resolved_at' => gmdate('Y-m-d')]),
		];
		$this->things['photo'] = [
			$masked = self::photo($item),
			self::photo($item),
			self::make('/photos', ['item' => $item, 'role' => 'damage', 'condition' => $condition]),
		];
		$mask = self::as(self::OWNER)->upload('PUT', "/photos/$masked/mask", Pictures::mask(40, 30, [5, 5, 30, 20]), 'image/png');
		self::assertSame(200, $mask->status, $mask->body);
		$inner = self::make('/combos', ['name' => 'Basics', 'tags' => ['daily'], 'members' => [['type' => 'item', 'item' => $item]]]);
		$this->things['combo'] = [
			$inner,
			self::make('/combos', ['name' => 'Rainy day', 'listed' => true, 'note' => 'With the blue jacket.', 'members' => [
				['type' => 'combo', 'combo' => $inner],
				['type' => 'item', 'item' => $this->things['item'][1], 'layer' => $layer],
				['type' => 'slot', 'category' => $category],
			]]),
		];
		$this->things['wear_event'] = [
			self::make('/wear-events', [
				'date' => '2026-10-01', 'time' => '08:00', 'outfit' => $this->things['combo'][1], 'note' => 'In the rain.',
				'rating' => 4, 'occasion' => 'Commute', 'items' => [['item' => $item], ['item' => $this->things['item'][1]]],
			]),
			self::make('/wear-events', ['date' => '2026-10-20', 'status' => 'planned', 'items' => [['item' => $item]]]),
		];
		$this->things['care_event'] = [
			self::make('/care-events', ['items' => [$item], 'kind' => $this->things['care_kind'][0], 'date' => '2026-10-02', 'note' => 'By hand.']),
		];
		$this->things['packing_list'][] = self::make('/packing-lists', ['name' => 'A weekend away', 'from' => '2026-11-06', 'to' => '2026-11-08', 'note' => 'By train.', 'members' => [
			['type' => 'item', 'item' => $item, 'packed' => true],
			['type' => 'combo', 'combo' => $inner],
		]]);
		// The prettifier: an attempt that was accepted, and one that waits.
		$accepted = self::uuid();
		$waiting = self::uuid();
		self::assertSame(201, self::as(self::OWNER)->put("/pretty-attempts/$accepted", ['photo' => $masked, 'hint' => 'Keep the lining.'])->status);
		Prettifier::work();
		self::assertSame(200, self::as(self::OWNER)->post("/pretty-attempts/$accepted/accept", null)->status);
		self::assertSame(201, self::as(self::EDITOR)->put("/pretty-attempts/$waiting", ['photo' => $masked])->status);
		$this->things['pretty_attempt'] = [$accepted, $waiting];
		// Thumbnails that are made and kept are no way around the wall.
		self::assertSame(200, self::as(self::OWNER)->get("/photos/$masked/displayed", ['size' => 128])->status);
	}
}

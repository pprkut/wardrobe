<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: Copyright 2026  Heinz Wiesinger, Amsterdam, The Netherlands
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Wardrobe\Tests\Api;

use OCA\Wardrobe\Tests\Support\ApiTestCase;

/**
 * Combos and outfits (docs/spec.md §8): members, layers, nesting, the
 * flattened list, and what happens across wardrobes (§9).
 */
final class ComboTest extends ApiTestCase {
	/**
	 * @param array<string, mixed> $more
	 * @return array<string, mixed>
	 */
	private static function itemMember(string $item, array $more = []): array {
		return ['id' => self::uuid(), 'type' => 'item', 'item' => $item] + $more;
	}

	/**
	 * @param array<string, mixed> $more
	 * @return array<string, mixed>
	 */
	private static function comboMember(string $combo, array $more = []): array {
		return ['id' => self::uuid(), 'type' => 'combo', 'combo' => $combo] + $more;
	}

	/**
	 * @param list<array<string, mixed>> $members
	 * @param array<string, mixed> $more
	 */
	private static function combo(array $members, string $user = 'alice', array $more = []): string {
		return self::make('/combos', $more + ['name' => 'Combo', 'members' => $members], $user);
	}

	public function testACombosMembersAreItemsCombosAndOpenSlots(): void {
		$alice = self::as('alice');
		$wardrobe = self::wardrobeId('alice');
		$category = self::all($alice, '/categories')[0]['id'];
		$layer = self::all($alice, '/layers')[1]['id'];
		$shirt = self::item();
		$socks = self::item();
		$basics = self::combo([self::itemMember($socks)]);
		$placement = ['x' => 0.25, 'y' => 0.6, 'scale' => 1.5, 'rotation' => -12.5, 'z' => 3];
		$members = [
			['id' => self::uuid(), 'type' => 'item', 'item' => $shirt, 'layer' => $layer, 'placement' => $placement],
			['id' => self::uuid(), 'type' => 'combo', 'combo' => $basics, 'keep_layers' => false],
			['id' => self::uuid(), 'type' => 'slot', 'category' => $category],
		];
		$id = self::uuid();

		$made = $alice->put("/combos/$id", ['name' => 'Office', 'note' => 'For warm days.', 'tags' => ['work', 'summer'], 'listed' => true, 'members' => $members]);

		self::assertSame(201, $made->status, $made->body);
		$combo = $made->json();
		self::assertSame(['Office', 'For warm days.', ['work', 'summer'], true, 0], [$combo['name'], $combo['note'], $combo['tags'], $combo['listed'], $combo['unavailable_items']]);
		self::assertSame([
			['id' => $members[0]['id'], 'type' => 'item', 'item' => $shirt, 'item_wardrobe' => $wardrobe, 'combo' => null, 'combo_wardrobe' => null,
				'category' => null, 'layer' => $layer, 'keep_layers' => true, 'placement' => $placement],
			['id' => $members[1]['id'], 'type' => 'combo', 'item' => null, 'item_wardrobe' => null, 'combo' => $basics, 'combo_wardrobe' => $wardrobe,
				'category' => null, 'layer' => null, 'keep_layers' => false, 'placement' => null],
			['id' => $members[2]['id'], 'type' => 'slot', 'item' => null, 'item_wardrobe' => null, 'combo' => null, 'combo_wardrobe' => null,
				'category' => $category, 'layer' => null, 'keep_layers' => true, 'placement' => null],
		], $combo['members']);
		self::assertSame($combo, $alice->get("/combos/$id")->json());
		self::assertFalse($alice->get("/combos/$basics")->json()['listed']);

		// Sent back as read, nothing changes; with another order, it does.
		$again = $alice->put("/combos/$id", $combo);
		self::assertSame(200, $again->status, $again->body);
		self::assertSame($combo['etag'], $again->json()['etag']);
		$reordered = $alice->put("/combos/$id", ['members' => array_reverse($combo['members'])] + $combo);
		self::assertNotSame($combo['etag'], $reordered->json()['etag']);
		self::assertSame('slot', $reordered->json()['members'][0]['type']);
		// Without members a combo is empty.
		self::assertSame([], $alice->put("/combos/$id", ['name' => 'Office'])->json()['members']);
		// A member without an id gets one.
		$given = $alice->put("/combos/$id", ['name' => 'Office', 'members' => [['type' => 'item', 'item' => $shirt]]])->json();
		self::assertMatchesRegularExpression('/^[0-9a-f-]{36}$/', $given['members'][0]['id']);
	}

	public function testWhatIsWrongWithAComboIsNamedByItsMember(): void {
		$alice = self::as('alice');
		$item = self::item();
		$bobsCategory = self::all(self::as('bob'), '/categories')[0]['id'];
		$bobsLayer = self::all(self::as('bob'), '/layers')[0]['id'];
		self::grant('bob', 'user', 'alice', 'edit');
		$id = self::uuid();
		$same = self::uuid();

		foreach ([
			'name' => [['members' => []]],
			'tags.0' => [['name' => 'A', 'tags' => [7]]],
			'members' => [['name' => 'A', 'members' => 'all'], ['name' => 'A', 'members' => array_fill(0, 201, ['type' => 'item', 'item' => $item])]],
			'members.0' => [['name' => 'A', 'members' => ['item']]],
			'members.0.type' => [['name' => 'A', 'members' => [['item' => $item]]], ['name' => 'A', 'members' => [['type' => 'thing']]]],
			'members.0.item' => [
				['name' => 'A', 'members' => [['type' => 'item']]],
				['name' => 'A', 'members' => [['type' => 'item', 'item' => self::uuid()]]],
				['name' => 'A', 'members' => [['type' => 'item', 'item' => $item, 'item_wardrobe' => self::uuid()]]],
			],
			'members.0.combo' => [['name' => 'A', 'members' => [['type' => 'combo', 'combo' => self::uuid()]]], ['name' => 'A', 'members' => [['type' => 'combo']]]],
			// A slot and a layer are of the combo's own wardrobe.
			'members.0.category' => [['name' => 'A', 'members' => [['type' => 'slot', 'category' => $bobsCategory]]], ['name' => 'A', 'members' => [['type' => 'slot']]]],
			'members.0.layer' => [['name' => 'A', 'members' => [['type' => 'item', 'item' => $item, 'layer' => $bobsLayer]]]],
			'members.0.placement.x' => [['name' => 'A', 'members' => [['type' => 'item', 'item' => $item, 'placement' => ['x' => 'left']]]]],
			'members.0.placement.scale' => [['name' => 'A', 'members' => [['type' => 'item', 'item' => $item, 'placement' => ['scale' => 0]]]]],
			'members.0.placement' => [['name' => 'A', 'members' => [['type' => 'item', 'item' => $item, 'placement' => 'centre']]]],
			'members.1.id' => [['name' => 'A', 'members' => [['id' => $same, 'type' => 'item', 'item' => $item], ['id' => $same, 'type' => 'item', 'item' => $item]]]],
		] as $member => $bodies) {
			foreach ($bodies as $body) {
				$response = $alice->put("/combos/$id", $body);
				self::assertError(422, 'validation_failed', $response);
				self::assertSame([$member], array_keys($response->json()['fields']), $member . ': ' . $response->body);
			}
		}
		self::assertError(404, 'not_found', $alice->get("/combos/$id"));
	}

	public function testACycleIsRefusedAtAnyDepth(): void {
		$alice = self::as('alice');
		$a = self::combo([]);
		$b = self::combo([self::comboMember($a)]);
		$c = self::combo([self::comboMember($b)]);
		$d = self::combo([self::comboMember($c), self::comboMember($a)]);

		foreach ([$a, $b, $c, $d] as $inner) {
			$response = $alice->put("/combos/$a", ['name' => 'A', 'members' => [self::comboMember($inner)]]);
			self::assertError(422, 'validation_failed', $response);
			self::assertSame(['members.0.combo'], array_keys($response->json()['fields']));
		}
		self::assertError(422, 'validation_failed', $alice->put("/combos/$b", ['name' => 'B', 'members' => [self::comboMember($a), self::comboMember($d)]]));
		self::assertSame([], $alice->get("/combos/$a")->json()['members']);

		// The same combo twice, side by side, is no cycle.
		$e = self::combo([]);
		self::assertSame(200, $alice->put("/combos/$a", ['name' => 'A', 'members' => [self::comboMember($e), self::comboMember($e)]])->status);
		self::assertSame(200, $alice->get("/combos/$d/items")->status);
	}

	public function testCombosThatAreNestedAgainAndAgainDoNotKeepTheServerBusy(): void {
		$alice = self::as('alice');
		$item = self::item([]);
		$inner = self::combo([self::itemMember($item)]);
		$combo = $inner;
		// Each holds the one before twice: 512 ways to the item.
		for ($i = 0; $i < 9; $i++) {
			$combo = self::combo([self::comboMember($combo), self::comboMember($combo)]);
		}
		self::assertSame([$item], array_column($alice->get("/combos/$combo/items")->json()['items'], 'item'));

		$twice = ['name' => 'Too much', 'members' => [self::comboMember($combo), self::comboMember($combo)]];
		$refused = $alice->put('/combos/' . self::uuid(), $twice);
		self::assertError(422, 'validation_failed', $refused);
		self::assertSame(['members'], array_keys($refused->json()['fields']));

		// The innermost grows, and with it what holds it.
		$grown = $alice->put("/combos/$inner", ['name' => 'Combo', 'members' => [
			self::itemMember($item), self::itemMember($item), self::itemMember($item),
		]]);
		self::assertSame(200, $grown->status, $grown->body);
		self::assertError(409, 'combo_too_large', $alice->get("/combos/$combo/items"));
		self::assertSame(200, $alice->get("/combos/$combo")->status);
		self::assertCount(10, self::all($alice, '/combos', ['item' => $item]));
	}

	public function testTheFlattenedListGivesEachItemOnceWithItsLayer(): void {
		$alice = self::as('alice');
		[$under, $main, $outer] = array_slice(self::ids(self::all($alice, '/layers')), 0, 3);
		$underwear = self::make('/categories', ['name' => 'Base things', 'default_layer' => $under]);
		$tops = self::make('/categories', ['name' => 'Upper things', 'default_layer' => $main]);
		$loose = self::make('/categories', ['name' => 'Loose things']);
		$vest = self::item(['category' => $underwear]);
		$socks = self::item(['category' => $underwear]);
		$shirt = self::item(['category' => $tops]);
		$scarf = self::item(['category' => $loose, 'state' => 'stored']);

		$basics = self::combo([self::itemMember($vest), self::itemMember($socks), self::itemMember($shirt)]);
		$kept = self::comboMember($basics);
		$shirtAgain = self::itemMember($shirt, ['layer' => $outer]);
		$slot = ['id' => self::uuid(), 'type' => 'slot', 'category' => $tops];
		$scarfMember = self::itemMember($scarf);
		$outfit = self::combo([$kept, $shirtAgain, $slot, $scarfMember], 'alice', ['listed' => true]);

		$flat = $alice->get("/combos/$outfit/items")->json();
		// The shirt is in the nested combo and in the outfit: once, where
		// it comes first.
		self::assertSame([$vest, $socks, $shirt, $scarf], array_column($flat['items'], 'item'));
		self::assertSame([$under, $under, $main, null], array_map(static fn (array $one): ?string => $one['layer']['id'] ?? null, $flat['items']));
		self::assertSame('stored', $flat['items'][3]['state']);
		self::assertSame(self::wardrobeId('alice'), $flat['items'][0]['wardrobe']);
		self::assertSame([$kept['id'], $alice->get("/combos/$basics")->json()['members'][0]['id']], $flat['items'][0]['path']);
		self::assertSame([$scarfMember['id']], $flat['items'][3]['path']);
		self::assertSame(['id' => $under, 'wardrobe' => self::wardrobeId('alice'), 'name' => $flat['items'][0]['layer']['name'], 'position' => 0], $flat['items'][0]['layer']);
		self::assertSame([['category' => $tops, 'wardrobe' => self::wardrobeId('alice'), 'layer' => $flat['items'][2]['layer'], 'path' => [$slot['id']]]], $flat['slots']);

		// As a block, the nested combo is in the layer most of its items
		// are in, or in the one that is chosen.
		$block = self::combo([self::comboMember($basics, ['keep_layers' => false])]);
		self::assertSame([$under, $under, $under], array_map(static fn (array $one): string => $one['layer']['id'], $alice->get("/combos/$block/items")->json()['items']));
		$chosen = self::combo([self::comboMember($basics, ['keep_layers' => false, 'layer' => $outer])]);
		self::assertSame([$outer, $outer, $outer], array_map(static fn (array $one): string => $one['layer']['id'], $alice->get("/combos/$chosen/items")->json()['items']));
		// A block stays a block when it is nested again.
		$deeper = self::combo([self::comboMember($chosen), self::itemMember($scarf, ['layer' => $main])]);
		self::assertSame([$outer, $outer, $outer, $main], array_map(static fn (array $one): string => $one['layer']['id'], $alice->get("/combos/$deeper/items")->json()['items']));

		self::assertError(404, 'not_found', $alice->get('/combos/' . self::uuid() . '/items'));
	}

	public function testTheListFiltersAndSorts(): void {
		$alice = self::as('alice');
		$shirt = self::item();
		$socks = self::item();
		$basics = self::combo([self::itemMember($socks)], 'alice', ['name' => 'basics', 'tags' => ['Daily']]);
		$office = self::combo([self::comboMember($basics), self::itemMember($shirt)], 'alice', ['name' => 'Office', 'listed' => true, 'note' => 'With the grey socks.']);
		$beach = self::combo([self::itemMember($shirt)], 'alice', ['name' => 'Beach', 'listed' => true, 'tags' => ['summer', 'daily']]);

		$list = static fn (array $query): array => self::ids(self::all($alice, '/combos', $query));
		self::assertSame([$basics, $beach, $office], $list([]));
		self::assertSame([$office, $beach, $basics], $list(['sort' => '-name']));
		self::assertSame([$basics, $office, $beach], $list(['sort' => 'created_at']));
		self::assertSame([$beach, $office], $list(['listed' => 'true']));
		self::assertSame([$basics], $list(['listed' => 'false']));
		self::assertSame([$basics, $beach], $list(['tag' => 'daily']));
		self::assertSame([$beach, $office], $list(['item' => $shirt]));
		// Held by a combo that is held by the outfit.
		self::assertSame([$basics, $office], $list(['item' => $socks]));
		self::assertSame([], $list(['item' => self::uuid()]));
		self::assertSame([$office], $list(['q' => 'grey SOCKS']));
		self::assertSame([$beach], $list(['q' => 'summer']));
		self::assertSame([$basics, $beach], self::ids($alice->get('/combos', ['limit' => 2])->json()['items']));
		self::assertError(400, 'bad_request', $alice->get('/combos', ['sort' => 'size']));
		self::assertError(400, 'bad_request', $alice->get('/combos', ['listed' => 'maybe']));
	}

	public function testAnItemThatIsDeletedLeavesItsCombosAndARetiredOneIsCounted(): void {
		$alice = self::as('alice');
		$shirt = self::item();
		$socks = self::item();
		$basics = self::combo([self::itemMember($socks)]);
		$outfit = self::combo([self::comboMember($basics), self::itemMember($shirt)]);
		$before = $alice->get("/combos/$outfit")->json();

		// Retired, the item stays in the combo, which says so.
		$item = $alice->get("/items/$socks")->json();
		self::assertSame(200, $alice->put("/items/$socks", ['state' => 'retired'] + $item)->status);
		self::assertSame(1, $alice->get("/combos/$basics")->json()['unavailable_items']);
		$retired = $alice->get("/combos/$outfit")->json();
		self::assertSame(1, $retired['unavailable_items']);
		self::assertCount(2, $retired['members']);
		self::assertSame(['retired', 'active'], array_column($alice->get("/combos/$outfit/items")->json()['items'], 'state'));
		// The combo that holds it changed for those who keep a copy.
		self::assertNotSame($alice->get("/combos/$basics")->json()['etag'], $before['etag']);
		self::assertSame(200, $alice->put("/items/$socks", ['state' => 'active'] + $item)->status);
		self::assertSame(0, $alice->get("/combos/$outfit")->json()['unavailable_items']);

		// Deleted, it is gone from the combo.
		$etag = $alice->get("/combos/$basics")->json()['etag'];
		self::assertSame(204, $alice->delete("/items/$socks")->status);
		$emptied = $alice->get("/combos/$basics")->json();
		self::assertSame([], $emptied['members']);
		self::assertNotSame($etag, $emptied['etag']);
		self::assertSame([$shirt], array_column($alice->get("/combos/$outfit/items")->json()['items'], 'item'));

		// And a combo that is deleted leaves the combos it is nested in.
		self::assertSame(204, $alice->delete("/combos/$basics")->status);
		$left = $alice->get("/combos/$outfit")->json();
		self::assertSame(['item'], array_column($left['members'], 'type'));
		self::assertSame(204, $alice->delete("/combos/$outfit")->status);
		self::assertSame([], self::all($alice, '/combos'));
		self::assertSame(200, $alice->get("/items/$shirt")->status);
	}

	public function testALayerOrACategoryThatACombosMemberNamesIsInUse(): void {
		$alice = self::as('alice');
		$layer = self::make('/layers', ['name' => 'Rain']);
		$category = self::make('/categories', ['name' => 'Sport']);
		$combo = self::combo([self::itemMember(self::item(), ['layer' => $layer]), ['type' => 'slot', 'category' => $category]]);

		self::assertSame(1, $alice->delete("/layers/$layer")->json()['count']);
		self::assertSame(1, $alice->delete("/categories/$category")->json()['count']);
		self::assertSame(204, $alice->delete("/combos/$combo")->status);
		self::assertSame(204, $alice->delete("/layers/$layer")->status);
		self::assertSame(204, $alice->delete("/categories/$category")->status);
	}

	public function testAComboMayHoldItemsOfOtherWardrobesAndExistsOnlyForThoseWhoSeeThemAll(): void {
		$alice = self::as('alice');
		$bob = self::as('bob');
		$own = self::item();
		$carols = self::item([], 'carol');
		$carolsWardrobe = self::wardrobeId('carol');
		// alice can't use what she can't see.
		$refused = $alice->put('/combos/' . self::uuid(), ['name' => 'Mixed', 'members' => [self::itemMember($carols)]]);
		self::assertSame(['members.0.item'], array_keys($refused->json()['fields']));

		$carolToAlice = self::grant('carol', 'user', 'alice', 'view');
		$mixed = self::combo([self::itemMember($own), self::itemMember($carols)], 'alice', ['listed' => true]);
		$outer = self::combo([self::comboMember($mixed)]);
		$outermost = self::combo([self::comboMember($outer)]);
		$plain = self::combo([self::itemMember($own)]);
		self::assertSame($carolsWardrobe, $alice->get("/combos/$mixed")->json()['members'][1]['item_wardrobe']);
		self::assertSame($carolsWardrobe, $alice->get("/combos/$outermost/items")->json()['items'][1]['wardrobe']);
		// The combo is alice's, not carol's.
		self::assertSame([], self::all(self::as('carol'), '/combos'));

		// bob sees alice's wardrobe, but not carol's item.
		self::grant('alice', 'user', 'bob', 'edit');
		self::assertSame([$plain], self::ids(self::all($bob, '/combos')));
		foreach ([$mixed, $outer, $outermost] as $hidden) {
			self::assertError(404, 'not_found', $bob->get("/combos/$hidden"));
			self::assertError(404, 'not_found', $bob->get("/combos/$hidden/items"));
			self::assertError(404, 'not_found', $bob->delete("/combos/$hidden"));
		}
		self::assertSame([$plain], self::ids(self::all($bob, '/combos', ['item' => $own])));
		$refused = $bob->put('/combos/' . self::uuid(), ['wardrobe' => self::wardrobeId('alice'), 'name' => 'Around it', 'members' => [self::comboMember($mixed)]]);
		self::assertSame(['members.0.combo'], array_keys($refused->json()['fields']));

		// The one thing that tells: an id that is taken in a wardrobe he
		// may edit can't be used again (docs/decisions/0005).
		self::assertError(403, 'forbidden', $bob->put("/combos/$mixed", ['wardrobe' => self::wardrobeId('alice'), 'name' => 'Mine']));

		// With carol's grant, they are there for him too.
		$carolToBob = self::grant('carol', 'user', 'bob', 'view');
		self::assertEqualsCanonicalizing([$plain, $mixed, $outer, $outermost], self::ids(self::all($bob, '/combos')));
		self::assertSame(200, $bob->get("/combos/$outermost/items")->status);
		self::assertSame(204, self::as('carol')->delete("/grants/$carolToBob")->status);
		self::assertSame([$plain], self::ids(self::all($bob, '/combos')));

		// The rule holds for the author as well: without the item, no
		// combo, until the item can be seen again.
		self::assertSame(204, self::as('carol')->delete("/grants/$carolToAlice")->status);
		self::assertSame([$plain], self::ids(self::all($alice, '/combos')));
		self::assertError(404, 'not_found', $alice->get("/combos/$mixed"));
		self::grant('carol', 'user', 'alice', 'view');
		self::assertCount(4, self::all($alice, '/combos'));

		// carol deletes her item: it leaves alice's combo, which is then
		// there for bob.
		self::assertSame(204, self::as('carol')->delete("/items/$carols")->status);
		self::assertSame([$own], array_column($alice->get("/combos/$mixed/items")->json()['items'], 'item'));
		self::assertCount(4, self::all($bob, '/combos'));
	}

	public function testAGranteeMakesCombosOnlyWithThePermission(): void {
		$wardrobe = self::wardrobeId('alice');
		$item = self::item();
		$combo = self::combo([self::itemMember($item)]);
		$grant = self::grant('alice', 'user', 'bob', 'view');
		$bob = self::as('bob');
		$mine = self::item([], 'bob');

		self::assertSame(200, $bob->get("/combos/$combo/items")->status);
		self::assertError(403, 'forbidden', $bob->put("/combos/$combo", ['name' => 'Renamed']));
		self::assertError(403, 'forbidden', $bob->delete("/combos/$combo"));
		// In his own wardrobe he may use what he sees of alice's.
		$own = $bob->put('/combos/' . self::uuid(), ['name' => 'Borrowed', 'members' => [self::itemMember($item), self::itemMember($mine)]]);
		self::assertSame(201, $own->status, $own->body);
		self::assertSame(self::wardrobeId('bob'), $own->json()['wardrobe']);
		self::assertSame([$wardrobe, self::wardrobeId('bob')], array_column($own->json()['members'], 'item_wardrobe'));
		// Which alice doesn't see: it is in his wardrobe.
		self::assertSame([$combo], self::ids(self::all(self::as('alice'), '/combos')));

		self::assertSame(204, self::as('alice')->delete("/grants/$grant")->status);
		// Without the grant his own combo is hidden from him too.
		self::assertSame([], self::all($bob, '/combos'));
		self::grant('alice', 'user', 'bob', 'edit');
		self::assertCount(2, self::all($bob, '/combos'));
		self::assertSame('Renamed', $bob->put("/combos/$combo", ['name' => 'Renamed'])->json()['name']);
		$made = $bob->put('/combos/' . self::uuid(), ['wardrobe' => $wardrobe, 'name' => 'Hers']);
		self::assertSame(201, $made->status, $made->body);
	}
}

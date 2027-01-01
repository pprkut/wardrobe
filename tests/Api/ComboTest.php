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
			['id' => $members[0]['id'], 'type' => 'item', 'missing' => false, 'item' => $shirt, 'item_wardrobe' => $wardrobe, 'combo' => null, 'combo_wardrobe' => null,
				'category' => null, 'layer' => $layer, 'keep_layers' => true, 'placement' => $placement],
			['id' => $members[1]['id'], 'type' => 'combo', 'missing' => false, 'item' => null, 'item_wardrobe' => null, 'combo' => $basics, 'combo_wardrobe' => $wardrobe,
				'category' => null, 'layer' => null, 'keep_layers' => false, 'placement' => null],
			['id' => $members[2]['id'], 'type' => 'slot', 'missing' => false, 'item' => null, 'item_wardrobe' => null, 'combo' => null, 'combo_wardrobe' => null,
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

	public function testCombosThatHoldNextToNothingAreTakenApartAsFast(): void {
		$alice = self::as('alice');
		$levels = 40;
		// Nothing at all, each level twice in the next.
		$empty = self::combo([]);
		for ($i = 0; $i < $levels; $i++) {
			$empty = self::combo([self::comboMember($empty), self::comboMember($empty)]);
		}
		self::assertSame(['items' => [], 'slots' => [], 'missing' => []], $alice->get("/combos/$empty/items")->json());

		// One item without a layer, each level a block in the next.
		$item = self::item(['category' => self::make('/categories', ['name' => 'Loose things'])]);
		$block = self::combo([self::itemMember($item)]);
		for ($i = 0; $i < $levels; $i++) {
			$block = self::combo([self::comboMember($block, ['keep_layers' => false])]);
		}
		$items = $alice->get("/combos/$block/items")->json()['items'];
		self::assertSame([$item], array_column($items, 'item'));
		self::assertNull($items[0]['layer']);
		self::assertCount($levels + 1, $items[0]['path']);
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

	/**
	 * The examples that clients take combos apart with, before they are
	 * stored (`api/fixtures/combo-items.json`).
	 */
	public function testTheFlattenedListIsAsTheExamplesForClientsSay(): void {
		$world = json_decode((string)file_get_contents(__DIR__ . '/../../api/fixtures/combo-items.json'), true, 512, JSON_THROW_ON_ERROR);
		$users = array_combine($world['wardrobes'], ['alice', 'bob']);
		$wardrobes = array_map(self::wardrobeId(...), $users);
		self::grant('bob', 'user', 'alice');
		$ids = [];
		foreach ($world['layers'] as $one) {
			$ids[$one['id']] = self::make('/layers', ['name' => $one['id'], 'position' => $one['position']], $users[$one['wardrobe']]);
		}
		foreach ($world['categories'] as $one) {
			$layer = $one['default_layer'];
			$ids[$one['id']] = self::make('/categories', ['name' => $one['id'], 'default_layer' => $layer === null ? null : $ids[$layer]], $users[$one['wardrobe']]);
		}
		$home = [];
		foreach ($world['items'] as $one) {
			$home[$one['id']] = $wardrobes[$one['wardrobe']];
			$ids[$one['id']] = self::item(['name' => $one['id'], 'category' => $ids[$one['category']]], $users[$one['wardrobe']]);
		}
		foreach ($world['combos'] as $one) {
			$home[$one['id']] = $wardrobes[$one['wardrobe']];
			$members = [];
			foreach ($one['members'] as $member) {
				$type = $member['type'];
				$ids[$one['id'] . '/' . $member['id']] = self::uuid();
				$thing = $member[$type === 'slot' ? 'category' : $type];
				$members[] = ['id' => $ids[$one['id'] . '/' . $member['id']], 'type' => $type, 'keep_layers' => $member['keep_layers'] ?? true]
					+ (isset($member['layer']) ? ['layer' => $ids[$member['layer']]] : [])
					+ ($type === 'slot' ? ['category' => $ids[$thing]] : [$type => $ids[$thing], "{$type}_wardrobe" => $home[$thing]]);
			}
			$ids[$one['id']] = self::combo($members, $users[$one['wardrobe']], ['name' => $one['id']]);
		}

		$combos = array_column($world['combos'], null, 'id');
		// The ids of a path are those of the members of one combo after
		// the other.
		$path = static function (string $combo, string $path) use ($combos, $ids): array {
			$result = [];
			foreach (explode('/', $path) as $id) {
				$result[] = $ids["$combo/$id"];
				$combo = array_column($combos[$combo]['members'], null, 'id')[$id]['combo'] ?? '';
			}
			return $result;
		};
		foreach ($world['expected'] as $combo => $expected) {
			$flat = self::as('alice')->get("/combos/{$ids[$combo]}/items")->json();
			foreach (['items' => 'item', 'slots' => 'category'] as $list => $key) {
				self::assertSame(
					array_map(static fn (array $one): array => [$path($combo, $one[0]), $ids[$one[1]], $one[2] === null ? null : $ids[$one[2]]], $expected[$list]),
					array_map(static fn (array $one): array => [$one['path'], $one[$key], $one['layer']['id'] ?? null], $flat[$list]),
					"$combo: $list",
				);
			}
			self::assertSame([], $flat['missing']);
		}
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
		// The combos that hold it changed for those who keep a copy.
		self::assertNotSame($retired['etag'], $before['etag']);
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

	public function testAComboMayHoldItemsOfOtherWardrobesAndExistsForOthersOnlyIfTheySeeThemAll(): void {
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

		// alice, whose combos they are, keeps them without the item.
		self::assertSame(204, self::as('carol')->delete("/grants/$carolToAlice")->status);
		self::assertCount(4, self::all($alice, '/combos'));
		self::assertSame([$plain], self::ids(self::all($bob, '/combos')));
		self::grant('carol', 'user', 'alice', 'view');
		self::assertCount(4, self::all($alice, '/combos'));

		// carol deletes her item: it leaves alice's combo, which is then
		// there for bob.
		self::assertSame(204, self::as('carol')->delete("/items/$carols")->status);
		self::assertSame([$own], array_column($alice->get("/combos/$mixed/items")->json()['items'], 'item'));
		self::assertCount(4, self::all($bob, '/combos'));
	}

	public function testWhatTheOwnerOfAComboCanNoLongerSeeIsAGapInIt(): void {
		$alice = self::as('alice');
		$carol = self::as('carol');
		$own = self::item();
		$hat = self::item(['name' => 'A borrowed hat'], 'carol');
		$carolsCombo = self::combo([self::itemMember($hat)], 'carol', ['name' => 'Of the hat']);
		$grant = self::grant('carol', 'user', 'alice', 'view');
		$layer = self::all($alice, '/layers')[0]['id'];
		$outfit = self::combo([
			self::itemMember($own),
			self::itemMember($hat, ['layer' => $layer, 'placement' => ['x' => 0.25, 'y' => 0.1, 'scale' => 1, 'rotation' => 0, 'z' => 1]]),
			self::comboMember($carolsCombo),
		], 'alice', ['listed' => true]);
		$outer = self::combo([self::comboMember($outfit)]);
		$before = $alice->get("/combos/$outfit")->json();
		self::assertSame([false, false, false], array_column($before['members'], 'missing'));
		self::assertSame([], $alice->get("/combos/$outfit/items")->json()['missing']);

		self::assertSame(204, $carol->delete("/grants/$grant")->status);
		$shown = $alice->get("/combos/$outfit");
		$gaps = $shown->json();
		self::assertSame([false, true, true], array_column($gaps['members'], 'missing'));
		// The place in the outfit is alice's, and stays.
		$expected = ['missing' => true, 'item' => null, 'item_wardrobe' => null] + $before['members'][1];
		self::assertEquals($expected, $gaps['members'][1]);
		self::assertNull($gaps['members'][2]['combo']);
		self::assertNull($gaps['members'][2]['combo_wardrobe']);
		self::assertSame(2, $gaps['unavailable_items']);
		self::assertSame(2, $alice->get("/combos/$outer")->json()['unavailable_items']);
		self::assertNotSame($before['etag'], $gaps['etag']);
		$flat = $alice->get("/combos/$outer/items");
		self::assertSame([$own], array_column($flat->json()['items'], 'item'));
		self::assertSame([$layer, null], array_map(static fn (array $gap): ?string => $gap['layer']['id'] ?? null, $flat->json()['missing']));
		// Nothing of what is carol's is in any answer.
		$list = $alice->get('/combos');
		foreach ([$hat, $carolsCombo, self::wardrobeId('carol'), 'hat'] as $carols) {
			foreach ([$shown, $flat, $list] as $answer) {
				self::assertStringNotContainsString($carols, $answer->body);
			}
		}
		self::assertSame([], self::all($alice, '/combos', ['item' => $hat]));

		// What carol does with the hat can't be told from the outfit.
		$item = $carol->get("/items/$hat")->json();
		self::assertSame(200, $carol->put("/items/$hat", ['state' => 'retired', 'name' => 'Old'] + $item)->status);
		self::assertSame($shown->body, $alice->get("/combos/$outfit")->body);
		self::assertSame($list->body, $alice->get('/combos')->body);
		self::assertSame(200, $carol->put("/items/$hat", $item)->status);

		// The outfit can be changed around the gaps, which stay.
		self::assertError(412, 'etag_mismatch', $alice->put("/combos/$outfit", $gaps, ['If-Match' => '"' . $before['etag'] . '"']));
		$renamed = $alice->put("/combos/$outfit", ['name' => 'Renamed'] + $gaps, ['If-Match' => '"' . $gaps['etag'] . '"']);
		self::assertSame(200, $renamed->status, $renamed->body);
		self::assertSame($gaps['members'], $renamed->json()['members']);

		// A gap is kept where it is, and can't be put anywhere else; the
		// id of the hat is no more than any other id.
		foreach (['/combos/' . self::uuid(), "/combos/$outer"] as $elsewhere) {
			$refused = $alice->put($elsewhere, ['name' => 'Copy', 'members' => $gaps['members']]);
			self::assertSame(422, $refused->status, $refused->body);
			self::assertSame(['members.1.item', 'members.2.combo'], array_keys($refused->json()['fields']));
		}
		$real = $alice->put("/combos/$outfit", ['name' => 'Renamed', 'members' => [['item' => $hat] + $gaps['members'][1]]]);
		$imagined = $alice->put("/combos/$outfit", ['name' => 'Renamed', 'members' => [['item' => self::uuid()] + $gaps['members'][1]]]);
		self::assertSame(422, $real->status, $real->body);
		self::assertSame($imagined->body, $real->body);

		// With the grant everything is there again, as it was.
		$again = self::grant('carol', 'user', 'alice', 'view');
		self::assertSame($before['members'], $alice->get("/combos/$outfit")->json()['members']);
		self::assertSame(204, $carol->delete("/grants/$again")->status);

		// A gap can be filled or removed, and goes with the item.
		$filled = $alice->put("/combos/$outfit", ['name' => 'Filled', 'members' => [
			$gaps['members'][1], ['item' => $own, 'type' => 'item', 'combo' => null] + $gaps['members'][2],
		]]);
		self::assertSame(200, $filled->status, $filled->body);
		self::assertSame([true, false], array_column($filled->json()['members'], 'missing'));
		self::assertSame(204, $carol->delete("/items/$hat")->status);
		self::assertSame([$own], array_column($alice->get("/combos/$outfit")->json()['members'], 'item'));
		self::assertSame(204, $alice->delete("/combos/$outfit")->status);
	}

	public function testAGapOfOnesOwnComboHidesTheCombosOfOthersThatHoldIt(): void {
		$alice = self::as('alice');
		$bob = self::as('bob');
		$hat = self::item([], 'carol');
		$carolToAlice = self::grant('carol', 'user', 'alice', 'view');
		$carolToBob = self::grant('carol', 'user', 'bob', 'view');
		$bobToAlice = self::grant('bob', 'user', 'alice', 'view');
		self::grant('alice', 'user', 'bob', 'edit');
		$bobs = self::combo([self::itemMember($hat)], 'bob');
		$around = self::combo([self::comboMember($bobs)]);
		self::assertSame(200, $bob->get("/combos/$around")->status);

		self::assertSame(204, self::as('carol')->delete("/grants/$carolToBob")->status);
		// His own combo has a gap, and alice's that holds it is not his.
		self::assertSame([$bobs], self::ids(self::all($bob, '/combos')));
		self::assertError(404, 'not_found', $bob->get("/combos/$around"));
		self::assertError(404, 'not_found', $bob->get("/combos/$around/items"));
		// alice sees both.
		self::assertEqualsCanonicalizing([$bobs, $around], self::ids(self::all($alice, '/combos')));

		// Without carol's grant bob's combo doesn't exist for alice: hers
		// has one gap, whatever is in his.
		self::assertSame(204, self::as('carol')->delete("/grants/$carolToAlice")->status);
		self::assertSame([$around], self::ids(self::all($alice, '/combos')));
		$gap = $alice->get("/combos/$around")->json();
		self::assertSame([[true, null]], array_map(static fn (array $member): array => [$member['missing'], $member['combo']], $gap['members']));
		self::assertSame(204, self::as('bob')->delete("/grants/$bobToAlice")->status);
		self::assertSame($gap, $alice->get("/combos/$around")->json());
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
		// Without the grant his own combo is left, with a gap.
		$left = self::all($bob, '/combos');
		self::assertSame([$own->json()['id']], self::ids($left));
		self::assertSame([null, $mine], array_column($left[0]['members'], 'item'));
		self::grant('alice', 'user', 'bob', 'edit');
		self::assertCount(2, self::all($bob, '/combos'));
		self::assertSame('Renamed', $bob->put("/combos/$combo", ['name' => 'Renamed'])->json()['name']);
		$made = $bob->put('/combos/' . self::uuid(), ['wardrobe' => $wardrobe, 'name' => 'Hers']);
		self::assertSame(201, $made->status, $made->body);
	}
}

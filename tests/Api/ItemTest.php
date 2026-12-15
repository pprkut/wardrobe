<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: Copyright 2026  Heinz Wiesinger, Amsterdam, The Netherlands
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Wardrobe\Tests\Api;

use OCA\Wardrobe\Tests\Support\ApiTestCase;

/**
 * Items (docs/spec.md §5): fields, attribute values and orphans, states
 * and their history, and the list with its filters (§10).
 */
final class ItemTest extends ApiTestCase {
	public function testAnItemHasItsFields(): void {
		$alice = self::as('alice');
		$category = self::make('/categories', ['name' => 'Sport']);
		$place = self::make('/storage-places', ['name' => 'Hall cupboard']);
		$body = [
			'name' => 'Blue running jacket',
			'category' => $category,
			'quantity' => 2,
			'brand' => 'Northwind',
			'size_label' => 'M / 40',
			'colours' => [['name' => 'Blue', 'rgb' => '#2060c0'], ['name' => 'White', 'rgb' => null]],
			'materials' => [['material' => 'Polyester', 'percentage' => 88], ['material' => 'Elastane', 'percentage' => 12]],
			'tags' => ['rain', 'reflective'],
			'notes' => 'Runs small.',
			'storage_place' => $place,
			'purchase' => ['date' => '2026-03-01', 'price' => 7995, 'currency' => 'EUR', 'shop' => 'Corner shop', 'second_hand' => true],
			'state' => 'stored',
			'state_note' => 'Until spring',
			'state_since' => '2026-10-01',
		];
		$id = self::uuid();

		$made = $alice->put("/items/$id", $body);

		self::assertSame(201, $made->status, $made->body);
		$item = $made->json();
		foreach ($body as $key => $value) {
			self::assertSame($value, $item[$key], $key);
		}
		self::assertSame(self::wardrobeId('alice'), $item['wardrobe']);
		self::assertNull($item['retired_reason']);
		self::assertSame([], $item['attributes']);
		self::assertSame([], $item['orphaned']);
		self::assertSame(0, $item['open_conditions']);
		self::assertNull($item['photo']);
		self::assertSame($item, $alice->get("/items/$id")->json());
		// Sent back as it was read, nothing changes.
		$again = $alice->put("/items/$id", $item);
		self::assertSame(200, $again->status, $again->body);
		self::assertSame($item['etag'], $again->json()['etag']);
	}

	public function testOnlyTheCategoryIsRequired(): void {
		$id = self::item();

		$item = self::as('alice')->get("/items/$id")->json();

		self::assertNull($item['name']);
		self::assertSame(1, $item['quantity']);
		self::assertSame('active', $item['state']);
		self::assertSame(gmdate('Y-m-d'), $item['state_since']);
		self::assertSame([], $item['colours']);
		self::assertSame([], $item['materials']);
		self::assertSame([], $item['tags']);
		self::assertSame(['date' => null, 'price' => null, 'currency' => null, 'shop' => null, 'second_hand' => false], $item['purchase']);
	}

	public function testWhatIsWrongWithAnItemIsNamedByItsMember(): void {
		$alice = self::as('alice');
		$category = self::all($alice, '/categories')[0]['id'];
		$bobs = self::all(self::as('bob'), '/categories')[0]['id'];
		$bobsPlace = self::make('/storage-places', ['name' => 'Attic'], 'bob');
		self::grant('bob', 'user', 'alice', 'edit');
		$id = self::uuid();

		foreach ([
			'category' => [[], ['category' => self::uuid()], ['category' => $bobs], ['category' => 'shirts']],
			'quantity' => [['quantity' => 0], ['quantity' => '2']],
			'storage_place' => [['storage_place' => $bobsPlace], ['storage_place' => self::uuid()]],
			'colours' => [['colours' => 'blue'], ['colours' => array_fill(0, 21, ['name' => 'Blue'])]],
			'colours.0' => [['colours' => ['blue']]],
			'colours.0.name' => [['colours' => [['rgb' => '#000000']]]],
			'colours.1.rgb' => [['colours' => [['name' => 'Blue'], ['name' => 'Red', 'rgb' => 'red']]]],
			'materials.0.percentage' => [['materials' => [['material' => 'Wool', 'percentage' => 101]]]],
			'materials.0.material' => [['materials' => [['percentage' => 50]]]],
			'tags.1' => [['tags' => ['rain', 7]], ['tags' => ['rain', str_repeat('t', 65)]]],
			'purchase' => [['purchase' => 'cheap']],
			'purchase.currency' => [['purchase' => ['price' => 100]], ['purchase' => ['price' => 100, 'currency' => 'eur']]],
			'purchase.price' => [['purchase' => ['price' => -1, 'currency' => 'EUR']], ['purchase' => ['price' => 9.99, 'currency' => 'EUR']]],
			'purchase.date' => [['purchase' => ['date' => 'last year']]],
			'purchase.second_hand' => [['purchase' => ['second_hand' => 'yes']]],
			'state' => [['state' => 'lost']],
			'retired_reason' => [['state' => 'retired', 'retired_reason' => 'eaten']],
			'state_since' => [['state_since' => '2026-13-01']],
			'attributes' => [['attributes' => ['a', 'b']]],
			'notes' => [['notes' => str_repeat('n', 10_001)]],
		] as $member => $bodies) {
			foreach ($bodies as $body) {
				$response = $alice->put("/items/$id", $body + ($member === 'category' ? [] : ['category' => $category]));
				self::assertError(422, 'validation_failed', $response);
				self::assertSame([$member], array_keys($response->json()['fields']), $member . ': ' . $response->body);
			}
		}
		self::assertError(404, 'not_found', $alice->get("/items/$id"));
		// What was sent is not repeated in the answer.
		$response = $alice->put("/items/$id", ['category' => $category, 'state' => 'a-private-note']);
		self::assertStringNotContainsString('a-private-note', $response->body);
	}

	public function testTheValuesOfAttributesAreCheckedAgainstTheCategoryAndThoseAboveIt(): void {
		$alice = self::as('alice');
		$parent = self::make('/categories', ['name' => 'Sport']);
		$category = self::make('/categories', ['name' => 'Running', 'parent' => $parent]);
		$sibling = self::make('/categories', ['name' => 'Swimming', 'parent' => $parent]);
		$options = [['value' => 'low', 'label' => 'Low'], ['value' => 'high', 'label' => 'High']];
		self::make('/attributes', ['category' => $parent, 'key' => 'club', 'label' => 'Club', 'type' => 'text']);
		self::make('/attributes', ['category' => $parent, 'key' => 'grip', 'label' => 'Grip', 'type' => 'choice', 'options' => $options]);
		self::make('/attributes', ['category' => $category, 'key' => 'uses', 'label' => 'Uses', 'type' => 'choices', 'options' => $options]);
		self::make('/attributes', ['category' => $category, 'key' => 'length', 'label' => 'Length', 'type' => 'measurement', 'unit' => 'cm']);
		self::make('/attributes', ['category' => $category, 'key' => 'spikes', 'label' => 'Spikes', 'type' => 'boolean']);
		self::make('/attributes', ['category' => $category, 'key' => 'since', 'label' => 'Since', 'type' => 'date']);
		self::make('/attributes', ['category' => $category, 'key' => 'pairs', 'label' => 'Pairs', 'type' => 'number']);
		self::make('/attributes', ['category' => $sibling, 'key' => 'chlorine', 'label' => 'Chlorine-proof', 'type' => 'boolean']);

		$values = ['club' => 'Harriers', 'grip' => 'high', 'length' => 71.5, 'pairs' => 2, 'since' => '2026-05-01', 'spikes' => false, 'uses' => ['low', 'high']];
		$id = self::uuid();
		$made = $alice->put("/items/$id", ['category' => $category, 'attributes' => $values]);
		self::assertSame(201, $made->status, $made->body);
		self::assertSame($values, $made->json()['attributes']);

		foreach ([
			'club' => 7, 'grip' => 'medium', 'length' => -1, 'pairs' => 'two', 'since' => 'May', 'spikes' => 'no', 'uses' => 'low',
			// Not of this category or one above it, and not defined at all.
			'chlorine' => true, 'weight' => 300,
		] as $key => $value) {
			$response = $alice->put("/items/$id", ['category' => $category, 'attributes' => [$key => $value]]);
			self::assertError(422, 'validation_failed', $response);
			self::assertSame(["attributes.$key"], array_keys($response->json()['fields']));
		}
		// A value that is null is no value.
		$cleared = $alice->put("/items/$id", ['category' => $category, 'attributes' => ['club' => null, 'grip' => 'low']]);
		self::assertSame(['grip' => 'low'], $cleared->json()['attributes']);
		self::assertSame([], $cleared->json()['orphaned']);
	}

	public function testOrphanedValuesAreKeptUntilTheUserDropsThem(): void {
		$alice = self::as('alice');
		$running = self::make('/categories', ['name' => 'Running']);
		$swimming = self::make('/categories', ['name' => 'Swimming']);
		$options = [['value' => 'low', 'label' => 'Low'], ['value' => 'high', 'label' => 'High']];
		$club = self::make('/attributes', ['category' => $running, 'key' => 'club', 'label' => 'Club', 'type' => 'text']);
		$grip = self::make('/attributes', ['category' => $running, 'key' => 'grip', 'label' => 'Grip', 'type' => 'choice', 'options' => $options]);
		self::make('/attributes', ['category' => $swimming, 'key' => 'chlorine', 'label' => 'Chlorine-proof', 'type' => 'boolean']);
		$id = self::item(['category' => $running, 'attributes' => ['club' => 'Harriers', 'grip' => 'high']]);

		// Moved to another category, as a client does: the item as read,
		// with the new category.
		$item = $alice->get("/items/$id")->json();
		$moved = $alice->put("/items/$id", ['category' => $swimming, 'attributes' => $item['attributes'] + ['chlorine' => true]] + $item);
		self::assertSame(200, $moved->status, $moved->body);
		self::assertSame(['chlorine' => true], $moved->json()['attributes']);
		self::assertSame(['club' => 'Harriers', 'grip' => 'high'], $moved->json()['orphaned']);

		// A body that says nothing about them keeps them, and so does one
		// that sends them back.
		$kept = $alice->put("/items/$id", ['category' => $swimming, 'name' => 'Trunks']);
		self::assertSame(['club' => 'Harriers', 'grip' => 'high'], $kept->json()['orphaned']);
		self::assertSame([], $kept->json()['attributes']);
		self::assertSame($kept->json()['orphaned'], $alice->put("/items/$id", $kept->json())->json()['orphaned']);
		// An orphan can't be made up or changed.
		$response = $alice->put("/items/$id", ['category' => $swimming, 'attributes' => ['club' => 'Other']]);
		self::assertSame(['attributes.club'], array_keys($response->json()['fields']));

		// Moved back, the values are values again.
		$back = $alice->put("/items/$id", ['category' => $running]);
		self::assertSame(['club' => 'Harriers', 'grip' => 'high'], $back->json()['attributes']);
		self::assertSame([], $back->json()['orphaned']);

		// An option that goes orphans its values, a definition that is
		// deleted too.
		self::assertSame(200, $alice->put("/attributes/$grip", ['category' => $running, 'key' => 'grip', 'label' => 'Grip', 'type' => 'choice', 'options' => [$options[0]]])->status);
		self::assertSame(204, $alice->delete("/attributes/$club")->status);
		$item = $alice->get("/items/$id")->json();
		self::assertSame([], $item['attributes']);
		self::assertSame(['club' => 'Harriers', 'grip' => 'high'], $item['orphaned']);
		$inList = self::all($alice, '/items')[0];
		self::assertSame($item['orphaned'], $inList['orphaned']);

		// The user decides: one is dropped, then the other.
		$dropped = $alice->put("/items/$id", ['orphaned' => ['grip' => 'high']] + $item);
		self::assertSame(['grip' => 'high'], $dropped->json()['orphaned']);
		$dropped = $alice->put("/items/$id", ['orphaned' => []] + $item);
		self::assertSame([], $dropped->json()['orphaned']);
		self::assertSame([], $alice->get("/items/$id")->json()['orphaned']);
	}

	public function testAChangeOfStateIsRecordedWithItsDate(): void {
		$alice = self::as('alice');
		$id = self::item(['state_since' => '2026-01-10']);
		$item = $alice->get("/items/$id")->json();

		$alice->put("/items/$id", ['name' => 'Renamed'] + $item);
		$lent = $alice->put("/items/$id", ['state' => 'lent', 'state_note' => 'To a neighbour', 'state_since' => '2026-02-01'] + $item);
		self::assertSame('lent', $lent->json()['state']);
		$back = $alice->put("/items/$id", ['state' => 'active', 'state_since' => null] + $item);
		self::assertSame(gmdate('Y-m-d'), $back->json()['state_since']);
		$retired = $alice->put("/items/$id", ['state' => 'retired', 'state_since' => '2026-12-01'] + $item);
		self::assertSame('other', $retired->json()['retired_reason']);
		$sold = $alice->put("/items/$id", ['state' => 'retired', 'retired_reason' => 'sold', 'state_since' => '2026-12-01'] + $item);
		self::assertSame('sold', $sold->json()['retired_reason']);

		$history = self::all($alice, "/items/$id/states");
		self::assertSame(
			[
				['active', null, null, '2026-01-10'],
				['lent', 'To a neighbour', null, '2026-02-01'],
				['active', null, null, gmdate('Y-m-d')],
				['retired', null, 'other', '2026-12-01'],
				['retired', null, 'sold', '2026-12-01'],
			],
			array_map(static fn (array $state): array => [$state['state'], $state['state_note'], $state['retired_reason'], $state['since']], $history),
		);
		self::assertError(404, 'not_found', $alice->get('/items/' . self::uuid() . '/states'));
		// The reason belongs to "retired" alone.
		$active = $alice->put("/items/$id", ['state' => 'active', 'retired_reason' => 'sold'] + $item);
		self::assertNull($active->json()['retired_reason']);
	}

	public function testRetiredItemsAreLeftOutOfTheNormalList(): void {
		$alice = self::as('alice');
		$active = self::item();
		$wanted = self::item(['state' => 'wanted']);
		$retired = self::item(['state' => 'retired', 'retired_reason' => 'donated']);

		self::assertEqualsCanonicalizing([$active, $wanted], self::ids(self::all($alice, '/items')));
		self::assertSame([$retired], self::ids(self::all($alice, '/items', ['state' => 'retired'])));
		self::assertEqualsCanonicalizing([$wanted, $retired], self::ids(self::all($alice, '/items', ['state' => 'wanted,retired'])));
		self::assertEqualsCanonicalizing([$active, $wanted, $retired], self::ids(self::all($alice, '/items', ['state' => 'all'])));
		self::assertSame(200, $alice->get("/items/$retired")->status);
		self::assertError(400, 'bad_request', $alice->get('/items', ['state' => 'lost']));
	}

	public function testTheListFilters(): void {
		$alice = self::as('alice');
		$sport = self::make('/categories', ['name' => 'Sport']);
		$running = self::make('/categories', ['name' => 'Running', 'parent' => $sport]);
		$shoes = self::make('/categories', ['name' => 'Running shoes', 'parent' => $running]);
		$other = self::make('/categories', ['name' => 'Costumes']);
		$room = self::make('/storage-places', ['name' => 'Bedroom']);
		$shelf = self::make('/storage-places', ['name' => 'Shelf', 'parent' => $room]);
		$options = [['value' => 'low', 'label' => 'Low'], ['value' => 'high', 'label' => 'High']];
		self::make('/attributes', ['category' => $sport, 'key' => 'grip', 'label' => 'Grip', 'type' => 'choice', 'options' => $options]);
		self::make('/attributes', ['category' => $sport, 'key' => 'uses', 'label' => 'Uses', 'type' => 'choices', 'options' => $options]);
		self::make('/attributes', ['category' => $sport, 'key' => 'spikes', 'label' => 'Spikes', 'type' => 'boolean']);
		self::make('/attributes', ['category' => $sport, 'key' => 'pairs', 'label' => 'Pairs', 'type' => 'number']);

		$jacket = self::item(['category' => $running, 'name' => 'Blue jacket', 'brand' => 'Northwind', 'tags' => ['rain', 'Reflective'],
			'colours' => [['name' => 'Blue', 'rgb' => '#2060c0']], 'storage_place' => $room, 'attributes' => ['grip' => 'low', 'uses' => ['low', 'high'], 'pairs' => 2]]);
		$trainers = self::item(['category' => $shoes, 'name' => 'Trainers', 'brand' => 'Southwind', 'tags' => ['rain'], 'notes' => 'The blue laces are spare.',
			'colours' => [['name' => 'Red'], ['name' => 'blue']], 'storage_place' => $shelf, 'attributes' => ['grip' => 'high', 'spikes' => true]]);
		$cape = self::item(['category' => $other, 'name' => 'Cape', 'brand' => 'northwind', 'materials' => [['material' => 'Velvet']]]);
		self::make('/conditions', ['item' => $trainers, 'kind' => 'damaged']);
		self::make('/conditions', ['item' => $cape, 'kind' => 'other', 'resolved_at' => gmdate('Y-m-d')]);

		$list = static fn (array $query): array => self::ids(self::all($alice, '/items', $query + ['sort' => 'name']));
		self::assertSame([$jacket, $cape, $trainers], $list([]));
		self::assertSame([$jacket, $trainers], $list(['category' => $sport]));
		self::assertSame([$jacket, $trainers], $list(['category' => $running]));
		self::assertSame([$trainers], $list(['category' => $shoes]));
		self::assertSame([], $list(['category' => self::uuid()]));
		self::assertSame([$jacket, $trainers], $list(['tag' => 'RAIN']));
		self::assertSame([$jacket], $list(['tag' => 'reflective']));
		self::assertSame([$jacket, $trainers], $list(['colour' => 'blue']));
		self::assertSame([$trainers], $list(['colour' => 'Red']));
		self::assertSame([$jacket, $cape], $list(['brand' => 'Northwind']));
		self::assertSame([$jacket, $trainers], $list(['storage_place' => $room]));
		self::assertSame([$trainers], $list(['storage_place' => $shelf]));
		self::assertSame([$trainers], $list(['condition' => 'open']));
		self::assertSame([$jacket, $cape], $list(['condition' => 'none']));
		self::assertSame([$jacket], $list(['attr' => ['grip' => 'low']]));
		self::assertSame([$jacket], $list(['attr' => ['uses' => 'high']]));
		self::assertSame([$trainers], $list(['attr' => ['spikes' => 'true']]));
		self::assertSame([$jacket], $list(['attr' => ['pairs' => '2']]));
		self::assertSame([], $list(['attr' => ['grip' => 'low', 'spikes' => 'true']]));
		self::assertSame([], $list(['attr' => ['unknown' => 'x']]));
		self::assertSame([$jacket, $trainers], $list(['q' => 'BLUE']));
		self::assertSame([$trainers], $list(['q' => 'blue laces']));
		self::assertSame([$cape], $list(['q' => 'velv']));
		self::assertSame([$jacket], $list(['q' => 'north', 'tag' => 'rain', 'category' => $sport]));
		self::assertSame(1, self::all($alice, '/items', ['condition' => 'open'])[0]['open_conditions']);

		self::assertError(400, 'bad_request', $alice->get('/items', ['condition' => 'bad']));
		self::assertError(400, 'bad_request', $alice->get('/items', ['attr' => 'grip']));
		self::assertError(400, 'bad_request', $alice->get('/items', ['sort' => 'price']));
	}

	public function testTheListSortsAndPages(): void {
		$alice = self::as('alice');
		$b = self::item(['name' => 'b', 'brand' => 'Zed', 'purchase' => ['date' => '2026-02-01']]);
		$a = self::item(['name' => 'A', 'brand' => 'Yan']);
		$c = self::item(['name' => 'c', 'purchase' => ['date' => '2026-01-01']]);
		$unnamed = self::item(['brand' => 'Xen']);
		self::assertSame(200, $alice->put("/items/$b", ['notes' => 'Changed'] + $alice->get("/items/$b")->json())->status);

		$list = static fn (string $sort): array => self::ids(self::all($alice, '/items', ['sort' => $sort, 'limit' => 3]));
		self::assertSame([$unnamed, $c, $a, $b], $list('-created_at'));
		self::assertSame($list('-created_at'), self::ids(self::all($alice, '/items')));
		self::assertSame([$b, $a, $c, $unnamed], $list('created_at'));
		self::assertSame($b, $list('-updated_at')[0]);
		self::assertSame([$a, $b, $c, $unnamed], $list('name'));
		self::assertSame([$c, $b, $a, $unnamed], $list('-name'));
		self::assertSame([$unnamed, $a, $b, $c], $list('brand'));
		self::assertSame([$c, $b], array_slice($list('purchase_date'), 0, 2));
		self::assertSame([$b, $c], array_slice($list('-purchase_date'), 0, 2));

		$first = $alice->get('/items', ['limit' => 3, 'sort' => 'name'])->json();
		self::assertCount(3, $first['items']);
		self::assertNotNull($first['next_cursor']);
		$second = $alice->get('/items', ['limit' => 3, 'sort' => 'name', 'cursor' => $first['next_cursor']])->json();
		self::assertSame([$unnamed], self::ids($second['items']));
		self::assertNull($second['next_cursor']);
	}

	public function testSharedItemsAreListedWithOnesOwnAndCanBeFilteredOut(): void {
		$mine = self::item([], 'bob');
		$alices = self::item();
		$carols = self::item([], 'carol');
		$grant = self::grant('alice', 'user', 'bob', 'view');
		self::grant('carol', 'user', 'bob', 'view');
		$bob = self::as('bob');

		// One list, in one order, whoever owns what.
		self::assertSame([$carols, $alices, $mine], self::ids(self::all($bob, '/items')));
		self::assertSame([$mine, $alices, $carols], self::ids(self::all($bob, '/items', ['sort' => 'created_at'])));
		self::assertSame([$mine], self::ids(self::all($bob, '/items', ['mine' => 'true'])));
		self::assertSame([$alices], self::ids(self::all($bob, '/items', ['owner' => 'alice'])));
		self::assertSame([$carols], self::ids(self::all($bob, '/items', ['wardrobe' => self::wardrobeId('carol')])));
		self::assertSame([], self::all($bob, '/items', ['owner' => 'dave']));
		self::assertSame(self::wardrobeId('alice'), $bob->get("/items/$alices")->json()['wardrobe']);

		// Merged, alice's count as his own.
		self::assertSame(200, $bob->patch('/received-grants/' . self::wardrobeId('alice') . "/$grant", ['merged' => true])->status);
		self::assertSame([$alices, $mine], self::ids(self::all($bob, '/items', ['mine' => 'true'])));
	}

	public function testAGranteeEditsItemsOnlyWithThePermission(): void {
		$wardrobe = self::wardrobeId('alice');
		$id = self::item(['name' => 'Jacket']);
		$item = self::as('alice')->get("/items/$id")->json();
		$grant = self::grant('alice', 'user', 'bob', 'view');
		$bob = self::as('bob');

		self::assertError(403, 'forbidden', $bob->put("/items/$id", ['name' => 'Coat'] + $item));
		self::assertError(403, 'forbidden', $bob->delete("/items/$id"));
		self::assertError(403, 'forbidden', $bob->put('/items/' . self::uuid(), ['wardrobe' => $wardrobe, 'category' => $item['category']]));
		self::assertError(403, 'forbidden', $bob->put('/conditions/' . self::uuid(), ['item' => $id, 'kind' => 'damaged']));

		self::assertSame(204, self::as('alice')->delete("/grants/$grant")->status);
		self::grant('alice', 'user', 'bob', 'edit');
		self::assertSame('Coat', $bob->put("/items/$id", ['name' => 'Coat'] + $item)->json()['name']);
		$new = self::uuid();
		$made = $bob->put("/items/$new", ['wardrobe' => $wardrobe, 'category' => $item['category']]);
		self::assertSame(201, $made->status, $made->body);
		self::assertSame($wardrobe, $made->json()['wardrobe']);
		// A condition goes where its item is, without being told.
		$condition = $bob->put('/conditions/' . self::uuid(), ['item' => $id, 'kind' => 'damaged']);
		self::assertSame(201, $condition->status, $condition->body);
		self::assertSame($wardrobe, $condition->json()['wardrobe']);
		self::assertSame(204, $bob->delete("/items/$new")->status);
	}

	public function testWhatItemsUseCanNotBeDeleted(): void {
		$alice = self::as('alice');
		$category = self::make('/categories', ['name' => 'Sport']);
		$place = self::make('/storage-places', ['name' => 'Bedroom']);
		$first = self::item(['category' => $category, 'storage_place' => $place]);
		$second = self::item(['category' => $category, 'state' => 'retired']);

		$response = $alice->delete("/categories/$category");
		self::assertError(409, 'in_use', $response);
		self::assertSame(2, $response->json()['count']);
		$response = $alice->delete("/storage-places/$place");
		self::assertError(409, 'in_use', $response);
		self::assertSame(1, $response->json()['count']);

		self::assertSame(204, $alice->delete("/items/$first")->status);
		self::assertSame(204, $alice->delete("/items/$second")->status);
		self::assertSame(204, $alice->delete("/categories/$category")->status);
		self::assertSame(204, $alice->delete("/storage-places/$place")->status);
	}

	public function testConditionsAreDatedRemarksOnAnItem(): void {
		$alice = self::as('alice');
		$item = self::item();
		$other = self::item();
		$id = self::uuid();

		$made = $alice->put("/conditions/$id", ['item' => $item, 'kind' => 'damaged', 'since' => '2026-11-01', 'note' => 'A seam is open.']);
		self::assertSame(201, $made->status, $made->body);
		self::assertNull($made->json()['resolved_at']);
		$second = self::make('/conditions', ['item' => $item, 'kind' => 'no_longer_fits']);
		self::assertSame(gmdate('Y-m-d'), $alice->get("/conditions/$second")->json()['since']);
		self::make('/conditions', ['item' => $other, 'kind' => 'other']);

		$before = $alice->get("/items/$item")->json();
		self::assertSame(2, $before['open_conditions']);
		self::assertSame([$second, $id], self::ids(self::all($alice, '/conditions', ['item' => $item])));
		self::assertCount(3, self::all($alice, '/conditions'));

		$resolved = $alice->put("/conditions/$id", ['resolved_at' => '2026-11-20'] + $made->json());
		self::assertSame('2026-11-20', $resolved->json()['resolved_at']);
		$after = $alice->get("/items/$item")->json();
		self::assertSame(1, $after['open_conditions']);
		// The item changed for those who keep a copy of it.
		self::assertNotSame($before['etag'], $after['etag']);
		self::assertSame([$second], self::ids(self::all($alice, '/conditions', ['item' => $item, 'open' => 'true'])));

		foreach ([
			'item' => [['item' => self::uuid(), 'kind' => 'damaged'], ['kind' => 'damaged'], ['item' => $other, 'kind' => 'damaged']],
			'kind' => [['item' => $item], ['item' => $item, 'kind' => 'torn']],
			'since' => [['item' => $item, 'kind' => 'damaged', 'since' => 'yesterday']],
			'resolved_at' => [['item' => $item, 'kind' => 'damaged', 'since' => '2026-11-01', 'resolved_at' => '2026-10-01']],
		] as $member => $bodies) {
			foreach ($bodies as $body) {
				$response = $alice->put("/conditions/$id", $body);
				self::assertError(422, 'validation_failed', $response);
				self::assertSame([$member], array_keys($response->json()['fields']), $response->body);
			}
		}

		self::assertSame(204, $alice->delete("/conditions/$second")->status);
		self::assertSame(0, $alice->get("/items/$item")->json()['open_conditions']);
		// With the item, its conditions go.
		self::assertSame(204, $alice->delete("/items/$item")->status);
		self::assertError(404, 'not_found', $alice->get("/conditions/$id"));
		self::assertCount(1, self::all($alice, '/conditions'));
	}

	public function testEarlierValuesAreSuggested(): void {
		$alice = self::as('alice');
		self::item(['brand' => 'Northwind', 'tags' => ['rain', 'sport'], 'colours' => [['name' => 'Blue', 'rgb' => '#2060c0']], 'size_label' => 'M']);
		self::item(['brand' => 'Northwind', 'tags' => ['rain'], 'materials' => [['material' => 'Wool']], 'purchase' => ['shop' => 'Corner shop']]);
		self::item(['brand' => 'Nimbus', 'state' => 'retired', 'colours' => [['name' => 'Blue']]]);
		self::item(['brand' => 'Southwind'], 'bob');

		$values = static fn (array $query): array => array_map(
			static fn (array $one): array => [$one['value'], $one['count']],
			$alice->get('/suggestions', $query)->json()['items'],
		);
		self::assertSame([['Northwind', 2], ['Nimbus', 1]], $values(['field' => 'brand']));
		self::assertSame([['Nimbus', 1]], $values(['field' => 'brand', 'q' => 'ni']));
		self::assertSame([['rain', 2], ['sport', 1]], $values(['field' => 'tag']));
		self::assertSame([['Wool', 1]], $values(['field' => 'material']));
		self::assertSame([['Corner shop', 1]], $values(['field' => 'shop']));
		self::assertSame([['M', 1]], $values(['field' => 'size_label']));
		self::assertSame([['value' => 'Blue', 'count' => 2, 'rgb' => '#2060c0']], $alice->get('/suggestions', ['field' => 'colour'])->json()['items']);
		self::assertError(400, 'bad_request', $alice->get('/suggestions', ['field' => 'notes']));
		self::assertError(400, 'bad_request', $alice->get('/suggestions'));

		// With a grant, what is shared is suggested too.
		self::grant('bob', 'user', 'alice');
		self::assertContains(['Southwind', 1], $values(['field' => 'brand']));
		self::assertSame([['Southwind', 1]], $values(['field' => 'brand', 'wardrobe' => self::wardrobeId('bob')]));
	}
}

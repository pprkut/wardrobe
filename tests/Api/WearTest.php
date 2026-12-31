<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: Copyright 2026  Heinz Wiesinger, Amsterdam, The Netherlands
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Wardrobe\Tests\Api;

/**
 * Combos and outfits (docs/spec.md §8): members, layers, nesting, the
 * flattened list, and what happens across wardrobes (§9).
 */
use OCA\Wardrobe\Tests\Support\ApiTestCase;

/**
 * Wear events (docs/spec.md §8): what was worn is the truth, planned
 * events count for nothing, and an event is shown per item (§9).
 */
final class WearTest extends ApiTestCase {
	/**
	 * @param list<string|array<string, mixed>> $items ids, or entries
	 * @param array<string, mixed> $more
	 */
	private static function wear(array $items, string $date = '2026-03-01', string $user = 'alice', array $more = []): string {
		return self::make('/wear-events', $more + ['date' => $date, 'items' => self::entries($items)], $user);
	}

	/**
	 * @param list<string|array<string, mixed>> $items
	 * @return list<array<string, mixed>>
	 */
	private static function entries(array $items): array {
		return array_map(static fn (string|array $item): array => is_string($item) ? ['item' => $item] : $item, $items);
	}

	/**
	 * @return array<string, mixed>
	 */
	private static function itemAs(string $user, string $id): array {
		$response = self::as($user)->get("/items/$id");
		self::assertSame(200, $response->status, $response->body);
		return $response->json();
	}

	public function testWearingAnOutfitChangesNoOutfitAndCountsEachItemOnce(): void {
		$alice = self::as('alice');
		$wardrobe = self::wardrobeId('alice');
		$category = self::all($alice, '/categories')[0]['id'];
		$layer = self::all($alice, '/layers')[0]['id'];
		$shirt = self::item();
		$socks = self::item();
		$otherSocks = self::item();
		$trousers = self::item(['category' => $category]);
		// The shirt is in the outfit twice: itself, and in the nested combo.
		$basics = self::make('/combos', ['name' => 'Basics', 'members' => [
			['type' => 'item', 'item' => $socks],
			['type' => 'item', 'item' => $shirt],
		]]);
		$outfit = self::make('/combos', ['name' => 'Office', 'listed' => true, 'members' => [
			['type' => 'item', 'item' => $shirt],
			['type' => 'combo', 'combo' => $basics],
			['type' => 'slot', 'category' => $category],
		]]);
		$before = [$alice->get("/combos/$outfit")->json(), $alice->get("/combos/$basics")->json()];
		$untouched = self::itemAs('alice', $shirt);
		self::assertSame([0, null, 0, null], [$untouched['wear_count'], $untouched['last_worn'], $untouched['wears_since_care'], $untouched['cost_per_wear']]);

		// Take the outfit, fill its slot, wear other socks today.
		$flat = $alice->get("/combos/$outfit/items")->json();
		self::assertCount(2, $flat['items']);
		self::assertCount(1, $flat['slots']);
		$worn = [];
		foreach ($flat['items'] as $entry) {
			$worn[] = ['item' => $entry['item'] === $socks ? $otherSocks : $entry['item'], 'layer' => $entry['layer']['id'] ?? null];
		}
		$worn[] = ['item' => $trousers, 'layer' => $layer];
		$id = self::uuid();
		$made = $alice->put("/wear-events/$id", [
			'date' => '2026-03-02', 'time' => '08:30', 'outfit' => $outfit, 'items' => $worn,
			'note' => 'Other socks today.', 'rating' => 4, 'occasion' => 'Work',
		]);

		self::assertSame(201, $made->status, $made->body);
		$event = $made->json();
		self::assertSame(
			['2026-03-02', '08:30', 'worn', $outfit, $wardrobe, 'Other socks today.', 4, 'Work', 'alice', false],
			[$event['date'], $event['time'], $event['status'], $event['outfit'], $event['outfit_wardrobe'], $event['note'], $event['rating'], $event['occasion'], $event['logged_by'], $event['partial']],
		);
		self::assertEqualsCanonicalizing([$shirt, $otherSocks, $trousers], array_column($event['items'], 'item'));
		self::assertSame($layer, $event['items'][2]['layer']);
		self::assertSame($event, $alice->get("/wear-events/$id")->json());

		// No outfit was changed and none was made.
		self::assertSame($before, [$alice->get("/combos/$outfit")->json(), $alice->get("/combos/$basics")->json()]);
		self::assertCount(2, self::all($alice, '/combos'));
		// Each item once, and the one that was swapped out not at all.
		foreach ([$shirt => 1, $otherSocks => 1, $trousers => 1, $socks => 0] as $item => $count) {
			$now = self::itemAs('alice', $item);
			self::assertSame($count, $now['wear_count']);
			self::assertSame($count === 1 ? '2026-03-02' : null, $now['last_worn']);
		}
		// A client that has the item learns that it changed.
		self::assertNotSame($untouched['etag'], self::itemAs('alice', $shirt)['etag']);

		// Sent back as read, nothing changes.
		$again = $alice->put("/wear-events/$id", $event);
		self::assertSame(200, $again->status, $again->body);
		self::assertSame($event['etag'], $again->json()['etag']);
		// An item can't be worn twice in an event.
		$twice = $alice->put("/wear-events/$id", ['items' => [['item' => $shirt], ['item' => $shirt]]] + $event);
		self::assertError(422, 'validation_failed', $twice);
		self::assertArrayHasKey('items.1.item', $twice->json()['fields']);
		self::assertSame(1, self::itemAs('alice', $shirt)['wear_count']);
	}

	public function testPlannedEventsDontCountUntilTheyAreWorn(): void {
		$alice = self::as('alice');
		$coat = self::item(['purchase' => ['price' => 10000, 'currency' => 'EUR']]);
		$wish = self::item(['state' => 'wanted']);
		$id = self::wear([$coat, $wish], '2026-04-10', 'alice', ['status' => 'planned']);
		// A plan may be empty; something worn may not.
		self::make('/wear-events', ['date' => '2026-04-11', 'status' => 'planned']);
		self::assertError(422, 'validation_failed', $alice->put('/wear-events/' . self::uuid(), ['date' => '2026-04-11']));

		self::assertSame([0, null, null], [self::itemAs('alice', $coat)['wear_count'], self::itemAs('alice', $coat)['last_worn'], self::itemAs('alice', $coat)['cost_per_wear']]);

		// What is wanted can't have been worn.
		$event = $alice->get("/wear-events/$id")->json();
		$refused = $alice->put("/wear-events/$id", ['status' => 'worn'] + $event);
		self::assertError(422, 'validation_failed', $refused);
		self::assertSame(['items.1.item'], array_keys($refused->json()['fields']));

		$worn = $alice->put("/wear-events/$id", ['status' => 'worn', 'items' => [['item' => $coat]]] + $event);
		self::assertSame(200, $worn->status, $worn->body);
		self::assertSame([1, '2026-04-10', 10000], [self::itemAs('alice', $coat)['wear_count'], self::itemAs('alice', $coat)['last_worn'], self::itemAs('alice', $coat)['cost_per_wear']]);

		// Worn three times, the price is shared by three.
		self::wear([$coat], '2026-04-12');
		$third = self::wear([$coat], '2026-04-14');
		self::assertSame([3, '2026-04-14', 3333], [self::itemAs('alice', $coat)['wear_count'], self::itemAs('alice', $coat)['last_worn'], self::itemAs('alice', $coat)['cost_per_wear']]);
		self::assertSame($coat, self::all($alice, '/items', ['sort' => '-wear_count'])[0]['id']);
		self::assertSame($coat, self::all($alice, '/items', ['sort' => '-last_worn'])[0]['id']);

		// Planned again, or deleted, it no longer counts.
		self::assertSame(200, $alice->put("/wear-events/$id", ['status' => 'planned'] + $worn->json())->status);
		self::assertSame(2, self::itemAs('alice', $coat)['wear_count']);
		self::assertSame(204, $alice->delete("/wear-events/$third")->status);
		self::assertSame([1, '2026-04-12'], [self::itemAs('alice', $coat)['wear_count'], self::itemAs('alice', $coat)['last_worn']]);
	}

	public function testAnEventIsCheckedFieldByField(): void {
		$alice = self::as('alice');
		$item = self::item();
		$bobsLayer = self::all(self::as('bob'), '/layers')[0]['id'];

		$response = $alice->put('/wear-events/' . self::uuid(), [
			'date' => 'yesterday', 'time' => '25:00', 'status' => 'dreamt', 'rating' => 6, 'outfit' => self::uuid(),
			'items' => [['item' => self::uuid()], ['item' => $item, 'layer' => $bobsLayer], 'shirt'],
		]);

		self::assertError(422, 'validation_failed', $response);
		self::assertEqualsCanonicalizing(
			['date', 'time', 'status', 'rating', 'outfit', 'items.0.item', 'items.1.layer', 'items.2'],
			array_keys($response->json()['fields']),
		);
		self::assertSame([], self::all($alice, '/wear-events'));
	}

	public function testTheListIsNarrowedAndOrdered(): void {
		$alice = self::as('alice');
		$shirt = self::item();
		$hat = self::item();
		$outfit = self::make('/combos', ['name' => 'Walk', 'listed' => true, 'members' => [['type' => 'item', 'item' => $shirt]]]);
		$first = self::wear([$shirt], '2026-05-01', 'alice', ['occasion' => 'Work']);
		$early = self::wear([$shirt, $hat], '2026-05-03', 'alice', ['time' => '07:00', 'occasion' => 'Walk', 'outfit' => $outfit]);
		$late = self::wear([$hat], '2026-05-03', 'alice', ['time' => '19:00', 'occasion' => 'Work']);
		$plan = self::wear([$shirt], '2026-05-09', 'alice', ['status' => 'planned']);

		self::assertSame([$plan, $late, $early, $first], self::ids(self::all($alice, '/wear-events')));
		self::assertSame([$first, $early, $late, $plan], self::ids(self::all($alice, '/wear-events', ['sort' => 'date'])));
		self::assertSame([$plan], self::ids(self::all($alice, '/wear-events', ['status' => 'planned'])));
		self::assertSame([$late, $early], self::ids(self::all($alice, '/wear-events', ['from' => '2026-05-02', 'to' => '2026-05-03'])));
		self::assertSame([$late, $early], self::ids(self::all($alice, '/wear-events', ['item' => $hat])));
		self::assertSame([$early], self::ids(self::all($alice, '/wear-events', ['outfit' => $outfit])));
		self::assertSame([], self::all($alice, '/wear-events', ['item' => self::uuid()]));
		self::assertCount(3, $alice->get('/wear-events', ['limit' => 3])->json()['items']);
		self::assertError(400, 'bad_request', $alice->get('/wear-events', ['status' => 'dreamt']));
		self::assertError(400, 'bad_request', $alice->get('/wear-events', ['from' => 'May']));

		self::assertSame(
			[['value' => 'Work', 'count' => 2], ['value' => 'Walk', 'count' => 1]],
			$alice->get('/suggestions', ['field' => 'occasion'])->json()['items'],
		);
		self::assertSame([['value' => 'Walk', 'count' => 1]], $alice->get('/suggestions', ['field' => 'occasion', 'q' => 'wa'])->json()['items']);
		self::assertSame([], self::as('bob')->get('/suggestions', ['field' => 'occasion'])->json()['items']);
	}

	public function testAnEventAcrossWardrobesIsShownPerItem(): void {
		$alice = self::as('alice');
		$bob = self::as('bob');
		$frank = self::as('frank');
		$bobsWardrobe = self::wardrobeId('bob');
		$alicesWardrobe = self::wardrobeId('alice');
		$jacket = self::item(['name' => 'A jacket']);
		$trousers = self::item(['name' => 'Trousers'], 'bob');
		// Seeing the jacket is enough to borrow it.
		self::grant('alice', 'user', 'bob', 'view');
		self::grant('bob', 'user', 'frank', 'edit');

		$outfit = self::make('/combos', ['name' => 'Borrowed', 'listed' => true, 'members' => [
			['type' => 'item', 'item' => $jacket], ['type' => 'item', 'item' => $trousers],
		]], 'bob');
		$id = self::wear([$jacket, $trousers], '2026-06-01', 'bob', ['outfit' => $outfit, 'note' => 'To the office.', 'rating' => 5, 'occasion' => 'Work', 'time' => '09:00']);

		// bob sees all of it.
		$whole = $bob->get("/wear-events/$id")->json();
		self::assertSame([
			['item' => $jacket, 'item_wardrobe' => $alicesWardrobe, 'layer' => null],
			['item' => $trousers, 'item_wardrobe' => $bobsWardrobe, 'layer' => $whole['items'][1]['layer']],
		], $whole['items']);
		self::assertNotNull($whole['items'][1]['layer']);
		self::assertSame([$outfit, false], [$whole['outfit'], $whole['partial']]);

		// alice sees that her jacket was worn, when and by whom, and
		// nothing else: not the outfit, the note, or bob's trousers.
		self::assertSame(1, self::itemAs('alice', $jacket)['wear_count']);
		$hers = self::all($alice, '/wear-events');
		self::assertCount(1, $hers);
		self::assertSame([
			'id' => $id, 'wardrobe' => $bobsWardrobe, 'date' => '2026-06-01', 'time' => '09:00', 'status' => 'worn',
			'outfit' => null, 'outfit_wardrobe' => null, 'note' => null, 'rating' => null, 'occasion' => null, 'logged_by' => 'bob',
			'items' => [['item' => $jacket, 'item_wardrobe' => $alicesWardrobe, 'layer' => null]],
			'partial' => true,
		], array_diff_key($hers[0], ['created_at' => 0, 'updated_at' => 0, 'etag' => 0]));
		self::assertSame($hers[0], $alice->get("/wear-events/$id")->json());
		self::assertSame($hers[0], $alice->get("/wear-events/$id", ['wardrobe' => $bobsWardrobe])->json());
		self::assertSame([$id], self::ids(self::all($alice, '/wear-events', ['item' => $jacket])));
		self::assertSame([], self::all($alice, '/wear-events', ['mine' => 'true']));
		self::assertSame([], self::all($alice, '/wear-events', ['outfit' => $outfit]));
		self::assertStringNotContainsString($trousers, $alice->get('/wear-events')->body);
		self::assertSame([], $alice->get('/suggestions', ['field' => 'occasion'])->json()['items']);
		// It is not hers to change.
		self::assertError(404, 'not_found', $alice->delete("/wear-events/$id"));
		self::assertError(404, 'not_found', $alice->delete("/wear-events/$id?wardrobe=$bobsWardrobe"));

		// frank sees bob's wardrobe: the event without the jacket, and
		// without the outfit, which doesn't exist for him.
		$franks = $frank->get("/wear-events/$id")->json();
		self::assertSame([[$trousers], null, 'To the office.', false], [array_column($franks['items'], 'item'), $franks['outfit'], $franks['note'], $franks['partial']]);
		self::assertStringNotContainsString($jacket, $frank->get('/wear-events')->body);
		self::assertSame([], self::all($frank, '/wear-events', ['item' => $jacket]));

		// What frank can't see is not his to take away.
		$edited = $frank->put("/wear-events/$id", ['note' => 'To the office, by bike.'] + $franks);
		self::assertSame(200, $edited->status, $edited->body);
		self::assertSame([$trousers], array_column($edited->json()['items'], 'item'));
		$after = $bob->get("/wear-events/$id")->json();
		self::assertSame([[$jacket, $trousers], $outfit, 'To the office, by bike.', 'bob'], [array_column($after['items'], 'item'), $after['outfit'], $after['note'], $after['logged_by']]);
		self::assertSame(1, self::itemAs('alice', $jacket)['wear_count']);
		// Sent back as he read it, nothing changes.
		self::assertSame($edited->json()['etag'], $frank->put("/wear-events/$id", $edited->json())->json()['etag']);

		// Someone with nothing to do with any of it.
		self::assertSame([], self::all(self::as('dave'), '/wear-events'));
		self::assertError(404, 'not_found', self::as('dave')->get("/wear-events/$id"));
		self::assertError(404, 'not_found', self::as('dave')->get("/wear-events/$id", ['wardrobe' => $bobsWardrobe]));

		// When bob's wardrobe goes, the jacket was never worn there.
		self::assertSame(204, $bob->delete('/wardrobe')->status);
		self::assertSame(0, self::itemAs('alice', $jacket)['wear_count']);
		self::assertSame([], self::all($alice, '/wear-events'));
	}

	public function testWhatIsBorrowedCountsForEveryoneWhoSeesTheItem(): void {
		$bob = self::as('bob');
		$category = self::make('/categories', ['name' => 'Shirts', 'wears_before_care' => 2]);
		$shirt = self::item(['category' => $category, 'purchase' => ['price' => 3000, 'currency' => 'EUR']]);
		self::grant('alice', 'user', 'bob', 'view');
		self::grant('alice', 'user', 'carol', 'view');
		$before = self::itemAs('carol', $shirt);

		self::wear([$shirt], '2026-06-01', 'bob');
		$second = self::wear([$shirt], '2026-06-03', 'bob');
		foreach (['alice', 'bob', 'carol'] as $user) {
			$item = self::itemAs($user, $shirt);
			self::assertSame([2, '2026-06-03', true, 1500], [$item['wear_count'], $item['last_worn'], $item['care_due'], $item['cost_per_wear']], $user);
			self::assertNotSame($before['etag'], $item['etag']);
		}
		self::assertSame([$shirt], self::ids(self::all(self::as('carol'), '/items', ['care_due' => 'true'])));
		// The owner, and who may edit, see when, and that it was bob; carol
		// only sees the numbers.
		self::grant('alice', 'user', 'dave', 'edit');
		self::assertSame([], self::all(self::as('carol'), '/wear-events'));
		self::assertError(404, 'not_found', self::as('carol')->get("/wear-events/$second"));
		foreach (['alice', 'dave'] as $user) {
			$events = self::all(self::as($user), '/wear-events');
			self::assertSame(['2026-06-03', '2026-06-01'], array_column($events, 'date'));
			self::assertSame(['bob', 'bob'], array_column($events, 'logged_by'));
		}
		// Nothing else of the shirt is bob's to change.
		self::assertError(403, 'forbidden', $bob->put("/items/$shirt", ['name' => 'Mine'] + self::itemAs('bob', $shirt)));
		self::assertSame(204, $bob->delete("/wear-events/$second")->status);
		self::assertSame([1, false], [self::itemAs('alice', $shirt)['wear_count'], self::itemAs('alice', $shirt)['care_due']]);
	}

	public function testAPlanIsShownToTheOwnerOfTheItemAndToNobodyElseWhoSeesIt(): void {
		$bob = self::as('bob');
		$shirt = self::item();
		$carols = self::item([], 'carol');
		self::grant('alice', 'user', 'bob', 'view');
		self::grant('alice', 'user', 'carol', 'edit');
		self::grant('carol', 'user', 'alice', 'view');
		self::grant('carol', 'user', 'bob', 'view');
		$plan = self::wear([$shirt, $carols], '2026-07-01', 'bob', ['status' => 'planned', 'note' => 'The wedding.']);
		$alone = self::wear([$shirt], '2026-07-02', 'bob', ['status' => 'planned']);

		// Each owner sees their own item in it, not that of the other.
		foreach (['alice' => $shirt, 'carol' => $carols] as $user => $own) {
			$seen = self::as($user)->get("/wear-events/$plan")->json();
			self::assertSame([['planned', true, null, 'bob'], [$own]], [
				[$seen['status'], $seen['partial'], $seen['note'], $seen['logged_by']], array_column($seen['items'], 'item'),
			], $user);
		}
		self::assertSame([$plan], self::ids(self::all(self::as('carol'), '/wear-events')));
		self::assertSame([$plan], self::ids(self::all(self::as('carol'), '/wear-events', ['status' => 'planned'])));
		self::assertSame([], self::all(self::as('carol'), '/wear-events', ['item' => $shirt]));
		self::assertError(404, 'not_found', self::as('carol')->get("/wear-events/$alone"));

		// Once it was worn, who may edit sees that of the item: carol of
		// both, alice of her own.
		self::assertSame(200, $bob->put("/wear-events/$plan", ['status' => 'worn'] + $bob->get("/wear-events/$plan")->json())->status);
		foreach (['alice' => [$shirt], 'carol' => [$shirt, $carols]] as $user => $items) {
			self::assertEqualsCanonicalizing($items, array_column(self::as($user)->get("/wear-events/$plan")->json()['items'], 'item'));
		}
		// Who may edit bob's wardrobe sees his plans, with the items they
		// may see; who may only look at it doesn't.
		self::grant('bob', 'user', 'erin', 'view');
		self::assertSame([], self::all(self::as('erin'), '/wear-events'));
		self::assertError(404, 'not_found', self::as('erin')->get("/wear-events/$alone"));
		self::grant('bob', 'user', 'dave', 'edit');
		$whole = self::as('dave')->get("/wear-events/$alone")->json();
		self::assertSame([[], 'bob', false], [$whole['items'], $whole['logged_by'], $whole['partial']]);
	}

	public function testWhatAnEventRefersToMayGo(): void {
		$alice = self::as('alice');
		$shirt = self::item();
		$hat = self::item();
		$layer = self::make('/layers', ['name' => 'Rain']);
		$outfit = self::make('/combos', ['name' => 'Walk', 'listed' => true, 'members' => [['type' => 'item', 'item' => $shirt]]]);
		$id = self::wear([['item' => $shirt, 'layer' => $layer], $hat], '2026-07-01', 'alice', ['outfit' => $outfit]);
		$before = $alice->get("/wear-events/$id")->json();

		// A layer that something was worn in stays.
		$inUse = $alice->delete("/layers/$layer");
		self::assertError(409, 'in_use', $inUse);
		self::assertSame(1, $inUse->json()['count']);

		// The outfit and an item go; the event stays with what is left.
		self::assertSame(204, $alice->delete("/combos/$outfit")->status);
		self::assertSame(204, $alice->delete("/items/$shirt")->status);
		$after = $alice->get("/wear-events/$id")->json();
		self::assertSame([null, [$hat]], [$after['outfit'], array_column($after['items'], 'item')]);
		self::assertNotSame($before['etag'], $after['etag']);
		self::assertSame(1, self::itemAs('alice', $hat)['wear_count']);
		self::assertSame(204, $alice->delete("/layers/$layer")->status);
	}

	/**
	 * @return list<string> the states an item had
	 */
	private static function states(string $item): array {
		return array_column(self::as('alice')->get("/items/$item/states")->json()['items'], 'state');
	}

	public function testWhatIsWornTodayIsOutOfTheCloset(): void {
		$today = gmdate('Y-m-d');
		$alice = self::as('alice');
		$shirt = self::item(['state_since' => '2026-01-10']);
		$coat = self::item(['state' => 'stored', 'state_note' => 'In the attic', 'state_since' => '2026-01-10']);
		$outfit = self::make('/combos', ['name' => 'Office', 'members' => [['type' => 'item', 'item' => $shirt]]]);
		$before = self::itemAs('alice', $shirt);

		$event = self::wear([$shirt, $coat], $today);

		foreach ([$shirt, $coat] as $item) {
			$now = self::itemAs('alice', $item);
			self::assertSame(['wearing', null, $today, 1], [$now['state'], $now['state_note'], $now['state_since'], $now['wear_count']]);
		}
		self::assertNotSame($before['etag'], self::itemAs('alice', $shirt)['etag']);
		self::assertSame(['active', 'wearing'], self::states($shirt));
		self::assertSame(['stored', 'wearing'], self::states($coat));
		self::assertSame('wearing', $alice->get("/combos/$outfit/items")->json()['items'][0]['state']);
		self::assertCount(2, self::all($alice, '/items', ['state' => 'wearing']));

		// Back in the closet it stays there, whatever is corrected in the
		// event, unless it is put on once more.
		$row = self::itemAs('alice', $shirt);
		self::assertSame(200, $alice->put("/items/$shirt", ['state' => 'active', 'state_since' => null] + $row)->status);
		$socks = self::item();
		$read = $alice->get("/wear-events/$event")->json();
		$read['items'][] = ['item' => $socks];
		self::assertSame(200, $alice->put("/wear-events/$event", ['note' => 'Warm.'] + $read)->status);
		self::assertSame(['active', 'wearing'], [self::itemAs('alice', $shirt)['state'], self::itemAs('alice', $socks)['state']]);
		self::wear([$shirt], $today);
		self::assertSame(['active', 'wearing', 'active', 'wearing'], self::states($shirt));
		// Worn a second time, there is nothing to change.
		self::wear([$shirt], $today);
		self::assertCount(4, self::states($shirt));
		// Nobody knows where it is when an event is deleted.
		self::assertSame(204, $alice->delete("/wear-events/$event")->status);
		self::assertSame('wearing', self::itemAs('alice', $coat)['state']);
	}

	public function testAPlanOrAnotherDaySaysNothingOfWhereAnItemIs(): void {
		$alice = self::as('alice');
		$today = gmdate('Y-m-d');
		$shirt = self::item();
		self::wear([$shirt], gmdate('Y-m-d', time() - 2 * 86_400));
		self::wear([$shirt], gmdate('Y-m-d', time() + 2 * 86_400));
		self::wear([$shirt], gmdate('Y-m-d', time() + 2 * 86_400), 'alice', ['status' => 'planned']);
		$plan = self::wear([$shirt], $today, 'alice', ['status' => 'planned']);
		self::assertSame(['active'], self::states($shirt));

		// The plan for today came true.
		$read = $alice->get("/wear-events/$plan")->json();
		self::assertSame(200, $alice->put("/wear-events/$plan", ['status' => 'worn'] + $read)->status);
		self::assertSame(['active', 'wearing'], self::states($shirt));

		// An event of another day that is said to have been today.
		$socks = self::item();
		$event = self::wear([$socks], '2026-03-01');
		$read = $alice->get("/wear-events/$event")->json();
		self::assertSame(200, $alice->put("/wear-events/$event", ['date' => $today] + $read)->status);
		self::assertSame('wearing', self::itemAs('alice', $socks)['state']);
	}

	public function testAStateThatWasSetOnPurposeStays(): void {
		$today = gmdate('Y-m-d');
		foreach (['in_care', 'at_repair', 'lent', 'retired'] as $state) {
			$item = self::item(['state' => $state]);
			self::wear([$item], $today);
			self::assertSame([$state], self::states($item));
			self::assertSame(1, self::itemAs('alice', $item)['wear_count']);
		}
	}

	public function testOnlyWhoMayEditTakesAnItemOutOfTheCloset(): void {
		$today = gmdate('Y-m-d');
		$shirt = self::item();
		self::grant('alice', 'user', 'bob', 'view');
		self::grant('alice', 'user', 'carol', 'edit');

		self::wear([$shirt], $today, 'bob');
		self::assertSame(['active', 1], [self::itemAs('alice', $shirt)['state'], self::itemAs('alice', $shirt)['wear_count']]);

		self::wear([$shirt], $today, 'carol');
		self::assertSame('wearing', self::itemAs('alice', $shirt)['state']);
	}

	public function testTodayIsTheDayWhereTheUserIs(): void {
		// 25 hours apart: it is never the same day in both.
		$east = 'Pacific/Kiritimati';
		$west = 'Pacific/Pago_Pago';
		$day = static fn (string $zone): string => (new \DateTimeImmutable('now', new \DateTimeZone($zone)))->format('Y-m-d');
		self::as('alice');
		try {
			foreach ([[$east, $west], [$west, $east]] as [$here, $there]) {
				self::server()->occ(['user:setting', 'alice', 'core', 'timezone', $here]);
				$item = self::item();
				self::wear([$item], $day($there));
				self::assertSame('active', self::itemAs('alice', $item)['state'], "It is another day in $here.");
				self::wear([$item], $day($here));
				self::assertSame(['wearing', $day($here)], [self::itemAs('alice', $item)['state'], self::itemAs('alice', $item)['state_since']]);
			}
		} finally {
			self::server()->occ(['user:setting', 'alice', 'core', 'timezone', '--delete']);
		}
	}
}

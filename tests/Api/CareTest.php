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
 * Care events and what is counted from them (docs/spec.md §5, §8).
 */
final class CareTest extends ApiTestCase {
	/**
	 * @return array<string, mixed>
	 */
	private static function itemAs(string $user, string $id): array {
		$response = self::as($user)->get("/items/$id");
		self::assertSame(200, $response->status, $response->body);
		return $response->json();
	}

	private static function wear(string $item, string $date): string {
		return self::make('/wear-events', ['date' => $date, 'items' => [['item' => $item]]]);
	}

	/**
	 * @return list<mixed>
	 */
	private static function counted(string $item): array {
		$now = self::itemAs('alice', $item);
		return [$now['wear_count'], $now['wears_since_care'], $now['care_due']];
	}

	public function testWearsSinceCareAndCareDueFollowTheKindsOfCare(): void {
		$alice = self::as('alice');
		$category = self::make('/categories', ['name' => 'Shirts', 'wears_before_care' => 2]);
		$unlimited = self::make('/categories', ['name' => 'Belts']);
		$shirt = self::item(['category' => $category]);
		$other = self::item(['category' => $category]);
		$belt = self::item(['category' => $unlimited]);
		$cleaned = self::make('/care-kinds', ['name' => 'Cleaned', 'resets_wear_counter' => true]);
		$mended = self::make('/care-kinds', ['name' => 'Mended']);

		self::assertSame([0, 0, false], self::counted($shirt));
		self::wear($shirt, '2026-02-01');
		self::assertSame([1, 1, false], self::counted($shirt));
		self::wear($shirt, '2026-02-02');
		self::wear($belt, '2026-02-02');
		self::wear($belt, '2026-02-03');
		self::wear($belt, '2026-02-04');
		self::assertSame([2, 2, true], self::counted($shirt));
		// A category that says nothing never asks for care.
		self::assertSame([3, 3, false], self::counted($belt));
		self::assertSame([$shirt], self::ids(self::all($alice, '/items', ['care_due' => 'true'])));
		self::assertEqualsCanonicalizing([$other, $belt], self::ids(self::all($alice, '/items', ['care_due' => 'false'])));
		self::assertError(400, 'bad_request', $alice->get('/items', ['care_due' => 'maybe']));

		// Mending resets nothing.
		$etag = self::itemAs('alice', $shirt)['etag'];
		$mending = self::make('/care-events', ['items' => [$shirt], 'kind' => $mended, 'date' => '2026-02-03']);
		self::assertSame([2, 2, true], self::counted($shirt));
		// Cleaning does, for the items of the event and no others.
		$cleaning = self::make('/care-events', ['items' => [$shirt, $belt], 'kind' => $cleaned, 'date' => '2026-02-03', 'note' => 'At 30 degrees.']);
		self::assertSame([2, 0, false], self::counted($shirt));
		self::assertSame([3, 1, false], self::counted($belt));
		self::assertNotSame($etag, self::itemAs('alice', $shirt)['etag']);
		self::assertSame([], self::all($alice, '/items', ['care_due' => 'true']));

		// Worn again, it counts again.
		self::wear($shirt, '2026-02-05');
		self::assertSame([3, 1, false], self::counted($shirt));
		// On the day of a care, what is logged after it was worn after it.
		self::make('/care-events', ['items' => [$shirt], 'kind' => $cleaned, 'date' => '2026-02-05']);
		self::assertSame([3, 0, false], self::counted($shirt));
		self::wear($shirt, '2026-02-05');
		self::assertSame([4, 1, false], self::counted($shirt));
		// A wear before the last care changes nothing since.
		self::wear($shirt, '2026-01-15');
		self::assertSame([5, 1, false], self::counted($shirt));

		// The category asks sooner: care is due at once.
		$row = $alice->get("/categories/$category")->json();
		self::assertSame(200, $alice->put("/categories/$category", ['wears_before_care' => 1] + $row)->status);
		self::assertSame([5, 1, true], self::counted($shirt));

		// A kind that stops resetting, and a care that is deleted, are
		// counted as if they had not been.
		$kind = $alice->get("/care-kinds/$cleaned")->json();
		self::assertSame(200, $alice->put("/care-kinds/$cleaned", ['resets_wear_counter' => false] + $kind)->status);
		self::assertSame([5, 5, true], self::counted($shirt));
		self::assertSame(200, $alice->put("/care-kinds/$cleaned", $kind)->status);
		self::assertSame([5, 1, true], self::counted($shirt));
		self::assertSame(204, $alice->delete("/care-events/$cleaning")->status);
		self::assertSame([3, 3, false], self::counted($belt));
		self::assertSame(204, $alice->delete("/care-events/$mending")->status);
	}

	public function testAnItemsOwnNumberOfWearsGoesBeforeItsCategorys(): void {
		$alice = self::as('alice');
		$category = self::make('/categories', ['name' => 'Jumpers', 'wears_before_care' => 2]);
		$cotton = self::item(['category' => $category]);
		$wool = self::item(['category' => $category, 'wears_before_care' => 3]);
		self::assertNull(self::itemAs('alice', $cotton)['wears_before_care']);
		self::assertSame(3, self::itemAs('alice', $wool)['wears_before_care']);
		foreach (['2026-02-01', '2026-02-02'] as $date) {
			self::wear($cotton, $date);
			self::wear($wool, $date);
		}
		self::assertSame([2, 2, true], self::counted($cotton));
		self::assertSame([2, 2, false], self::counted($wool));
		self::assertSame([$cotton], self::ids(self::all($alice, '/items', ['care_due' => 'true', 'category' => $category])));

		// A client that doesn't know the field doesn't take it away.
		$row = self::itemAs('alice', $wool);
		unset($row['wears_before_care']);
		self::assertSame(3, $alice->put("/items/$wool", ['name' => 'Thick'] + $row)->json()['wears_before_care']);
		// Null does: the category's holds again.
		$back = $alice->put("/items/$wool", ['wears_before_care' => null] + $row)->json();
		self::assertNull($back['wears_before_care']);
		self::assertTrue($back['care_due']);

		$refused = $alice->put("/items/$wool", ['wears_before_care' => 0] + $row);
		self::assertSame(422, $refused->status);
		self::assertSame(['wears_before_care'], array_keys($refused->json()['fields']));
		// It needs no category that says something.
		$plain = self::item(['category' => self::make('/categories', ['name' => 'Belts']), 'wears_before_care' => 1]);
		self::wear($plain, '2026-02-01');
		self::assertSame([1, 1, true], self::counted($plain));
	}

	public function testACareEventHasItemsOfOneWardrobeAndAKind(): void {
		$alice = self::as('alice');
		$bob = self::as('bob');
		$carol = self::as('carol');
		$wardrobe = self::wardrobeId('alice');
		$shirt = self::item();
		$socks = self::item();
		$wish = self::item(['state' => 'wanted']);
		$bobs = self::item([], 'bob');
		$kind = self::make('/care-kinds', ['name' => 'Cleaned', 'resets_wear_counter' => true]);
		$other = self::make('/care-kinds', ['name' => 'Mended']);
		self::grant('alice', 'user', 'bob', 'view');
		self::grant('alice', 'user', 'carol', 'edit');

		$id = self::uuid();
		$made = $alice->put("/care-events/$id", ['items' => [$shirt, $socks], 'kind' => $kind, 'date' => '2026-08-01', 'note' => 'Both together.']);
		self::assertSame(201, $made->status, $made->body);
		$event = $made->json();
		self::assertSame(
			[$wardrobe, [$shirt, $socks], $kind, '2026-08-01', 'Both together.', 'alice'],
			[$event['wardrobe'], $event['items'], $event['kind'], $event['date'], $event['note'], $event['logged_by']],
		);
		self::assertSame($event['etag'], $alice->put("/care-events/$id", $event)->json()['etag']);

		$wrong = $alice->put('/care-events/' . self::uuid(), ['items' => [$shirt, $wish, $shirt, self::uuid()], 'kind' => self::uuid(), 'date' => 'soon']);
		self::assertError(422, 'validation_failed', $wrong);
		self::assertEqualsCanonicalizing(['items.1', 'items.2', 'items.3', 'kind', 'date'], array_keys($wrong->json()['fields']));
		self::assertArrayHasKey('items', $alice->put('/care-events/' . self::uuid(), ['items' => [], 'kind' => $kind])->json()['fields']);
		// The items of an event are of one wardrobe.
		self::grant('bob', 'user', 'alice', 'edit');
		self::assertError(422, 'validation_failed', $alice->put('/care-events/' . self::uuid(), ['items' => [$shirt, $bobs], 'kind' => $kind]));

		// Care is logged where the item is. What others logged is nothing
		// to who may only view.
		$carols = self::make('/care-events', ['items' => [$socks], 'kind' => $other], 'carol');
		$logged = $alice->get("/care-events/$carols")->json();
		self::assertSame([$wardrobe, 'carol', gmdate('Y-m-d')], [$logged['wardrobe'], $logged['logged_by'], $logged['date']]);
		self::assertSame($event, $carol->get("/care-events/$id")->json());
		self::assertError(404, 'not_found', $bob->get("/care-events/$id"));
		self::assertSame([], self::all($bob, '/care-events', ['item' => $shirt]));
		self::assertError(403, 'forbidden', $bob->put("/care-events/$id", ['note' => 'Mine.'] + $event));
		self::assertError(404, 'not_found', $bob->delete("/care-events/$id"));

		self::assertSame([$carols, $id], self::ids(self::all($alice, '/care-events', ['wardrobe' => $wardrobe])));
		self::assertSame([$id], self::ids(self::all($alice, '/care-events', ['item' => $shirt])));
		self::assertSame([$carols], self::ids(self::all($alice, '/care-events', ['kind' => $other])));
		self::assertSame([$id], self::ids(self::all($alice, '/care-events', ['to' => '2026-08-01'])));
		self::assertSame([$carols], self::ids(self::all($alice, '/care-events', ['from' => '2026-08-02'])));
		self::assertSame([], self::all(self::as('dave'), '/care-events'));
		self::assertError(404, 'not_found', self::as('dave')->get("/care-events/$id"));

		// A kind that was used stays.
		$inUse = $alice->delete("/care-kinds/$kind");
		self::assertError(409, 'in_use', $inUse);
		self::assertSame(1, $inUse->json()['count']);

		// An item that is deleted leaves its events; an event for it alone goes.
		self::assertSame(204, $alice->delete("/items/$socks")->status);
		self::assertSame([$shirt], $alice->get("/care-events/$id")->json()['items']);
		self::assertError(404, 'not_found', $alice->get("/care-events/$carols"));
		self::assertSame(204, $alice->delete("/care-kinds/$other")->status);
	}

	public function testWhoBorrowsAnItemLogsCareForItAndChangesOnlyTheirOwn(): void {
		$alice = self::as('alice');
		$bob = self::as('bob');
		$wardrobe = self::wardrobeId('alice');
		$category = self::make('/categories', ['name' => 'Shirts', 'wears_before_care' => 1]);
		$shirt = self::item(['category' => $category]);
		$kind = self::make('/care-kinds', ['name' => 'Cleaned', 'resets_wear_counter' => true]);
		self::grant('alice', 'user', 'bob', 'view');
		self::grant('alice', 'user', 'carol', 'edit');
		self::grant('alice', 'user', 'erin', 'view');
		self::make('/wear-events', ['date' => '2026-08-01', 'items' => [['item' => $shirt]]], 'bob');
		self::assertTrue($alice->get("/items/$shirt")->json()['care_due']);

		$id = self::uuid();
		$made = $bob->put("/care-events/$id", ['items' => [$shirt], 'kind' => $kind, 'date' => '2026-08-02']);
		self::assertSame(201, $made->status, $made->body);
		self::assertSame([$wardrobe, 'bob'], [$made->json()['wardrobe'], $made->json()['logged_by']]);
		foreach (['alice', 'bob', 'erin'] as $user) {
			self::assertFalse(self::as($user)->get("/items/$shirt")->json()['care_due'], $user);
		}
		// It is his to correct, and that of who may edit; others who only
		// look don't learn of it.
		self::assertSame(200, $bob->put("/care-events/$id", ['note' => 'At 30 degrees.'] + $made->json())->status);
		self::assertSame([$id], self::ids(self::all($bob, '/care-events')));
		self::assertError(404, 'not_found', self::as('erin')->get("/care-events/$id"));
		self::assertSame([], self::all(self::as('erin'), '/care-events'));
		$event = self::as('carol')->get("/care-events/$id")->json();
		self::assertSame('At 30 degrees.', $event['note']);
		self::assertError(403, 'forbidden', self::as('erin')->put("/care-events/$id", ['note' => 'No.'] + $event));
		self::assertError(404, 'not_found', self::as('erin')->delete("/care-events/$id"));
		self::assertSame('bob', self::as('carol')->put("/care-events/$id", ['note' => 'At 40 degrees.'] + $event)->json()['logged_by']);
		// Nothing else in the wardrobe is his to change.
		self::assertError(403, 'forbidden', $bob->put('/care-kinds/' . self::uuid(), ['wardrobe' => $wardrobe, 'name' => 'Mine']));
		self::assertError(403, 'forbidden', $bob->put("/items/$shirt", ['state' => 'in_care'] + $bob->get("/items/$shirt")->json()));

		self::assertSame(204, $bob->delete("/care-events/$id")->status);
		self::assertTrue($alice->get("/items/$shirt")->json()['care_due']);
	}
}

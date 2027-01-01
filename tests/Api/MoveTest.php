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
use OCA\Wardrobe\Tests\Support\Pictures;
use OCA\Wardrobe\Tests\Support\Response;

/**
 * Moving an item to another wardrobe (docs/spec.md §9): its photos move
 * into the new owner's files, and its history stays attached.
 */
final class MoveTest extends ApiTestCase {
	public function testAMovedItemKeepsItsHistoryAndItsPhotos(): void {
		$alice = self::as('alice');
		$bob = self::as('bob');
		$from = self::wardrobeId('alice');
		$to = self::wardrobeId('bob');
		self::grant('bob', 'user', 'alice', 'edit');
		$category = self::make('/categories', ['name' => 'Coats', 'wears_before_care' => 3]);
		$coat = self::item(['category' => $category, 'name' => 'A coat', 'state' => 'stored', 'purchase' => ['price' => 9000, 'currency' => 'EUR']]);
		$scarf = self::item(['category' => $category]);
		$row = $alice->get("/items/$coat")->json();
		self::assertSame(200, $alice->put("/items/$coat", ['state' => 'active'] + $row)->status);
		$condition = self::make('/conditions', ['item' => $coat, 'kind' => 'damaged', 'note' => 'A button is loose.']);
		$original = Pictures::jpeg(80, 60);
		$photo = self::photo($coat, 'alice', $original);
		self::assertSame(200, $alice->upload('PUT', "/photos/$photo/mask", Pictures::mask(80, 60, [0, 0, 39, 59]), 'image/png')->status);
		$damage = self::make('/photos', ['item' => $coat, 'role' => 'damage', 'condition' => $condition]);
		$kind = self::make('/care-kinds', ['name' => 'Brushed', 'resets_wear_counter' => true]);
		$wear = self::make('/wear-events', ['date' => '2026-09-01', 'items' => [['item' => $coat], ['item' => $scarf]]]);
		self::make('/wear-events', ['date' => '2026-09-05', 'items' => [['item' => $coat]]]);
		$alone = self::make('/care-events', ['items' => [$coat], 'kind' => $kind, 'date' => '2026-09-02', 'note' => 'Outside.']);
		$shared = self::make('/care-events', ['items' => [$coat, $scarf], 'kind' => $kind, 'date' => '2026-09-03']);
		$combo = self::make('/combos', ['name' => 'Winter', 'members' => [['type' => 'item', 'item' => $coat]]]);
		$comboBefore = $alice->get("/combos/$combo")->json();
		$target = self::make('/categories', ['name' => 'Outdoor', 'wears_before_care' => 1], 'bob');
		$place = self::make('/storage-places', ['name' => 'Hall'], 'bob');
		$states = $alice->get("/items/$coat/states")->json()['items'];
		self::assertCount(2, $states);

		$moved = $alice->post("/items/$coat/move", ['wardrobe' => $to, 'category' => $target, 'storage_place' => $place]);

		self::assertSame(200, $moved->status, $moved->body);
		$item = $moved->json();
		self::assertSame([$coat, $to, $target, $place, 'A coat', 'active'], [$item['id'], $item['wardrobe'], $item['category'], $item['storage_place'], $item['name'], $item['state']]);
		// It is in one wardrobe, and for both of them the same thing.
		self::assertError(404, 'not_found', $alice->get("/items/$coat", ['wardrobe' => $from]));
		self::assertSame($item, $alice->get("/items/$coat")->json());
		self::assertSame($item, $bob->get("/items/$coat")->json());
		self::assertSame([$scarf], self::ids(self::all($alice, '/items', ['wardrobe' => $from])));

		// What it was counted from is still there: two wears, one since
		// the last care, and the new category asks for care after one.
		self::assertSame([2, '2026-09-05', 1, true, 4500], [$item['wear_count'], $item['last_worn'], $item['wears_since_care'], $item['care_due'], $item['cost_per_wear']]);
		self::assertSame($states, $bob->get("/items/$coat/states")->json()['items']);
		$conditions = self::all($bob, '/conditions', ['item' => $coat]);
		self::assertSame([[$condition, $to, 'A button is loose.']], array_map(static fn (array $one): array => [$one['id'], $one['wardrobe'], $one['note']], $conditions));

		// The photos are bob's files now, and no longer alice's.
		$photos = self::all($bob, '/photos', ['item' => $coat]);
		self::assertEqualsCanonicalizing([$photo, $damage], self::ids($photos));
		foreach ($photos as $one) {
			self::assertSame($to, $one['wardrobe']);
			if ($one['id'] === $photo) {
				self::assertSame([true, true, false, 'cutout'], [$one['has_original'], $one['has_mask'], $one['missing'], $one['displayed']]);
			}
		}
		self::assertSame($original, $bob->get("/photos/$photo/original")->body);
		self::assertSame([40, 60, 'image/png'], Pictures::describe($bob->get("/photos/$photo/cutout")->body));
		self::assertSame(200, $bob->get("/photos/$photo/displayed", ['size' => 128])->status);
		self::assertSame($original, $bob->dav('GET', "Wardrobe/$coat/$photo.jpg")->body);
		self::assertSame(200, $bob->dav('GET', "Wardrobe/$coat/$photo.mask.png")->status);
		self::assertSame(404, $alice->dav('GET', "Wardrobe/$coat/$photo.jpg")->status);
		self::assertSame(404, $alice->dav('GET', "Wardrobe/$coat/$photo.mask.png")->status);
		self::assertSame($photo, $item['photo']['id']);

		// The wear events stay where they were logged and refer to it.
		$event = $alice->get("/wear-events/$wear")->json();
		self::assertSame([$from, [[$coat, $to], [$scarf, $from]]], [$event['wardrobe'], array_map(static fn (array $one): array => [$one['item'], $one['item_wardrobe']], $event['items'])]);
		self::assertCount(2, self::all($bob, '/wear-events', ['item' => $coat]));
		self::assertTrue(self::all($bob, '/wear-events', ['item' => $coat])[0]['partial']);

		// The care events came along, with a kind of the same name; the
		// one it shared with the scarf was split.
		$cares = self::all($bob, '/care-events', ['item' => $coat]);
		self::assertSame([['2026-09-03', null, [$coat], $to], ['2026-09-02', 'Outside.', [$coat], $to]], array_map(
			static fn (array $one): array => [$one['date'], $one['note'], $one['items'], $one['wardrobe']],
			$cares,
		));
		self::assertSame($alone, $cares[1]['id']);
		$kinds = array_column(self::all($bob, '/care-kinds', ['wardrobe' => $to]), 'name', 'id');
		self::assertSame('Brushed', $kinds[$cares[0]['kind']]);
		self::assertSame($cares[0]['kind'], $cares[1]['kind']);
		self::assertSame([$scarf], $alice->get("/care-events/$shared", ['wardrobe' => $from])->json()['items']);
		self::assertSame([$shared], self::ids(self::all($alice, '/care-events', ['wardrobe' => $from])));

		// alice's combo still holds it, as an item of another wardrobe.
		$members = $alice->get("/combos/$combo")->json()['members'];
		self::assertSame([$coat, $to], [$members[0]['item'], $members[0]['item_wardrobe']]);
		self::assertNotSame($comboBefore['etag'], $alice->get("/combos/$combo")->json()['etag']);

		// Sent again, it is where it is.
		$again = $alice->post("/items/$coat/move", ['wardrobe' => $to, 'category' => $target]);
		self::assertSame(200, $again->status, $again->body);
		self::assertSame($item['etag'], $again->json()['etag']);

		// It is bob's, whatever becomes of the grant.
		foreach (self::all($bob, '/grants') as $grant) {
			self::assertSame(204, $bob->delete('/grants/' . $grant['id'])->status);
		}
		self::assertError(404, 'not_found', $alice->get("/items/$coat"));
		self::assertError(404, 'not_found', $alice->get("/photos/$photo/original"));
		self::assertSame($original, $bob->get("/photos/$photo/original")->body);
		// Her combo has a gap where it was.
		self::assertSame([[true, null, null]], array_map(
			static fn (array $one): array => [$one['missing'], $one['item'], $one['item_wardrobe']],
			$alice->get("/combos/$combo")->json()['members'],
		));
		self::assertSame([[$scarf, $from]], array_map(
			static fn (array $one): array => [$one['item'], $one['item_wardrobe']],
			$alice->get("/wear-events/$wear")->json()['items'],
		));
	}

	public function testAnItemWhosePhotoIsLockedStaysUntilItIsNot(): void {
		$alice = self::as('alice');
		$bob = self::as('bob');
		self::grant('bob', 'user', 'alice', 'edit');
		$item = self::item();
		$original = Pictures::jpeg(80, 60);
		$first = self::photo($item, 'alice', Pictures::jpeg(40, 30));
		$photo = self::photo($item, 'alice', $original);
		$to = ['wardrobe' => self::wardrobeId('bob'), 'category' => self::make('/categories', ['name' => 'Coats'], 'bob')];
		$move = static fn (): Response => $alice->post("/items/$item/move", $to);

		self::server()->whileLocked('alice', "Wardrobe/$item/$photo.jpg", static function () use ($move): void {
			self::assertError(423, 'files_locked', $move());
		});
		self::assertSame(self::wardrobeId('alice'), $alice->get("/items/$item")->json()['wardrobe']);
		// What was copied before is taken away again.
		self::assertStringNotContainsString($first, $bob->dav('PROPFIND', "Wardrobe/$item", ['Depth' => '1'])->body);
		self::assertSame($original, $alice->get("/photos/$photo/original")->body);

		$moved = $move();
		self::assertSame(200, $moved->status, $moved->body);
		self::assertSame($original, $bob->get("/photos/$photo/original")->body);
	}

	public function testOnlyTheOwnerMovesAnItemAndOnlyToWhereTheyMayEdit(): void {
		$alice = self::as('alice');
		$carol = self::as('carol');
		$item = self::item();
		$bobs = self::wardrobeId('bob');
		$carols = self::wardrobeId('carol');
		$bobsCategory = self::all(self::as('bob'), '/categories')[0]['id'];
		$carolsCategory = self::all($carol, '/categories')[0]['id'];
		$body = ['wardrobe' => $bobs, 'category' => $bobsCategory];

		// A wardrobe alice can't see is no wardrobe.
		self::assertSame(['wardrobe'], array_keys($alice->post("/items/$item/move", $body)->json()['fields']));
		self::assertSame(['wardrobe'], array_keys($alice->post("/items/$item/move", ['wardrobe' => self::wardrobeId('alice'), 'category' => $bobsCategory])->json()['fields']));
		// Seeing it is not enough.
		self::grant('bob', 'user', 'alice', 'view');
		self::assertError(403, 'forbidden', $alice->post("/items/$item/move", $body));
		// The category is one of the wardrobe it goes to.
		self::grant('carol', 'user', 'alice', 'edit');
		$wrong = $alice->post("/items/$item/move", ['wardrobe' => $carols, 'category' => $bobsCategory, 'storage_place' => self::uuid()]);
		self::assertError(422, 'validation_failed', $wrong);
		self::assertEqualsCanonicalizing(['category', 'storage_place'], array_keys($wrong->json()['fields']));
		self::assertError(404, 'not_found', $alice->post('/items/' . self::uuid() . '/move', ['wardrobe' => $carols, 'category' => $carolsCategory]));

		// Who may edit a wardrobe doesn't own its items.
		self::grant('alice', 'user', 'carol', 'edit');
		self::grant('bob', 'user', 'carol', 'edit');
		self::assertError(404, 'not_found', $carol->post("/items/$item/move", $body));
		self::assertSame(self::wardrobeId('alice'), $alice->get("/items/$item")->json()['wardrobe']);

		self::assertSame(200, $alice->post("/items/$item/move", ['wardrobe' => $carols, 'category' => $carolsCategory])->status);
		self::assertSame($carols, $carol->get("/items/$item")->json()['wardrobe']);
	}
}

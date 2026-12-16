<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: Copyright 2026  Heinz Wiesinger, Amsterdam, The Netherlands
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Wardrobe\Tests\Api;

use OCA\Wardrobe\Tests\Support\ApiTestCase;

/**
 * Packing lists (docs/spec.md §8).
 */
final class PackingTest extends ApiTestCase {
	/**
	 * @return array<string, mixed>
	 */
	private static function listAs(string $user, string $id): array {
		$response = self::as($user)->get("/packing-lists/$id");
		self::assertSame(200, $response->status, $response->body);
		return $response->json();
	}

	public function testAListHasANameDatesAndMembersWithAMark(): void {
		$alice = self::as('alice');
		$shirt = self::item(['name' => 'A shirt']);
		$socks = self::item(['name' => 'Socks']);
		$combo = self::make('/combos', ['name' => 'For the evening', 'members' => [['type' => 'item', 'item' => $shirt]]]);

		$id = self::uuid();
		$made = $alice->put("/packing-lists/$id", ['name' => 'Three days by the sea', 'from' => '2027-06-04', 'to' => '2027-06-06', 'note' => 'Hand luggage.', 'members' => [
			['type' => 'item', 'item' => $socks],
			['type' => 'combo', 'combo' => $combo, 'packed' => true],
		]]);
		self::assertSame(201, $made->status, $made->body);
		$list = $made->json();
		self::assertSame(['Three days by the sea', '2027-06-04', '2027-06-06', 'Hand luggage.'], [$list['name'], $list['from'], $list['to'], $list['note']]);
		self::assertSame(
			[['item', $socks, null, false], ['combo', null, $combo, true]],
			array_map(static fn (array $member): array => [$member['type'], $member['item'], $member['combo'], $member['packed']], $list['members']),
		);
		self::assertSame([$id], self::ids(self::all($alice, '/packing-lists')));

		// Sent again as it is, nothing changes.
		$again = $alice->put("/packing-lists/$id", $list);
		self::assertSame([200, $list['etag']], [$again->status, $again->json()['etag']]);

		// Ticking a member off is sending the list with the mark; the
		// members keep their ids.
		$list['members'][0]['packed'] = true;
		$ticked = $alice->put("/packing-lists/$id", $list, ['If-Match' => '"' . $list['etag'] . '"']);
		self::assertSame(200, $ticked->status, $ticked->body);
		self::assertNotSame($list['etag'], $ticked->json()['etag']);
		self::assertSame([true, true], array_column($ticked->json()['members'], 'packed'));
		self::assertSame(array_column($list['members'], 'id'), array_column($ticked->json()['members'], 'id'));
		self::assertError(412, 'etag_mismatch', $alice->put("/packing-lists/$id", $list, ['If-Match' => '"' . $list['etag'] . '"']));

		// Without dates and members it is a list all the same.
		$bare = self::make('/packing-lists', ['name' => 'Some day']);
		self::assertSame([null, null, []], [self::listAs('alice', $bare)['from'], self::listAs('alice', $bare)['to'], self::listAs('alice', $bare)['members']]);

		self::assertSame(204, $alice->delete("/packing-lists/$id")->status);
		self::assertSame(404, $alice->get("/packing-lists/$id")->status);
		// What was on it is still there.
		self::assertSame(200, $alice->get("/items/$socks")->status);
		self::assertSame(200, $alice->get("/combos/$combo")->status);
	}

	public function testWhatIsWrongWithAListIsSaidPerMember(): void {
		$alice = self::as('alice');
		$shirt = self::item(['name' => 'A shirt']);
		self::grant('frank', 'user', 'alice', 'edit');
		$franks = self::item(['name' => 'A hat'], 'frank');

		$response = $alice->put('/packing-lists/' . self::uuid(), ['name' => '', 'from' => '2027-06-06', 'to' => '2027-06-04', 'members' => [
			['type' => 'item', 'item' => $shirt],
			['type' => 'item', 'item' => $shirt],
			['type' => 'item', 'item' => self::uuid()],
			// Of another wardrobe, though alice may see it.
			['type' => 'item', 'item' => $franks],
			['type' => 'combo'],
			['type' => 'slot'],
			'socks',
		]]);
		self::assertError(422, 'validation_failed', $response);
		self::assertEqualsCanonicalizing(
			['name', 'to', 'members.1.item', 'members.2.item', 'members.3.item', 'members.4.combo', 'members.5.type', 'members.6'],
			array_keys($response->json()['fields']),
		);
		self::assertSame([], self::all($alice, '/packing-lists'));

		// In frank's wardrobe, frank's things go on the list and alice's don't.
		$there = ['wardrobe' => self::wardrobeId('frank'), 'name' => 'His trip'];
		self::assertSame(201, $alice->put('/packing-lists/' . self::uuid(), $there + ['members' => [['type' => 'item', 'item' => $franks]]])->status);
		self::assertError(422, 'validation_failed', $alice->put('/packing-lists/' . self::uuid(), $there + ['members' => [['type' => 'item', 'item' => $shirt]]]));
	}

	public function testWhatGoesLeavesTheLists(): void {
		$alice = self::as('alice');
		$shirt = self::item(['name' => 'A shirt']);
		$socks = self::item(['name' => 'Socks']);
		$scarf = self::item(['name' => 'A scarf']);
		$combo = self::make('/combos', ['name' => 'For the evening', 'members' => [['type' => 'item', 'item' => $shirt]]]);
		$id = self::make('/packing-lists', ['name' => 'A trip', 'members' => [
			['type' => 'item', 'item' => $shirt], ['type' => 'item', 'item' => $socks],
			['type' => 'item', 'item' => $scarf], ['type' => 'combo', 'combo' => $combo],
		]]);
		$etag = self::listAs('alice', $id)['etag'];

		self::assertSame(204, $alice->delete("/items/$socks")->status);
		$list = self::listAs('alice', $id);
		self::assertSame([$shirt, $scarf, null], array_column($list['members'], 'item'));
		self::assertNotSame($etag, $list['etag']);

		self::assertSame(204, $alice->delete("/combos/$combo")->status);
		self::assertSame([$shirt, $scarf], array_column(self::listAs('alice', $id)['members'], 'item'));

		// An item that moves to another wardrobe is no longer of the
		// list's wardrobe.
		self::grant('bob', 'user', 'alice', 'edit');
		$category = self::all($alice, '/categories', ['wardrobe' => self::wardrobeId('bob')])[0]['id'];
		$moved = $alice->post("/items/$scarf/move", ['wardrobe' => self::wardrobeId('bob'), 'category' => $category]);
		self::assertSame(200, $moved->status, $moved->body);
		self::assertSame([$shirt], array_column(self::listAs('alice', $id)['members'], 'item'));

		// A list goes with its wardrobe.
		self::assertSame(204, $alice->delete('/wardrobe')->status);
		self::assertSame([], self::all($alice, '/packing-lists'));
	}

	public function testASharedListIsSeenAndPackedTogether(): void {
		$shirt = self::item(['name' => 'A shirt']);
		$id = self::make('/packing-lists', ['name' => 'A trip', 'members' => [['type' => 'item', 'item' => $shirt]]]);
		$grant = self::grant('alice', 'user', 'bob', 'view');
		self::grant('alice', 'user', 'carol', 'edit');

		// Among bob's own only once he merged alice's wardrobe.
		$count = static fn (string $user, array $query = []): int => count(self::as($user)->get('/packing-lists', $query)->json()['items']);
		self::assertSame([1, 0, 1], [$count('bob'), $count('bob', ['mine' => 'true']), $count('alice', ['mine' => 'true'])]);
		self::assertSame(200, self::as('bob')->patch('/received-grants/' . self::wardrobeId('alice') . "/$grant", ['merged' => true])->status);
		self::assertSame(1, $count('bob', ['mine' => 'true']));

		$list = self::listAs('bob', $id);
		self::assertSame(self::wardrobeId('alice'), $list['wardrobe']);
		self::assertError(403, 'forbidden', self::as('bob')->put("/packing-lists/$id", ['name' => 'Mine now'] + $list));
		self::assertError(403, 'forbidden', self::as('bob')->delete("/packing-lists/$id"));

		$list['members'][0]['packed'] = true;
		self::assertSame(200, self::as('carol')->put("/packing-lists/$id", $list)->status);
		self::assertTrue(self::listAs('alice', $id)['members'][0]['packed']);
		// Without a wardrobe a new list is one's own.
		$own = self::make('/packing-lists', ['name' => 'Hers'], 'carol');
		self::assertSame(self::wardrobeId('carol'), self::listAs('carol', $own)['wardrobe']);
		self::assertSame(404, self::as('alice')->get("/packing-lists/$own")->status);
	}

	public function testAComboThatDoesNotExistForAViewerIsNotOnTheListForThemAndStaysOnIt(): void {
		// frank lets alice see his wardrobe, and nobody else.
		self::grant('frank', 'user', 'alice', 'view');
		$hat = self::item(['name' => 'A borrowed hat'], 'frank');
		$shirt = self::item(['name' => 'A shirt']);
		$open = self::make('/combos', ['name' => 'Plain', 'members' => [['type' => 'item', 'item' => $shirt]]]);
		$hidden = self::make('/combos', ['name' => 'With the hat', 'members' => [['type' => 'item', 'item' => $shirt], ['type' => 'item', 'item' => $hat]]]);
		$id = self::make('/packing-lists', ['name' => 'A trip', 'members' => [
			['type' => 'combo', 'combo' => $hidden, 'packed' => true],
			['type' => 'item', 'item' => $shirt],
			['type' => 'combo', 'combo' => $open],
		]]);
		self::grant('alice', 'user', 'carol', 'edit');

		$carols = self::listAs('carol', $id);
		self::assertSame([null, $open], array_column($carols['members'], 'combo'));
		self::assertStringNotContainsString($hidden, (string)json_encode($carols));

		// carol writes the list as she sees it: what she can't see stays.
		$carols['members'][0]['packed'] = true;
		$written = self::as('carol')->put("/packing-lists/$id", $carols);
		self::assertSame(200, $written->status, $written->body);
		self::assertCount(2, $written->json()['members']);
		$alices = self::listAs('alice', $id);
		self::assertSame([$hidden, null, $open], array_column($alices['members'], 'combo'));
		self::assertSame([true, true, false], array_column($alices['members'], 'packed'));

		// She can't put it on a list by naming it.
		$real = self::as('carol')->put('/packing-lists/' . self::uuid(), ['wardrobe' => self::wardrobeId('alice'), 'name' => 'Hers', 'members' => [['type' => 'combo', 'combo' => $hidden]]]);
		$imagined = self::as('carol')->put('/packing-lists/' . self::uuid(), ['wardrobe' => self::wardrobeId('alice'), 'name' => 'Hers', 'members' => [['type' => 'combo', 'combo' => self::uuid()]]]);
		self::assertSame(422, $real->status, $real->body);
		self::assertSame($imagined->body, $real->body);

		// Once the hat is out of the combo, it is on the list for her too.
		// Her version of the list is another one then, and alice's isn't.
		$hers = self::listAs('carol', $id)['etag'];
		$his = self::listAs('alice', $id)['etag'];
		self::assertSame(200, self::as('alice')->put("/combos/$hidden", ['name' => 'Without the hat', 'members' => [['type' => 'item', 'item' => $shirt]]])->status);
		self::assertSame([$hidden, null, $open], array_column(self::listAs('carol', $id)['members'], 'combo'));
		self::assertNotSame($hers, self::listAs('carol', $id)['etag']);
		self::assertSame($his, self::listAs('alice', $id)['etag']);
		self::assertError(412, 'etag_mismatch', self::as('carol')->put("/packing-lists/$id", $carols, ['If-Match' => '"' . $hers . '"']));
	}
}

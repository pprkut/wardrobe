<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: Copyright 2026  Heinz Wiesinger, Amsterdam, The Netherlands
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Wardrobe\Tests\Api\Wall;

use OCA\Wardrobe\Tests\Support\Wall;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * The wall (docs/spec.md §9): a user without access gets exactly what they
 * would get if the things didn't exist, on every path.
 */
final class WallTest extends WallTestCase {
	public function testTheWorldIsThere(): void {
		// Without this, the tests below would pass on an empty server.
		foreach ([self::OWNER, self::VIEWER, self::EDITOR] as $insider) {
			self::assertSame(200, self::as($insider)->get('/wardrobes/' . $this->wardrobe)->status, $insider);
		}
		self::assertCount(2, self::all(self::as(self::OWNER), '/grants'));
		self::assertCount(1, self::all(self::as(self::VIEWER), '/received-grants'));
		self::assertCount(1, self::all(self::as(self::EDITOR), '/received-grants'));
		foreach (Wall::ENTITIES as $kind => $path) {
			self::assertNotSame([], $this->things[$kind], $kind);
			foreach ([self::VIEWER, self::EDITOR] as $insider) {
				self::assertSame(200, self::as($insider)->get("$path/" . end($this->things[$kind]))->status, "$insider $path");
			}
		}
		foreach ([self::VIEWER, self::EDITOR] as $insider) {
			$client = self::as($insider);
			self::assertCount(2, self::all($client, '/items', ['state' => 'all', 'wardrobe' => $this->wardrobe]), $insider);
			self::assertCount(2, self::all($client, '/conditions', ['wardrobe' => $this->wardrobe]));
			self::assertCount(3, self::all($client, '/photos', ['wardrobe' => $this->wardrobe]));
			self::assertCount(1, self::all($client, '/items/' . $this->things['item'][1] . '/states'));
			foreach (['original', 'mask', 'cutout', 'pretty', 'displayed'] as $file) {
				self::assertSame(200, $client->get('/photos/' . $this->things['photo'][0] . "/$file")->status, "$insider $file");
				self::assertSame(200, $client->get('/photos/' . $this->things['photo'][0] . "/$file", ['size' => 128])->status, "$insider $file");
			}
			self::assertTrue($client->get('/photos/' . $this->things['photo'][0])->json()['has_pretty'], $insider);
			self::assertSame('Northwind', $client->get('/suggestions', ['field' => 'brand'])->json()['items'][0]['value']);
			self::assertCount(2, self::all($client, '/combos', ['wardrobe' => $this->wardrobe]), $insider);
			self::assertCount(2, $client->get('/combos/' . $this->things['combo'][1] . '/items')->json()['items']);
			$logged = $insider === self::EDITOR;
			self::assertCount($logged ? 2 : 0, self::all($client, '/wear-events', ['wardrobe' => $this->wardrobe]), $insider);
			self::assertCount($logged ? 1 : 0, self::all($client, '/care-events', ['wardrobe' => $this->wardrobe]), $insider);
			self::assertSame($logged ? ['Commute'] : [], array_column($client->get('/suggestions', ['field' => 'occasion'])->json()['items'], 'value'));
			self::assertSame(1, $client->get('/items/' . $this->things['item'][0])->json()['wear_count']);
			self::assertCount(2, $client->get('/packing-lists/' . $this->things['packing_list'][0])->json()['members'], $insider);
			$statistics = $client->get('/statistics', ['wardrobe' => $this->wardrobe])->json();
			self::assertSame(2, $statistics['totals']['wears'], $insider);
			self::assertSame('Sport', $statistics['by_category'][0]['name'], $insider);
		}
	}

	public function testWhatOthersLoggedIsNothingToWhoMayOnlyLook(): void {
		foreach (['wear_event' => '/wear-events', 'care_event' => '/care-events'] as $kind => $path) {
			self::assertNotSame([], $this->things[$kind], $kind);
			foreach ($this->things[$kind] as $id) {
				self::assertSame(200, self::as(self::EDITOR)->get("$path/$id")->status, $kind);
				Wall::assertAsIfUnknown(self::as(self::VIEWER), $kind, $id, ['wardrobe' => $this->wardrobe]);
			}
		}
	}

	public function testAnOutsidersSurveyIsWhatItWasBeforeAnythingExisted(): void {
		foreach (self::OUTSIDERS as $outsider) {
			Wall::assertSurveyUnchanged($this->before[$outsider], self::as($outsider));
		}
	}

	/**
	 * @return iterable<string, array{string, int}>
	 */
	public static function outsiders(): iterable {
		return self::inParts(self::OUTSIDERS);
	}

	/**
	 * @return iterable<string, array{string, int}>
	 */
	public static function grantees(): iterable {
		return self::inParts([self::VIEWER, self::EDITOR]);
	}

	#[DataProvider('outsiders')]
	public function testByIdEverythingAnswersAnOutsiderAsIfItDidNotExist(string $asking, int $part): void {
		foreach ($this->thingsOfPart($part) as [$kind, $id]) {
			Wall::assertAsIfUnknown(self::as($asking), $kind, $id, ['wardrobe' => $this->wardrobe]);
		}
		// The attempts of the prettifier are there for who may edit.
		foreach ([self::OWNER, self::EDITOR] as $insider) {
			self::assertCount(2, self::as($insider)->get('/pretty-attempts', ['photo' => $this->things['photo'][0]])->json()['items'], $insider);
			self::assertSame(200, self::as($insider)->get('/pretty-attempts/' . $this->things['pretty_attempt'][0] . '/image')->status, $insider);
		}
		foreach (self::OUTSIDERS as $outsider) {
			// Asking for an attempt of the owner's photo is asking for
			// one of a photo that doesn't exist, whatever the id.
			foreach ([Wall::randomId(), $this->things['pretty_attempt'][1]] as $id) {
				$real = self::as($outsider)->put("/pretty-attempts/$id", ['photo' => $this->things['photo'][0], 'wardrobe' => $this->wardrobe]);
				$imagined = self::as($outsider)->put("/pretty-attempts/$id", ['photo' => Wall::randomId(), 'wardrobe' => $this->wardrobe]);
				self::assertSame([404, $imagined->body], [$real->status, $real->body], $outsider);
				$real = self::as($outsider)->put("/pretty-attempts/$id", ['photo' => $this->things['photo'][0]]);
				$imagined = self::as($outsider)->put("/pretty-attempts/$id", ['photo' => Wall::randomId()]);
				self::assertSame([404, $imagined->body], [$real->status, $real->body], $outsider);
			}
			self::assertSame(0, self::as($outsider)->get('/prettifier')->json()['used']);
		}
		// Asking changed nothing.
		self::assertCount(2, self::as(self::OWNER)->get('/pretty-attempts', ['photo' => $this->things['photo'][0]])->json()['items']);
		self::assertTrue(self::as(self::OWNER)->get('/photos/' . $this->things['photo'][0])->json()['has_pretty']);
		self::assertCount(2, self::all(self::as(self::OWNER), '/grants'));
	}

	public function testAnOutsiderCanUseAnIdOfTheOwnerForSomethingOfTheirOwn(): void {
		// Ids are unique within a wardrobe. If they were unique on the
		// server, a refused id would tell that it is taken.
		$taken = $this->things['grant'][0];
		$body = ['scope' => 'wardrobe', 'grantee' => ['type' => 'user', 'id' => self::OWNER], 'permission' => 'view'];

		$withTakenId = self::as('dave')->put("/grants/$taken", $body);
		self::assertSame(201, $withTakenId->status, $withTakenId->body);
		self::assertSame(self::wardrobeId('dave'), $withTakenId->json()['wardrobe']);

		// The owner's grant of that id is what it was.
		$owners = self::as(self::OWNER)->get("/grants/$taken")->json();
		self::assertSame(self::VIEWER, $owners['grantee']['id']);
		self::assertSame($this->wardrobe, $owners['wardrobe']);
		// And the two can be told apart by who received them.
		self::assertSame(200, self::as(self::OWNER)->get('/received-grants/' . self::wardrobeId('dave') . "/$taken")->status);
		self::assertSame(200, self::as(self::VIEWER)->get('/received-grants/' . $this->wardrobe . "/$taken")->status);
	}

	public function testAnOutsiderCanNotWriteIntoTheWardrobeOrReferToWhatIsInIt(): void {
		foreach (self::OUTSIDERS as $outsider) {
			// Things that hang on an item, hung on the owner's item: as
			// for an item that doesn't exist. So is an item in one of the
			// owner's categories or places.
			$client = self::as($outsider);
			$ownCategory = self::all($client, '/categories')[0]['id'];
			foreach ([
				['/conditions', ['kind' => 'damaged'], 'item', 'item'],
				['/photos', [], 'item', 'item'],
				['/items', [], 'category', 'category'],
				['/items', ['category' => $ownCategory], 'storage_place', 'storage_place'],
			] as [$path, $body, $member, $target]) {
				self::assertNotSame([], $this->things[$target]);
				$real = $client->put("$path/" . Wall::randomId(), [$member => end($this->things[$target])] + $body);
				$imagined = $client->put("$path/" . Wall::randomId(), [$member => Wall::randomId()] + $body);
				self::assertSame(422, $real->status, $real->body);
				self::assertSame($imagined->body, $real->body, "$path tells that the $target exists.");
			}
			// A combo of their own can't hold what is the owner's.
			foreach ([
				[['type' => 'item', 'item' => $this->things['item'][0]], ['type' => 'item', 'item' => Wall::randomId()]],
				[['type' => 'item', 'item' => $this->things['item'][0], 'item_wardrobe' => $this->wardrobe], ['type' => 'item', 'item' => Wall::randomId(), 'item_wardrobe' => Wall::randomId()]],
				[['type' => 'combo', 'combo' => $this->things['combo'][1]], ['type' => 'combo', 'combo' => Wall::randomId()]],
				[['type' => 'combo', 'combo' => $this->things['combo'][1], 'combo_wardrobe' => $this->wardrobe], ['type' => 'combo', 'combo' => Wall::randomId(), 'combo_wardrobe' => Wall::randomId()]],
				[['type' => 'slot', 'category' => end($this->things['category'])], ['type' => 'slot', 'category' => Wall::randomId()]],
				[['type' => 'slot', 'category' => $ownCategory, 'layer' => end($this->things['layer'])], ['type' => 'slot', 'category' => $ownCategory, 'layer' => Wall::randomId()]],
			] as [$realMember, $imaginedMember]) {
				$real = $client->put('/combos/' . Wall::randomId(), ['name' => 'Mine', 'members' => [$realMember]]);
				$imagined = $client->put('/combos/' . Wall::randomId(), ['name' => 'Mine', 'members' => [$imaginedMember]]);
				self::assertSame(422, $real->status, $real->body);
				self::assertSame($imagined->body, $real->body);
			}
			// An event of their own can't hold what is the owner's.
			foreach ([
				['/wear-events', ['date' => '2026-10-05', 'items' => [['item' => $this->things['item'][0]]]], ['date' => '2026-10-05', 'items' => [['item' => Wall::randomId()]]]],
				['/wear-events', ['date' => '2026-10-05', 'items' => [['item' => $this->things['item'][0], 'item_wardrobe' => $this->wardrobe]]], ['date' => '2026-10-05', 'items' => [['item' => Wall::randomId(), 'item_wardrobe' => Wall::randomId()]]]],
				['/wear-events', ['date' => '2026-10-05', 'status' => 'planned', 'outfit' => $this->things['combo'][1]], ['date' => '2026-10-05', 'status' => 'planned', 'outfit' => Wall::randomId()]],
				['/wear-events', ['date' => '2026-10-05', 'status' => 'planned', 'wardrobe' => $this->wardrobe], ['date' => '2026-10-05', 'status' => 'planned', 'wardrobe' => Wall::randomId()]],
				['/care-events', ['items' => [$this->things['item'][0]], 'kind' => $this->things['care_kind'][0]], ['items' => [Wall::randomId()], 'kind' => Wall::randomId()]],
				['/care-events', ['items' => [$this->things['item'][0]], 'kind' => $this->things['care_kind'][0], 'wardrobe' => $this->wardrobe], ['items' => [Wall::randomId()], 'kind' => Wall::randomId(), 'wardrobe' => Wall::randomId()]],
			] as [$path, $realBody, $imaginedBody]) {
				$real = $client->put("$path/" . Wall::randomId(), $realBody);
				$imagined = $client->put("$path/" . Wall::randomId(), $imaginedBody);
				self::assertSame(422, $real->status, $real->body);
				self::assertSame($imagined->body, $real->body, "$path tells that something exists.");
			}
			// A photo of their own can't show a condition of the owner's.
			$ownItem = self::item([], $outsider);
			$real = $client->put('/photos/' . Wall::randomId(), ['item' => $ownItem, 'condition' => $this->things['condition'][0]]);
			$imagined = $client->put('/photos/' . Wall::randomId(), ['item' => $ownItem, 'condition' => Wall::randomId()]);
			self::assertSame(422, $real->status, $real->body);
			self::assertSame($imagined->body, $real->body);
			// An item with the id of one of the owner's is their own, and
			// a photo of it with the id of one of the owner's as well.
			$taken = $this->things['item'][0];
			$made = $client->put("/items/$taken", ['category' => $ownCategory]);
			self::assertSame(201, $made->status, $made->body);
			self::assertSame(self::wardrobeId($outsider), $made->json()['wardrobe']);
			$takenPhoto = $this->things['photo'][0];
			self::assertSame(201, $client->put("/photos/$takenPhoto", ['item' => $taken])->status);
			self::assertFalse($client->get("/photos/$takenPhoto")->json()['has_original']);
			self::assertError(404, 'not_found', $client->get("/photos/$takenPhoto/original"));
			self::assertSame(204, $client->delete("/items/$taken")->status);
			self::assertSame(204, $client->delete("/items/$ownItem")->status);
			// The owner's are what they were, files and all.
			$owners = self::as(self::OWNER)->get("/items/$taken")->json();
			self::assertSame('A blue jacket', $owners['name']);
			self::assertSame($takenPhoto, $owners['photo']['id']);
			self::assertSame(200, self::as(self::OWNER)->get("/photos/$takenPhoto/cutout")->status);
			// Filters that name something of the owner's find nothing.
			foreach ([
				['/items', ['category' => $this->things['category'][0]]],
				['/items', ['storage_place' => $this->things['storage_place'][0]]],
				['/items', ['owner' => self::OWNER]],
				['/items', ['wardrobe' => $this->wardrobe]],
				['/items', ['brand' => 'Northwind', 'state' => 'all']],
				['/items', ['attr' => ['club' => 'Harriers']]],
				['/items', ['condition' => 'open']],
				['/conditions', ['item' => $taken]],
				['/photos', ['item' => $taken]],
				['/photos', ['wardrobe' => $this->wardrobe]],
				['/combos', ['wardrobe' => $this->wardrobe]],
				['/combos', ['item' => $taken, 'item_wardrobe' => $this->wardrobe]],
				['/combos', ['owner' => self::OWNER]],
				['/suggestions', ['field' => 'brand', 'wardrobe' => $this->wardrobe]],
				['/suggestions', ['field' => 'occasion', 'wardrobe' => $this->wardrobe]],
				['/wear-events', ['wardrobe' => $this->wardrobe]],
				['/wear-events', ['item' => $taken, 'item_wardrobe' => $this->wardrobe]],
				['/wear-events', ['outfit' => $this->things['combo'][1]]],
				['/care-events', ['wardrobe' => $this->wardrobe]],
				['/care-events', ['item' => $taken]],
				['/care-events', ['kind' => $this->things['care_kind'][0]]],
			] as [$path, $query]) {
				self::assertSame([], $client->get($path, $query)->json()['items'], $path . ' ' . json_encode($query));
			}
		}
		foreach (['item', 'condition', 'photo'] as $kind) {
			self::assertCount(count($this->things[$kind]), self::all(self::as(self::OWNER), '/' . $kind . 's', ['state' => 'all']), $kind);
		}

		$bodies = [
			'layer' => ['name' => 'Mine'],
			'storage_place' => ['name' => 'Mine'],
			'care_kind' => ['name' => 'Mine'],
			'category' => ['name' => 'Mine'],
			'attribute' => ['key' => 'mine', 'label' => 'Mine', 'type' => 'text'],
			'packing_list' => ['name' => 'Mine'],
		];
		$references = [
			'storage_place' => ['parent' => 'storage_place'],
			'category' => ['parent' => 'category', 'default_layer' => 'layer'],
			'attribute' => ['category' => 'category'],
		];
		foreach (self::OUTSIDERS as $outsider) {
			$client = self::as($outsider);
			$ownCategory = self::all($client, '/categories')[0]['id'];
			foreach (Wall::ENTITIES as $kind => $path) {
				$body = $bodies[$kind] + ($kind === 'attribute' ? ['category' => $ownCategory] : []);
				// Naming the wardrobe: as for a wardrobe that doesn't exist.
				$real = $client->put("$path/" . Wall::randomId(), ['wardrobe' => $this->wardrobe] + $body);
				$imagined = $client->put("$path/" . Wall::randomId(), ['wardrobe' => Wall::randomId()] + $body);
				self::assertSame(422, $real->status, $real->body);
				self::assertSame($imagined->body, $real->body, "$path tells that the wardrobe exists.");

				// Referring to something in it: as for an id nobody used.
				foreach ($references[$kind] ?? [] as $member => $target) {
					$real = $client->put("$path/" . Wall::randomId(), [$member => end($this->things[$target])] + $body);
					$imagined = $client->put("$path/" . Wall::randomId(), [$member => Wall::randomId()] + $body);
					self::assertSame(422, $real->status, $real->body);
					self::assertSame($imagined->body, $real->body, "$path tells that the $target exists.");
				}

				// An id that is taken there is free for the outsider.
				$taken = end($this->things[$kind]);
				$made = $client->put("$path/$taken", $body);
				self::assertSame(201, $made->status, $made->body);
				self::assertSame(self::wardrobeId($outsider), $made->json()['wardrobe']);
				self::assertSame(204, $client->delete("$path/$taken")->status);
				self::assertSame(200, self::as(self::OWNER)->get("$path/$taken")->status);
			}
			// What is in the wardrobe can't be put on a list of one's own.
			foreach (['item', 'combo'] as $type) {
				$real = $client->put('/packing-lists/' . Wall::randomId(), ['name' => 'Mine', 'members' => [['type' => $type, $type => $this->things[$type][0]]]]);
				$imagined = $client->put('/packing-lists/' . Wall::randomId(), ['name' => 'Mine', 'members' => [['type' => $type, $type => Wall::randomId()]]]);
				self::assertSame(422, $real->status, $real->body);
				self::assertSame($imagined->body, $real->body, "A packing list tells that the $type exists.");
			}
			// Narrowing a list to the wardrobe gives nothing, as for any id.
			foreach (Wall::ENTITIES as $path) {
				self::assertSame(
					$client->get($path, ['wardrobe' => Wall::randomId()])->body,
					$client->get($path, ['wardrobe' => $this->wardrobe])->body,
				);
			}
			self::assertSame(
				$client->get('/attributes', ['category' => Wall::randomId(), 'inherited' => 'true'])->body,
				$client->get('/attributes', ['category' => end($this->things['category']), 'inherited' => 'true'])->body,
			);
		}
		foreach (Wall::ENTITIES as $kind => $path) {
			self::assertCount(count($this->things[$kind]), self::all(self::as(self::OWNER), $path));
		}
	}

	public function testAComboWithAnItemTheViewerCanNotSeeDoesNotExistForThem(): void {
		// frank lets the owner see his wardrobe, and nobody else. The
		// owner's grantees are outsiders to whatever holds his item.
		$franks = self::item(['name' => 'A borrowed hat'], 'frank');
		self::grant('frank', 'user', self::OWNER, 'view');
		$grantees = [self::VIEWER, self::EDITOR];
		$before = [];
		foreach ($grantees as $grantee) {
			$before[$grantee] = Wall::survey(self::as($grantee));
		}

		$direct = self::make('/combos', ['name' => 'With the hat', 'listed' => true, 'tags' => ['borrowed'], 'members' => [
			['type' => 'item', 'item' => $this->things['item'][0]],
			['type' => 'item', 'item' => $franks],
		]]);
		$around = self::make('/combos', ['name' => 'Around it', 'listed' => true, 'members' => [['type' => 'combo', 'combo' => $direct]]]);
		$deep = self::make('/combos', ['name' => 'Deep', 'members' => [
			['type' => 'combo', 'combo' => $this->things['combo'][0]],
			['type' => 'combo', 'combo' => $around],
		]]);
		self::assertCount(5, self::all(self::as(self::OWNER), '/combos'));

		foreach ($grantees as $grantee) {
			$client = self::as($grantee);
			Wall::assertSurveyUnchanged($before[$grantee], $client, 'Combos with a hidden item.');
			foreach ([$direct, $around, $deep] as $hidden) {
				Wall::assertAsIfUnknown($client, 'combo', $hidden, ['wardrobe' => $this->wardrobe]);
			}
			Wall::assertAsIfUnknown($client, 'item', $franks, ['wardrobe' => self::wardrobeId('frank')]);
			// The item they do see is in two combos for them, not five.
			self::assertCount(2, self::all($client, '/combos', ['item' => $this->things['item'][0]]));
			self::assertSame([], self::all($client, '/combos', ['q' => 'hat']));
			self::assertSame([], self::all($client, '/combos', ['tag' => 'borrowed']));
		}
		// Naming a hidden combo as a member is naming nothing.
		$real = self::as(self::EDITOR)->put('/combos/' . Wall::randomId(), ['wardrobe' => $this->wardrobe, 'name' => 'Mine', 'members' => [['type' => 'combo', 'combo' => $deep]]]);
		$imagined = self::as(self::EDITOR)->put('/combos/' . Wall::randomId(), ['wardrobe' => $this->wardrobe, 'name' => 'Mine', 'members' => [['type' => 'combo', 'combo' => Wall::randomId()]]]);
		self::assertSame(422, $real->status, $real->body);
		self::assertSame($imagined->body, $real->body);
		// And frank sees none of what was built on his hat.
		self::assertSame([], self::all(self::as('frank'), '/combos'));
		foreach ([$direct, $around, $deep] as $hidden) {
			Wall::assertAsIfUnknown(self::as('frank'), 'combo', $hidden, ['wardrobe' => $this->wardrobe]);
		}
	}

	public function testAWearEventShowsEachViewerOnlyWhatTheyMaySee(): void {
		// frank and the owner let each other edit; nobody else sees
		// frank's wardrobe. The owner's grantees are outsiders to his
		// things, and he to theirs.
		$owner = self::as(self::OWNER);
		$frank = self::as('frank');
		$franksWardrobe = self::wardrobeId('frank');
		$hat = self::item(['name' => 'A borrowed hat'], 'frank');
		$jacket = $this->things['item'][0];
		self::grant('frank', 'user', self::OWNER, 'edit');
		self::grant(self::OWNER, 'user', 'frank', 'edit');
		$grantees = [self::VIEWER, self::EDITOR];
		$before = [];
		foreach ($grantees as $grantee) {
			$before[$grantee] = Wall::survey(self::as($grantee));
		}

		// In frank's wardrobe: his hat with the owner's jacket, from an
		// outfit of his that holds both.
		$outfit = self::make('/combos', ['name' => 'Borrowed', 'listed' => true, 'members' => [
			['type' => 'item', 'item' => $hat], ['type' => 'item', 'item' => $jacket],
		]], 'frank');
		$franks = self::make('/wear-events', [
			'date' => '2026-11-03', 'time' => '18:00', 'outfit' => $outfit, 'note' => 'To the concert.', 'rating' => 5, 'occasion' => 'Concert',
			'items' => [['item' => $hat], ['item' => $jacket]],
		], 'frank');
		// Who may only look sees that the jacket was worn, not the event.
		Wall::assertAsIfUnknown(self::as(self::VIEWER), 'wear_event', $franks, ['wardrobe' => $franksWardrobe]);
		self::assertSame(2, self::as(self::VIEWER)->get("/items/$jacket")->json()['wear_count']);
		foreach (Wall::survey(self::as(self::VIEWER)) as $path => $answer) {
			foreach ([$hat, $outfit, $franks, $franksWardrobe, 'Concert', 'concert', 'borrowed', 'frank'] as $hidden) {
				self::assertStringNotContainsString($hidden, $answer, "$path tells the viewer about frank.");
			}
		}
		foreach ([self::EDITOR] as $grantee) {
			$client = self::as($grantee);
			// The jacket was worn: that, when and by whom.
			$seen = $client->get("/wear-events/$franks");
			self::assertSame(200, $seen->status, $seen->body);
			self::assertSame([
				'id' => $franks, 'wardrobe' => $franksWardrobe, 'date' => '2026-11-03', 'time' => '18:00', 'status' => 'worn',
				'outfit' => null, 'outfit_wardrobe' => null, 'note' => null, 'rating' => null, 'occasion' => null, 'logged_by' => 'frank',
				'items' => [['item' => $jacket, 'item_wardrobe' => $this->wardrobe, 'layer' => null]],
				'partial' => true,
			], array_diff_key($seen->json(), ['created_at' => 0, 'updated_at' => 0, 'etag' => 0]));
			self::assertSame(2, $client->get("/items/$jacket")->json()['wear_count']);
			// Nothing else of frank's is anywhere in what they see.
			foreach (Wall::survey($client) as $path => $answer) {
				foreach ([$hat, $outfit, 'Concert', 'concert', 'borrowed'] as $hidden) {
					self::assertStringNotContainsString($hidden, $answer, "$path tells $grantee about frank's things.");
				}
			}
			Wall::assertAsIfUnknown($client, 'item', $hat, ['wardrobe' => $franksWardrobe]);
			Wall::assertAsIfUnknown($client, 'combo', $outfit, ['wardrobe' => $franksWardrobe]);
			self::assertError(404, 'not_found', $client->delete("/wear-events/$franks?wardrobe=$franksWardrobe"));
			self::assertSame([], self::all($client, '/wear-events', ['item' => $hat, 'item_wardrobe' => $franksWardrobe]));
		}
		// An event in which nothing was worn that they may see is none.
		self::assertSame(204, $frank->delete("/wear-events/$franks")->status);
		foreach ($grantees as $grantee) {
			// The jacket is what it was before it was worn, but for when
			// it last changed.
			$before[$grantee] = Wall::survey(self::as($grantee));
		}
		$planned = self::make('/wear-events', ['date' => '2026-12-31', 'status' => 'planned', 'items' => [['item' => $jacket], ['item' => $hat]]], 'frank');
		self::assertSame([$jacket, $hat], array_column($owner->get("/wear-events/$planned")->json()['items'], 'item'));
		$only = self::make('/wear-events', ['date' => '2026-11-04', 'items' => [['item' => $hat]], 'occasion' => 'Concert'], 'frank');
		$cared = self::make('/care-events', ['items' => [$hat], 'kind' => self::all($frank, '/care-kinds', ['wardrobe' => $franksWardrobe])[0]['id']], 'frank');
		foreach ($grantees as $grantee) {
			Wall::assertSurveyUnchanged($before[$grantee], self::as($grantee), 'An event of frank\'s with his hat alone, and a plan.');
			Wall::assertAsIfUnknown(self::as($grantee), 'wear_event', $planned, ['wardrobe' => $franksWardrobe]);
			Wall::assertAsIfUnknown(self::as($grantee), 'wear_event', $only, ['wardrobe' => $franksWardrobe]);
			Wall::assertAsIfUnknown(self::as($grantee), 'care_event', $cared, ['wardrobe' => $franksWardrobe]);
		}

		// In the owner's wardrobe: the jacket with frank's hat. Who may edit
		// sees the event, and not the hat in it; who may only look, nothing.
		$mixed = self::make('/wear-events', ['date' => '2026-11-05', 'note' => 'With the hat.', 'items' => [['item' => $jacket], ['item' => $hat]]]);
		self::assertCount(2, $owner->get("/wear-events/$mixed")->json()['items']);
		Wall::assertAsIfUnknown(self::as(self::VIEWER), 'wear_event', $mixed, ['wardrobe' => $this->wardrobe]);
		foreach ([self::EDITOR] as $grantee) {
			$client = self::as($grantee);
			$seen = $client->get("/wear-events/$mixed")->json();
			self::assertSame([[$jacket], 'With the hat.', false], [array_column($seen['items'], 'item'), $seen['note'], $seen['partial']]);
			foreach (Wall::survey($client) as $path => $answer) {
				self::assertStringNotContainsString($hat, $answer, "$path tells $grantee about frank's hat.");
				// The feed still says that the event of frank's in which
				// the jacket was worn is gone, and where it was.
				if (!str_starts_with($path, '/changes')) {
					self::assertStringNotContainsString($franksWardrobe, $answer, "$path tells $grantee about frank's wardrobe.");
				}
			}
			self::assertSame([], self::all($client, '/wear-events', ['item' => $hat]));
		}
		// The editor changes the event; the hat stays in it, and counted.
		$seen = self::as(self::EDITOR)->get("/wear-events/$mixed")->json();
		self::assertSame(200, self::as(self::EDITOR)->put("/wear-events/$mixed", ['note' => 'Windy.'] + $seen)->status);
		self::assertSame([$jacket, $hat], array_column($owner->get("/wear-events/$mixed")->json()['items'], 'item'));
		self::assertSame(2, $frank->get("/items/$hat")->json()['wear_count']);

		// The outsiders saw none of it.
		foreach (self::OUTSIDERS as $outsider) {
			Wall::assertSurveyUnchanged($this->before[$outsider], self::as($outsider));
			foreach ([$only, $mixed] as $event) {
				Wall::assertAsIfUnknown(self::as($outsider), 'wear_event', $event, ['wardrobe' => $this->wardrobe]);
				Wall::assertAsIfUnknown(self::as($outsider), 'wear_event', $event, ['wardrobe' => $franksWardrobe]);
			}
		}
	}

	public function testAViewerCanNotActAsTheOwner(): void {
		// The grants of a wardrobe are its owner's alone: a grantee, even
		// one who may edit, sees and changes only their own.
		foreach ([self::VIEWER, self::EDITOR] as $grantee) {
			self::assertSame([], self::all(self::as($grantee), '/grants'));
			foreach ($this->things['grant'] as $id) {
				self::assertError(404, 'not_found', self::as($grantee)->get("/grants/$id"));
				self::assertError(404, 'not_found', self::as($grantee)->delete("/grants/$id"));
			}
		}
		self::assertCount(2, self::all(self::as(self::OWNER), '/grants'));
	}

	#[DataProvider('grantees')]
	public function testRemovingTheGrantsPutsTheGranteesOutside(string $former, int $part): void {
		foreach (self::all(self::as(self::OWNER), '/grants') as $grant) {
			self::assertSame(204, self::as(self::OWNER)->delete('/grants/' . $grant['id'])->status);
		}
		foreach ($this->thingsOfPart($part) as [$kind, $id]) {
			Wall::assertAsIfUnknown(self::as($former), $kind, $id, ['wardrobe' => $this->wardrobe]);
		}
		self::assertSame([self::wardrobeId($former)], self::ids(self::all(self::as($former), '/wardrobes')));
		self::assertSame([], self::all(self::as($former), '/received-grants'));
	}

	public function testErrorsDoNotTellAnOutsiderAnything(): void {
		// A request that is wrong in itself is answered the same whether
		// or not it names something that exists.
		foreach (self::OUTSIDERS as $outsider) {
			$real = self::as($outsider)->patch('/received-grants/' . $this->wardrobe . '/' . $this->things['grant'][0], ['merged' => 'yes']);
			$imagined = self::as($outsider)->patch('/received-grants/' . Wall::randomId() . '/' . Wall::randomId(), ['merged' => 'yes']);
			self::assertSame($imagined->status . $imagined->body, $real->status . $real->body);
			self::assertSame(404, $real->status);
		}
	}
}

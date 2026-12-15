<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: Copyright 2026  Heinz Wiesinger, Amsterdam, The Netherlands
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Wardrobe\Tests\Api\Wall;

use OCA\Wardrobe\Tests\Support\Wall;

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
			foreach (['original', 'mask', 'cutout', 'displayed'] as $file) {
				self::assertSame(200, $client->get('/photos/' . $this->things['photo'][0] . "/$file")->status, "$insider $file");
				self::assertSame(200, $client->get('/photos/' . $this->things['photo'][0] . "/$file", ['size' => 128])->status, "$insider $file");
			}
			self::assertSame('Northwind', $client->get('/suggestions', ['field' => 'brand'])->json()['items'][0]['value']);
		}
	}

	public function testAnOutsidersSurveyIsWhatItWasBeforeAnythingExisted(): void {
		foreach (self::OUTSIDERS as $outsider) {
			Wall::assertSurveyUnchanged($this->before[$outsider], self::as($outsider));
		}
	}

	public function testByIdEverythingAnswersAnOutsiderAsIfItDidNotExist(): void {
		foreach (self::OUTSIDERS as $outsider) {
			foreach ($this->things as $kind => $ids) {
				foreach ($ids as $id) {
					Wall::assertAsIfUnknown(self::as($outsider), $kind, $id, ['wardrobe' => $this->wardrobe]);
				}
			}
		}
		// Asking changed nothing.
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
				$real = $client->put("$path/" . Wall::randomId(), [$member => end($this->things[$target])] + $body);
				$imagined = $client->put("$path/" . Wall::randomId(), [$member => Wall::randomId()] + $body);
				self::assertSame(422, $real->status, $real->body);
				self::assertSame($imagined->body, $real->body, "$path tells that the $target exists.");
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
				['/suggestions', ['field' => 'brand', 'wardrobe' => $this->wardrobe]],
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

	public function testRemovingTheGrantsPutsTheGranteesOutside(): void {
		foreach (self::all(self::as(self::OWNER), '/grants') as $grant) {
			self::assertSame(204, self::as(self::OWNER)->delete('/grants/' . $grant['id'])->status);
		}
		foreach ([self::VIEWER, self::EDITOR] as $former) {
			foreach ($this->things as $kind => $ids) {
				foreach ($ids as $id) {
					Wall::assertAsIfUnknown(self::as($former), $kind, $id, ['wardrobe' => $this->wardrobe]);
				}
			}
			self::assertSame([self::wardrobeId($former)], self::ids(self::all(self::as($former), '/wardrobes')));
			self::assertSame([], self::all(self::as($former), '/received-grants'));
		}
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

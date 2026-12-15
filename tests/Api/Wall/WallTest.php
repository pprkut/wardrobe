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

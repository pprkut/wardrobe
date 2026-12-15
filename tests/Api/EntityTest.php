<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: Copyright 2026  Heinz Wiesinger, Amsterdam, The Netherlands
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Wardrobe\Tests\Api;

use OCA\Wardrobe\Tests\Support\ApiTestCase;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * What layers, storage places, kinds of care, categories and attribute
 * definitions have in common: made and replaced by PUT, listed, deleted,
 * and reached through the wardrobe they are in.
 */
final class EntityTest extends ApiTestCase {
	/**
	 * @return array<string, array{string, array<string, mixed>, array<string, mixed>}> path, a body, a change to it
	 */
	public static function kinds(): array {
		return [
			'layers' => ['/layers', ['name' => 'Base'], ['name' => 'Next to the skin']],
			'storage places' => ['/storage-places', ['name' => 'Hall cupboard'], ['note' => 'Top shelf']],
			'kinds of care' => ['/care-kinds', ['name' => 'Aired'], ['resets_wear_counter' => true]],
			'categories' => ['/categories', ['name' => 'Costumes'], ['wears_before_care' => 3]],
			'attributes' => ['/attributes', ['key' => 'fabric', 'label' => 'Fabric', 'type' => 'text'], ['label' => 'Material']],
		];
	}

	/**
	 * Fills in what a body needs from the wardrobe it goes to.
	 *
	 * @param array<string, mixed> $body
	 * @return array<string, mixed>
	 */
	private static function complete(string $path, array $body, string $user, ?string $wardrobe = null): array {
		if ($path === '/attributes') {
			$categories = self::all(self::as($user), '/categories', ['wardrobe' => $wardrobe ?? self::wardrobeId($user)]);
			$body['category'] = $categories[0]['id'];
		}
		return $body;
	}

	/**
	 * @param array<string, mixed> $body
	 * @param array<string, mixed> $change
	 */
	#[DataProvider('kinds')]
	public function testAnEntityIsMadeReadReplacedAndDeleted(string $path, array $body, array $change): void {
		$alice = self::as('alice');
		$body = self::complete($path, $body, 'alice');
		$id = self::uuid();
		$before = count(self::all($alice, $path));

		$made = $alice->put("$path/$id", $body);
		self::assertSame(201, $made->status, $made->body);
		$entity = $made->json();
		self::assertSame($id, $entity['id']);
		self::assertSame(self::wardrobeId('alice'), $entity['wardrobe']);
		foreach ($body as $key => $value) {
			self::assertSame($value, $entity[$key], $key);
		}
		self::assertSame('"' . $entity['etag'] . '"', $made->header('ETag'));
		self::assertSame($entity, $alice->get("$path/$id")->json());
		self::assertCount($before + 1, self::all($alice, $path));
		self::assertContains($id, self::ids(self::all($alice, $path)));

		// The same again changes nothing, whatever else the body carries.
		$again = $alice->put("$path/$id", $entity);
		self::assertSame(200, $again->status, $again->body);
		self::assertSame($entity, $again->json());

		$replaced = $alice->put("$path/$id", $change + $body);
		self::assertSame(200, $replaced->status, $replaced->body);
		foreach ($change as $key => $value) {
			self::assertSame($value, $replaced->json()[$key], $key);
		}
		self::assertNotSame($entity['etag'], $replaced->json()['etag']);
		self::assertSame($entity['created_at'], $replaced->json()['created_at']);

		self::assertSame(204, $alice->delete("$path/$id")->status);
		self::assertError(404, 'not_found', $alice->get("$path/$id"));
		self::assertError(404, 'not_found', $alice->delete("$path/$id"));
		self::assertCount($before, self::all($alice, $path));
	}

	/**
	 * @param array<string, mixed> $body
	 * @param array<string, mixed> $change
	 */
	#[DataProvider('kinds')]
	public function testWritesAreConditional(string $path, array $body, array $change): void {
		$alice = self::as('alice');
		$body = self::complete($path, $body, 'alice');
		$id = self::uuid();

		self::assertError(412, 'etag_mismatch', $alice->put("$path/$id", $body, ['If-Match' => '"0123"']));
		$made = $alice->put("$path/$id", $body, ['If-None-Match' => '*']);
		self::assertSame(201, $made->status, $made->body);
		$etag = $made->json()['etag'];

		$taken = $alice->put("$path/$id", $change + $body, ['If-None-Match' => '*']);
		self::assertError(412, 'etag_mismatch', $taken);
		self::assertSame($etag, $taken->json()['current']['etag']);

		$replaced = $alice->put("$path/$id", $change + $body, ['If-Match' => '"' . $etag . '"']);
		self::assertSame(200, $replaced->status, $replaced->body);

		$stale = $alice->put("$path/$id", $body, ['If-Match' => '"' . $etag . '"']);
		self::assertError(412, 'etag_mismatch', $stale);
		self::assertSame($replaced->json(), $stale->json()['current']);

		self::assertError(412, 'etag_mismatch', $alice->delete("$path/$id", ['If-Match' => '"' . $etag . '"']));
		self::assertSame(204, $alice->delete("$path/$id", ['If-Match' => '"' . $replaced->json()['etag'] . '"'])->status);
	}

	/**
	 * @param array<string, mixed> $body
	 * @param array<string, mixed> $change
	 */
	#[DataProvider('kinds')]
	public function testAGranteeSeesAndWithThePermissionEditsWhatIsShared(string $path, array $body, array $change): void {
		$wardrobe = self::wardrobeId('alice');
		$id = self::uuid();
		$body = self::complete($path, $body, 'alice');
		self::assertSame(201, self::as('alice')->put("$path/$id", $body)->status);
		$own = self::ids(self::all(self::as('bob'), $path));
		self::assertError(404, 'not_found', self::as('bob')->get("$path/$id"));

		$grant = self::grant('alice', 'user', 'bob', 'view');
		$seen = self::as('bob')->get("$path/$id");
		self::assertSame(200, $seen->status);
		self::assertSame($wardrobe, $seen->json()['wardrobe']);
		// The user's own come first, then those shared with them.
		$listed = self::ids(self::all(self::as('bob'), $path));
		self::assertSame($own, array_slice($listed, 0, count($own)));
		self::assertContains($id, $listed);
		self::assertSame(
			self::ids(self::all(self::as('alice'), $path)),
			self::ids(self::all(self::as('bob'), $path, ['wardrobe' => $wardrobe])),
		);
		self::assertSame($own, self::ids(self::all(self::as('bob'), $path, ['wardrobe' => self::wardrobeId('bob')])));

		// Viewing is not editing.
		self::assertError(403, 'forbidden', self::as('bob')->put("$path/$id", $change + $body));
		self::assertError(403, 'forbidden', self::as('bob')->delete("$path/$id"));
		$new = self::uuid();
		self::assertError(403, 'forbidden', self::as('bob')->put("$path/$new", ['wardrobe' => $wardrobe] + $body));
		self::assertError(404, 'not_found', self::as('alice')->get("$path/$new"));

		self::assertSame(204, self::as('alice')->delete("/grants/$grant")->status);
		self::grant('alice', 'user', 'bob', 'edit');
		$replaced = self::as('bob')->put("$path/$id", $change + $body);
		self::assertSame(200, $replaced->status, $replaced->body);
		self::assertSame($wardrobe, $replaced->json()['wardrobe']);
		// (An attribute needs a key of its own.)
		$made = self::as('bob')->put("$path/$new", ['wardrobe' => $wardrobe, 'key' => 'another'] + $body);
		self::assertSame(201, $made->status, $made->body);
		self::assertSame($wardrobe, self::as('alice')->get("$path/$new")->json()['wardrobe']);
		self::assertSame(204, self::as('bob')->delete("$path/$new")->status);
		self::assertSame(204, self::as('bob')->delete("$path/$id")->status);
		self::assertError(404, 'not_found', self::as('alice')->get("$path/$id"));
	}

	/**
	 * @param array<string, mixed> $body
	 * @param array<string, mixed> $change
	 */
	#[DataProvider('kinds')]
	public function testTheSameIdCanBeInTwoWardrobes(string $path, array $body, array $change): void {
		$id = self::uuid();
		$wardrobe = self::wardrobeId('alice');
		self::assertSame(201, self::as('alice')->put("$path/$id", self::complete($path, $body, 'alice'))->status);
		self::grant('alice', 'user', 'bob', 'edit');

		// Without a wardrobe, an id that exists is the one meant.
		self::assertSame($wardrobe, self::as('bob')->get("$path/$id")->json()['wardrobe']);
		$mine = self::as('bob')->put("$path/$id", ['wardrobe' => self::wardrobeId('bob')] + self::complete($path, $body, 'bob'));
		self::assertSame(201, $mine->status, $mine->body);

		// From then on the user's own wins, and the other is named.
		self::assertSame(self::wardrobeId('bob'), self::as('bob')->get("$path/$id")->json()['wardrobe']);
		self::assertSame($wardrobe, self::as('bob')->get("$path/$id", ['wardrobe' => $wardrobe])->json()['wardrobe']);
		self::assertSame(204, self::as('bob')->delete("$path/$id?wardrobe=$wardrobe")->status);
		self::assertError(404, 'not_found', self::as('alice')->get("$path/$id"));
		self::assertSame(200, self::as('bob')->get("$path/$id")->status);
	}

	/**
	 * @param array<string, mixed> $body
	 * @param array<string, mixed> $change
	 */
	#[DataProvider('kinds')]
	public function testWhatIsWrongIsRefused(string $path, array $body, array $change): void {
		$alice = self::as('alice');
		$body = self::complete($path, $body, 'alice');
		$id = self::uuid();
		$required = $path === '/attributes' ? 'label' : 'name';

		$missing = $alice->put("$path/$id", array_diff_key($body, [$required => true]));
		self::assertError(422, 'validation_failed', $missing);
		self::assertArrayHasKey($required, $missing->json()['fields']);

		$wrong = $alice->put("$path/$id", [$required => ['a', 'list']] + $body);
		self::assertError(422, 'validation_failed', $wrong);
		self::assertArrayHasKey($required, $wrong->json()['fields']);
		self::assertError(422, 'validation_failed', $alice->put("$path/$id", [$required => str_repeat('n', 256)] + $body));
		self::assertError(422, 'validation_failed', $alice->put("$path/$id", [$required => '  '] + $body));

		$elsewhere = $alice->put("$path/$id", ['wardrobe' => self::wardrobeId('dave')] + $body);
		self::assertError(422, 'validation_failed', $elsewhere);
		self::assertSame(['wardrobe'], array_keys($elsewhere->json()['fields']));
		$nowhere = $alice->put("$path/$id", ['wardrobe' => self::uuid()] + $body);
		self::assertSame($elsewhere->body, $nowhere->body);

		self::assertError(400, 'bad_request', $alice->put("$path/not-an-id", $body));
		self::assertError(404, 'not_found', $alice->get("$path/$id"));
		self::assertError(401, 'unauthorised', self::anonymous()->get($path));
		self::assertSame(412, self::as('alice')->get($path, [], ['OCS-APIRequest' => ''])->status);
	}

	/**
	 * @param array<string, mixed> $body
	 * @param array<string, mixed> $change
	 */
	#[DataProvider('kinds')]
	public function testAListComesInPages(string $path, array $body, array $change): void {
		$alice = self::as('alice');
		$body = self::complete($path, $body, 'alice');
		for ($i = 0; $i < 3; $i++) {
			self::assertSame(201, $alice->put("$path/" . self::uuid(), ['key' => "extra_$i"] + $body)->status);
		}
		$all = self::ids(self::all($alice, $path));

		$paged = [];
		$cursor = null;
		do {
			$page = $alice->get($path, ['limit' => 2] + ($cursor === null ? [] : ['cursor' => $cursor]))->json();
			self::assertLessThanOrEqual(2, count($page['items']));
			array_push($paged, ...self::ids($page['items']));
			$cursor = $page['next_cursor'];
		} while ($cursor !== null);
		self::assertSame($all, $paged);
		self::assertError(400, 'bad_request', $alice->get($path, ['limit' => 0]));
		self::assertError(400, 'bad_request', $alice->get($path, ['cursor' => 'nonsense']));
	}
}

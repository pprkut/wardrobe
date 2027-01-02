<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: Copyright 2026  Heinz Wiesinger, Amsterdam, The Netherlands
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Wardrobe\Tests\Support;

use PHPUnit\Framework\TestCase;

/**
 * The base of the API tests: real HTTP against the installed server, as
 * users with app passwords, every response checked against the contract.
 */
abstract class ApiTestCase extends TestCase {
	/** The groups of the tests; their members are removed before each test. */
	protected const GROUPS = ['wardrobe-family', 'wardrobe-friends'];

	/**
	 * Every test starts with users who have nothing: each deletes their
	 * wardrobe, which is made again, empty, with their next request.
	 */
	#[\Override]
	protected function setUp(): void {
		parent::setUp();
		$server = Server::get();
		// The first test of a run doesn't know what an earlier run left.
		$users = self::$clean ? $server->takeActiveUsers() : Server::USERS;
		if (!self::$clean) {
			// Who is in a group is among it.
			foreach (self::GROUPS as $group) {
				$server->deleteGroup($group);
				$server->ensureGroup($group);
			}
		}
		self::$clean = true;
		foreach ($users as $user) {
			$response = $server->as($user)->delete('/wardrobe');
			self::assertSame(204, $response->status, $response->body);
		}
		$server->takeActiveUsers();
		foreach (self::$groupsUsed as $group => $members) {
			foreach (array_keys($members) as $user) {
				$server->removeFromGroup($user, $group);
			}
		}
		self::$groupsUsed = [];
	}

	/** @var array<string, array<string, true>> */
	private static array $groupsUsed = [];
	private static bool $clean = false;

	protected static function addToGroup(string $user, string $group): void {
		Server::get()->addToGroup($user, $group);
		self::$groupsUsed[$group][$user] = true;
	}

	protected static function removeFromGroup(string $user, string $group): void {
		Server::get()->removeFromGroup($user, $group);
		unset(self::$groupsUsed[$group][$user]);
	}

	/**
	 * A new id, as a client makes one.
	 */
	protected static function uuid(): string {
		$bytes = random_bytes(16);
		$bytes[6] = chr((ord($bytes[6]) & 0x0f) | 0x40);
		$bytes[8] = chr((ord($bytes[8]) & 0x3f) | 0x80);
		return vsprintf('%s%s-%s-%s-%s-%s%s%s', str_split(bin2hex($bytes), 4));
	}

	/**
	 * Makes a grant on a user's own wardrobe and returns its id.
	 */
	protected static function grant(string $owner, string $granteeType, string $grantee, string $permission = 'view'): string {
		$id = self::uuid();
		$response = self::as($owner)->put("/grants/$id", [
			'scope' => 'wardrobe',
			'grantee' => ['type' => $granteeType, 'id' => $grantee],
			'permission' => $permission,
		]);
		self::assertSame(201, $response->status, $response->body);
		return $id;
	}

	/**
	 * Makes an entity and returns its id.
	 *
	 * @param array<string, mixed> $body
	 */
	protected static function make(string $path, array $body, string $user = 'alice'): string {
		$id = self::uuid();
		$response = self::as($user)->put("$path/$id", $body);
		self::assertSame(201, $response->status, $response->body);
		return $id;
	}

	/**
	 * Makes an item in a category of its own and returns its id.
	 *
	 * @param array<string, mixed> $body
	 */
	protected static function item(array $body = [], string $user = 'alice'): string {
		if (!isset($body['category'])) {
			$wardrobe = $body['wardrobe'] ?? self::wardrobeId($user);
			$body['category'] = self::all(self::as($user), '/categories', ['wardrobe' => $wardrobe])[0]['id'];
		}
		return self::make('/items', $body, $user);
	}

	/**
	 * Makes a photo of an item with an original and returns its id.
	 */
	protected static function photo(string $item, string $user = 'alice', ?string $original = null): string {
		$id = self::make('/photos', ['item' => $item], $user);
		$response = self::as($user)->upload('PUT', "/photos/$id/original", $original ?? Pictures::png(40, 30), 'image/png');
		self::assertSame(200, $response->status, $response->body);
		return $id;
	}

	/**
	 * The names of the files in a folder of a user, sorted; none if there
	 * is no such folder.
	 *
	 * @return list<string>
	 */
	protected static function filesIn(string $user, string $folder): array {
		$response = self::as($user)->dav('PROPFIND', $folder, ['Depth' => '1']);
		if ($response->status === 404) {
			return [];
		}
		self::assertSame(207, $response->status, $response->body);
		preg_match_all('#/' . preg_quote($folder, '#') . '/([^<]+)<#', $response->body, $names);
		sort($names[1]);
		return $names[1];
	}

	/**
	 * Where the mask of a photo is: each has a name of its own.
	 */
	protected static function maskOf(string $user, string $item, string $photo): string {
		$masks = array_values(array_filter(
			self::filesIn($user, "Wardrobe/$item"),
			static fn (string $name): bool => preg_match("/^$photo\\.[0-9a-f]{8}\\.mask\\.png$/", $name) === 1,
		));
		self::assertCount(1, $masks);
		return "Wardrobe/$item/$masks[0]";
	}

	/**
	 * The id of a user's own wardrobe.
	 */
	protected static function wardrobeId(string $user): string {
		$response = self::as($user)->get('/wardrobe');
		self::assertSame(200, $response->status, $response->body);
		return $response->json()['id'];
	}

	/**
	 * Every entry of a list, following the cursor.
	 *
	 * @param array<string, scalar> $query
	 * @return list<array<string, mixed>>
	 */
	protected static function all(Client $client, string $path, array $query = []): array {
		$items = [];
		$cursor = null;
		do {
			$response = $client->get($path, $cursor === null ? $query : $query + ['cursor' => $cursor]);
			self::assertSame(200, $response->status, $response->body);
			$body = $response->json();
			array_push($items, ...$body['items']);
			$cursor = $body['next_cursor'];
		} while ($cursor !== null);
		return $items;
	}

	/**
	 * @param list<array<string, mixed>> $items
	 * @return list<string>
	 */
	protected static function ids(array $items): array {
		return array_map(static fn (array $item): string => (string)$item['id'], $items);
	}
	protected static function server(): Server {
		return Server::get();
	}

	protected static function as(string $user): Client {
		return Server::get()->as($user);
	}

	protected static function anonymous(): Client {
		return Server::get()->anonymous();
	}

	/**
	 * Asserts the shape and code of an error.
	 */
	protected static function assertError(int $status, string $code, Response $response): void {
		self::assertSame($status, $response->status, $response->body);
		self::assertSame($code, $response->json()['code'] ?? null, $response->body);
	}
}

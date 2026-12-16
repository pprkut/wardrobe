<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: Copyright 2026  Heinz Wiesinger, Amsterdam, The Netherlands
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Wardrobe\Tests\Support;

use PHPUnit\Framework\Assert;

/**
 * The harness of the wall tests (docs/spec.md §9): asserts that a user
 * without access gets exactly what they would get if a thing didn't
 * exist.
 *
 * Two kinds of evidence:
 *
 * - The survey: every path that lists, counts or summarises, asked
 *   before the thing exists and again afterwards. The answers must be
 *   the same, byte for byte.
 * - By id: every path that names the thing, asked with its id and with an
 *   id nobody ever used. The answers must be the same but for the id.
 *
 * A milestone that adds an entity or a way to reach one adds its paths
 * here (SURVEY, BY_ID) and its entity to the world of tests/Api/Wall.
 */
final class Wall {
	/**
	 * The paths that list, count or summarise what a user may see.
	 *
	 * @var list<string>
	 */
	public const SURVEY = [
		'/wardrobes',
		'/grants',
		'/received-grants',
		'/layers',
		'/storage-places',
		'/care-kinds',
		'/categories',
		'/attributes',
		'/items',
		'/items?state=all&sort=name',
		'/items?q=a',
		'/conditions',
		'/photos',
		'/combos',
		'/combos?listed=true&sort=-created_at',
		'/suggestions?field=brand',
		'/suggestions?field=tag',
		'/suggestions?field=colour',
		'/suggestions?field=material',
		'/suggestions?field=shop',
		'/suggestions?field=size_label',
		'/suggestions?field=occasion',
		'/items?care_due=true',
		'/items?state=all&sort=-wear_count',
		'/wear-events',
		'/wear-events?status=planned&sort=date',
		'/care-events',
		'/prettifier',
		'/capabilities',
		'/packing-lists',
		'/packing-lists?mine=true',
		'/statistics?today=2026-12-01',
		'/statistics?today=2026-12-01&mine=true',
		'/statistics?today=2026-12-01&from=2026-01-01&to=2026-12-31&limit=50&not_worn_for=1',
	];

	/**
	 * The paths of the entities that are reached through their wardrobe
	 * alone, by kind.
	 */
	public const ENTITIES = [
		'layer' => '/layers',
		'storage_place' => '/storage-places',
		'care_kind' => '/care-kinds',
		'category' => '/categories',
		'attribute' => '/attributes',
		'packing_list' => '/packing-lists',
	];

	/**
	 * The paths that name one entity, by its kind. {id} is the entity's
	 * id, {wardrobe} the id of its wardrobe.
	 *
	 * @var array<string, list<array{string, string}>>
	 */
	public const BY_ID = [
		'wardrobe' => [
			['GET', '/wardrobes/{id}'],
		],
		'grant' => [
			['GET', '/grants/{id}'],
			['DELETE', '/grants/{id}'],
			['GET', '/received-grants/{wardrobe}/{id}'],
			['PATCH', '/received-grants/{wardrobe}/{id}'],
		],
		'layer' => self::OF_AN_ENTITY['/layers'],
		'storage_place' => self::OF_AN_ENTITY['/storage-places'],
		'care_kind' => self::OF_AN_ENTITY['/care-kinds'],
		'category' => self::OF_AN_ENTITY['/categories'],
		'attribute' => self::OF_AN_ENTITY['/attributes'],
		'packing_list' => self::OF_AN_ENTITY['/packing-lists'],
		'item' => [
			['GET', '/items/{id}'], ['GET', '/items/{id}?wardrobe={wardrobe}'],
			['DELETE', '/items/{id}'], ['DELETE', '/items/{id}?wardrobe={wardrobe}'],
			['GET', '/items/{id}/states'], ['GET', '/items/{id}/states?wardrobe={wardrobe}'],
			['GET', '/conditions?item={id}'], ['GET', '/photos?item={id}'],
			['GET', '/wear-events?item={id}'], ['GET', '/wear-events?item={id}&item_wardrobe={wardrobe}'],
			['GET', '/care-events?item={id}'], ['POST', '/items/{id}/move'],
		],
		'wear_event' => [
			['GET', '/wear-events/{id}'], ['GET', '/wear-events/{id}?wardrobe={wardrobe}'],
			['DELETE', '/wear-events/{id}'], ['DELETE', '/wear-events/{id}?wardrobe={wardrobe}'],
		],
		'care_event' => [
			['GET', '/care-events/{id}'], ['GET', '/care-events/{id}?wardrobe={wardrobe}'],
			['DELETE', '/care-events/{id}'], ['DELETE', '/care-events/{id}?wardrobe={wardrobe}'],
		],
		'combo' => [
			['GET', '/combos/{id}'], ['GET', '/combos/{id}?wardrobe={wardrobe}'],
			['DELETE', '/combos/{id}'], ['DELETE', '/combos/{id}?wardrobe={wardrobe}'],
			['GET', '/combos/{id}/items'], ['GET', '/combos/{id}/items?wardrobe={wardrobe}'],
			['GET', '/combos?item={id}'], ['GET', '/wear-events?outfit={id}'],
		],
		'condition' => [
			['GET', '/conditions/{id}'], ['GET', '/conditions/{id}?wardrobe={wardrobe}'],
			['DELETE', '/conditions/{id}'], ['DELETE', '/conditions/{id}?wardrobe={wardrobe}'],
		],
		'photo' => [
			['GET', '/photos/{id}'], ['GET', '/photos/{id}?wardrobe={wardrobe}'],
			['DELETE', '/photos/{id}'], ['DELETE', '/photos/{id}?wardrobe={wardrobe}'],
			['GET', '/photos/{id}/original'], ['GET', '/photos/{id}/original?wardrobe={wardrobe}'],
			['GET', '/photos/{id}/mask'], ['GET', '/photos/{id}/cutout'], ['GET', '/photos/{id}/displayed'],
			['GET', '/photos/{id}/original?size=128'], ['GET', '/photos/{id}/mask?size=128'],
			['GET', '/photos/{id}/cutout?size=256&wardrobe={wardrobe}'], ['GET', '/photos/{id}/displayed?size=128&v=1'],
			['UPLOAD', '/photos/{id}/original'], ['UPLOAD', '/photos/{id}/mask'], ['UPLOAD', '/photos/{id}/mask?wardrobe={wardrobe}'],
			['DELETE', '/photos/{id}/mask'],
			['GET', '/photos/{id}/pretty'], ['GET', '/photos/{id}/pretty?size=128&wardrobe={wardrobe}'],
			['DELETE', '/photos/{id}/pretty'], ['DELETE', '/photos/{id}/pretty/stale'],
			['GET', '/pretty-attempts?photo={id}'], ['GET', '/pretty-attempts?photo={id}&wardrobe={wardrobe}'],
		],
		'pretty_attempt' => [
			['GET', '/pretty-attempts/{id}'], ['DELETE', '/pretty-attempts/{id}'],
			['GET', '/pretty-attempts/{id}/image'], ['GET', '/pretty-attempts/{id}/image?size=128'],
			['POST', '/pretty-attempts/{id}/accept'],
		],
	];

	private const OF_AN_ENTITY = [
		'/layers' => [
			['GET', '/layers/{id}'], ['GET', '/layers/{id}?wardrobe={wardrobe}'],
			['DELETE', '/layers/{id}'], ['DELETE', '/layers/{id}?wardrobe={wardrobe}'],
		],
		'/storage-places' => [
			['GET', '/storage-places/{id}'], ['GET', '/storage-places/{id}?wardrobe={wardrobe}'],
			['DELETE', '/storage-places/{id}'], ['DELETE', '/storage-places/{id}?wardrobe={wardrobe}'],
		],
		'/care-kinds' => [
			['GET', '/care-kinds/{id}'], ['GET', '/care-kinds/{id}?wardrobe={wardrobe}'],
			['DELETE', '/care-kinds/{id}'], ['DELETE', '/care-kinds/{id}?wardrobe={wardrobe}'],
		],
		'/categories' => [
			['GET', '/categories/{id}'], ['GET', '/categories/{id}?wardrobe={wardrobe}'],
			['DELETE', '/categories/{id}'], ['DELETE', '/categories/{id}?wardrobe={wardrobe}'],
		],
		'/attributes' => [
			['GET', '/attributes/{id}'], ['GET', '/attributes/{id}?wardrobe={wardrobe}'],
			['DELETE', '/attributes/{id}'], ['DELETE', '/attributes/{id}?wardrobe={wardrobe}'],
		],
		'/packing-lists' => [
			['GET', '/packing-lists/{id}'], ['GET', '/packing-lists/{id}?wardrobe={wardrobe}'],
			['DELETE', '/packing-lists/{id}'], ['DELETE', '/packing-lists/{id}?wardrobe={wardrobe}'],
		],
	];

	/**
	 * What a user sees of everything, to be compared with later.
	 *
	 * @return array<string, string>
	 */
	public static function survey(Client $client): array {
		$answers = [];
		foreach (self::SURVEY as $path) {
			$cursor = null;
			$page = 0;
			do {
				$response = $client->get($path . ($cursor === null ? '' : (str_contains($path, '?') ? '&' : '?') . 'cursor=' . $cursor));
				$answers[$path . '#' . $page++] = $response->status . ' ' . $response->body;
				$cursor = $response->status === 200 ? ($response->json()['next_cursor'] ?? null) : null;
			} while ($cursor !== null);
		}
		return $answers + self::feed($client) + self::export($client);
	}

	/**
	 * The whole change feed of a user, from the start and from a cursor
	 * that makes it start anew. Of a cursor, everything but the time it
	 * was given at is part of the answer: where the user is in the feed
	 * must not move with what others do.
	 *
	 * @return array<string, string>
	 */
	private static function feed(Client $client): array {
		$answers = [];
		$read = static function (array $query) use ($client): array {
			$response = $client->get('/changes', $query);
			Assert::assertSame(200, $response->status, $response->body);
			$answer = $response->json();
			$cursor = json_decode((string)base64_decode(strtr($answer['cursor'], '-_', '+/'), true), true, 4, JSON_THROW_ON_ERROR);
			unset($cursor['t']);
			return [$answer, $cursor];
		};
		$since = null;
		$page = 0;
		do {
			[$answer, $cursor] = $read(['limit' => 100] + ($since === null ? [] : ['since' => $since]));
			$since = $answer['cursor'];
			$answers['/changes#' . $page++] = json_encode([$answer['reset'], $answer['changes'], $cursor, $answer['has_more']], JSON_THROW_ON_ERROR);
		} while ($answer['has_more']);
		$stale = rtrim(strtr(base64_encode(json_encode(['f' => 'stale'] + $cursor + ['t' => time()], JSON_THROW_ON_ERROR)), '+/', '-_'), '=');
		[$answer, $cursor] = $read(['since' => $stale]);
		Assert::assertTrue($answer['reset']);
		$answers['/changes#reset'] = json_encode([$answer['changes'], $cursor], JSON_THROW_ON_ERROR);
		return $answers;
	}

	/**
	 * What a user's export holds: the names of its entries and its data,
	 * but for the time it was made at.
	 *
	 * @return array<string, string>
	 */
	private static function export(Client $client): array {
		$response = $client->get('/export');
		Assert::assertSame(200, $response->status, substr($response->body, 0, 300));
		$path = tempnam(sys_get_temp_dir(), 'wardrobe-wall');
		Assert::assertIsString($path);
		file_put_contents($path, $response->body);
		$zip = new \ZipArchive();
		Assert::assertTrue($zip->open($path, \ZipArchive::RDONLY));
		$names = [];
		for ($i = 0; $i < $zip->numFiles; $i++) {
			$names[] = (string)$zip->getNameIndex($i);
		}
		$data = json_decode((string)$zip->getFromName('wardrobe.json'), true, 64, JSON_THROW_ON_ERROR);
		$zip->close();
		unlink($path);
		unset($data['exported_at']);
		sort($names);
		return ['/export' => json_encode([$names, $data], JSON_THROW_ON_ERROR)];
	}

	/**
	 * Asserts that a user's survey is what it was.
	 *
	 * @param array<string, string> $before
	 */
	public static function assertSurveyUnchanged(array $before, Client $client, string $message = ''): void {
		Assert::assertSame($before, self::survey($client), $message . ' The survey of ' . $client->user() . ' changed: something leaked.');
	}

	/**
	 * Asserts that every path that names an entity answers a user as it
	 * answers for an id that doesn't exist.
	 *
	 * @param array<string, string> $placeholders other parts of the path, like the wardrobe
	 */
	public static function assertAsIfUnknown(Client $client, string $kind, string $id, array $placeholders = []): void {
		Assert::assertArrayHasKey($kind, self::BY_ID);
		foreach (self::BY_ID[$kind] as [$method, $template]) {
			$unknown = self::randomId();
			$real = self::ask($client, $method, $template, ['id' => $id] + $placeholders);
			$imagined = self::ask($client, $method, $template, ['id' => $unknown] + $placeholders);
			Assert::assertSame(
				str_replace($unknown, '<id>', $imagined),
				str_replace($id, '<id>', $real),
				"$method $template tells " . $client->user() . ' that the ' . $kind . ' exists.',
			);
		}
	}

	/**
	 * @param array<string, string> $placeholders
	 */
	private static function ask(Client $client, string $method, string $template, array $placeholders): string {
		$path = $template;
		foreach ($placeholders as $name => $value) {
			$path = str_replace('{' . $name . '}', $value, $path);
		}
		$response = match ($method) {
			'GET' => $client->get($path),
			'DELETE' => $client->delete($path),
			// A body that would be valid if the entity were there.
			'PATCH' => $client->patch($path, ['merged' => true]),
			// To the wardrobe the thing is in: for whoever can't see
			// that, to no wardrobe at all.
			'POST' => $client->post($path, ['wardrobe' => $placeholders['wardrobe'] ?? self::randomId(), 'category' => self::randomId()]),
			// An image that would be accepted if the photo were there.
			'UPLOAD' => $client->upload('PUT', $path, Pictures::mask(40, 30, [0, 0, 9, 9]), 'image/png'),
			default => throw new \LogicException("No way to ask with $method"),
		};
		return $response->status . ' ' . $response->contentType() . ' ' . $response->body;
	}

	public static function randomId(): string {
		$bytes = random_bytes(16);
		$bytes[6] = chr((ord($bytes[6]) & 0x0f) | 0x40);
		$bytes[8] = chr((ord($bytes[8]) & 0x3f) | 0x80);
		return vsprintf('%s%s-%s-%s-%s-%s%s%s', str_split(bin2hex($bytes), 4));
	}
}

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
				$response = $client->get($path, $cursor === null ? [] : ['cursor' => $cursor]);
				$answers[$path . '#' . $page++] = $response->status . ' ' . $response->body;
				$cursor = $response->status === 200 ? ($response->json()['next_cursor'] ?? null) : null;
			} while ($cursor !== null);
		}
		return $answers;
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

<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: Copyright 2026  Heinz Wiesinger, Amsterdam, The Netherlands
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Wardrobe\Tests\Support;

use PHPUnit\Framework\Assert;

/**
 * A client that keeps what it has by following the change feed, as the
 * contract tells it to: apply the changes, and on `reset` throw away
 * everything and fetch every list again.
 */
final class SyncClient {
	/**
	 * Where each kind of the feed is listed.
	 */
	public const LISTS = [
		'grant' => '/grants',
		'layer' => '/layers',
		'storage_place' => '/storage-places',
		'care_kind' => '/care-kinds',
		'category' => '/categories',
		'attribute' => '/attributes',
		'item' => '/items?state=all',
		'condition' => '/conditions',
		'photo' => '/photos',
		'combo' => '/combos',
		'wear_event' => '/wear-events',
		'care_event' => '/care-events',
		'packing_list' => '/packing-lists',
	];

	/** @var array<string, array<string, mixed>> "kind wardrobe id" => entity */
	public array $state = [];
	public int $resets = 0;
	public int $changes = 0;
	private ?string $cursor = null;

	public function __construct(
		private readonly Client $client,
		private readonly int $limit = 7,
	) {
	}

	/**
	 * Follows the feed until nothing more is waiting.
	 */
	public function sync(): void {
		do {
			$response = $this->client->get('/changes', ['limit' => $this->limit] + ($this->cursor === null ? [] : ['since' => $this->cursor]));
			Assert::assertSame(200, $response->status, $response->body);
			$page = $response->json();
			if ($page['reset']) {
				Assert::assertSame([], $page['changes']);
				$this->resets++;
				$this->state = self::fetchAll($this->client);
			}
			foreach ($page['changes'] as $change) {
				$this->changes++;
				$key = $change['kind'] . ' ' . $change['wardrobe'] . ' ' . $change['id'];
				if ($change['deleted']) {
					Assert::assertNull($change['entity']);
					unset($this->state[$key]);
				} else {
					Assert::assertSame([$change['id'], $change['wardrobe']], [$change['entity']['id'], $change['entity']['wardrobe']]);
					$this->state[$key] = $change['entity'];
				}
			}
			$this->cursor = $page['cursor'];
		} while ($page['has_more'] || $page['reset']);
	}

	/**
	 * What a client has that fetches every list.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	public static function fetchAll(Client $client): array {
		$state = [];
		foreach (self::LISTS as $kind => $path) {
			$cursor = null;
			do {
				$response = $client->get($path . ($cursor === null ? '' : (str_contains($path, '?') ? '&' : '?') . 'cursor=' . $cursor));
				Assert::assertSame(200, $response->status, $response->body);
				$page = $response->json();
				foreach ($page['items'] as $entity) {
					$state[$kind . ' ' . $entity['wardrobe'] . ' ' . $entity['id']] = $entity;
				}
				$cursor = $page['next_cursor'];
			} while ($cursor !== null);
		}
		return $state;
	}
}

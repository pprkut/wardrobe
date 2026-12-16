<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: Copyright 2026  Heinz Wiesinger, Amsterdam, The Netherlands
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Wardrobe\Tests\Api;

use OCA\Wardrobe\Tests\Support\ApiTestCase;

/**
 * Statistics (docs/spec.md §8), and that they are counted from what a
 * user may see and from nothing else (§9).
 */
final class StatisticsTest extends ApiTestCase {
	/**
	 * @param array<string, scalar> $query
	 * @return array<string, mixed>
	 */
	private static function statistics(string $user, array $query = []): array {
		$response = self::as($user)->get('/statistics', $query + ['today' => '2026-12-01']);
		self::assertSame(200, $response->status, $response->body);
		return $response->json();
	}

	/**
	 * @param list<array<string, mixed>> $entries
	 * @return list<list<mixed>>
	 */
	private static function named(array $entries, string $number): array {
		return array_map(static fn (array $entry): array => [$entry['item']['name'], $entry[$number]], $entries);
	}

	/**
	 * A wardrobe with a history.
	 *
	 * @return array<string, string> ids by name
	 */
	private static function fill(): array {
		$rain = self::make('/layers', ['name' => 'Rain']);
		$tops = self::make('/categories', ['name' => 'Tops']);
		$shoes = self::make('/categories', ['name' => 'Footwear']);
		$washed = self::make('/care-kinds', ['name' => 'Washed by hand', 'resets_wear_counter' => true]);
		$mended = self::make('/care-kinds', ['name' => 'Mended at home']);
		$shirt = self::item(['name' => 'A shirt', 'category' => $tops, 'purchase' => ['price' => 3000, 'currency' => 'EUR']]);
		$jumper = self::item(['name' => 'A jumper', 'category' => $tops, 'purchase' => ['price' => 9000, 'currency' => 'EUR']]);
		$boots = self::item(['name' => 'Boots', 'category' => $shoes, 'purchase' => ['price' => 20000, 'currency' => 'EUR']]);
		$sandals = self::item(['name' => 'Sandals', 'category' => $shoes]);
		$old = self::item(['name' => 'An old coat', 'category' => $tops, 'state' => 'retired']);
		$wish = self::item(['name' => 'A wished-for cap', 'category' => $tops, 'state' => 'wanted', 'purchase' => ['price' => 5000, 'currency' => 'EUR']]);

		foreach ([
			['2025-11-10', [$old, $boots]],
			['2026-03-01', [$shirt, $boots]],
			['2026-03-02', [$shirt]],
			['2026-06-10', [$shirt, $jumper]],
			['2026-11-20', [$boots]],
		] as [$date, $items]) {
			self::make('/wear-events', ['date' => $date, 'items' => array_map(
				static fn (string $item): array => ['item' => $item] + ($item === $boots ? ['layer' => $rain] : []),
				$items,
			)]);
		}
		// What is planned doesn't count.
		self::make('/wear-events', ['date' => '2026-06-11', 'status' => 'planned', 'items' => [['item' => $sandals], ['item' => $shirt]]]);
		self::make('/care-events', ['items' => [$shirt, $jumper], 'kind' => $washed, 'date' => '2026-06-12']);
		self::make('/care-events', ['items' => [$shirt], 'kind' => $washed, 'date' => '2026-03-03']);
		self::make('/care-events', ['items' => [$boots], 'kind' => $mended, 'date' => '2025-11-11']);
		return compact('rain', 'tops', 'shoes', 'washed', 'mended', 'shirt', 'jumper', 'boots', 'sandals', 'old', 'wish');
	}

	public function testTheNumbersOfAWardrobe(): void {
		$ids = self::fill();
		$all = self::statistics('alice');
		self::assertSame([null, null, '2026-12-01', 180], [$all['from'], $all['to'], $all['today'], $all['not_worn_for']]);
		self::assertSame(['items' => 5, 'wears' => 8, 'events' => 5, 'worn_items' => 4, 'not_worn_items' => 1], $all['totals']);
		self::assertSame([['A shirt', 3], ['Boots', 3], ['A jumper', 1], ['An old coat', 1]], self::named($all['most_worn'], 'wears'));
		// Without what is retired or only wanted.
		self::assertSame([['Sandals', 0], ['A jumper', 1], ['A shirt', 3], ['Boots', 3]], self::named($all['least_worn'], 'wears'));
		// Everything else was worn in the last 180 days.
		self::assertSame([['Sandals', null]], self::named($all['not_worn'], 'last_worn'));
		self::assertSame([['A shirt', 1000], ['Boots', 6667], ['A jumper', 9000]], self::named($all['cost_per_wear']['lowest'], 'cost_per_wear'));
		self::assertSame([['A jumper', 9000], ['Boots', 6667], ['A shirt', 1000]], self::named($all['cost_per_wear']['highest'], 'cost_per_wear'));
		self::assertSame('EUR', $all['cost_per_wear']['lowest'][0]['currency']);
		// The entries carry the item as its own path shows it.
		self::assertEquals(self::as('alice')->get('/items/' . $ids['shirt'])->json(), $all['most_worn'][0]['item']);
		self::assertSame(1000, $all['most_worn'][0]['item']['cost_per_wear']);

		$mine = self::wardrobeId('alice');
		self::assertSame([
			['category' => $ids['tops'], 'wardrobe' => $mine, 'name' => 'Tops', 'wears' => 5, 'items' => 3],
			['category' => $ids['shoes'], 'wardrobe' => $mine, 'name' => 'Footwear', 'wears' => 3, 'items' => 1],
		], $all['by_category']);
		self::assertSame([
			['layer' => $ids['rain'], 'wardrobe' => $mine, 'name' => 'Rain', 'wears' => 3],
			['layer' => null, 'wardrobe' => null, 'name' => null, 'wears' => 5],
		], $all['by_layer']);
		self::assertSame(
			[['Washed by hand', 2, 3], ['Mended at home', 1, 1]],
			array_map(static fn (array $kind): array => [$kind['name'], $kind['events'], $kind['items']], $all['care']),
		);

		// A period narrows what is counted, but not when something was last worn.
		$year = self::statistics('alice', ['from' => '2026-01-01', 'to' => '2026-06-30', 'limit' => 2, 'not_worn_for' => 5]);
		self::assertSame(['items' => 5, 'wears' => 5, 'events' => 3, 'worn_items' => 3, 'not_worn_items' => 4], $year['totals']);
		self::assertSame([['A shirt', 3], ['A jumper', 1]], self::named($year['most_worn'], 'wears'));
		self::assertSame([['Sandals', 0], ['A jumper', 1]], self::named($year['least_worn'], 'wears'));
		self::assertSame([['Sandals', null], ['A jumper', '2026-06-10']], self::named($year['not_worn'], 'last_worn'));
		self::assertSame([['A shirt', 1000], ['A jumper', 9000]], self::named($year['cost_per_wear']['lowest'], 'cost_per_wear'));
		self::assertSame([['Boots', 20000], ['A jumper', 9000]], self::named($year['cost_per_wear']['highest'], 'cost_per_wear'));
		self::assertSame([['Washed by hand', 2, 3]], array_map(static fn (array $kind): array => [$kind['name'], $kind['events'], $kind['items']], $year['care']));

		// A day on which nothing happened.
		$empty = self::statistics('alice', ['from' => '2024-01-01', 'to' => '2024-01-01']);
		self::assertSame([0, [], [], [], []], [$empty['totals']['wears'], $empty['most_worn'], $empty['by_category'], $empty['by_layer'], $empty['care']]);
		self::assertCount(4, $empty['least_worn']);
	}

	public function testWhatCanNotBeAskedFor(): void {
		$alice = self::as('alice');
		foreach ([
			['from' => 'yesterday'], ['to' => '2026-02-30'], ['today' => '1'], ['from' => '2026-02-02', 'to' => '2026-02-01'],
			['limit' => '0'], ['limit' => '101'], ['limit' => 'many'], ['not_worn_for' => '-1'],
		] as $query) {
			self::assertError(400, 'bad_request', $alice->get('/statistics', $query));
		}
		self::assertSame(401, self::anonymous()->get('/statistics')->status);
	}

	public function testStatisticsAreCountedFromWhatAUserMaySeeAndNothingElse(): void {
		$ids = self::fill();
		$mine = self::wardrobeId('alice');
		$none = self::statistics('bob');
		self::assertSame(['items' => 0, 'wears' => 0, 'events' => 0, 'worn_items' => 0, 'not_worn_items' => 0], $none['totals']);
		// A wardrobe that isn't shared is like one that doesn't exist.
		self::assertSame(self::statistics('bob', ['wardrobe' => self::uuid()]), self::statistics('bob', ['wardrobe' => $mine]));

		// bob has things of his own, and wears something of his in an
		// event of alice's: frank's hat is in it too.
		self::grant('bob', 'user', 'alice', 'edit');
		self::grant('frank', 'user', 'alice', 'edit');
		$belt = self::item(['name' => 'A belt', 'purchase' => ['price' => 1000, 'currency' => 'EUR']], 'bob');
		$hat = self::item(['name' => 'A borrowed hat'], 'frank');
		self::make('/wear-events', ['date' => '2026-07-01', 'items' => [
			['item' => $belt, 'layer' => $ids['rain']], ['item' => $hat], ['item' => $ids['shirt'], 'layer' => $ids['rain']],
		]]);
		self::make('/wear-events', ['date' => '2026-07-02', 'items' => [['item' => $belt]]], 'bob');

		// bob sees his belt, worn twice, and nothing of what it was worn
		// with or in: not the layer, not the other items, not their wears.
		$bobs = self::statistics('bob');
		self::assertSame(['items' => 1, 'wears' => 2, 'events' => 2, 'worn_items' => 1, 'not_worn_items' => 0], $bobs['totals']);
		self::assertSame([['A belt', 2]], self::named($bobs['most_worn'], 'wears'));
		self::assertSame([['A belt', 500]], self::named($bobs['cost_per_wear']['lowest'], 'cost_per_wear'));
		// In his own event the belt was in the layer of its category; the
		// layer it had in alice's event is hers, and not named to him.
		$layers = static fn (array $statistics): array => array_map(static fn (array $layer): array => [$layer['name'], $layer['wears']], $statistics['by_layer']);
		self::assertSame([['Main', 1], [null, 1]], $layers($bobs));
		self::assertSame(self::wardrobeId('bob'), $bobs['by_layer'][0]['wardrobe']);
		self::assertCount(1, $bobs['by_category']);
		self::assertSame([], $bobs['care']);
		$json = (string)json_encode($bobs);
		foreach ([$mine, $ids['rain'], $ids['shirt'], $hat, 'Rain', 'A shirt', 'borrowed', 'Washed'] as $absent) {
			self::assertStringNotContainsString($absent, $json, "bob's statistics hold '$absent'.");
		}
		// frank sees his hat, worn once in an event he can't see.
		$franks = self::statistics('frank');
		self::assertSame([['A borrowed hat', 1]], self::named($franks['most_worn'], 'wears'));
		self::assertSame(1, $franks['totals']['events']);

		// alice sees all three wardrobes, or one of them.
		$alices = self::statistics('alice');
		self::assertSame(7, $alices['totals']['items']);
		self::assertSame(12, $alices['totals']['wears']);
		$own = self::statistics('alice', ['wardrobe' => $mine]);
		self::assertSame([5, 9], [$own['totals']['items'], $own['totals']['wears']]);
		self::assertSame([['Rain', 4], [null, 5]], $layers($own));
		$bobsOnly = self::statistics('alice', ['wardrobe' => self::wardrobeId('bob')]);
		self::assertSame([['A belt', 2]], self::named($bobsOnly['most_worn'], 'wears'));
		// She sees both layers the belt was worn in.
		self::assertEqualsCanonicalizing([['Rain', 1], ['Main', 1]], $layers($bobsOnly));
		// `mine` is her own wardrobe, and bob's once she merged it.
		self::assertSame($own, self::statistics('alice', ['mine' => 'true']));
		$bobsWardrobe = self::wardrobeId('bob');
		foreach (self::as('alice')->get('/received-grants')->json()['items'] as $received) {
			if ($received['wardrobe']['id'] === $bobsWardrobe) {
				self::assertSame(200, self::as('alice')->patch("/received-grants/$bobsWardrobe/{$received['id']}", ['merged' => true])->status);
			}
		}
		$merged = self::statistics('alice', ['mine' => 'true']);
		self::assertSame([6, 11], [$merged['totals']['items'], $merged['totals']['wears']]);

		// With a grant, carol gets alice's numbers and no others; without
		// it again, she gets what she got before.
		$before = self::statistics('carol');
		$grant = self::grant('alice', 'user', 'carol', 'view');
		$carols = self::statistics('carol');
		self::assertSame([5, 9], [$carols['totals']['items'], $carols['totals']['wears']]);
		self::assertEquals($own['most_worn'], $carols['most_worn']);
		self::assertEquals($own['care'], $carols['care']);
		$json = (string)json_encode($carols);
		foreach ([$belt, $hat, 'belt', 'borrowed'] as $absent) {
			self::assertStringNotContainsString($absent, $json, "carol's statistics hold '$absent'.");
		}
		self::assertSame(204, self::as('alice')->delete("/grants/$grant")->status);
		self::assertSame($before, self::statistics('carol'));
	}
}

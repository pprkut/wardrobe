<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: Copyright 2026  Heinz Wiesinger, Amsterdam, The Netherlands
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Wardrobe\Tests\Api;

use OCA\Wardrobe\Tests\Support\ApiTestCase;

/**
 * A new wardrobe gets a starting set, once (docs/spec.md §4).
 */
final class SeedTest extends ApiTestCase {
	private const LISTS = ['/layers', '/care-kinds', '/categories', '/attributes', '/storage-places'];

	public function testANewWardrobeHasAStartingSet(): void {
		$alice = self::as('alice');
		$wardrobe = self::wardrobeId('alice');

		$layers = self::all($alice, '/layers');
		self::assertGreaterThanOrEqual(3, count($layers));
		self::assertSame(range(0, count($layers) - 1), array_column($layers, 'position'));
		$kinds = self::all($alice, '/care-kinds');
		self::assertContains(true, array_column($kinds, 'resets_wear_counter'));
		self::assertContains(false, array_column($kinds, 'resets_wear_counter'));
		self::assertSame([], self::all($alice, '/storage-places'));

		$categories = self::all($alice, '/categories');
		self::assertGreaterThan(10, count($categories));
		$ids = self::ids($categories);
		$layerIds = self::ids($layers);
		$roots = 0;
		foreach ($categories as $category) {
			self::assertSame($wardrobe, $category['wardrobe']);
			if ($category['parent'] === null) {
				$roots++;
			} else {
				self::assertContains($category['parent'], $ids);
			}
			if ($category['default_layer'] !== null) {
				self::assertContains($category['default_layer'], $layerIds);
			}
		}
		self::assertGreaterThan(1, $roots);
		self::assertLessThan(count($categories), $roots);

		$attributes = self::all($alice, '/attributes');
		self::assertNotSame([], $attributes);
		$types = array_column($attributes, 'type');
		self::assertContains('choice', $types);
		self::assertContains('measurement', $types);
		self::assertSame(count($attributes), count(array_unique(array_column($attributes, 'key'))));
		foreach ($attributes as $attribute) {
			self::assertContains($attribute['category'], $ids);
		}
	}

	public function testACategoryOfTheSetIsOneKindOfThing(): void {
		$categories = array_column(self::all(self::as('alice'), '/categories'), null, 'id');
		$paths = [];
		foreach ($categories as $category) {
			self::assertStringNotContainsString(' and ', $category['name']);
			$path = $category['name'];
			for ($up = $category['parent']; $up !== null; $up = $categories[$up]['parent']) {
				$path = $categories[$up]['name'] . ' › ' . $path;
			}
			$paths[] = $path;
		}
		foreach (['Headwear › Hats', 'Headwear › Caps', 'Outerwear › Jackets', 'One-pieces › Dresses', 'Tops › Knitwear › Cardigans', 'Gloves'] as $path) {
			self::assertContains('Clothing › ' . $path, $paths);
		}
	}

	public function testTheStartingSetIsTheUsersToChangeAndIsNotGivenAgain(): void {
		$alice = self::as('alice');
		$counts = [];
		foreach (self::LISTS as $path) {
			$counts[$path] = count(self::all($alice, $path));
		}

		// Renamed, and one of each kind that can go deleted.
		$layer = self::all($alice, '/layers')[0];
		self::assertSame(200, $alice->put('/layers/' . $layer['id'], ['name' => 'Renamed'] + $layer)->status);
		$kind = self::all($alice, '/care-kinds')[0];
		self::assertSame(204, $alice->delete('/care-kinds/' . $kind['id'])->status);
		$attribute = self::all($alice, '/attributes')[0];
		self::assertSame(204, $alice->delete('/attributes/' . $attribute['id'])->status);
		$parents = array_column(self::all($alice, '/categories'), 'parent');
		$leaf = array_values(array_filter(
			self::all($alice, '/categories'),
			static fn (array $category): bool => !in_array($category['id'], $parents, true),
		))[0];
		self::assertSame(204, $alice->delete('/categories/' . $leaf['id'])->status);

		// Whatever is asked afterwards, nothing comes back.
		$alice->get('/wardrobe');
		$alice->get('/wardrobes');
		self::assertSame('Renamed', $alice->get('/layers/' . $layer['id'])->json()['name']);
		self::assertCount($counts['/layers'], self::all($alice, '/layers'));
		self::assertCount($counts['/care-kinds'] - 1, self::all($alice, '/care-kinds'));
		self::assertCount($counts['/categories'] - 1, self::all($alice, '/categories'));
		self::assertNotContains($attribute['id'], self::ids(self::all($alice, '/attributes')));
		self::assertNotContains($leaf['id'], self::ids(self::all($alice, '/categories')));
	}

	public function testEveryWardrobeHasItsOwnSet(): void {
		$alices = self::ids(self::all(self::as('alice'), '/categories'));
		$bobs = self::ids(self::all(self::as('bob'), '/categories'));

		self::assertSameSize($alices, $bobs);
		self::assertSame([], array_intersect($alices, $bobs));
	}

	public function testAWardrobeThatIsDeletedStartsAgainWithTheSet(): void {
		$alice = self::as('alice');
		$before = self::ids(self::all($alice, '/layers'));
		self::assertSame(201, $alice->put('/layers/' . self::uuid(), ['name' => 'Rain'])->status);

		self::assertSame(204, $alice->delete('/wardrobe')->status);

		$after = self::ids(self::all($alice, '/layers'));
		self::assertSameSize($before, $after);
		self::assertSame([], array_intersect($before, $after));
	}

	public function testTheStartingSetAndThePageAreInTheUsersLanguage(): void {
		// The wardrobe is made with the first request, in the language
		// the user has then.
		self::server()->ensureUser('alice');
		self::server()->occ(['user:setting', 'alice', 'core', 'lang', 'de']);
		try {
			$alice = self::as('alice');
			$names = array_column(self::all($alice, '/categories'), 'name');
			self::assertContains('Kleidung', $names);
			self::assertNotContains('Clothing', $names);
			self::assertContains('Gewaschen', array_column(self::all($alice, '/care-kinds'), 'name'));

			// The page brings the translation of the web UI with it.
			$page = $alice->page('/');
			self::assertSame(200, $page->status);
			self::assertMatchesRegularExpression('#<script[^>]+/apps/wardrobe/l10n/de\.js#', $page->body);
		} finally {
			self::server()->occ(['user:setting', 'alice', 'core', 'lang', '--delete']);
		}
	}
}

<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: Copyright 2026  Heinz Wiesinger, Amsterdam, The Netherlands
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Wardrobe\Tests\Api;

use OCA\Wardrobe\Tests\Support\ApiTestCase;

/**
 * The user-defined lists of docs/spec.md §4 where they differ: trees,
 * order, what is in use, and the attribute definitions.
 */
final class CategoryTest extends ApiTestCase {
	/**
	 * @param array<string, mixed> $body
	 */
	private static function make(string $path, array $body, string $user = 'alice'): string {
		$id = self::uuid();
		$response = self::as($user)->put("$path/$id", $body);
		self::assertSame(201, $response->status, $response->body);
		return $id;
	}

	public function testCategoriesFormATree(): void {
		$alice = self::as('alice');
		$root = self::make('/categories', ['name' => 'Sport']);
		$child = self::make('/categories', ['name' => 'Running', 'parent' => $root]);
		$grandchild = self::make('/categories', ['name' => 'Running shoes', 'parent' => $child]);

		self::assertNull($alice->get("/categories/$root")->json()['parent']);
		self::assertSame($root, $alice->get("/categories/$child")->json()['parent']);
		self::assertSame($child, $alice->get("/categories/$grandchild")->json()['parent']);
	}

	public function testACategoryCanNotBeMovedBelowItself(): void {
		$alice = self::as('alice');
		$root = self::make('/categories', ['name' => 'Sport']);
		$child = self::make('/categories', ['name' => 'Running', 'parent' => $root]);
		$grandchild = self::make('/categories', ['name' => 'Running shoes', 'parent' => $child]);

		foreach ([$root, $child, $grandchild] as $parent) {
			$response = $alice->put("/categories/$root", ['name' => 'Sport', 'parent' => $parent]);
			self::assertError(422, 'validation_failed', $response);
			self::assertSame(['parent'], array_keys($response->json()['fields']));
		}
		self::assertNull($alice->get("/categories/$root")->json()['parent']);

		// Moving sideways and up is fine.
		$other = self::make('/categories', ['name' => 'Swimming']);
		self::assertSame(200, $alice->put("/categories/$grandchild", ['name' => 'Running shoes', 'parent' => $other])->status);
		self::assertSame(200, $alice->put("/categories/$child", ['name' => 'Running', 'parent' => null])->status);
	}

	public function testAStoragePlaceCanNotBeMovedBelowItself(): void {
		$alice = self::as('alice');
		$room = self::make('/storage-places', ['name' => 'Bedroom']);
		$cupboard = self::make('/storage-places', ['name' => 'Cupboard', 'parent' => $room]);

		self::assertError(422, 'validation_failed', $alice->put("/storage-places/$room", ['name' => 'Bedroom', 'parent' => $cupboard]));
		self::assertError(422, 'validation_failed', $alice->put("/storage-places/$room", ['name' => 'Bedroom', 'parent' => $room]));
		self::assertSame($room, $alice->get("/storage-places/$cupboard")->json()['parent']);
	}

	public function testAParentMustBeInTheSameWardrobe(): void {
		$bobs = self::make('/categories', ['name' => 'Sport'], 'bob');
		$bobsPlace = self::make('/storage-places', ['name' => 'Attic'], 'bob');
		$bobsLayer = self::make('/layers', ['name' => 'Rain'], 'bob');
		self::grant('bob', 'user', 'alice', 'edit');

		$unknown = self::as('alice')->put('/categories/' . self::uuid(), ['name' => 'Running', 'parent' => self::uuid()]);
		$foreign = self::as('alice')->put('/categories/' . self::uuid(), ['name' => 'Running', 'parent' => $bobs]);
		self::assertError(422, 'validation_failed', $foreign);
		self::assertSame($unknown->json()['fields'], $foreign->json()['fields']);
		self::assertError(422, 'validation_failed', self::as('alice')->put('/storage-places/' . self::uuid(), ['name' => 'Box', 'parent' => $bobsPlace]));
		$layer = self::as('alice')->put('/categories/' . self::uuid(), ['name' => 'Running', 'default_layer' => $bobsLayer]);
		self::assertError(422, 'validation_failed', $layer);
		self::assertSame(['default_layer'], array_keys($layer->json()['fields']));

		// In bob's wardrobe they are there.
		$wardrobe = self::wardrobeId('bob');
		$made = self::as('alice')->put('/categories/' . self::uuid(), ['wardrobe' => $wardrobe, 'name' => 'Running', 'parent' => $bobs, 'default_layer' => $bobsLayer]);
		self::assertSame(201, $made->status, $made->body);
	}

	public function testWhatIsInUseCanNotBeDeleted(): void {
		$alice = self::as('alice');
		$layer = self::make('/layers', ['name' => 'Rain']);
		$root = self::make('/categories', ['name' => 'Sport', 'default_layer' => $layer]);
		self::make('/categories', ['name' => 'Running', 'parent' => $root, 'default_layer' => $layer]);
		$child = self::make('/categories', ['name' => 'Swimming', 'parent' => $root]);
		$room = self::make('/storage-places', ['name' => 'Bedroom']);
		$cupboard = self::make('/storage-places', ['name' => 'Cupboard', 'parent' => $room]);

		$response = $alice->delete("/layers/$layer");
		self::assertError(409, 'in_use', $response);
		self::assertSame(2, $response->json()['count']);
		$response = $alice->delete("/categories/$root");
		self::assertError(409, 'in_use', $response);
		self::assertSame(2, $response->json()['count']);
		$response = $alice->delete("/storage-places/$room");
		self::assertError(409, 'in_use', $response);
		self::assertSame(1, $response->json()['count']);
		self::assertSame(200, $alice->get("/layers/$layer")->status);

		// Once nothing uses them, they go.
		self::assertSame(204, $alice->delete("/storage-places/$cupboard")->status);
		self::assertSame(204, $alice->delete("/storage-places/$room")->status);
		self::assertSame(204, $alice->delete("/categories/$child")->status);
		self::assertError(409, 'in_use', $alice->delete("/categories/$root"));
	}

	public function testANewOneGoesAfterTheLastAndTheOrderCanBeChanged(): void {
		$alice = self::as('alice');
		$last = count(self::all($alice, '/layers')) - 1;
		$first = self::make('/layers', ['name' => 'Rain']);
		$second = self::make('/layers', ['name' => 'Snow']);
		self::assertSame($last + 1, $alice->get("/layers/$first")->json()['position']);
		self::assertSame($last + 2, $alice->get("/layers/$second")->json()['position']);

		self::assertSame(200, $alice->put("/layers/$second", ['name' => 'Snow', 'position' => 0])->status);
		$listed = self::ids(self::all($alice, '/layers'));
		self::assertLessThan(array_search($first, $listed, true), array_search($second, $listed, true));
		// A body without a position keeps the one there is.
		self::assertSame(0, $alice->put("/layers/$second", ['name' => 'Sleet'])->json()['position']);
		self::assertError(422, 'validation_failed', $alice->put("/layers/$second", ['name' => 'Snow', 'position' => -1]));
		self::assertError(422, 'validation_failed', $alice->put("/layers/$second", ['name' => 'Snow', 'position' => 'first']));
	}

	public function testTheMembersOfACategoryAreChecked(): void {
		$alice = self::as('alice');
		$id = self::uuid();
		foreach ([
			'wears_before_care' => [0, -2, 'often', 1.5],
			'icon' => ['Not An Icon', '../etc', str_repeat('a', 65)],
			'body_zone' => ['elbow', 3],
			'parent' => ['not-an-id', 7],
			'default_layer' => ['not-an-id'],
		] as $member => $values) {
			foreach ($values as $value) {
				$response = $alice->put("/categories/$id", ['name' => 'Sport', $member => $value]);
				self::assertError(422, 'validation_failed', $response);
				self::assertSame([$member], array_keys($response->json()['fields']), $member);
			}
		}
		// Every mistake is reported at once.
		$response = $alice->put("/categories/$id", ['wears_before_care' => 0, 'body_zone' => 'elbow']);
		self::assertEqualsCanonicalizing(['body_zone', 'name', 'wears_before_care'], array_keys($response->json()['fields']));

		$made = $alice->put("/categories/$id", ['name' => ' Sport ', 'wears_before_care' => 4, 'icon' => 'run-fast', 'body_zone' => 'whole']);
		self::assertSame(201, $made->status, $made->body);
		self::assertSame('Sport', $made->json()['name']);
		// What is left out is null again: PUT replaces.
		$replaced = $alice->put("/categories/$id", ['name' => 'Sport'])->json();
		self::assertNull($replaced['wears_before_care']);
		self::assertNull($replaced['icon']);
		self::assertNull($replaced['body_zone']);
	}

	public function testAnAttributeDefinitionHasAKeyAndATypeThatStay(): void {
		$alice = self::as('alice');
		$category = self::make('/categories', ['name' => 'Sport']);
		$id = self::make('/attributes', ['category' => $category, 'key' => 'fabric', 'label' => 'Fabric', 'type' => 'text']);

		$response = $alice->put("/attributes/$id", ['category' => $category, 'key' => 'material', 'label' => 'Fabric', 'type' => 'text']);
		self::assertError(422, 'validation_failed', $response);
		self::assertSame(['key'], array_keys($response->json()['fields']));
		$response = $alice->put("/attributes/$id", ['category' => $category, 'key' => 'fabric', 'label' => 'Fabric', 'type' => 'number']);
		self::assertError(422, 'validation_failed', $response);
		self::assertSame(['type'], array_keys($response->json()['fields']));

		// The key is unique in the wardrobe, whatever the category.
		$other = self::make('/categories', ['name' => 'Swimming']);
		$response = $alice->put('/attributes/' . self::uuid(), ['category' => $other, 'key' => 'fabric', 'label' => 'Fabric', 'type' => 'text']);
		self::assertError(422, 'validation_failed', $response);
		self::assertSame(['key'], array_keys($response->json()['fields']));
		// Another wardrobe has its own keys.
		self::make('/categories', ['name' => 'Sport'], 'bob');
		$bobs = self::all(self::as('bob'), '/categories')[0]['id'];
		self::make('/attributes', ['category' => $bobs, 'key' => 'fabric', 'label' => 'Fabric', 'type' => 'text'], 'bob');

		// Label, category and position can change.
		$moved = $alice->put("/attributes/$id", ['category' => $other, 'key' => 'fabric', 'label' => 'Material', 'type' => 'text', 'position' => 0]);
		self::assertSame(200, $moved->status, $moved->body);
		self::assertSame($other, $moved->json()['category']);

		foreach (['Fabric', '9lives', 'with space', 'ümlaut', str_repeat('k', 65), ''] as $key) {
			$response = $alice->put('/attributes/' . self::uuid(), ['category' => $category, 'key' => $key, 'label' => 'Fabric', 'type' => 'text']);
			self::assertError(422, 'validation_failed', $response);
			self::assertSame(['key'], array_keys($response->json()['fields']), $key);
		}
		$response = $alice->put('/attributes/' . self::uuid(), ['category' => self::uuid(), 'key' => 'weave', 'label' => 'Weave', 'type' => 'text']);
		self::assertSame(['category'], array_keys($response->json()['fields']));
		$response = $alice->put('/attributes/' . self::uuid(), ['category' => $category, 'key' => 'weave', 'label' => 'Weave', 'type' => 'colour']);
		self::assertSame(['type'], array_keys($response->json()['fields']));
	}

	public function testEachTypeOfAttributeTakesWhatBelongsToIt(): void {
		$alice = self::as('alice');
		$category = self::make('/categories', ['name' => 'Sport']);
		$options = [['value' => 'light', 'label' => 'Light'], ['value' => 'warm', 'label' => 'Warm']];
		$n = 0;
		$put = static function (array $body) use ($alice, $category, &$n) {
			return $alice->put('/attributes/' . self::uuid(), $body + ['category' => $category, 'key' => 'key_' . $n++, 'label' => 'A label']);
		};

		foreach (['text', 'boolean', 'date'] as $type) {
			$made = $put(['type' => $type]);
			self::assertSame(201, $made->status, $made->body);
			self::assertNull($made->json()['options']);
			self::assertNull($made->json()['unit']);
			self::assertSame(['options'], array_keys($put(['type' => $type, 'options' => $options])->json()['fields']));
			self::assertSame(['unit'], array_keys($put(['type' => $type, 'unit' => 'cm'])->json()['fields']));
		}

		foreach (['choice', 'choices'] as $type) {
			$made = $put(['type' => $type, 'options' => $options]);
			self::assertSame(201, $made->status, $made->body);
			self::assertSame($options, $made->json()['options']);
			foreach ([
				null,
				[],
				'light',
				[['value' => 'light']],
				[['value' => 'Light', 'label' => 'Light']],
				[['value' => 'light', 'label' => '']],
				[['value' => 'light', 'label' => 'Light'], ['value' => 'light', 'label' => 'Also light']],
				['light', 'warm'],
			] as $wrong) {
				$response = $put(['type' => $type, 'options' => $wrong]);
				self::assertError(422, 'validation_failed', $response);
				self::assertSame(['options'], array_keys($response->json()['fields']));
			}
			self::assertSame(['unit'], array_keys($put(['type' => $type, 'options' => $options, 'unit' => 'cm'])->json()['fields']));
		}

		$made = $put(['type' => 'measurement', 'unit' => 'cm']);
		self::assertSame(201, $made->status, $made->body);
		self::assertSame('cm', $made->json()['unit']);
		foreach ([null, 'furlong', 3] as $unit) {
			self::assertSame(['unit'], array_keys($put(['type' => 'measurement', 'unit' => $unit])->json()['fields']));
		}
		self::assertSame(201, $put(['type' => 'number'])->status);
		$made = $put(['type' => 'number', 'unit' => 'pairs']);
		self::assertSame('pairs', $made->json()['unit']);
		self::assertSame(['unit'], array_keys($put(['type' => 'number', 'unit' => str_repeat('u', 17)])->json()['fields']));
		self::assertSame(['options'], array_keys($put(['type' => 'number', 'options' => $options])->json()['fields']));
	}

	public function testTheOptionsOfAChoiceCanChange(): void {
		$alice = self::as('alice');
		$category = self::make('/categories', ['name' => 'Sport']);
		$body = ['category' => $category, 'key' => 'grip', 'label' => 'Grip', 'type' => 'choice'];
		$id = self::make('/attributes', $body + ['options' => [['value' => 'low', 'label' => 'Low']]]);

		$options = [['value' => 'low', 'label' => 'Little'], ['value' => 'high', 'label' => 'A lot']];
		$replaced = $alice->put("/attributes/$id", $body + ['options' => $options]);
		self::assertSame(200, $replaced->status, $replaced->body);
		self::assertSame($options, $replaced->json()['options']);
	}

	public function testAttributesAreListedByCategoryWithWhatItInherits(): void {
		$alice = self::as('alice');
		$root = self::make('/categories', ['name' => 'Sport']);
		$child = self::make('/categories', ['name' => 'Running', 'parent' => $root]);
		$other = self::make('/categories', ['name' => 'Swimming', 'parent' => $root]);
		$ofRoot = self::make('/attributes', ['category' => $root, 'key' => 'club', 'label' => 'Club', 'type' => 'text']);
		$ofChild = self::make('/attributes', ['category' => $child, 'key' => 'spikes', 'label' => 'Spikes', 'type' => 'boolean']);
		self::make('/attributes', ['category' => $other, 'key' => 'chlorine', 'label' => 'Chlorine-proof', 'type' => 'boolean']);

		self::assertSame([$ofChild], self::ids(self::all($alice, '/attributes', ['category' => $child])));
		self::assertSame([$ofRoot, $ofChild], self::ids(self::all($alice, '/attributes', ['category' => $child, 'inherited' => 'true'])));
		self::assertSame([$ofRoot], self::ids(self::all($alice, '/attributes', ['category' => $root, 'inherited' => 'true'])));
		self::assertSame([], self::all($alice, '/attributes', ['category' => self::uuid()]));
		self::assertSame([], self::all(self::as('bob'), '/attributes', ['category' => $child, 'inherited' => 'true']));
	}

	public function testDeletingACategoryDeletesItsAttributes(): void {
		$alice = self::as('alice');
		$category = self::make('/categories', ['name' => 'Sport']);
		$attribute = self::make('/attributes', ['category' => $category, 'key' => 'club', 'label' => 'Club', 'type' => 'text']);

		self::assertSame(204, $alice->delete("/categories/$category")->status);
		self::assertError(404, 'not_found', $alice->get("/attributes/$attribute"));
		// The key is free again.
		$again = self::make('/categories', ['name' => 'Sport']);
		self::make('/attributes', ['category' => $again, 'key' => 'club', 'label' => 'Club', 'type' => 'text']);
	}

	public function testAKindOfCareSaysWhetherItResetsTheCounter(): void {
		$alice = self::as('alice');
		$id = self::uuid();
		self::assertFalse($alice->put("/care-kinds/$id", ['name' => 'Aired'])->json()['resets_wear_counter']);
		self::assertTrue($alice->put("/care-kinds/$id", ['name' => 'Aired', 'resets_wear_counter' => true])->json()['resets_wear_counter']);
		$response = $alice->put("/care-kinds/$id", ['name' => 'Aired', 'resets_wear_counter' => 'yes']);
		self::assertError(422, 'validation_failed', $response);
		self::assertSame(['resets_wear_counter'], array_keys($response->json()['fields']));
	}
}

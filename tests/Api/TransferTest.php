<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: Copyright 2026  Heinz Wiesinger, Amsterdam, The Netherlands
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Wardrobe\Tests\Api;

/**
 * Combos and outfits (docs/spec.md §8): members, layers, nesting, the
 * flattened list, and what happens across wardrobes (§9).
 */
use OCA\Wardrobe\Tests\Support\ApiTestCase;
use OCA\Wardrobe\Tests\Support\Pictures;
use OCA\Wardrobe\Tests\Support\SyncClient;

/**
 * Export and import (docs/spec.md §11, docs/export-format.md).
 */
final class TransferTest extends ApiTestCase {
	/**
	 * The entries of an archive: name => content, with `wardrobe.json`
	 * decoded.
	 *
	 * @return array<string, mixed>
	 */
	private static function archive(string $user): array {
		$response = self::as($user)->get('/export');
		self::assertSame(200, $response->status, substr($response->body, 0, 500));
		self::assertSame('application/zip', $response->contentType());
		return self::entries($response->body);
	}

	/**
	 * @return array<string, mixed>
	 */
	private static function entries(string $zipped): array {
		$path = tempnam(sys_get_temp_dir(), 'wardrobe-test');
		self::assertIsString($path);
		file_put_contents($path, $zipped);
		$zip = new \ZipArchive();
		self::assertTrue($zip->open($path, \ZipArchive::RDONLY));
		$entries = [];
		for ($i = 0; $i < $zip->numFiles; $i++) {
			$name = (string)$zip->getNameIndex($i);
			$entries[$name] = $zip->getFromIndex($i);
		}
		$zip->close();
		unlink($path);
		self::assertArrayHasKey('wardrobe.json', $entries);
		$entries['wardrobe.json'] = json_decode((string)$entries['wardrobe.json'], true, 64, JSON_THROW_ON_ERROR);
		ksort($entries);
		return $entries;
	}

	/**
	 * @param array<string, mixed> $entries name => content, `wardrobe.json` as data
	 */
	private static function zip(array $entries): string {
		$path = tempnam(sys_get_temp_dir(), 'wardrobe-test');
		self::assertIsString($path);
		$zip = new \ZipArchive();
		self::assertTrue($zip->open($path, \ZipArchive::OVERWRITE));
		foreach ($entries as $name => $content) {
			$zip->addFromString($name, is_string($content) ? $content : json_encode($content, JSON_THROW_ON_ERROR));
		}
		$zip->close();
		$zipped = (string)file_get_contents($path);
		unlink($path);
		return $zipped;
	}

	/**
	 * An archive without what may differ between two exports of the same
	 * wardrobe: when it was exported, and when things were last changed.
	 *
	 * @param array<string, mixed> $entries
	 * @return array<string, mixed>
	 */
	private static function withoutTimestamps(array $entries): array {
		unset($entries['wardrobe.json']['exported_at']);
		foreach ($entries['wardrobe.json'] as $name => $list) {
			if (!is_array($list)) {
				continue;
			}
			foreach ($list as $i => $entity) {
				unset($entries['wardrobe.json'][$name][$i]['updated_at']);
			}
		}
		return $entries;
	}

	/**
	 * A wardrobe with one of everything, and things of other wardrobes
	 * in it that an export must leave out.
	 *
	 * @return array<string, string> ids by name
	 */
	private static function fill(): array {
		$alice = self::as('alice');
		$layer = self::make('/layers', ['name' => 'Rain']);
		$place = self::make('/storage-places', ['name' => 'Hall']);
		$shelf = self::make('/storage-places', ['name' => 'Shelf', 'parent' => $place, 'note' => 'The top one.']);
		$kind = self::make('/care-kinds', ['name' => 'Brushed', 'resets_wear_counter' => true]);
		$parent = self::make('/categories', ['name' => 'Outdoor', 'default_layer' => $layer, 'wears_before_care' => 2, 'body_zone' => 'top']);
		$category = self::make('/categories', ['name' => 'Coats', 'parent' => $parent]);
		self::make('/attributes', ['category' => $parent, 'key' => 'lining', 'label' => 'Lining', 'type' => 'choice', 'options' => [['value' => 'none', 'label' => 'None'], ['value' => 'warm', 'label' => 'Warm']]]);
		$coat = self::item([
			'category' => $category, 'name' => 'A coat', 'brand' => 'Northwind', 'size_label' => 'M', 'quantity' => 1, 'wears_before_care' => 7, 'storage_place' => $shelf,
			'colours' => [['name' => 'Green', 'rgb' => '#205030']], 'materials' => [['material' => 'Wool', 'percentage' => 80]], 'tags' => ['winter'],
			'notes' => 'Bought in autumn.', 'purchase' => ['date' => '2025-10-01', 'price' => 12000, 'currency' => 'EUR', 'shop' => 'Corner shop', 'second_hand' => true],
			'state' => 'stored', 'state_since' => '2026-01-10', 'attributes' => ['lining' => 'warm'],
		]);
		$row = $alice->get("/items/$coat")->json();
		self::assertSame(200, $alice->put("/items/$coat", ['state' => 'active', 'state_since' => '2026-03-01'] + $row)->status);
		$scarf = self::item(['category' => $category, 'name' => 'A scarf', 'state' => 'retired', 'retired_reason' => 'donated']);
		$condition = self::make('/conditions', ['item' => $coat, 'kind' => 'damaged', 'since' => '2026-02-01', 'note' => 'A button is loose.']);
		$photo = self::photo($coat, 'alice', Pictures::jpeg(80, 60));
		self::assertSame(200, $alice->upload('PUT', "/photos/$photo/mask", Pictures::mask(80, 60, [0, 0, 39, 59]), 'image/png')->status);
		self::make('/photos', ['item' => $coat, 'role' => 'damage', 'condition' => $condition]);
		self::assertSame(200, $alice->put("/photos/$photo/white", ['white' => '#c8a478'])->status);
		$second = self::photo($scarf);

		// What is frank's stays out of alice's archive.
		self::grant('frank', 'user', 'alice', 'edit');
		$hat = self::item(['name' => 'A hat'], 'frank');
		$franks = self::make('/combos', ['name' => 'His', 'members' => [['type' => 'item', 'item' => $hat]]], 'frank');

		$inner = self::make('/combos', ['name' => 'Inner', 'tags' => ['daily'], 'members' => [['type' => 'item', 'item' => $scarf]]]);
		$outfit = self::make('/combos', ['name' => 'Winter', 'listed' => true, 'note' => 'For cold days.', 'members' => [
			['type' => 'item', 'item' => $coat, 'layer' => $layer, 'placement' => ['x' => 0.4, 'y' => 0.5, 'scale' => 1.2, 'rotation' => 5, 'z' => 2]],
			['type' => 'combo', 'combo' => $inner, 'keep_layers' => false],
			['type' => 'slot', 'category' => $parent],
			['type' => 'item', 'item' => $hat],
		]]);
		self::make('/wear-events', [
			'date' => '2026-03-05', 'time' => '08:15', 'outfit' => $outfit, 'note' => 'Cold.', 'rating' => 4, 'occasion' => 'Work',
			'items' => [['item' => $coat, 'layer' => $layer], ['item' => $scarf], ['item' => $hat]],
		]);
		self::make('/care-events', ['items' => [$coat, $scarf], 'kind' => $kind, 'date' => '2026-03-05', 'note' => 'Outside.']);
		self::make('/wear-events', ['date' => '2026-03-05', 'items' => [['item' => $coat]]]);
		self::make('/wear-events', ['date' => '2026-03-20', 'status' => 'planned', 'items' => [['item' => $coat]], 'outfit' => $franks]);
		self::make('/packing-lists', ['name' => 'A week in the north', 'from' => '2026-04-01', 'to' => '2026-04-07', 'note' => 'One bag.', 'members' => [
			['type' => 'item', 'item' => $coat, 'packed' => true],
			['type' => 'combo', 'combo' => $inner],
		]]);
		// Nothing of alice's was worn here: it is frank's hat alone.
		self::make('/wear-events', ['date' => '2026-03-06', 'items' => [['item' => $hat]]]);
		return ['coat' => $coat, 'scarf' => $scarf, 'hat' => $hat, 'photo' => $photo, 'second' => $second, 'outfit' => $outfit, 'franks' => $franks, 'layer' => $layer];
	}

	public function testAnExportImportedIntoAnEmptyWardrobeAndExportedAgainIsTheSame(): void {
		$alice = self::as('alice');
		$ids = self::fill();
		self::grant('alice', 'user', 'bob', 'view');
		$before = $alice->get('/items/' . $ids['coat'])->json();
		self::assertSame([2, 1, false], [$before['wear_count'], $before['wears_since_care'], $before['care_due']]);

		$exported = $alice->get('/export');
		self::assertSame(200, $exported->status);
		self::assertStringContainsString('attachment', (string)$exported->header('content-disposition'));
		$first = self::entries($exported->body);

		// What an archive holds, and what it doesn't.
		$data = $first['wardrobe.json'];
		self::assertSame(['wardrobe-export', 1], [$data['format'], $data['version']]);
		self::assertSame(
			['format', 'version', 'exported_at', 'app_version', 'layers', 'storage_places', 'care_kinds', 'categories', 'attributes', 'items', 'conditions', 'photos', 'combos', 'wear_events', 'care_events', 'packing_lists'],
			array_keys($data),
		);
		self::assertSame([2, 1, 3, 2, 3, 1], array_map(count(...), [$data['items'], $data['conditions'], $data['photos'], $data['combos'], $data['wear_events'], $data['care_events']]));
		self::assertCount(2, $data['items'][0]['states']);
		self::assertSame([true, false], array_column($data['packing_lists'][0]['members'], 'packed'));
		self::assertEqualsCanonicalizing(
			['photos/' . $ids['photo'] . '.jpg', 'photos/' . $ids['photo'] . '.mask.png', 'photos/' . $ids['second'] . '.png', 'wardrobe.json'],
			array_keys($first),
		);
		self::assertSame($alice->get('/photos/' . $ids['photo'] . '/original')->body, $first['photos/' . $ids['photo'] . '.jpg']);
		$json = json_encode($data, JSON_THROW_ON_ERROR);
		foreach ([$ids['hat'], $ids['franks'], self::wardrobeId('alice'), self::wardrobeId('frank'), 'bob', '"etag"', '"wear_count"', '"wardrobe"', 'grant'] as $absent) {
			self::assertStringNotContainsString($absent, $json, "The archive holds '$absent'.");
		}

		$cutout = $alice->get('/photos/' . $ids['photo'] . '/cutout')->body;

		// Into an empty wardrobe, as it is: the seeded lists make way.
		self::assertSame(204, $alice->delete('/wardrobe')->status);
		$mine = ['wardrobe' => $alice->get('/wardrobe')->json()['id']];
		$seeded = self::ids(self::all($alice, '/layers', $mine));
		self::assertCount(4, $seeded);
		$imported = $alice->upload('POST', '/import', $exported->body, 'application/zip');
		self::assertSame(200, $imported->status, $imported->body);
		$result = $imported->json();
		self::assertTrue($result['empty']);
		self::assertSame([2, 1, 3, 2, 3, 1], [
			$result['created']['items'], $result['created']['conditions'], $result['created']['photos'],
			$result['created']['combos'], $result['created']['wear_events'], $result['created']['care_events'],
		]);
		self::assertSame([0, 0, 0], [array_sum($result['replaced']), array_sum($result['skipped']), $result['dropped_references']]);
		self::assertSame([], array_intersect($seeded, self::ids(self::all($alice, '/layers', $mine))));

		$second = self::archive('alice');
		self::assertSame(self::withoutTimestamps($first), self::withoutTimestamps($second));

		// And what is counted from it is what it was.
		$after = $alice->get('/items/' . $ids['coat'])->json();
		foreach (['wear_count', 'last_worn', 'wears_since_care', 'care_due', 'cost_per_wear', 'open_conditions', 'created_at', 'state', 'attributes'] as $member) {
			self::assertSame($before[$member], $after[$member], $member);
		}
		self::assertSame($ids['photo'], $after['photo']['id']);
		self::assertSame([40, 60, 'image/png'], Pictures::describe($alice->get('/photos/' . $ids['photo'] . '/cutout')->body));
		// The correction of its colours came along, and is in the cut-out.
		self::assertSame('#c8a478', $alice->get('/photos/' . $ids['photo'])->json()['white']);
		self::assertSame($cutout, $alice->get('/photos/' . $ids['photo'] . '/cutout')->body);
		self::assertCount(2, $alice->get('/items/' . $ids['coat'] . '/states')->json()['items']);
		self::assertCount(3, $alice->get('/combos/' . $ids['outfit'])->json()['members']);
		self::assertSame(1, $result['created']['packing_lists']);
		self::assertCount(2, self::all($alice, '/packing-lists')[0]['members']);
		// Grants are not part of an archive.
		self::assertSame([], self::all($alice, '/grants'));

		// A client that follows the feed has what the import made.
		$follower = new SyncClient($alice, 500);
		$follower->sync();
		self::assertEquals(SyncClient::fetchAll($alice), $follower->state);
	}

	public function testIntoAWardrobeWithContentAnArchiveIsReadById(): void {
		$alice = self::as('alice');
		$ids = self::fill();
		$archive = $alice->get('/export')->body;
		$coat = $alice->get('/items/' . $ids['coat'])->json();
		$scarf = $alice->get('/items/' . $ids['scarf'])->json();

		// Changed and deleted since the export.
		self::assertSame(200, $alice->put('/items/' . $ids['coat'], ['name' => 'A changed coat'] + $coat)->status);
		self::assertSame(204, $alice->delete('/items/' . $ids['scarf'])->status);
		$new = self::item(['name' => 'A new thing']);

		// Without a choice, nothing happens.
		self::assertError(400, 'bad_request', $alice->upload('POST', '/import', $archive, 'application/zip'));
		self::assertError(400, 'bad_request', $alice->upload('POST', '/import?mode=merge', $archive, 'application/zip'));
		self::assertSame('A changed coat', $alice->get('/items/' . $ids['coat'])->json()['name']);

		// Skipping keeps what is there and brings back what is gone.
		$skipped = $alice->upload('POST', '/import?mode=skip', $archive, 'application/zip');
		self::assertSame(200, $skipped->status, $skipped->body);
		$result = $skipped->json();
		self::assertFalse($result['empty']);
		self::assertSame([1, 1, 0], [$result['created']['items'], $result['skipped']['items'], $result['replaced']['items']]);
		self::assertSame([1, 2], [$result['created']['photos'], $result['skipped']['photos']]);
		self::assertSame('A changed coat', $alice->get('/items/' . $ids['coat'])->json()['name']);
		self::assertSame('A scarf', $alice->get('/items/' . $ids['scarf'])->json()['name']);
		self::assertSame(200, $alice->get('/photos/' . $ids['second'] . '/original')->status);

		// Replacing overwrites what is there, and leaves what the archive
		// doesn't know.
		$replaced = $alice->upload('POST', '/import?mode=replace', $archive, 'application/zip');
		self::assertSame(200, $replaced->status, $replaced->body);
		$result = $replaced->json();
		self::assertSame([0, 0, 2], [$result['created']['items'], $result['skipped']['items'], $result['replaced']['items']]);
		$again = $alice->get('/items/' . $ids['coat'])->json();
		self::assertSame(['A coat', $coat['wear_count'], $coat['created_at']], [$again['name'], $again['wear_count'], $again['created_at']]);
		self::assertSame($ids['photo'], $again['photo']['id']);
		self::assertSame(200, $alice->get('/photos/' . $ids['photo'] . '/cutout')->status);
		self::assertSame(200, $alice->get("/items/$new")->status);
		self::assertSame(self::withoutTimestamps(self::entries($archive))['wardrobe.json']['wear_events'], self::withoutTimestamps(self::archive('alice'))['wardrobe.json']['wear_events']);
	}

	public function testAnImportThatFailsLeavesThePhotosWithTheirFiles(): void {
		$alice = self::as('alice');
		$item = self::item();
		$original = Pictures::jpeg(60, 40);
		$photo = self::photo($item, 'alice', $original);
		self::assertSame(200, $alice->upload('PUT', "/photos/$photo/mask", Pictures::mask(60, 40, [0, 0, 29, 39]), 'image/png')->status);
		$cutout = $alice->get("/photos/$photo/cutout")->body;
		$entries = self::entries($alice->get('/export')->body);
		$files = static function () use ($alice, $item): array {
			$response = $alice->dav('PROPFIND', "Wardrobe/$item", ['Depth' => '1']);
			self::assertSame(207, $response->status, $response->body);
			preg_match_all("#/$item/([^<]+)<#", $response->body, $names);
			sort($names[1]);
			return $names[1];
		};
		$names = ["$photo.cutout.png", "$photo.jpg", "$photo.mask.png"];
		self::assertSame($names, $files());

		// Other pictures for the photo, and then something that is wrong.
		$other = $entries;
		foreach (array_keys($entries) as $name) {
			if (str_ends_with($name, '.jpg')) {
				$other[$name] = Pictures::jpeg(30, 30);
			} elseif (str_ends_with($name, '.mask.png')) {
				$other[$name] = Pictures::mask(30, 30, [0, 0, 9, 9]);
			}
		}
		$broken = $other;
		$broken['wardrobe.json']['combos'] = [['id' => self::uuid(), 'name' => '']];
		self::assertError(422, 'validation_failed', $alice->upload('POST', '/import?mode=replace', self::zip($broken), 'application/zip'));
		self::assertSame($original, $alice->get("/photos/$photo/original")->body);
		self::assertSame($cutout, $alice->get("/photos/$photo/cutout")->body);
		self::assertFalse($alice->get("/photos/$photo")->json()['missing']);
		self::assertSame($names, $files());

		// An archive without the picture doesn't take it away.
		$without = array_filter($entries, static fn (string $name): bool => !str_ends_with($name, '.jpg'), ARRAY_FILTER_USE_KEY);
		$kept = $alice->upload('POST', '/import?mode=replace', self::zip($without), 'application/zip');
		self::assertSame(200, $kept->status, $kept->body);
		self::assertSame($original, $alice->get("/photos/$photo/original")->body);

		// Nothing is wrong: now they are the others.
		$done = $alice->upload('POST', '/import?mode=replace', self::zip($other), 'application/zip');
		self::assertSame(200, $done->status, $done->body);
		self::assertSame(array_values(array_filter($other, static fn (string $name): bool => str_ends_with($name, '.jpg'), ARRAY_FILTER_USE_KEY))[0], $alice->get("/photos/$photo/original")->body);
		self::assertNotSame($cutout, $alice->get("/photos/$photo/cutout")->body);
		self::assertSame($names, $files());
	}

	public function testWhileFilesAreLockedNothingIsStoredAndTheAnswerSaysSo(): void {
		$alice = self::as('alice');
		$item = self::item();
		self::photo($item, 'alice', Pictures::jpeg(60, 40));
		$archive = $alice->get('/export')->body;
		self::assertSame(204, $alice->delete("/items/$item")->status);
		$other = self::item();
		$photo = self::uuid();
		self::assertSame(201, $alice->put("/photos/$photo", ['item' => $other])->status);

		self::server()->whileLocked('alice', 'Wardrobe', static function () use ($alice, $archive, $item, $photo): void {
			$import = $alice->upload('POST', '/import?mode=skip', $archive, 'application/zip');
			self::assertError(423, 'files_locked', $import);
			self::assertStringNotContainsString($item, $import->body);
			self::assertSame(404, $alice->get("/items/$item")->status);
			self::assertError(423, 'files_locked', $alice->upload('PUT', "/photos/$photo/original", Pictures::jpeg(30, 30), 'image/jpeg'));
		});

		self::assertSame(200, $alice->upload('POST', '/import?mode=skip', $archive, 'application/zip')->status);
		self::assertSame(200, $alice->get("/items/$item")->status);
		self::assertSame(200, $alice->upload('PUT', "/photos/$photo/original", Pictures::jpeg(30, 30), 'image/jpeg')->status);
	}

	public function testAGapInAnOutfitIsNotExported(): void {
		$own = self::item();
		$hat = self::item([], 'carol');
		$grant = self::grant('carol', 'user', 'alice', 'view');
		$outfit = self::make('/combos', ['name' => 'Borrowed', 'members' => [['type' => 'item', 'item' => $own], ['type' => 'item', 'item' => $hat]]]);
		self::assertSame(204, self::as('carol')->delete("/grants/$grant")->status);

		$combos = self::archive('alice')['wardrobe.json']['combos'];
		self::assertSame([$outfit], array_column($combos, 'id'));
		self::assertSame([$own], array_column($combos[0]['members'], 'item'));
		self::assertArrayNotHasKey('missing', $combos[0]['members'][0]);
	}

	public function testAnArchiveIsCheckedLikeARequestAndReadWholeOrNotAtAll(): void {
		$alice = self::as('alice');
		$bob = self::as('bob');
		$bobsItem = self::item(['name' => 'Not hers'], 'bob');
		$bobsCategory = self::all($bob, '/categories')[0]['id'];
		$layers = self::all($alice, '/layers');

		self::assertError(400, 'bad_request', $alice->upload('POST', '/import', '', 'application/zip'));
		self::assertError(422, 'not_an_archive', $alice->upload('POST', '/import', 'PK not really', 'application/zip'));
		self::assertError(422, 'not_an_archive', $alice->upload('POST', '/import', self::zip(['readme.txt' => 'hello']), 'application/zip'));
		self::assertError(422, 'not_an_archive', $alice->upload('POST', '/import', self::zip(['wardrobe.json' => ['format' => 'something-else', 'version' => 1]]), 'application/zip'));
		self::assertError(422, 'unsupported_version', $alice->upload('POST', '/import', self::zip(['wardrobe.json' => ['format' => 'wardrobe-export', 'version' => 99]]), 'application/zip'));

		// The second item is wrong: the first is not kept either, and the
		// seeded lists are what they were.
		$category = self::uuid();
		$good = self::uuid();
		$bad = self::uuid();
		$broken = $alice->upload('POST', '/import', self::zip(['wardrobe.json' => [
			'format' => 'wardrobe-export', 'version' => 1,
			'categories' => [['id' => $category, 'name' => 'Things']],
			'items' => [['id' => $good, 'category' => $category], ['id' => $bad, 'category' => $category, 'quantity' => -1, 'state' => 'lost']],
		]]), 'application/zip');
		self::assertError(422, 'validation_failed', $broken);
		self::assertEqualsCanonicalizing(["items.$bad.quantity", "items.$bad.state"], array_keys($broken->json()['fields']));
		self::assertSame([], self::all($alice, '/items'));
		self::assertSame($layers, self::all($alice, '/layers'));

		// An archive can't reach into another wardrobe, whatever it says:
		// not by naming it, and not by naming what is in it.
		self::grant('bob', 'user', 'alice', 'edit');
		$reaching = $alice->upload('POST', '/import', self::zip(['wardrobe.json' => [
			'format' => 'wardrobe-export', 'version' => 1,
			'categories' => [['id' => $category, 'name' => 'Things', 'wardrobe' => self::wardrobeId('bob')]],
			'items' => [['id' => $good, 'category' => $category, 'wardrobe' => self::wardrobeId('bob')]],
			'combos' => [['id' => self::uuid(), 'name' => 'Reaching', 'members' => [
				['type' => 'item', 'item' => $bobsItem, 'item_wardrobe' => self::wardrobeId('bob')],
				['type' => 'item', 'item' => $good],
			]]],
			'wear_events' => [['id' => self::uuid(), 'date' => '2026-05-05', 'items' => [['item' => $bobsItem, 'item_wardrobe' => self::wardrobeId('bob')], ['item' => $good]]]],
			'photos' => [['id' => self::uuid(), 'item' => $good, 'files' => ['original' => '../../etc/passwd', 'mask' => null]]],
		]]), 'application/zip');
		self::assertSame(200, $reaching->status, $reaching->body);
		self::assertSame(2, $reaching->json()['dropped_references']);
		self::assertSame(self::wardrobeId('alice'), $alice->get("/items/$good")->json()['wardrobe']);
		self::assertSame([], self::all($bob, '/combos'));
		self::assertSame([$bobsItem], self::ids(self::all($bob, '/items')));
		self::assertSame(0, $bob->get("/items/$bobsItem")->json()['wear_count']);
		self::assertSame([$good], array_column(self::all($alice, '/combos')[0]['members'], 'item'));
		self::assertFalse(self::all($alice, '/photos')[0]['has_original']);
		self::assertNotContains($bobsCategory, self::ids(self::all($alice, '/categories', ['wardrobe' => self::wardrobeId('alice')])));
	}

	public function testAnImportKeepsWhereTheItemsWere(): void {
		$alice = self::as('alice');
		$today = gmdate('Y-m-d');
		$worn = self::item();
		$back = self::item();
		self::make('/wear-events', ['date' => $today, 'items' => [['item' => $worn], ['item' => $back]]]);
		$row = $alice->get("/items/$back")->json();
		self::assertSame(200, $alice->put("/items/$back", ['state' => 'active'] + $row)->status);
		$archive = $alice->get('/export')->body;

		self::assertSame(204, $alice->delete('/wardrobe')->status);
		$import = $alice->upload('POST', '/import', $archive, 'application/zip');

		self::assertSame(200, $import->status, $import->body);
		// The event of today is read after the items, and doesn't take
		// what was put back out of the closet again.
		self::assertSame('wearing', $alice->get("/items/$worn")->json()['state']);
		self::assertSame('active', $alice->get("/items/$back")->json()['state']);
		self::assertCount(3, $alice->get("/items/$back/states")->json()['items']);
	}
}

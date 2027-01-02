<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: Copyright 2026  Heinz Wiesinger, Amsterdam, The Netherlands
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Wardrobe\Tests\Api;

use OCA\Wardrobe\Tests\Support\ApiTestCase;
use OCA\Wardrobe\Tests\Support\Pictures;
/**
 * Photos (docs/spec.md §6): the original, the mask and the cut-out, the
 * thumbnails, where the files are and who is served them.
 */
use PHPUnit\Framework\Attributes\DataProvider;

final class PhotoTest extends ApiTestCase {
	public function testAPhotoIsARecordAndThenItsOriginal(): void {
		$alice = self::as('alice');
		$item = self::item();
		$id = self::uuid();

		$made = $alice->put("/photos/$id", ['item' => $item, 'role' => 'label']);
		self::assertSame(201, $made->status, $made->body);
		$photo = $made->json();
		self::assertSame('label', $photo['role']);
		self::assertSame(0, $photo['position']);
		self::assertFalse($photo['has_original']);
		self::assertFalse($photo['missing']);
		self::assertNull($photo['displayed']);
		self::assertNull($photo['width']);
		self::assertError(404, 'not_found', $alice->get("/photos/$id/original"));
		self::assertError(404, 'not_found', $alice->get("/photos/$id/displayed"));

		$original = Pictures::jpeg(80, 60);
		$sent = $alice->upload('PUT', "/photos/$id/original", $original, 'image/jpeg');
		self::assertSame(200, $sent->status, $sent->body);
		$photo = $sent->json();
		self::assertTrue($photo['has_original']);
		self::assertFalse($photo['has_mask']);
		self::assertSame('original', $photo['displayed']);
		self::assertSame([80, 60], [$photo['width'], $photo['height']]);
		self::assertSame(1, $photo['version']);
		self::assertSame($photo, $alice->get("/photos/$id")->json());

		// The original is served as it was sent, metadata and all.
		$served = $alice->get("/photos/$id/original");
		self::assertSame(200, $served->status);
		self::assertSame('image/jpeg', $served->contentType());
		self::assertSame($original, $served->body);
		self::assertSame($original, $alice->get("/photos/$id/displayed")->body);
		self::assertError(404, 'not_found', $alice->get("/photos/$id/mask"));
		self::assertError(404, 'not_found', $alice->get("/photos/$id/cutout"));
	}

	public function testTheOriginalIsNeverChanged(): void {
		$alice = self::as('alice');
		$original = Pictures::png(40, 30);
		$id = self::photo(self::item(), 'alice', $original);
		$before = $alice->get("/photos/$id")->json();

		// The same again, as after a connection that broke: accepted.
		$again = $alice->upload('PUT', "/photos/$id/original", $original, 'image/png');
		self::assertSame(200, $again->status, $again->body);
		self::assertSame($before, $again->json());
		// Another one: refused.
		self::assertError(409, 'original_exists', $alice->upload('PUT', "/photos/$id/original", Pictures::png(41, 30), 'image/png'));
		self::assertSame($original, $alice->get("/photos/$id/original")->body);
	}

	public function testWhatIsNotAnImageIsRefused(): void {
		$alice = self::as('alice');
		$id = self::make('/photos', ['item' => self::item()]);

		self::assertError(415, 'unsupported_image', $alice->upload('PUT', "/photos/$id/original", 'not an image', 'image/jpeg'));
		self::assertError(415, 'unsupported_image', $alice->upload('PUT', "/photos/$id/original", '', 'image/jpeg'));
		self::assertError(415, 'unsupported_image', $alice->upload('PUT', "/photos/$id/original", 'GIF89a' . str_repeat("\0", 64), 'image/gif'));
		self::assertError(422, 'invalid_image', $alice->upload('PUT', "/photos/$id/original", substr(Pictures::png(40, 30), 0, 60), 'image/png'));
		self::assertError(404, 'not_found', $alice->upload('PUT', '/photos/' . self::uuid() . '/original', Pictures::png(4, 4), 'image/png'));
		self::assertFalse($alice->get("/photos/$id")->json()['has_original']);
		self::assertError(409, 'no_original', $alice->upload('PUT', "/photos/$id/mask", Pictures::mask(4, 4, [0, 0, 1, 1]), 'image/png'));
	}

	public function testAMaskMakesACutOutAndANewMaskANewOne(): void {
		$alice = self::as('alice');
		$item = self::item();
		$id = self::photo($item, 'alice', Pictures::jpeg(80, 60));
		$version = $alice->get("/photos/$id")->json()['version'];

		$mask = Pictures::mask(80, 60, [20, 15, 59, 44]);
		$masked = $alice->upload('PUT', "/photos/$id/mask", $mask, 'image/png');
		self::assertSame(200, $masked->status, $masked->body);
		self::assertTrue($masked->json()['has_mask']);
		self::assertSame('cutout', $masked->json()['displayed']);
		self::assertSame($version + 1, $masked->json()['version']);
		self::assertSame($mask, $alice->get("/photos/$id/mask")->body);

		// Trimmed to what the mask keeps, the rest transparent.
		$cutout = $alice->get("/photos/$id/cutout");
		self::assertSame(200, $cutout->status);
		self::assertSame([40, 30, 'image/png'], Pictures::describe($cutout->body));
		self::assertSame(0, Pictures::pixel($cutout->body, 20, 15)['alpha']);
		self::assertGreaterThan(150, Pictures::pixel($cutout->body, 20, 15)['blue']);
		self::assertSame($cutout->body, $alice->get("/photos/$id/displayed")->body);
		self::assertSame($masked->json()['version'], $alice->get("/items/$item")->json()['photo']['version']);

		// A new mask: a new cut-out.
		$second = $alice->upload('PUT', "/photos/$id/mask", Pictures::mask(80, 60, [0, 0, 39, 59]), 'image/png');
		self::assertSame($version + 2, $second->json()['version']);
		self::assertNotSame($masked->json()['etag'], $second->json()['etag']);
		$newCutout = $alice->get("/photos/$id/cutout")->body;
		self::assertSame([40, 60, 'image/png'], Pictures::describe($newCutout));
		self::assertNotSame($cutout->body, $newCutout);
		// Where the mask is black inside what is kept, nothing of the
		// original is left, not even its colour.
		$third = $alice->upload('PUT', "/photos/$id/mask", self::maskWithHole(), 'image/png');
		self::assertSame(200, $third->status, $third->body);
		$holed = $alice->get("/photos/$id/cutout")->body;
		self::assertSame([80, 60, 'image/png'], Pictures::describe($holed));
		self::assertSame(['red' => 0, 'green' => 0, 'blue' => 0, 'alpha' => 127], Pictures::pixel($holed, 40, 30));
		self::assertSame(0, Pictures::pixel($holed, 2, 2)['alpha']);

		// Without the mask the photo is shown as it is.
		$bare = $alice->delete("/photos/$id/mask");
		self::assertSame(200, $bare->status, $bare->body);
		self::assertFalse($bare->json()['has_mask']);
		self::assertSame('original', $bare->json()['displayed']);
		self::assertError(404, 'not_found', $alice->get("/photos/$id/cutout"));
		self::assertError(404, 'not_found', $alice->get("/photos/$id/mask"));
		self::assertSame(200, $alice->delete("/photos/$id/mask")->status);
	}

	public function testTheColoursAreCorrectedWithSomethingWhite(): void {
		$alice = self::as('alice');
		$item = self::item();
		$original = Pictures::png(80, 60);
		$id = self::photo($item, 'alice', $original);
		self::assertNull($alice->get("/photos/$id")->json()['white']);
		$version = $alice->get("/photos/$id")->json()['version'];

		// The grey ground of the picture, taken for paper in the shade.
		$sent = $alice->put("/photos/$id/white", ['white' => '#808080']);
		self::assertSame(200, $sent->status, $sent->body);
		self::assertSame(['#808080', 'original', $version + 1], [$sent->json()['white'], $sent->json()['displayed'], $sent->json()['version']]);
		// Said again, nothing changes.
		self::assertSame($sent->json(), $alice->put("/photos/$id/white", ['white' => '#808080'])->json());
		// The original is as it was; what is shown is corrected.
		self::assertSame($original, $alice->get("/photos/$id/original")->body);
		self::assertEqualsWithDelta(128, Pictures::pixel($alice->get("/photos/$id/original?size=128")->body, 70, 5)['red'], 4);
		foreach (['', '?size=128'] as $size) {
			$shown = $alice->get("/photos/$id/displayed$size");
			self::assertSame(200, $shown->status);
			self::assertSame([80, 60], array_slice(Pictures::describe($shown->body), 0, 2));
			self::assertEqualsWithDelta(240, Pictures::pixel($shown->body, 70, 5)['red'], 4);
		}

		// A mask made after it, and a correction changed after the mask.
		$alice->upload('PUT', "/photos/$id/mask", Pictures::mask(80, 60, [0, 0, 79, 59]), 'image/png');
		self::assertSame(240, Pictures::pixel($alice->get("/photos/$id/cutout")->body, 70, 5)['red']);
		self::assertSame('#ffffff', $alice->put("/photos/$id/white", ['white' => '#FFFFFF'])->json()['white']);
		self::assertSame(128, Pictures::pixel($alice->get("/photos/$id/cutout")->body, 70, 5)['red']);
		self::assertSame(200, $alice->put("/photos/$id/white", ['white' => '#808080'])->status);
		$bare = $alice->delete("/photos/$id/white");
		self::assertSame(200, $bare->status, $bare->body);
		self::assertNull($bare->json()['white']);
		self::assertSame(128, Pictures::pixel($alice->get("/photos/$id/cutout")->body, 70, 5)['red']);
		// A `PUT` of the photo leaves the correction alone.
		$alice->put("/photos/$id/white", ['white' => '#808080']);
		self::assertSame('#808080', $alice->put("/photos/$id", ['item' => $item, 'role' => 'detail', 'white' => null])->json()['white']);
	}

	public function testAMaskAndACorrectionAtTheSameTimeMakeTheCutOutOfBoth(): void {
		$alice = self::as('alice');
		$id = self::photo(self::item(), 'alice', Pictures::png(400, 300));
		$masks = [Pictures::mask(400, 300, [0, 0, 399, 299]), Pictures::mask(400, 300, [200, 0, 399, 299])];
		self::assertSame(200, $alice->upload('PUT', "/photos/$id/mask", $masks[0], 'image/png')->status);
		for ($round = 0; $round < 12; $round++) {
			$white = $round % 2 === 0 ? '#808080' : '#f0f0f0';
			$statuses = $alice->together([
				['PUT', "/photos/$id/mask", $masks[($round + 1) % 2], 'image/png'],
				['PUT', "/photos/$id/white", json_encode(['white' => $white], JSON_THROW_ON_ERROR), 'application/json'],
			]);
			// Someone may have to try again, but what is stored fits together.
			self::assertSame([], array_diff($statuses, [200, 423]), implode(', ', $statuses));
			$photo = $alice->get("/photos/$id")->json();
			$width = $alice->get("/photos/$id/mask")->body === $masks[0] ? 400 : 200;
			$cutout = $alice->get("/photos/$id/cutout")->body;
			self::assertSame([$width, 300, 'image/png'], Pictures::describe($cutout), "Round $round: the mask.");
			self::assertSame($photo['white'] === '#808080' ? 240 : 128, Pictures::pixel($cutout, $width - 5, 5)['red'], "Round $round: the colours.");
			$small = $alice->get("/photos/$id/cutout?size=128&v=" . $photo['version'])->body;
			self::assertEqualsWithDelta($photo['white'] === '#808080' ? 240 : 128, Pictures::pixel($small, Pictures::describe($small)[0] - 3, 3)['red'], 4, "Round $round: the thumbnail.");
		}
	}

	public function testWhatCantBeWhiteIsRefused(): void {
		$alice = self::as('alice');
		$item = self::item();
		$id = self::photo($item, 'alice', Pictures::png(80, 60));
		self::assertError(422, 'validation_failed', $alice->put("/photos/$id/white", []));
		self::assertError(422, 'validation_failed', $alice->put("/photos/$id/white", ['white' => 'grey']));
		foreach (['#101010' => 'too_dark', '#fff0c8' => 'too_bright', '#dc7828' => 'coloured'] as $white => $reason) {
			$refused = $alice->put("/photos/$id/white", ['white' => $white]);
			self::assertError(422, 'not_white', $refused);
			self::assertSame($reason, $refused->json()['reason']);
		}
		self::assertError(404, 'not_found', self::as('bob')->put("/photos/$id/white", ['white' => '#c8a478']));
		$empty = self::uuid();
		$alice->put("/photos/$empty", ['item' => $item]);
		self::assertError(409, 'no_original', $alice->put("/photos/$empty/white", ['white' => '#c8a478']));
		self::assertSame(200, $alice->delete("/photos/$empty/white")->status);
	}

	private static function maskWithHole(): string {
		$image = imagecreatetruecolor(80, 60);
		self::assertNotFalse($image);
		imagefilledrectangle($image, 0, 0, 79, 59, 0xFFFFFF);
		imagefilledrectangle($image, 30, 20, 50, 40, 0x000000);
		ob_start();
		imagepng($image);
		return (string)ob_get_clean();
	}

	public function testAFileThatIsLockedIsNotTakenForGone(): void {
		$alice = self::as('alice');
		$item = self::item();
		$id = self::photo($item, 'alice', Pictures::jpeg(80, 60));
		$mask = Pictures::mask(80, 60, [20, 15, 59, 44]);
		$locked = static function (string $file, callable $work) use ($item, $id): void {
			self::server()->whileLocked('alice', $file === 'mask.png' ? self::maskOf('alice', $item, $id) : "Wardrobe/$item/$id.$file", $work);
		};

		$before = $alice->get("/photos/$id")->json();
		$locked('jpg', static function () use ($alice, $id, $mask): void {
			self::assertError(423, 'files_locked', $alice->upload('PUT', "/photos/$id/mask", $mask, 'image/png'));
			self::assertError(423, 'files_locked', $alice->get("/photos/$id/original"));
			self::assertError(423, 'files_locked', $alice->get("/photos/$id/displayed"));
			self::assertError(423, 'files_locked', $alice->get('/export'));
		});
		self::assertSame($before, $alice->get("/photos/$id")->json());

		self::assertSame(200, $alice->upload('PUT', "/photos/$id/mask", $mask, 'image/png')->status);
		$cutout = $alice->get("/photos/$id/cutout")->body;
		$locked('cutout.png', static function () use ($alice, $id): void {
			self::assertError(423, 'files_locked', $alice->get("/photos/$id/cutout"));
		});
		$locked('mask.png', static function () use ($alice, $id): void {
			self::assertError(423, 'files_locked', $alice->get("/photos/$id/mask"));
		});
		self::assertSame($cutout, $alice->get("/photos/$id/cutout")->body);
		self::assertSame(200, $alice->get('/export')->status);
	}

	public function testACutOutThatCanNotBeStoredIsServedAllTheSame(): void {
		$alice = self::as('alice');
		$item = self::item();
		$id = self::photo($item, 'alice', Pictures::png(400, 300));
		self::assertSame(200, $alice->upload('PUT', "/photos/$id/mask", Pictures::mask(400, 300, [0, 0, 399, 299]), 'image/png')->status);
		$before = $alice->get("/photos/$id")->json();
		$mask = self::maskOf('alice', $item, $id);
		self::grant('alice', 'user', 'bob');
		$file = "Wardrobe/$item/$id.cutout.png";
		// Where there is no file to replace, any cut-out needs more room.
		self::assertSame(204, $alice->dav('DELETE', $file)->status);

		self::server()->occ(['user:setting', 'alice', 'files', 'quota', '1 B']);
		try {
			// A mask that can't be stored is refused, and nothing changes.
			self::assertError(507, 'storage_failed', $alice->upload('PUT', "/photos/$id/mask", Pictures::mask(400, 300, [30, 20, 50, 40]), 'image/png'));
			self::assertSame([$before, $mask], [$alice->get("/photos/$id")->json(), self::maskOf('alice', $item, $id)]);
			$sent = $alice->put("/photos/$id/white", ['white' => '#808080']);
			self::assertSame([200, '#808080'], [$sent->status, $sent->json()['white']], $sent->body);
			self::assertSame(404, $alice->dav('GET', $file)->status, 'The cut-out could be stored, so this tests nothing.');
			foreach (['alice', 'bob'] as $user) {
				foreach (['cutout', 'displayed', 'cutout?size=128'] as $which) {
					$shown = self::as($user)->get("/photos/$id/$which");
					self::assertSame(200, $shown->status, "$user, $which: $shown->body");
					[$width] = Pictures::describe($shown->body);
					self::assertSame($which === 'cutout?size=128' ? 128 : 400, $width);
					self::assertEqualsWithDelta(240, Pictures::pixel($shown->body, $width - 5, 5)['red'], 4);
				}
			}
		} finally {
			self::server()->occ(['user:setting', 'alice', 'files', 'quota', 'none']);
		}
		// With room again, it is stored when it is asked for.
		$cutout = $alice->get("/photos/$id/cutout")->body;
		self::assertSame($cutout, $alice->dav('GET', $file)->body);
	}

	public function testACutOutThatIsStillToBeMadeWaitsForWhatItIsMadeFrom(): void {
		$alice = self::as('alice');
		$item = self::item();
		$id = self::photo($item, 'alice', Pictures::png(80, 60));
		$alice->upload('PUT', "/photos/$id/mask", Pictures::mask(80, 60, [0, 0, 79, 59]), 'image/png');
		self::server()->whileLocked('alice', self::maskOf('alice', $item, $id), static function () use ($alice, $id): void {
			// The change is stored; its cut-out can't be made yet.
			self::assertSame('#808080', $alice->put("/photos/$id/white", ['white' => '#808080'])->json()['white']);
			foreach (['cutout', 'displayed', 'cutout?size=128'] as $which) {
				self::assertError(423, 'files_locked', $alice->get("/photos/$id/$which"));
			}
		});
		self::assertSame(240, Pictures::pixel($alice->get("/photos/$id/cutout")->body, 70, 5)['red']);
		// If only its own file is in use, it can be made, and is served.
		self::server()->whileLocked('alice', "Wardrobe/$item/$id.cutout.png", static function () use ($alice, $id): void {
			self::assertSame(200, $alice->delete("/photos/$id/white")->status);
			self::assertSame(128, Pictures::pixel($alice->get("/photos/$id/cutout")->body, 70, 5)['red']);
		});
	}

	public function testAMaskMustFitItsPhoto(): void {
		$alice = self::as('alice');
		$id = self::photo(self::item(), 'alice', Pictures::png(40, 30));

		$wrong = $alice->upload('PUT', "/photos/$id/mask", Pictures::mask(30, 40, [0, 0, 9, 9]), 'image/png');
		self::assertError(422, 'mask_size_mismatch', $wrong);
		self::assertSame([40, 30], [$wrong->json()['width'], $wrong->json()['height']]);
		self::assertError(422, 'mask_empty', $alice->upload('PUT', "/photos/$id/mask", Pictures::mask(40, 30, null), 'image/png'));
		self::assertError(415, 'unsupported_image', $alice->upload('PUT', "/photos/$id/mask", Pictures::jpeg(40, 30), 'image/jpeg'));
		self::assertError(415, 'unsupported_image', $alice->upload('PUT', "/photos/$id/mask", 'no mask', 'image/png'));
		self::assertFalse($alice->get("/photos/$id")->json()['has_mask']);
	}

	public function testAPhotoIsLookedAtTheWayItsMetadataTurnsIt(): void {
		$alice = self::as('alice');
		// Stored lying on its side, to be turned a quarter clockwise.
		$id = self::photo(self::item(), 'alice', Pictures::jpeg(80, 60, 6));

		$photo = $alice->get("/photos/$id")->json();
		self::assertSame([60, 80], [$photo['width'], $photo['height']]);
		$thumbnail = $alice->get("/photos/$id/displayed", ['size' => 128])->body;
		self::assertSame([60, 80], array_slice(Pictures::describe($thumbnail), 0, 2));
		// The red corner of the picture is at the top right now.
		$corner = Pictures::pixel($thumbnail, 57, 2);
		self::assertGreaterThan(150, $corner['red']);
		self::assertLessThan(90, $corner['blue']);
		// The mask is drawn on what is seen.
		self::assertError(422, 'mask_size_mismatch', $alice->upload('PUT', "/photos/$id/mask", Pictures::mask(80, 60, [0, 0, 9, 9]), 'image/png'));
		self::assertSame(200, $alice->upload('PUT', "/photos/$id/mask", Pictures::mask(60, 80, [0, 0, 29, 79]), 'image/png')->status);
		self::assertSame([30, 80, 'image/png'], Pictures::describe($alice->get("/photos/$id/cutout")->body));
	}

	public function testDerivedFilesCarryNoMetadata(): void {
		$alice = self::as('alice');
		$original = Pictures::jpeg(400, 300);
		self::assertTrue(Pictures::hasMetadata($original));
		$id = self::photo(self::item(), 'alice', $original);
		self::assertSame(200, $alice->upload('PUT', "/photos/$id/mask", Pictures::mask(400, 300, [10, 10, 389, 289]), 'image/png')->status);

		// The original keeps what it came with.
		self::assertTrue(Pictures::hasMetadata($alice->get("/photos/$id/original")->body));
		// Nothing made from it does.
		$derived = ['cutout' => $alice->get("/photos/$id/cutout")->body];
		foreach (['original', 'cutout', 'displayed', 'mask'] as $file) {
			foreach ([128, 256] as $size) {
				$derived["$file at $size"] = $alice->get("/photos/$id/$file", ['size' => $size])->body;
			}
		}
		foreach ($derived as $what => $data) {
			Pictures::describe($data);
			self::assertFalse(Pictures::hasMetadata($data), $what);
		}
	}

	public function testAnImageElementCanLoadAFileAndNothingElse(): void {
		$alice = self::as('alice');
		$item = self::item();
		$photo = self::photo($item);
		$wardrobe = self::wardrobeId('alice');
		// What a browser sends for an image: no header that says "API".
		$bare = ['OCS-APIRequest' => ''];
		foreach (['original', 'displayed'] as $file) {
			$response = $alice->get("/photos/$photo/$file", ['size' => 128], $bare);
			self::assertSame(200, $response->status);
			self::assertStringStartsWith('image/', (string)$response->contentType());
		}
		// The record, and every write, still need it.
		self::assertSame(412, $alice->get("/photos/$photo", [], $bare)->status);
		self::assertSame(412, $alice->delete("/photos/$photo/mask", $bare)->status);
		// And the wall is where it was.
		$bob = self::as('bob');
		$real = $bob->get("/photos/$photo/displayed", ['wardrobe' => $wardrobe], $bare);
		$imagined = $bob->get('/photos/' . self::uuid() . '/displayed', ['wardrobe' => $wardrobe], $bare);
		self::assertSame([404, $imagined->body], [$real->status, $real->body]);
		self::assertSame(401, self::anonymous()->get("/photos/$photo/displayed", [], $bare)->status);
	}

	public function testThumbnailsHaveFixedSizesAndAreCacheable(): void {
		$alice = self::as('alice');
		$id = self::photo(self::item(), 'alice', Pictures::jpeg(400, 300));
		$version = $alice->get("/photos/$id")->json()['version'];

		$small = $alice->get("/photos/$id/displayed", ['size' => 128]);
		self::assertSame(200, $small->status);
		self::assertSame([128, 96], array_slice(Pictures::describe($small->body), 0, 2));
		self::assertSame([256, 192], array_slice(Pictures::describe($alice->get("/photos/$id/original", ['size' => 256])->body), 0, 2));
		// Never larger than the photo.
		self::assertSame([400, 300], array_slice(Pictures::describe($alice->get("/photos/$id/displayed", ['size' => 1024])->body), 0, 2));
		self::assertError(400, 'bad_request', $alice->get("/photos/$id/displayed", ['size' => 100]));
		self::assertError(400, 'bad_request', $alice->get("/photos/$id/displayed", ['size' => 'big']));
		// The second time it comes from the cache, and is the same.
		self::assertSame($small->body, $alice->get("/photos/$id/displayed", ['size' => 128])->body);

		// Privately cacheable: checked again by ETag, or kept for ever
		// when the address carries the version.
		self::assertSame('private, no-cache', $small->header('Cache-Control'));
		$etag = (string)$small->header('ETag');
		self::assertNotSame('', $etag);
		$unchanged = $alice->get("/photos/$id/displayed", ['size' => 128], ['If-None-Match' => $etag]);
		self::assertSame(304, $unchanged->status);
		self::assertSame('', $unchanged->body);
		$versioned = $alice->get("/photos/$id/displayed", ['size' => 128, 'v' => $version]);
		self::assertSame('private, max-age=31536000, immutable', $versioned->header('Cache-Control'));

		// A mask changes what is displayed, and with it the ETag.
		self::assertSame(200, $alice->upload('PUT', "/photos/$id/mask", Pictures::mask(400, 300, [0, 0, 199, 299]), 'image/png')->status);
		$changed = $alice->get("/photos/$id/displayed", ['size' => 128], ['If-None-Match' => $etag]);
		self::assertSame(200, $changed->status);
		self::assertSame([85, 128], array_slice(Pictures::describe($changed->body), 0, 2));
	}

	public function testTheFilesAreInTheOwnersFilesAndAFileDeletedThereMakesThePhotoMissing(): void {
		$alice = self::as('alice');
		$item = self::item();
		$original = Pictures::jpeg(80, 60);
		$id = self::photo($item, 'alice', $original);
		self::assertSame(200, $alice->upload('PUT', "/photos/$id/mask", Pictures::mask(80, 60, [0, 0, 39, 59]), 'image/png')->status);

		// Ordinary files, one folder per item.
		$inFiles = $alice->dav('GET', "Wardrobe/$item/$id.jpg");
		self::assertSame(200, $inFiles->status);
		self::assertSame($original, $inFiles->body);
		self::assertSame(200, $alice->dav('GET', self::maskOf('alice', $item, $id))->status);
		self::assertSame(200, $alice->dav('GET', "Wardrobe/$item/$id.cutout.png")->status);

		// Renamed and moved, the photo is what it was.
		self::assertSame(201, $alice->dav('MOVE', "Wardrobe/$item/$id.jpg", ['Destination' => "Wardrobe/renamed-$id.jpg"])->status);
		self::assertFalse($alice->get("/photos/$id")->json()['missing']);
		self::assertSame($original, $alice->get("/photos/$id/original")->body);

		// Deleted outside the app, it is missing, which is no error.
		self::assertSame(204, $alice->dav('DELETE', "Wardrobe/renamed-$id.jpg")->status);
		$photo = $alice->get("/photos/$id");
		self::assertSame(200, $photo->status);
		self::assertTrue($photo->json()['missing']);
		self::assertTrue($photo->json()['has_original']);
		self::assertNull($photo->json()['displayed']);
		self::assertTrue(self::all($alice, '/photos', ['item' => $item])[0]['missing']);
		self::assertTrue(self::all($alice, '/photos')[0]['missing']);
		foreach (['original', 'mask', 'cutout', 'displayed'] as $file) {
			self::assertError(404, 'not_found', $alice->get("/photos/$id/$file"));
			self::assertError(404, 'not_found', $alice->get("/photos/$id/$file", ['size' => 128]));
		}
		self::assertError(409, 'no_original', $alice->upload('PUT', "/photos/$id/mask", Pictures::mask(80, 60, [0, 0, 9, 9]), 'image/png'));
		self::assertSame(200, $alice->get("/items/$item")->status);

		// The original sent again brings it back.
		$back = $alice->upload('PUT', "/photos/$id/original", $original, 'image/jpeg');
		self::assertSame(200, $back->status, $back->body);
		self::assertFalse($back->json()['missing']);
		self::assertSame($original, $alice->get("/photos/$id/original")->body);
	}

	public function testAMaskDeletedInTheFilesIsNoMask(): void {
		$alice = self::as('alice');
		$item = self::item();
		$id = self::photo($item);
		self::assertSame(200, $alice->upload('PUT', "/photos/$id/mask", Pictures::mask(40, 30, [0, 0, 19, 29]), 'image/png')->status);

		// The cut-out alone is made again.
		self::assertSame(204, $alice->dav('DELETE', "Wardrobe/$item/$id.cutout.png")->status);
		self::assertSame([20, 30, 'image/png'], Pictures::describe($alice->get("/photos/$id/cutout")->body));

		self::assertSame(204, $alice->dav('DELETE', self::maskOf('alice', $item, $id))->status);
		$photo = $alice->get("/photos/$id")->json();
		self::assertFalse($photo['has_mask']);
		self::assertFalse($photo['missing']);
		self::assertSame('original', $photo['displayed']);
	}

	public function testAGranteeIsServedTheOwnersPhotosAndWithThePermissionAddsSome(): void {
		$alice = self::as('alice');
		$bob = self::as('bob');
		$item = self::item();
		$original = Pictures::png(40, 30);
		$id = self::photo($item, 'alice', $original);
		self::assertError(404, 'not_found', $bob->get("/photos/$id/original"));

		// No file is shared: the grant alone opens the photo.
		$grant = self::grant('alice', 'user', 'bob', 'view');
		self::assertSame($original, $bob->get("/photos/$id/original")->body);
		self::assertSame(200, $bob->get("/photos/$id/displayed", ['size' => 128])->status);
		self::assertSame(404, $bob->dav('GET', "Wardrobe/$item/$id.png")->status);
		self::assertSame($id, $bob->get("/items/$item")->json()['photo']['id']);

		// Viewing is not editing.
		self::assertError(403, 'forbidden', $bob->put('/photos/' . self::uuid(), ['item' => $item]));
		self::assertError(403, 'forbidden', $bob->upload('PUT', "/photos/$id/mask", Pictures::mask(40, 30, [0, 0, 9, 9]), 'image/png'));
		self::assertError(403, 'forbidden', $bob->delete("/photos/$id/mask"));
		self::assertError(403, 'forbidden', $bob->put("/photos/$id/white", ['white' => '#c8a478']));
		self::assertError(403, 'forbidden', $bob->delete("/photos/$id/white"));
		self::assertError(403, 'forbidden', $bob->delete("/photos/$id"));
		$unsent = self::make('/photos', ['item' => $item]);
		self::assertError(403, 'forbidden', $bob->upload('PUT', "/photos/$unsent/original", $original, 'image/png'));

		self::assertSame(204, $alice->delete("/grants/$grant")->status);
		self::assertError(404, 'not_found', $bob->get("/photos/$id/original"));
		self::grant('alice', 'user', 'bob', 'edit');
		$added = self::photo($item, 'bob', Pictures::png(20, 20));
		self::assertSame(self::wardrobeId('alice'), $bob->get("/photos/$added")->json()['wardrobe']);
		// It is the owner's file, in the owner's files.
		self::assertSame(200, $alice->dav('GET', "Wardrobe/$item/$added.png")->status);
		self::assertSame(404, $bob->dav('GET', "Wardrobe/$item/$added.png")->status);
		self::assertSame(200, $bob->upload('PUT', "/photos/$id/mask", Pictures::mask(40, 30, [0, 0, 9, 9]), 'image/png')->status);
		self::assertSame('#c8a478', $bob->put("/photos/$id/white", ['white' => '#c8a478'])->json()['white']);
	}

	public function testPhotosHaveAnOrderAndTheFirstMainOneStandsForTheItem(): void {
		$alice = self::as('alice');
		$item = self::item();
		self::assertNull($alice->get("/items/$item")->json()['photo']);

		$label = self::make('/photos', ['item' => $item, 'role' => 'label']);
		$alice->upload('PUT', "/photos/$label/original", Pictures::png(8, 8), 'image/png');
		$unsent = self::make('/photos', ['item' => $item]);
		self::assertNull($alice->get("/items/$item")->json()['photo']);
		$first = self::photo($item);
		$second = self::photo($item);
		self::assertSame([0, 1, 2, 3], array_column(self::all($alice, '/photos', ['item' => $item]), 'position'));
		$shown = $alice->get("/items/$item", ['wardrobe' => self::wardrobeId('alice')])->json();
		self::assertSame($first, $shown['photo']['id']);
		self::assertSame($first, self::all($alice, '/items')[0]['photo']['id'] ?? null);

		// Reordered, the other one stands for the item.
		$etag = $alice->get("/items/$item")->json()['etag'];
		self::assertSame(200, $alice->put("/photos/$second", ['item' => $item, 'position' => 0])->status);
		self::assertSame(200, $alice->put("/photos/$first", ['item' => $item, 'position' => 3])->status);
		self::assertSame([$label, $second, $unsent, $first], self::ids(self::all($alice, '/photos', ['item' => $item])));
		$after = $alice->get("/items/$item")->json();
		self::assertSame($second, $after['photo']['id']);
		self::assertNotSame($etag, $after['etag']);

		foreach ([
			'item' => [[], ['item' => self::uuid()], ['item' => self::item()]],
			'role' => [['item' => $item, 'role' => 'selfie']],
			'position' => [['item' => $item, 'position' => -1]],
			'condition' => [['item' => $item, 'condition' => self::uuid()], ['item' => $item, 'condition' => self::make('/conditions', ['item' => self::item(), 'kind' => 'damaged'])]],
		] as $member => $bodies) {
			foreach ($bodies as $body) {
				$response = $alice->put("/photos/$first", $body);
				self::assertError(422, 'validation_failed', $response);
				self::assertSame([$member], array_keys($response->json()['fields']), $response->body);
			}
		}
	}

	public function testAPhotoOfDamageBelongsToACondition(): void {
		$alice = self::as('alice');
		$item = self::item();
		$condition = self::make('/conditions', ['item' => $item, 'kind' => 'damaged']);
		$photo = self::make('/photos', ['item' => $item, 'role' => 'damage', 'condition' => $condition]);
		self::assertSame($condition, $alice->get("/photos/$photo")->json()['condition']);

		self::assertSame(204, $alice->delete("/conditions/$condition")->status);

		// The photo stays, as a photo of the item.
		self::assertNull($alice->get("/photos/$photo")->json()['condition']);
	}

	public function testDeletingAPhotoOrItsItemDeletesTheFiles(): void {
		$alice = self::as('alice');
		$item = self::item();
		$first = self::photo($item);
		$second = self::photo($item);
		self::assertSame(200, $alice->upload('PUT', "/photos/$second/mask", Pictures::mask(40, 30, [0, 0, 9, 9]), 'image/png')->status);
		self::assertSame(200, $alice->dav('GET', "Wardrobe/$item/$first.png")->status);

		self::assertSame(204, $alice->delete("/photos/$first")->status);
		self::assertSame(404, $alice->dav('GET', "Wardrobe/$item/$first.png")->status);
		self::assertError(404, 'not_found', $alice->get("/photos/$first/original"));
		self::assertSame($second, $alice->get("/items/$item")->json()['photo']['id']);

		self::assertSame(204, $alice->delete("/items/$item")->status);
		self::assertError(404, 'not_found', $alice->get("/photos/$second"));
		self::assertError(404, 'not_found', $alice->get("/photos/$second/cutout"));
		self::assertSame([], self::filesIn('alice', "Wardrobe/$item"));
		self::assertSame([], self::all($alice, '/photos'));
	}

	/** @return iterable<string, array{string}> */
	public static function waysToGo(): iterable {
		foreach (['mask', 'photo', 'photo after another folder was chosen', 'item', 'move', 'wardrobe'] as $way) {
			yield $way => [$way];
		}
	}

	#[DataProvider('waysToGo')]
	public function testACutOutThatIsOutOfDateGoesWithItsPhoto(string $way): void {
		$alice = self::as('alice');
		$item = self::item();
		$id = self::photo($item, 'alice', Pictures::png(80, 60));
		$alice->upload('PUT', "/photos/$id/mask", Pictures::mask(80, 60, [0, 0, 39, 59]), 'image/png');
		$mask = self::maskOf('alice', $item, $id);
		// The correction is stored, its cut-out can't be made: the file is
		// still that of the old one, and the photo doesn't know it.
		self::server()->whileLocked('alice', $mask, static function () use ($alice, $id): void {
			self::assertSame(200, $alice->put("/photos/$id/white", ['white' => '#808080'])->status);
		});
		$files = static fn (): array => array_values(array_filter(self::filesIn('alice', "Wardrobe/$item"), static fn (string $name): bool => str_starts_with($name, $id)));
		self::assertEqualsCanonicalizing(["$id.png", basename($mask), "$id.cutout.png"], $files());

		try {
			switch ($way) {
				case 'mask':
					self::assertSame(200, $alice->delete("/photos/$id/mask")->status);
					break;
				case 'photo after another folder was chosen':
					self::assertSame(200, $alice->put('/settings', ['photo_folder' => 'Elsewhere'])->status);
					// no break
				case 'photo':
					self::assertSame(204, $alice->delete("/photos/$id")->status);
					break;
				case 'item':
					self::assertSame(204, $alice->delete("/items/$item")->status);
					break;
				case 'move':
					self::grant('bob', 'user', 'alice', 'edit');
					$category = self::make('/categories', ['name' => 'Outdoor'], 'bob');
					$moved = $alice->post("/items/$item/move", ['wardrobe' => self::wardrobeId('bob'), 'category' => $category]);
					self::assertSame(200, $moved->status, $moved->body);
					self::assertSame([40, 60, 'image/png'], Pictures::describe(self::as('bob')->get("/photos/$id/cutout")->body));
					break;
				default:
					self::assertSame(204, $alice->delete('/wardrobe')->status);
			}
		} finally {
			$alice->put('/settings', ['photo_folder' => 'Wardrobe']);
		}
		self::assertSame($way === 'mask' ? ["$id.png"] : [], $files());
	}

	public function testAMaskSavedWhileAnotherIsRemovedStays(): void {
		$alice = self::as('alice');
		$item = self::item();
		$id = self::photo($item, 'alice', Pictures::png(40, 30));
		$masks = [Pictures::mask(40, 30, [0, 0, 39, 29]), Pictures::mask(40, 30, [20, 0, 39, 29])];
		for ($round = 0; $round < 24; $round++) {
			self::assertSame(200, $alice->upload('PUT', "/photos/$id/mask", $masks[0], 'image/png')->status);
			$version = $alice->get("/photos/$id")->json()['version'];
			$requests = [
				['DELETE', "/photos/$id/mask", '', 'application/json'],
				['PUT', "/photos/$id/mask", $masks[1], 'image/png'],
			];
			$statuses = $alice->together($requests, [0, ($round % 12) * 5]);
			self::assertSame([], array_diff($statuses, [200, 423]), implode(', ', $statuses));

			// Each of them is one change. One more would be the app finding
			// that the file of a mask it has stored isn't there.
			$photo = $alice->get("/photos/$id")->json();
			$done = count(array_keys($statuses, 200, true));
			self::assertSame($version + $done, $photo['version'], "Round $round.");
			$names = array_values(array_filter(self::filesIn('alice', "Wardrobe/$item"), static fn (string $name): bool => str_ends_with($name, '.mask.png')));
			self::assertCount($photo['has_mask'] ? 1 : 0, $names, "Round $round: the files of masks.");
			if ($photo['has_mask'] && $done === 2) {
				self::assertSame($masks[1], $alice->get("/photos/$id/mask")->body, "Round $round: the mask.");
				self::assertSame([20, 30, 'image/png'], Pictures::describe($alice->get("/photos/$id/cutout")->body), "Round $round: the cut-out.");
			}
		}
	}

	public function testTheFolderOfThePhotosCanBeChosen(): void {
		$alice = self::as('alice');
		self::assertSame(['photo_folder' => 'Wardrobe'], $alice->get('/settings')->json());

		$set = $alice->put('/settings', ['photo_folder' => '/Pictures/Clothes/']);
		self::assertSame(200, $set->status, $set->body);
		self::assertSame(['photo_folder' => 'Pictures/Clothes'], $alice->get('/settings')->json());
		$item = self::item();
		$id = self::photo($item);
		self::assertSame(200, $alice->dav('GET', "Pictures/Clothes/$item/$id.png")->status);
		// Another user's choice is their own.
		self::assertSame(['photo_folder' => 'Wardrobe'], self::as('bob')->get('/settings')->json());

		foreach (['../elsewhere', 'a/../../b', 'a//b', 'a\\b', '.', '', 7, str_repeat('a', 256)] as $folder) {
			$response = $alice->put('/settings', ['photo_folder' => $folder]);
			self::assertError(422, 'validation_failed', $response);
		}
		self::assertSame(200, $alice->put('/settings', ['photo_folder' => 'Wardrobe'])->status);
	}
}

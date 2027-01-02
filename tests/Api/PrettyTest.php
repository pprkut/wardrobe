<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: Copyright 2026  Heinz Wiesinger, Amsterdam, The Netherlands
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Wardrobe\Tests\Api;

use OCA\Wardrobe\Tests\Support\ApiTestCase;
use OCA\Wardrobe\Tests\Support\Pictures;
use OCA\Wardrobe\Tests\Support\Prettifier;

/**
 * The prettifier (docs/spec.md §7), against the fake provider: the
 * administrator's settings, attempts, limits, failures, stale images,
 * who may see what, and that the key shows nowhere.
 */
final class PrettyTest extends ApiTestCase {
	#[\Override]
	protected function setUp(): void {
		parent::setUp();
		Prettifier::setUp();
	}

	#[\Override]
	protected function tearDown(): void {
		Prettifier::switchOff();
		parent::tearDown();
	}

	/**
	 * A photo with a cut-out.
	 */
	private static function masked(string $user = 'alice'): string {
		$id = self::photo(self::item([], $user), $user);
		$mask = self::as($user)->upload('PUT', "/photos/$id/mask", Pictures::mask(40, 30, [5, 5, 30, 20]), 'image/png');
		self::assertSame(200, $mask->status, $mask->body);
		return $id;
	}

	/**
	 * Asks for an attempt and returns its id.
	 */
	private static function ask(string $photo, ?string $hint = null, string $user = 'alice'): string {
		$id = self::uuid();
		$response = self::as($user)->put("/pretty-attempts/$id", ['photo' => $photo, 'hint' => $hint]);
		self::assertSame(201, $response->status, $response->body);
		self::assertSame('pending', $response->json()['status']);
		return $id;
	}

	/**
	 * An attempt that is done.
	 */
	private static function done(string $photo, string $user = 'alice'): string {
		$id = self::ask($photo, null, $user);
		Prettifier::work();
		self::assertSame('done', self::as($user)->get("/pretty-attempts/$id")->json()['status']);
		return $id;
	}

	public function testItIsOffUntilAnAdministratorSetsItUp(): void {
		Prettifier::switchOff();
		$alice = self::as('alice');
		$photo = self::masked();

		self::assertSame(['available' => false, 'attempts_left' => 20], $alice->get('/capabilities')->json()['prettifier']);
		self::assertSame(['available' => false, 'monthly_limit' => 20, 'used' => 0, 'left' => 20], $alice->get('/prettifier')->json());
		self::assertError(409, 'prettifier_not_configured', $alice->put('/pretty-attempts/' . self::uuid(), ['photo' => $photo]));

		// The settings are the administrators'.
		self::assertError(403, 'forbidden', $alice->get('/admin/prettifier'));
		self::assertError(403, 'forbidden', $alice->put('/admin/prettifier', ['provider' => 'fake']));
		self::assertError(401, 'unauthorised', self::anonymous()->get('/admin/prettifier'));
		self::assertFalse($alice->get('/prettifier')->json()['available']);

		$admin = Prettifier::admin();
		$settings = $admin->get('/admin/prettifier')->json();
		self::assertNull($settings['provider']);
		self::assertFalse($settings['available']);
		self::assertSame(['gemini', 'fake'], array_column($settings['providers'], 'id'));
		self::assertSame([true, false], array_column($settings['providers'], 'needs_key'));

		// A provider that needs a key is of no use without one.
		$key = 'invented-' . bin2hex(random_bytes(8));
		$chosen = $admin->put('/admin/prettifier', ['provider' => 'gemini']);
		self::assertSame(['gemini', false, false], [$chosen->json()['provider'], $chosen->json()['has_key'], $chosen->json()['available']]);
		$keyed = $admin->put('/admin/prettifier', ['key' => $key, 'model' => 'some-model-2']);
		self::assertSame(['gemini', 'some-model-2', true, true], [$keyed->json()['provider'], $keyed->json()['model'], $keyed->json()['has_key'], $keyed->json()['available']]);
		self::assertStringNotContainsString($key, $keyed->body);
		self::assertTrue($alice->get('/prettifier')->json()['available']);
		// What is left out stays; an empty key removes it.
		self::assertTrue($admin->put('/admin/prettifier', ['monthly_limit' => 7])->json()['has_key']);
		self::assertSame(7, $alice->get('/prettifier')->json()['monthly_limit']);
		$removed = $admin->put('/admin/prettifier', ['key' => '', 'model' => null])->json();
		self::assertSame([null, false, false], [$removed['model'], $removed['has_key'], $removed['available']]);

		$invalid = $admin->put('/admin/prettifier', ['provider' => 'nobody', 'monthly_limit' => -1, 'model' => 'a b', 'key' => "two\nlines"]);
		self::assertError(422, 'validation_failed', $invalid);
		self::assertSame(['provider', 'model', 'key', 'monthly_limit'], array_keys($invalid->json()['fields']));
		// No real provider was asked: there is no attempt.
		self::assertSame(0, $alice->get('/prettifier')->json()['used']);
	}

	public function testAnAttemptBecomesAnImageOfTheCutOut(): void {
		$alice = self::as('alice');
		$photo = self::masked();
		$id = self::uuid();

		$asked = $alice->put("/pretty-attempts/$id", ['photo' => $photo, 'hint' => 'Keep the print exactly.']);
		self::assertSame(201, $asked->status, $asked->body);
		$attempt = $asked->json();
		self::assertSame(
			[$id, self::wardrobeId('alice'), $photo, 'pending', 'Keep the print exactly.', null, false, false, 'alice', null],
			[$attempt['id'], $attempt['wardrobe'], $attempt['photo'], $attempt['status'], $attempt['hint'], $attempt['error'], $attempt['stale'], $attempt['accepted'], $attempt['requested_by'], $attempt['finished_at']],
		);
		self::assertSame($attempt, $alice->get("/pretty-attempts/$id")->json());
		self::assertError(404, 'not_found', $alice->get("/pretty-attempts/$id/image"));
		self::assertError(409, 'attempt_not_done', $alice->post("/pretty-attempts/$id/accept", null));
		// It counts from the moment it is asked for.
		self::assertSame(1, $alice->get('/prettifier')->json()['used']);
		self::assertSame(19, $alice->get('/capabilities')->json()['prettifier']['attempts_left']);

		// Sent again, as after a connection that broke: nothing new.
		$again = $alice->put("/pretty-attempts/$id", ['photo' => $photo, 'hint' => 'Keep the print exactly.']);
		self::assertSame(200, $again->status);
		self::assertSame($attempt, $again->json());
		self::assertSame(1, $alice->get('/prettifier')->json()['used']);

		Prettifier::work();
		$done = $alice->get("/pretty-attempts/$id")->json();
		self::assertSame(['done', null], [$done['status'], $done['error']]);
		self::assertNotNull($done['finished_at']);
		self::assertSame([$done], $alice->get('/pretty-attempts', ['photo' => $photo])->json()['items']);

		$image = $alice->get("/pretty-attempts/$id/image");
		self::assertSame(200, $image->status);
		self::assertSame('image/png', $image->contentType());
		// The fake paints what it was sent on white: it was sent the
		// cut-out, which is smaller than the original, and nothing of
		// what the mask hides.
		$cutout = $alice->get("/photos/$photo/cutout")->body;
		self::assertSame(Pictures::describe($cutout), Pictures::describe($image->body));
		self::assertNotSame(Pictures::describe($alice->get("/photos/$photo/original")->body), Pictures::describe($image->body));
		// What a provider sends is not kept as it came: no metadata.
		self::assertFalse(Pictures::hasMetadata($image->body));
		self::assertStringNotContainsString('made by a fake', $image->body);

		$small = $alice->get("/pretty-attempts/$id/image", ['size' => 128]);
		self::assertSame(200, $small->status);
		self::assertLessThanOrEqual(128, Pictures::describe($small->body)[0]);
		self::assertError(400, 'bad_request', $alice->get("/pretty-attempts/$id/image", ['size' => 77]));

		// Working again changes nothing and asks nobody.
		Prettifier::work();
		self::assertSame($done, $alice->get("/pretty-attempts/$id")->json());
		self::assertSame(1, $alice->get('/prettifier')->json()['used']);
	}

	public function testAnAttemptWaitsWhileTheCutOutIsLocked(): void {
		$alice = self::as('alice');
		$photo = self::masked();
		$item = $alice->get("/photos/$photo")->json()['item'];
		$id = '';
		self::server()->whileLocked('alice', "Wardrobe/$item/$photo.cutout.png", static function () use ($alice, $photo, &$id): void {
			$id = self::ask($photo);
			// More often than an attempt is tried with a provider.
			for ($i = 0; $i < 4; $i++) {
				Prettifier::work();
			}
			self::assertSame('pending', $alice->get("/pretty-attempts/$id")->json()['status']);
		});
		Prettifier::work();
		self::assertSame('done', $alice->get("/pretty-attempts/$id")->json()['status']);
	}

	public function testAnAttemptWaitsForACutOutThatIsStillToBeMade(): void {
		$alice = self::as('alice');
		$photo = self::masked();
		$item = $alice->get("/photos/$photo")->json()['item'];
		$id = '';
		self::server()->whileLocked('alice', self::maskOf('alice', $item, $photo), static function () use ($alice, $photo, &$id): void {
			// The correction is stored, and its cut-out can't be made yet.
			self::assertSame(200, $alice->put("/photos/$photo/white", ['white' => '#808080'])->status);
			$id = self::ask($photo);
			Prettifier::work();
			self::assertSame('pending', $alice->get("/pretty-attempts/$id")->json()['status']);
		});
		Prettifier::work();
		self::assertSame('done', $alice->get("/pretty-attempts/$id")->json()['status']);
	}

	public function testAnAcceptedAttemptIsWhatThePhotoIsShownWith(): void {
		$alice = self::as('alice');
		$photo = self::masked();
		$before = $alice->get("/photos/$photo")->json();
		self::assertSame([false, false, 'cutout'], [$before['has_pretty'], $before['pretty_stale'], $before['displayed']]);
		self::assertError(404, 'not_found', $alice->get("/photos/$photo/pretty"));
		$first = self::done($photo);
		$second = self::done($photo);
		// Attempts alone change nothing about the photo.
		self::assertSame($before, $alice->get("/photos/$photo")->json());

		$accepted = $alice->post("/pretty-attempts/$first/accept", null);
		self::assertSame(200, $accepted->status, $accepted->body);
		$after = $accepted->json();
		self::assertSame([true, false, 'pretty'], [$after['has_pretty'], $after['pretty_stale'], $after['displayed']]);
		self::assertGreaterThan($before['version'], $after['version']);
		self::assertSame('"' . $after['etag'] . '"', $accepted->header('etag'));
		self::assertSame($after, $alice->get("/photos/$photo")->json());
		$image = $alice->get("/pretty-attempts/$first/image")->body;
		self::assertSame($image, $alice->get("/photos/$photo/pretty")->body);
		self::assertSame($image, $alice->get("/photos/$photo/displayed")->body);
		self::assertSame(200, $alice->get("/photos/$photo/displayed", ['size' => 128, 'v' => $after['version']])->status);
		// The cut-out stays what it was: the outfit picture's choice is the client's.
		self::assertSame(200, $alice->get("/photos/$photo/cutout")->status);
		$list = array_column($alice->get('/pretty-attempts', ['photo' => $photo])->json()['items'], 'accepted', 'id');
		self::assertSame([$second => false, $first => true], $list);
		// A client that follows the feed hears of the photo.
		$changes = $alice->get('/changes')->json()['changes'];
		$heard = array_values(array_filter($changes, static fn (array $change): bool => $change['kind'] === 'photo' && $change['id'] === $photo));
		self::assertCount(1, $heard);
		self::assertSame($after, $heard[0]['entity']);

		// The other one instead.
		self::assertSame(200, $alice->post("/pretty-attempts/$second/accept", null)->status);
		$list = array_column($alice->get('/pretty-attempts', ['photo' => $photo])->json()['items'], 'accepted', 'id');
		self::assertSame([$second => true, $first => false], $list);

		// Discarding deletes the attempts, not the photo's image.
		self::assertSame(204, $alice->delete("/pretty-attempts/$first")->status);
		self::assertSame(204, $alice->delete("/pretty-attempts/$second")->status);
		self::assertError(404, 'not_found', $alice->get("/pretty-attempts/$second"));
		self::assertError(404, 'not_found', $alice->get("/pretty-attempts/$second/image"));
		self::assertError(404, 'not_found', $alice->delete("/pretty-attempts/$second"));
		self::assertSame([], $alice->get('/pretty-attempts', ['photo' => $photo])->json()['items']);
		self::assertSame('pretty', $alice->get("/photos/$photo")->json()['displayed']);
		self::assertSame(200, $alice->get("/photos/$photo/pretty")->status);
		// They were made, so they still count.
		self::assertSame(2, $alice->get('/prettifier')->json()['used']);
		// Their ids are not free again.
		self::assertError(422, 'validation_failed', $alice->put("/pretty-attempts/$second", ['photo' => $photo]));

		$removed = $alice->delete("/photos/$photo/pretty");
		self::assertSame(200, $removed->status);
		self::assertSame([false, false, 'cutout'], [$removed->json()['has_pretty'], $removed->json()['pretty_stale'], $removed->json()['displayed']]);
		self::assertError(404, 'not_found', $alice->get("/photos/$photo/pretty"));
		self::assertSame($alice->get("/photos/$photo/cutout")->body, $alice->get("/photos/$photo/displayed")->body);
	}

	public function testANewMaskMarksThePrettyImageAsStale(): void {
		$alice = self::as('alice');
		$photo = self::masked();
		$first = self::done($photo);
		$waiting = self::ask($photo);
		$alice->post("/pretty-attempts/$first/accept", null);

		$masked = $alice->upload('PUT', "/photos/$photo/mask", Pictures::mask(40, 30, [0, 0, 19, 29]), 'image/png');
		self::assertSame(200, $masked->status, $masked->body);
		// The image stays in use, marked.
		self::assertSame([true, true, 'pretty'], [$masked->json()['has_pretty'], $masked->json()['pretty_stale'], $masked->json()['displayed']]);
		self::assertTrue($alice->get("/pretty-attempts/$first")->json()['stale']);
		self::assertTrue($alice->get("/pretty-attempts/$first")->json()['accepted']);

		// What is worked on now is made of the cut-out as it is now.
		Prettifier::work();
		$late = $alice->get("/pretty-attempts/$waiting")->json();
		self::assertSame(['done', false], [$late['status'], $late['stale']]);
		self::assertSame(
			Pictures::describe($alice->get("/photos/$photo/cutout")->body),
			Pictures::describe($alice->get("/pretty-attempts/$waiting/image")->body),
		);

		// The user may decide that the old image is still right.
		$kept = $alice->delete("/photos/$photo/pretty/stale");
		self::assertSame(200, $kept->status);
		self::assertSame([true, false], [$kept->json()['has_pretty'], $kept->json()['pretty_stale']]);
		// Other colours make another cut-out, too; the same ones don't.
		$white = $alice->put("/photos/$photo/white", ['white' => '#c8a478']);
		self::assertSame([200, true], [$white->status, $white->json()['pretty_stale']]);
		$alice->delete("/photos/$photo/pretty/stale");
		self::assertFalse($alice->put("/photos/$photo/white", ['white' => '#c8a478'])->json()['pretty_stale']);
		self::assertSame(['has_mask' => true, 'has_pretty' => true], array_slice($alice->get('/items/' . $white->json()['item'])->json()['photo'], 2));
		// Or take a new one, which is not stale.
		$masked = $alice->upload('PUT', "/photos/$photo/mask", Pictures::mask(40, 30, [5, 5, 30, 20]), 'image/png');
		self::assertTrue($masked->json()['pretty_stale']);
		$fresh = self::done($photo);
		self::assertFalse($alice->post("/pretty-attempts/$fresh/accept", null)->json()['pretty_stale']);
		// An old attempt can still be accepted; the mark says what it is.
		self::assertTrue($alice->post("/pretty-attempts/$waiting/accept", null)->json()['pretty_stale']);

		// Without a mask there is no cut-out, and nothing to ask with.
		$unmasked = $alice->delete("/photos/$photo/mask");
		self::assertSame([true, true, 'pretty'], [$unmasked->json()['has_pretty'], $unmasked->json()['pretty_stale'], $unmasked->json()['displayed']]);
		self::assertError(409, 'no_cutout', $alice->put('/pretty-attempts/' . self::uuid(), ['photo' => $photo]));
		// A photo that never had a pretty image has no mark.
		$other = self::masked();
		$alice->upload('PUT', "/photos/$other/mask", Pictures::mask(40, 30, [0, 0, 19, 29]), 'image/png');
		self::assertFalse($alice->get("/photos/$other")->json()['pretty_stale']);
		self::assertSame(200, $alice->delete("/photos/$other/pretty/stale")->status);
		self::assertSame(200, $alice->delete("/photos/$other/pretty")->status);
	}

	public function testEveryFailureHasItsCodeAndCostsNothing(): void {
		$alice = self::as('alice');
		$photo = self::masked();
		$attempts = [];
		foreach ([
			'fake:refused' => 'provider_refused',
			'fake:key' => 'provider_rejected_key',
			'fake:busy' => 'provider_busy',
			'fake:failed' => 'provider_failed',
			// What is not an image is not kept.
			'fake:garbage' => 'provider_failed',
		] as $hint => $error) {
			$attempts[self::ask($photo, $hint)] = $error;
		}
		self::assertSame(5, $alice->get('/prettifier')->json()['used']);
		Prettifier::work();

		foreach ($attempts as $id => $error) {
			$attempt = $alice->get("/pretty-attempts/$id")->json();
			self::assertSame(['failed', $error], [$attempt['status'], $attempt['error']]);
			self::assertNotNull($attempt['finished_at']);
			self::assertError(404, 'not_found', $alice->get("/pretty-attempts/$id/image"));
			self::assertError(409, 'attempt_not_done', $alice->post("/pretty-attempts/$id/accept", null));
		}
		self::assertSame(0, $alice->get('/prettifier')->json()['used']);
		self::assertFalse($alice->get("/photos/$photo")->json()['has_pretty']);
		// A failed attempt stays to be read until it is discarded.
		self::assertCount(5, $alice->get('/pretty-attempts', ['photo' => $photo])->json()['items']);

		// Switched off after it was asked for.
		$late = self::ask($photo);
		Prettifier::switchOff();
		Prettifier::work();
		self::assertSame('not_configured', $alice->get("/pretty-attempts/$late")->json()['error']);
		Prettifier::setUp();

		// The photo deleted after it was asked for: the attempt is gone
		// with it, and nothing is sent.
		$gone = self::ask($photo);
		self::assertSame(204, $alice->delete("/photos/$photo")->status);
		self::assertError(404, 'not_found', $alice->get("/pretty-attempts/$gone"));
		Prettifier::work();
		self::assertSame(0, $alice->get('/prettifier')->json()['used']);
	}

	public function testARequestIsChecked(): void {
		$alice = self::as('alice');
		$photo = self::masked();
		$plain = self::photo(self::item());

		self::assertError(409, 'no_cutout', $alice->put('/pretty-attempts/' . self::uuid(), ['photo' => $plain]));
		self::assertError(404, 'not_found', $alice->put('/pretty-attempts/' . self::uuid(), ['photo' => self::uuid()]));
		self::assertError(422, 'validation_failed', $alice->put('/pretty-attempts/' . self::uuid(), []));
		self::assertError(422, 'validation_failed', $alice->put('/pretty-attempts/' . self::uuid(), ['photo' => $photo, 'hint' => str_repeat('a', 301)]));
		self::assertError(422, 'validation_failed', $alice->put('/pretty-attempts/' . self::uuid(), ['photo' => $photo, 'hint' => "Two\nlines"]));
		self::assertError(400, 'bad_request', $alice->put('/pretty-attempts/not-an-id', ['photo' => $photo]));
		self::assertError(400, 'bad_request', $alice->get('/pretty-attempts'));
		self::assertError(404, 'not_found', $alice->get('/pretty-attempts', ['photo' => self::uuid()]));
		self::assertSame(0, $alice->get('/prettifier')->json()['used']);

		// An id belongs to one attempt.
		$id = self::ask($photo);
		$other = self::masked();
		self::assertError(422, 'validation_failed', $alice->put("/pretty-attempts/$id", ['photo' => $other]));
	}

	public function testTheLimitIsPerUserAndMonth(): void {
		Prettifier::setUp(['monthly_limit' => 2]);
		$alice = self::as('alice');
		$photo = self::masked();

		$failing = self::ask($photo, 'fake:busy');
		$first = self::ask($photo);
		$over = $alice->put('/pretty-attempts/' . self::uuid(), ['photo' => $photo]);
		self::assertError(429, 'prettifier_limit_reached', $over);
		self::assertSame([2, 2], [$over->json()['limit'], $over->json()['used']]);
		self::assertSame(['available' => true, 'monthly_limit' => 2, 'used' => 2, 'left' => 0], $alice->get('/prettifier')->json());

		// The one that failed gives its place back.
		Prettifier::work();
		self::assertSame('failed', $alice->get("/pretty-attempts/$failing")->json()['status']);
		self::assertSame(1, $alice->get('/prettifier')->json()['left']);
		$second = self::ask($photo);
		self::assertError(429, 'prettifier_limit_reached', $alice->put('/pretty-attempts/' . self::uuid(), ['photo' => $photo]));
		// One that was asked for before is still answered.
		self::assertSame(200, $alice->put("/pretty-attempts/$second", ['photo' => $photo])->status);

		// Discarding gives nothing back: the provider was paid.
		Prettifier::work();
		self::assertSame(204, $alice->delete("/pretty-attempts/$first")->status);
		self::assertSame(204, $alice->delete("/pretty-attempts/$second")->status);
		self::assertSame(0, $alice->get('/prettifier')->json()['left']);
		self::assertSame(0, $alice->get('/capabilities')->json()['prettifier']['attempts_left']);
		// Nor does deleting the photo.
		self::assertSame(204, $alice->delete("/photos/$photo")->status);
		self::assertSame(2, $alice->get('/prettifier')->json()['used']);

		// Someone else has their own.
		self::assertSame(2, self::as('bob')->get('/prettifier')->json()['left']);
		self::ask(self::masked('bob'), null, 'bob');
		self::assertSame(1, self::as('bob')->get('/prettifier')->json()['left']);

		// A limit of nothing switches it off.
		Prettifier::setUp(['monthly_limit' => 0]);
		self::assertFalse(self::as('carol')->get('/prettifier')->json()['available']);
		self::assertError(409, 'prettifier_not_configured', self::as('carol')->put('/pretty-attempts/' . self::uuid(), ['photo' => self::masked('carol')]));
	}

	public function testAttemptsAreForThoseWhoMayChangeThePhoto(): void {
		$alice = self::as('alice');
		$photo = self::masked();
		$own = self::done($photo);
		$grant = self::grant('alice', 'user', 'bob', 'edit');
		self::grant('alice', 'user', 'carol', 'view');
		$bob = self::as('bob');
		$carol = self::as('carol');
		$dave = self::as('dave');

		// Who may edit asks at their own cost, and sees the owner's.
		$theirs = self::ask($photo, null, 'bob');
		self::assertSame('bob', $bob->get("/pretty-attempts/$theirs")->json()['requested_by']);
		self::assertSame(1, $bob->get('/prettifier')->json()['used']);
		self::assertSame(1, $alice->get('/prettifier')->json()['used']);
		self::assertSame([$theirs, $own], array_column($bob->get('/pretty-attempts', ['photo' => $photo])->json()['items'], 'id'));
		self::assertSame([$theirs, $own], array_column($alice->get('/pretty-attempts', ['photo' => $photo])->json()['items'], 'id'));
		self::assertSame(200, $bob->get("/pretty-attempts/$own/image")->status);
		Prettifier::work();
		self::assertSame(200, $bob->post("/pretty-attempts/$theirs/accept", null)->status);
		self::assertTrue($alice->get("/photos/$photo")->json()['has_pretty']);

		// Who may only look sees the pretty image, and no attempts.
		self::assertSame('pretty', $carol->get("/photos/$photo")->json()['displayed']);
		self::assertSame(200, $carol->get("/photos/$photo/pretty")->status);
		self::assertError(403, 'forbidden', $carol->get('/pretty-attempts', ['photo' => $photo]));
		self::assertError(403, 'forbidden', $carol->put('/pretty-attempts/' . self::uuid(), ['photo' => $photo]));
		self::assertError(403, 'forbidden', $carol->delete("/photos/$photo/pretty"));
		self::assertError(403, 'forbidden', $carol->delete("/photos/$photo/pretty/stale"));
		foreach ([$carol, $dave] as $client) {
			self::assertError(404, 'not_found', $client->get("/pretty-attempts/$own"));
			self::assertError(404, 'not_found', $client->get("/pretty-attempts/$own/image"));
			self::assertError(404, 'not_found', $client->post("/pretty-attempts/$own/accept", null));
			self::assertError(404, 'not_found', $client->delete("/pretty-attempts/$own"));
		}
		self::assertSame(0, $carol->get('/prettifier')->json()['used']);
		self::assertSame(200, $alice->get("/pretty-attempts/$own")->status);

		// A grant that ends before the work ends the attempt: nothing
		// is sent for someone who may no longer change the photo.
		$late = self::ask($photo, null, 'bob');
		self::assertSame(204, $alice->delete("/grants/$grant")->status);
		Prettifier::work();
		self::assertError(404, 'not_found', $bob->get("/pretty-attempts/$late"));
		$left = array_column($alice->get('/pretty-attempts', ['photo' => $photo])->json()['items'], null, 'id')[$late];
		self::assertSame(['failed', 'photo_gone'], [$left['status'], $left['error']]);
		self::assertSame(1, $bob->get('/prettifier')->json()['used']);
	}

	public function testTheKeyShowsInNoAnswerAndNoLog(): void {
		$key = 'invented-key-' . bin2hex(random_bytes(12));
		$admin = Prettifier::admin();
		$alice = self::as('alice');
		$photo = self::masked();
		$answers = [];

		$answers[] = $admin->put('/admin/prettifier', ['provider' => 'fake', 'key' => $key])->body;
		$answers[] = $admin->get('/admin/prettifier')->body;
		self::assertTrue($admin->get('/admin/prettifier')->json()['has_key']);

		// A provider, or a library below it, that puts what it was
		// given into its error.
		$hint = 'fake:leak ' . bin2hex(random_bytes(6));
		$leaking = self::ask($photo, $hint);
		$fine = self::ask($photo);
		Prettifier::work();
		$failed = $alice->get("/pretty-attempts/$leaking");
		self::assertSame(['failed', 'provider_failed'], [$failed->json()['status'], $failed->json()['error']]);
		self::assertSame('done', $alice->get("/pretty-attempts/$fine")->json()['status']);

		$answers[] = $failed->body;
		$answers[] = $alice->get('/pretty-attempts', ['photo' => $photo])->body;
		$answers[] = $alice->get('/prettifier')->body;
		$answers[] = $alice->get('/capabilities')->body;
		$answers[] = $alice->get("/photos/$photo")->body;
		$answers[] = $alice->get("/pretty-attempts/$fine/image")->body;
		$answers[] = $alice->get('/changes')->body;
		$answers[] = $alice->get('/export')->body;
		$answers[] = $admin->put('/admin/prettifier', ['monthly_limit' => 30])->body;
		$answers[] = $admin->put('/admin/prettifier', ['key' => "wrong\n"])->body;
		foreach ($answers as $number => $answer) {
			self::assertStringNotContainsString($key, $answer, "answer $number");
		}

		// The failure was logged, with the id and the kind and without
		// what was sent.
		$log = Prettifier::log();
		self::assertStringContainsString($leaking, $log);
		// The app's own line: the server may log others that have the id
		// in the address of the request.
		$lines = array_values(array_filter(
			explode("\n", $log),
			static fn (string $line): bool => str_contains($line, $leaking) && (json_decode($line, true)['app'] ?? null) === 'wardrobe',
		));
		self::assertCount(1, $lines);
		$line = $lines[0];
		self::assertStringContainsString('provider_failed', $line);
		self::assertStringContainsString('RuntimeException', $line);
		self::assertStringNotContainsString($key, $log);
		self::assertStringNotContainsString($hint, $log);

		// What the server lists of its configuration leaves it out too.
		$listed = self::server()->occ(['config:list', 'wardrobe']);
		self::assertStringContainsString('prettifier_provider', $listed);
		self::assertStringNotContainsString($key, $listed);
		// And it is not stored as it was typed.
		$stored = self::server()->occ(['config:app:get', 'wardrobe', 'prettifier_key', '--details', '--output=json']);
		self::assertTrue(json_decode($stored, true)['sensitive'] ?? false, $stored);
	}

	public function testAnItemMovesWithItsPrettyImageAndItsAttempts(): void {
		$alice = self::as('alice');
		$bob = self::as('bob');
		self::grant('bob', 'user', 'alice', 'edit');
		$photo = self::masked();
		$item = $alice->get("/photos/$photo")->json()['item'];
		$used = self::done($photo);
		$spare = self::done($photo);
		$gone = self::done($photo);
		self::assertSame(200, $alice->post("/pretty-attempts/$used/accept", null)->status);
		self::assertSame(204, $alice->delete("/pretty-attempts/$gone")->status);
		$waiting = self::ask($photo);
		$image = $alice->get("/photos/$photo/pretty")->body;

		$category = self::make('/categories', ['name' => 'Coats'], 'bob');
		$moved = $alice->post("/items/$item/move", ['wardrobe' => self::wardrobeId('bob'), 'category' => $category]);
		self::assertSame(200, $moved->status, $moved->body);

		$after = $bob->get("/photos/$photo")->json();
		self::assertSame([true, false, 'pretty'], [$after['has_pretty'], $after['pretty_stale'], $after['displayed']]);
		self::assertSame($image, $bob->get("/photos/$photo/pretty")->body);
		// It is a file of bob's now, and none of alice's.
		self::assertSame(200, $bob->dav('GET', "Wardrobe/$item/$photo.pretty.png")->status);
		self::assertSame(404, $alice->dav('GET', "Wardrobe/$item/$photo.pretty.png")->status);
		// So are the attempts, also the one nobody has worked on yet.
		Prettifier::work();
		$list = $bob->get('/pretty-attempts', ['photo' => $photo])->json()['items'];
		self::assertEqualsCanonicalizing([$used, $spare, $waiting], array_column($list, 'id'));
		self::assertSame(['done'], array_values(array_unique(array_column($list, 'status'))));
		self::assertTrue($bob->get("/pretty-attempts/$used")->json()['accepted']);
		self::assertSame(200, $bob->get("/pretty-attempts/$spare/image")->status);
		// They count for who asked.
		self::assertSame(4, $alice->get('/prettifier')->json()['used']);
		self::assertSame(0, $bob->get('/prettifier')->json()['used']);
	}

	public function testThePrettyImageIsExportedAndTheAttemptsAreNot(): void {
		$alice = self::as('alice');
		$photo = self::masked();
		$accepted = self::done($photo);
		self::done($photo);
		$alice->post("/pretty-attempts/$accepted/accept", null);
		$alice->upload('PUT', "/photos/$photo/mask", Pictures::mask(40, 30, [0, 0, 19, 29]), 'image/png');
		$image = $alice->get("/photos/$photo/pretty")->body;

		$archive = $alice->get('/export');
		self::assertSame(200, $archive->status);
		$file = tempnam(sys_get_temp_dir(), 'wardrobe-test');
		self::assertIsString($file);
		file_put_contents($file, $archive->body);
		$zip = new \ZipArchive();
		self::assertTrue($zip->open($file));
		self::assertSame($image, $zip->getFromName("photos/$photo.pretty.png"));
		$data = json_decode((string)$zip->getFromName('wardrobe.json'), true);
		$zip->close();
		unlink($file);
		$exported = array_column($data['photos'], null, 'id')[$photo];
		self::assertSame("photos/$photo.pretty.png", $exported['files']['pretty']);
		self::assertTrue($exported['pretty_stale']);
		self::assertStringNotContainsString($accepted, json_encode($data, JSON_THROW_ON_ERROR));

		// Into someone else's wardrobe: the image comes along, the
		// attempts and what they cost don't.
		$carol = self::as('carol');
		$imported = $carol->upload('POST', '/import', $archive->body, 'application/zip');
		self::assertSame(200, $imported->status, $imported->body);
		$copy = $carol->get("/photos/$photo")->json();
		self::assertSame([true, true, 'pretty'], [$copy['has_pretty'], $copy['pretty_stale'], $copy['displayed']]);
		self::assertSame($image, $carol->get("/photos/$photo/pretty")->body);
		self::assertSame([], $carol->get('/pretty-attempts', ['photo' => $photo])->json()['items']);
		self::assertSame(0, $carol->get('/prettifier')->json()['used']);
	}
}

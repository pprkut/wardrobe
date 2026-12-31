<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: Copyright 2026  Heinz Wiesinger, Amsterdam, The Netherlands
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Wardrobe\Tests\Api;

use OCA\Wardrobe\Tests\Support\ApiTestCase;
/**
 * Combos and outfits (docs/spec.md §8): members, layers, nesting, the
 * flattened list, and what happens across wardrobes (§9).
 */
use OCA\Wardrobe\Tests\Support\Client;
use OCA\Wardrobe\Tests\Support\Pictures;
use OCA\Wardrobe\Tests\Support\SyncClient;
use OCA\Wardrobe\Tests\Support\Wall;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * The change feed (docs/spec.md §10): replaying it gives what fetching
 * everything gives, a change of what a user may see gives `reset`, and
 * nothing is sent that the user may not see.
 */
final class ChangeFeedTest extends ApiTestCase {
	/**
	 * @param array<string, array<string, mixed>> $expected
	 * @param array<string, array<string, mixed>> $actual
	 */
	private static function assertSameState(array $expected, array $actual, string $message): void {
		ksort($expected);
		ksort($actual);
		self::assertSame(array_keys($expected), array_keys($actual), $message . ' The entities differ.');
		foreach ($expected as $key => $entity) {
			self::assertEquals($entity, $actual[$key], "$message $key differs.");
		}
	}

	/**
	 * Several shorter histories, which can run side by side.
	 *
	 * @return iterable<string, array{int}>
	 */
	public static function histories(): iterable {
		for ($i = 0; $i < 4; $i++) {
			yield 'history ' . ($i + 1) => [$i];
		}
	}

	#[DataProvider('histories')]
	public function testReplayingTheFeedGivesWhatFetchingEverythingGives(int $history): void {
		$seed = (int)(getenv('WARDROBE_FEED_SEED') ?: random_int(1, 1_000_000)) + $history;
		mt_srand($seed);
		$message = 'With WARDROBE_FEED_SEED=' . ($seed - $history) . ", history $history.";
		$actors = ['alice', 'bob', 'frank'];
		$wardrobes = [];
		foreach ($actors as $actor) {
			$wardrobes[$actor] = self::wardrobeId($actor);
		}
		// alice and bob follow the feed from the start; frank only acts.
		$following = ['alice' => new SyncClient(self::as('alice')), 'bob' => new SyncClient(self::as('bob'), 50)];
		foreach ($following as $follower) {
			$follower->sync();
		}
		$grants = [];
		$log = [];
		$pick = static fn (array $from): mixed => $from === [] ? null : $from[mt_rand(0, count($from) - 1)];
		$some = static function (array $from, int $max) use ($pick): array {
			$chosen = [];
			for ($i = mt_rand(0, $max); $i > 0 && $from !== []; $i--) {
				$one = $pick($from);
				$chosen[$one['wardrobe'] . $one['id']] = $one;
			}
			return array_values($chosen);
		};

		for ($step = 0; $step < 80; $step++) {
			$actor = (string)$pick(['alice', 'alice', 'bob', 'bob', 'frank']);
			$client = self::as($actor);
			// Something the actor can see, of any wardrobe, or of a wardrobe they may write to.
			$seen = static fn (string $path, array $query = []): array => $client->get($path, $query + ['limit' => 500])->json()['items'];
			$target = (string)$pick([$actor, $actor, 'alice']);
			$in = ['wardrobe' => $wardrobes[$target]];
			$op = mt_rand(0, 99);
			// In every history something is shared, and frank's things
			// are lent and taken back: that leaves gaps in combos.
			$planned = [10 => ['alice', 'bob', 'edit'], 15 => ['bob', 'alice', 'view'], 20 => ['frank', 'alice', 'edit'], 55 => ['frank', 'alice', null]][$step] ?? null;
			if ($planned !== null) {
				$op = 99;
			}
			$response = null;
			$name = '';
			if ($op < 14) {
				$name = 'put item';
				$category = $pick($client->get('/categories', $in)->json()['items']);
				$existing = $pick($seen('/items', ['state' => 'all']));
				$id = $existing !== null && mt_rand(0, 2) === 0 ? $existing['id'] : self::uuid();
				$response = $client->put("/items/$id", $in + [
					'category' => $category['id'] ?? self::uuid(),
					'name' => 'Item ' . mt_rand(0, 9),
					'state' => $pick(['active', 'active', 'wearing', 'stored', 'retired', 'wanted']),
					'tags' => mt_rand(0, 1) === 1 ? ['t' . mt_rand(0, 3)] : [],
					'purchase' => mt_rand(0, 1) === 1 ? ['price' => mt_rand(100, 9000), 'currency' => 'EUR'] : null,
				]);
			} elseif ($op < 20) {
				$name = 'delete item';
				$item = $pick($seen('/items', ['state' => 'all']));
				$response = $item === null ? null : $client->delete('/items/' . $item['id'] . '?wardrobe=' . $item['wardrobe']);
			} elseif ($op < 27) {
				$name = 'put condition';
				$item = $pick($seen('/items', ['state' => 'all']));
				$response = $item === null ? null : $client->put('/conditions/' . self::uuid(), [
					'wardrobe' => $item['wardrobe'], 'item' => $item['id'], 'kind' => 'damaged',
					'resolved_at' => mt_rand(0, 1) === 1 ? gmdate('Y-m-d') : null,
				]);
			} elseif ($op < 30) {
				$name = 'delete condition';
				$condition = $pick($seen('/conditions'));
				$response = $condition === null ? null : $client->delete('/conditions/' . $condition['id'] . '?wardrobe=' . $condition['wardrobe']);
			} elseif ($op < 38) {
				[$path, $body] = $pick([
					['/layers', ['name' => 'Layer ' . mt_rand(0, 9)]],
					['/care-kinds', ['name' => 'Kind ' . mt_rand(0, 9), 'resets_wear_counter' => mt_rand(0, 1) === 1]],
					['/storage-places', ['name' => 'Place ' . mt_rand(0, 9)]],
					['/categories', ['name' => 'Category ' . mt_rand(0, 9), 'wears_before_care' => mt_rand(1, 3)]],
				]);
				if (mt_rand(0, 3) === 0) {
					// A packing list holds things of its own wardrobe.
					$members = [];
					foreach ($some($client->get('/items', $in + ['state' => 'all'])->json()['items'], 3) as $item) {
						$members[] = ['type' => 'item', 'item' => $item['id'], 'packed' => mt_rand(0, 1) === 1];
					}
					foreach ($some($client->get('/combos', $in)->json()['items'], 2) as $combo) {
						$members[] = ['type' => 'combo', 'combo' => $combo['id']];
					}
					[$path, $body] = ['/packing-lists', ['name' => 'List ' . mt_rand(0, 9), 'members' => $members]];
				}
				$name = "put $path";
				$existing = $pick($client->get($path, $in)->json()['items']);
				$id = $existing !== null && mt_rand(0, 1) === 0 ? $existing['id'] : self::uuid();
				$response = $client->put("$path/$id", $in + $body);
			} elseif ($op < 43) {
				$path = (string)$pick(['/layers', '/care-kinds', '/storage-places', '/categories', '/attributes', '/packing-lists']);
				$name = "delete $path";
				$existing = $pick($seen($path));
				$response = $existing === null ? null : $client->delete("$path/" . $existing['id'] . '?wardrobe=' . $existing['wardrobe']);
			} elseif ($op < 56) {
				$name = 'put combo';
				$members = [];
				foreach ($some($seen('/items', ['state' => 'all']), 3) as $item) {
					$members[] = ['type' => 'item', 'item' => $item['id'], 'item_wardrobe' => $item['wardrobe']];
				}
				foreach ($some($seen('/combos'), 2) as $combo) {
					$members[] = ['type' => 'combo', 'combo' => $combo['id'], 'combo_wardrobe' => $combo['wardrobe']];
				}
				$existing = $pick($seen('/combos'));
				$update = $existing !== null && mt_rand(0, 2) === 0;
				$response = $client->put('/combos/' . ($update ? $existing['id'] : self::uuid()), [
					'wardrobe' => $update ? $existing['wardrobe'] : $wardrobes[$target],
					'name' => 'Combo ' . mt_rand(0, 9), 'listed' => mt_rand(0, 1) === 1, 'members' => $members,
				]);
			} elseif ($op < 60) {
				$name = 'delete combo';
				$combo = $pick($seen('/combos'));
				$response = $combo === null ? null : $client->delete('/combos/' . $combo['id'] . '?wardrobe=' . $combo['wardrobe']);
			} elseif ($op < 74) {
				$name = 'put wear';
				$items = [];
				foreach ($some($seen('/items', ['state' => 'all']), 3) as $item) {
					$items[] = ['item' => $item['id'], 'item_wardrobe' => $item['wardrobe']];
				}
				$outfit = $pick($seen('/combos'));
				$existing = $pick(array_values(array_filter($seen('/wear-events'), static fn (array $event): bool => !$event['partial'])));
				$update = $existing !== null && mt_rand(0, 2) === 0;
				$response = $client->put('/wear-events/' . ($update ? $existing['id'] : self::uuid()), [
					'wardrobe' => $update ? $existing['wardrobe'] : $wardrobes[$target],
					'date' => '2026-01-' . sprintf('%02d', mt_rand(1, 28)), 'status' => $pick(['worn', 'worn', 'planned']), 'items' => $items,
				] + ($outfit !== null && mt_rand(0, 1) === 1 ? ['outfit' => $outfit['id'], 'outfit_wardrobe' => $outfit['wardrobe']] : []));
			} elseif ($op < 78) {
				$name = 'delete wear';
				$event = $pick($seen('/wear-events'));
				$response = $event === null ? null : $client->delete('/wear-events/' . $event['id'] . '?wardrobe=' . $event['wardrobe']);
			} elseif ($op < 85) {
				$name = 'put care';
				$item = $pick($client->get('/items', $in + ['state' => 'all'])->json()['items']);
				$kind = $pick($client->get('/care-kinds', $in)->json()['items']);
				$response = $item === null || $kind === null ? null : $client->put('/care-events/' . self::uuid(), $in + [
					'items' => [$item['id']], 'kind' => $kind['id'], 'date' => '2026-01-' . sprintf('%02d', mt_rand(1, 28)),
				]);
			} elseif ($op < 88) {
				$name = 'delete care';
				$event = $pick($seen('/care-events'));
				$response = $event === null ? null : $client->delete('/care-events/' . $event['id'] . '?wardrobe=' . $event['wardrobe']);
			} elseif ($op < 91) {
				$name = 'photo';
				$item = $pick($client->get('/items', ['wardrobe' => $wardrobes[$actor], 'state' => 'all'])->json()['items']);
				if ($item !== null) {
					$id = self::uuid();
					$response = $client->put("/photos/$id", ['item' => $item['id']]);
					$client->upload('PUT', "/photos/$id/original", Pictures::png(8, 8), 'image/png');
				}
			} elseif ($op < 94) {
				$name = 'move item';
				$item = $pick($client->get('/items', ['wardrobe' => $wardrobes[$actor], 'state' => 'all'])->json()['items']);
				$to = (string)$pick($actors);
				$category = $pick($client->get('/categories', ['wardrobe' => $wardrobes[$to]])->json()['items']);
				$response = $item === null ? null : $client->post('/items/' . $item['id'] . '/move', ['wardrobe' => $wardrobes[$to], 'category' => $category['id'] ?? self::uuid()]);
			} else {
				// Who may see what changes: between alice and bob, both
				// ways, and whether alice sees frank's wardrobe.
				[$owner, $grantee] = $pick([['alice', 'bob'], ['alice', 'bob'], ['bob', 'alice'], ['frank', 'alice'], ['frank', 'bob']]);
				$permission = $pick(['view', 'edit', 'edit', null]);
				[$owner, $grantee, $permission] = $planned ?? [$owner, $grantee, $permission];
				$name = "grant $owner $grantee";
				$key = "$owner $grantee";
				$owned = self::as($owner);
				if ($permission === null) {
					$response = isset($grants[$key]) ? $owned->delete('/grants/' . $grants[$key]) : null;
					unset($grants[$key]);
				} else {
					$grants[$key] ??= self::uuid();
					$response = $owned->put('/grants/' . $grants[$key], ['scope' => 'wardrobe', 'grantee' => ['type' => 'user', 'id' => $grantee], 'permission' => $permission]);
				}
			}
			$log[] = "$step $actor $name " . ($response === null ? '-' : $response->status);
			if ($response !== null) {
				self::assertLessThan(500, $response->status, $message . "\n" . implode("\n", array_slice($log, -10)) . "\n" . $response->body);
			}
			if ($step === 10 || $step === 15) {
				// Between two syncs a grant can be made and taken back, and
				// then a follower has nothing to start over for.
				foreach ($following as $follower) {
					$follower->sync();
				}
			}
			if ($step % 6 === 5) {
				$following[(string)$pick(array_keys($following))]->sync();
			}
			if ($step % 40 === 39) {
				foreach ($following as $user => $follower) {
					$follower->sync();
					self::assertSameState(SyncClient::fetchAll(self::as($user)), $follower->state, "$message After step $step, for $user.");
				}
			}
		}

		foreach ($following as $user => $follower) {
			$follower->sync();
			self::assertSameState(SyncClient::fetchAll(self::as($user)), $follower->state, "$message At the end, for $user.");
			// The run was worth its name. How much of it a follower is told
			// depends on the grants the seed happens to make.
			self::assertGreaterThan(15, $follower->changes, $message);
			self::assertGreaterThan(0, $follower->resets, $message);
			self::assertGreaterThan(20, count($follower->state), $message);
		}
		// And one that starts now gets the same from the start.
		foreach (array_keys($following) as $user) {
			$late = new SyncClient(self::as($user), 500);
			$late->sync();
			self::assertSameState(SyncClient::fetchAll(self::as($user)), $late->state, "$message From the start, for $user.");
			self::assertSame(0, $late->resets);
		}
	}

	public function testWhatIsHiddenDoesNotShowInTheFeedOfWhoKeepsAGap(): void {
		$alice = self::as('alice');
		$carol = self::as('carol');
		$carols = self::wardrobeId('carol');
		$hat = self::item(['name' => 'A hat'], 'carol');
		$basics = self::make('/combos', ['name' => 'Basics', 'members' => [['type' => 'item', 'item' => $hat]]], 'carol');
		$grant = self::grant('carol', 'user', 'alice', 'view');
		$outfit = self::make('/combos', ['name' => 'Outfit', 'members' => [['type' => 'item', 'item' => $hat], ['type' => 'combo', 'combo' => $basics]]]);
		$outer = self::make('/combos', ['name' => 'Outer', 'members' => [['type' => 'combo', 'combo' => $outfit]]]);
		self::make('/wear-events', ['date' => '2026-03-01', 'status' => 'planned', 'outfit' => $outer]);
		self::make('/packing-lists', ['name' => 'A trip', 'members' => [['type' => 'combo', 'combo' => $outer]]]);
		$follower = new SyncClient($alice, 500);
		$follower->sync();
		$state = static fn (string $state): array => ['state' => $state] + $carol->get("/items/$hat")->json();

		// While alice sees the hat, she is told what it does to her combos.
		self::assertSame(200, $carol->put("/items/$hat", $state('retired'))->status);
		$follower->sync();
		self::assertSameState(SyncClient::fetchAll($alice), $follower->state, 'With the grant.');
		self::assertSame(1, $follower->state['combo ' . self::wardrobeId('alice') . " $outer"]['unavailable_items']);

		// Then she doesn't, and nothing carol does with it is told.
		self::assertSame(204, $carol->delete("/grants/$grant")->status);
		$follower->sync();
		$changes = $follower->changes;
		$survey = Wall::survey($alice);
		self::assertSame(200, $carol->put("/items/$hat", $state('active'))->status);
		self::assertSame(200, $carol->put("/combos/$basics", ['name' => 'Basics', 'members' => []])->status);
		self::assertSame(200, $carol->put("/combos/$basics", ['name' => 'Basics', 'members' => [['type' => 'item', 'item' => $hat]]])->status);
		Wall::assertSurveyUnchanged($survey, $alice, 'What carol did with what is hidden.');
		$follower->sync();
		self::assertSame($changes, $follower->changes);

		// But that it is gone, when she deletes it.
		self::assertSame(204, $carol->delete("/items/$hat")->status);
		$follower->sync();
		self::assertSameState(SyncClient::fetchAll($alice), $follower->state, 'Without the hat.');
		self::assertStringNotContainsString($carols, $alice->get('/changes', ['limit' => 500])->body);
	}

	public function testAPlanIsToldToTheOwnerOfTheItemAndToNobodyElse(): void {
		$bob = self::as('bob');
		$shirt = self::item();
		self::grant('alice', 'user', 'bob', 'view');
		self::grant('alice', 'user', 'carol', 'edit');
		$alice = new SyncClient(self::as('alice'), 500);
		$carol = new SyncClient(self::as('carol'), 500);
		$alice->sync();
		$carol->sync();
		$told = $carol->changes;
		$bobs = self::wardrobeId('bob');

		$plan = self::make('/wear-events', ['date' => '2026-07-01', 'status' => 'planned', 'items' => [['item' => $shirt]]], 'bob');
		$other = self::make('/wear-events', ['date' => '2026-07-02', 'status' => 'planned', 'items' => [['item' => $shirt]]], 'bob');
		self::assertSame(204, $bob->delete("/wear-events/$other")->status);
		$alice->sync();
		$carol->sync();
		self::assertSame('planned', $alice->state["wear_event $bobs $plan"]['status']);
		self::assertArrayNotHasKey("wear_event $bobs $other", $alice->state);
		self::assertSame($told, $carol->changes);
		self::assertStringNotContainsString($bobs, self::as('carol')->get('/changes', ['limit' => 500])->body);

		// Worn, it is told to both; planned again, carol learns that it is gone.
		$event = $bob->get("/wear-events/$plan")->json();
		foreach (['worn' => true, 'planned' => false] as $status => $seen) {
			self::assertSame(200, $bob->put("/wear-events/$plan", ['status' => $status] + $event)->status);
			$alice->sync();
			$carol->sync();
			self::assertSame($status, $alice->state["wear_event $bobs $plan"]['status']);
			self::assertSame($seen, isset($carol->state["wear_event $bobs $plan"]));
			self::assertSameState(SyncClient::fetchAll(self::as('carol')), $carol->state, "When it is $status.");
		}
	}

	/**
	 * One person with two accounts, alice and bob, who own things together,
	 * and carol, who may borrow: she must not learn of bob
	 * (docs/decisions/0014).
	 */
	public function testWhoMayOnlyLookNeverLearnsWhoElseUsesAWardrobe(): void {
		$bob = self::as('bob');
		$carol = self::as('carol');
		$alices = self::wardrobeId('alice');
		$category = self::make('/categories', ['name' => 'Coats', 'wears_before_care' => 1]);
		$coat = self::item(['name' => 'A coat', 'category' => $category]);
		$scarf = self::item(['name' => 'A scarf'], 'bob');
		$kind = self::make('/care-kinds', ['name' => 'Aired', 'resets_wear_counter' => true]);
		self::grant('alice', 'user', 'bob', 'edit');
		self::grant('bob', 'user', 'alice', 'edit');
		self::grant('alice', 'user', 'carol', 'view');
		$follower = new SyncClient($carol, 500);
		$follower->sync();

		// In his own wardrobe, in alice's, a plan, and care.
		$worn = [['item' => $coat, 'item_wardrobe' => $alices], ['item' => $scarf, 'item_wardrobe' => self::wardrobeId('bob')]];
		$events = [
			['wear-events', self::make('/wear-events', ['date' => '2026-03-01', 'items' => $worn], 'bob')],
			['wear-events', self::make('/wear-events', ['wardrobe' => $alices, 'date' => '2026-03-02', 'items' => $worn, 'occasion' => 'Opera'], 'bob')],
			['wear-events', self::make('/wear-events', ['wardrobe' => $alices, 'date' => '2026-03-09', 'status' => 'planned', 'items' => $worn], 'bob')],
			['care-events', self::make('/care-events', ['items' => [$coat], 'kind' => $kind, 'date' => '2026-03-03'], 'bob')],
		];
		$nothing = function (string $when) use ($carol, $follower, $events, $scarf): void {
			foreach (Wall::survey($carol) as $path => $answer) {
				foreach (['bob', self::wardrobeId('bob'), $scarf, 'Opera', ...array_column($events, 1)] as $hidden) {
					self::assertStringNotContainsString($hidden, $answer, "$path tells carol $when.");
				}
			}
			$follower->sync();
			self::assertSameState(SyncClient::fetchAll($carol), $follower->state, $when);
			self::assertSame(0, $follower->resets, $when);
		};
		$nothing('after bob used the coat');
		// What she needs to know: how often it was worn, and whether it is ready.
		$seen = $follower->state["item $alices $coat"];
		self::assertSame([2, '2026-03-02', false], [$seen['wear_count'], $seen['last_worn'], $seen['care_due']]);
		// alice sees all of it, and who it was.
		self::assertCount(3, self::all(self::as('alice'), '/wear-events'));
		self::assertSame(['bob'], array_column(self::all(self::as('alice'), '/care-events'), 'logged_by'));

		// carol sees what she logs herself, and learns when alice takes it away.
		$hers = self::make('/care-events', ['items' => [$coat], 'kind' => $kind, 'date' => '2026-03-05'], 'carol');
		$nothing('with an event of her own');
		self::assertSame([$hers], self::ids(self::all($carol, '/care-events')));
		self::assertSame(204, self::as('alice')->delete("/care-events/$hers")->status);
		$nothing('after her own is gone');
		self::assertArrayNotHasKey("care_event $alices $hers", $follower->state);

		foreach ($events as [$path, $id]) {
			self::assertSame(204, $bob->delete("/$path/$id")->status);
		}
		$nothing('after bob deleted what he logged');
	}

	public function testAGrantMadeChangedOrRemovedGivesResetAndNeverLeaks(): void {
		$alice = self::as('alice');
		$bob = self::as('bob');
		$item = self::item(['name' => 'A hidden coat']);
		$next = static function (Client $client, ?string $since): array {
			$response = $client->get('/changes', $since === null ? [] : ['since' => $since]);
			self::assertSame(200, $response->status, $response->body);
			return $response->json() + ['body' => $response->body];
		};

		// Before any grant, the feed tells bob nothing of alice's.
		$start = $next($bob, null);
		self::assertFalse($start['reset']);
		self::assertStringNotContainsString($item, $start['body']);
		self::assertStringNotContainsString(self::wardrobeId('alice'), $start['body']);
		$quiet = $next($bob, $start['cursor']);
		self::assertSame([false, [], false], [$quiet['reset'], $quiet['changes'], $quiet['has_more']]);

		// Made: reset, and nothing but that.
		$grant = self::grant('alice', 'user', 'bob', 'view');
		$made = $next($bob, $start['cursor']);
		self::assertSame([true, [], false], [$made['reset'], $made['changes'], $made['has_more']]);
		self::assertStringNotContainsString($item, $made['body']);
		// From then on, what changes there is told.
		self::assertSame([false, []], [$next($bob, $made['cursor'])['reset'], $next($bob, $made['cursor'])['changes']]);
		$row = $alice->get("/items/$item")->json();
		self::assertSame(200, $alice->put("/items/$item", ['name' => 'A coat'] + $row)->status);
		$told = $next($bob, $made['cursor']);
		self::assertFalse($told['reset']);
		self::assertSame([['item', $item, self::wardrobeId('alice'), false]], array_map(
			static fn (array $change): array => [$change['kind'], $change['id'], $change['wardrobe'], $change['deleted']],
			$told['changes'],
		));
		self::assertSame($bob->get("/items/$item")->json(), $told['changes'][0]['entity']);

		// Changed: reset.
		$body = $alice->get("/grants/$grant")->json();
		self::assertSame(200, $alice->put("/grants/$grant", ['permission' => 'edit'] + $body)->status);
		$changed = $next($bob, $told['cursor']);
		self::assertSame([true, []], [$changed['reset'], $changed['changes']]);
		// What bob chose for the grant is part of what he sees, too.
		self::assertSame(200, $bob->patch('/received-grants/' . self::wardrobeId('alice') . "/$grant", ['merged' => true])->status);
		$merged = $next($bob, $changed['cursor']);
		self::assertTrue($merged['reset']);

		// Removed: reset, and from then on nothing, whatever happens there
		// and wherever bob starts from.
		self::assertSame(204, $alice->delete("/grants/$grant")->status);
		$removed = $next($bob, $merged['cursor']);
		self::assertSame([true, []], [$removed['reset'], $removed['changes']]);
		self::assertSame(200, $alice->put("/items/$item", ['name' => 'A coat again'] + $row)->status);
		self::assertSame(204, $alice->delete("/items/$item")->status);
		foreach ([$removed['cursor'], $told['cursor'], $made['cursor'], $start['cursor'], null] as $since) {
			$after = $next($bob, $since);
			if ($since !== null) {
				self::assertSame([], $after['changes']);
			}
			self::assertStringNotContainsString($item, $after['body']);
			self::assertStringNotContainsString(self::wardrobeId('alice'), $after['body']);
		}
		// The owner's own feed is not disturbed by her grants.
		$owners = new SyncClient($alice, 500);
		$owners->sync();
		self::assertSame(0, $owners->resets);
		self::assertArrayNotHasKey('item ' . self::wardrobeId('alice') . " $item", $owners->state);
	}

	public function testTheFeedIsPagedAndTellsWhatIsGone(): void {
		$alice = self::as('alice');
		$wardrobe = self::wardrobeId('alice');
		$first = $alice->get('/changes', ['limit' => 5])->json();
		self::assertCount(5, $first['changes']);
		self::assertTrue($first['has_more']);
		$follower = new SyncClient($alice, 500);
		$follower->sync();
		$seeded = count($follower->state);
		self::assertGreaterThan(10, $seeded);

		// Made and deleted between two reads: an id the client never had.
		$gone = self::item();
		self::assertSame(204, $alice->delete("/items/$gone")->status);
		$kept = self::item();
		$follower->sync();
		self::assertCount($seeded + 1, $follower->state);
		self::assertArrayHasKey("item $wardrobe $kept", $follower->state);
		self::assertSame(204, $alice->delete("/items/$kept")->status);
		$follower->sync();
		self::assertCount($seeded, $follower->state);

		self::assertError(400, 'bad_request', $alice->get('/changes', ['since' => 'yesterday']));
		self::assertError(400, 'bad_request', $alice->get('/changes', ['since' => rtrim(base64_encode('{"p":"1"}'), '=')]));
		self::assertError(400, 'bad_request', $alice->get('/changes', ['limit' => 0]));
		self::assertSame(401, self::anonymous()->get('/changes')->status);

		// A cursor that was last up to date before the deletions that
		// are still remembered.
		$cursor = $alice->get('/changes', ['limit' => 1])->json()['cursor'];
		$parts = json_decode((string)base64_decode(strtr($cursor, '-_', '+/'), true), true, 4, JSON_THROW_ON_ERROR);
		self::assertSame(['p', 'f', 't'], array_keys($parts));
		$parts['t'] -= 401 * 86_400;
		$old = rtrim(strtr(base64_encode(json_encode($parts, JSON_THROW_ON_ERROR)), '+/', '-_'), '=');
		$answer = $alice->get('/changes', ['since' => $old])->json();
		self::assertSame([true, []], [$answer['reset'], $answer['changes']]);
		// From there on, nothing is reset, and nothing is told again.
		$next = $alice->get('/changes', ['since' => $answer['cursor']])->json();
		self::assertSame([false, [], false], [$next['reset'], $next['changes'], $next['has_more']]);
		// From the start nothing was missed, so nothing is reset.
		self::assertFalse($alice->get('/changes')->json()['reset']);

		// A cursor says nothing of what others do: bob's is the same
		// whatever alice does in the meantime, reset or not.
		$bob = self::as('bob');
		$bobs = $bob->get('/changes', ['limit' => 100])->json();
		self::assertFalse($bobs['has_more']);
		$stale = json_decode((string)base64_decode(strtr($bobs['cursor'], '-_', '+/'), true), true, 4, JSON_THROW_ON_ERROR);
		$stale['f'] = str_repeat('0', 32);
		$stale = rtrim(strtr(base64_encode(json_encode($stale, JSON_THROW_ON_ERROR)), '+/', '-_'), '=');
		$position = static fn (string $cursor): int => json_decode((string)base64_decode(strtr($cursor, '-_', '+/'), true), true, 4, JSON_THROW_ON_ERROR)['p'];
		$before = [$position($bob->get('/changes', ['since' => $bobs['cursor']])->json()['cursor']), $position($bob->get('/changes', ['since' => $stale])->json()['cursor'])];
		self::item();
		self::item();
		$after = [$position($bob->get('/changes', ['since' => $bobs['cursor']])->json()['cursor']), $position($bob->get('/changes', ['since' => $stale])->json()['cursor'])];
		self::assertSame($before, $after);
		self::assertSame($before[0], $before[1]);
	}

	public function testWhatExistsForSomeAndNotForOthersIsToldToEachAsItIsForThem(): void {
		$alice = self::as('alice');
		$bob = self::as('bob');
		$frank = self::as('frank');
		$alices = self::wardrobeId('alice');
		$bobs = self::wardrobeId('bob');
		self::grant('alice', 'user', 'bob', 'edit');
		self::grant('frank', 'user', 'alice', 'edit');
		$jacket = self::item(['name' => 'A jacket']);
		$hat = self::item(['name' => 'A hat'], 'frank');
		$following = ['alice' => new SyncClient($alice, 500), 'bob' => new SyncClient($bob, 500), 'frank' => new SyncClient($frank, 500)];
		$sync = static function () use ($following): void {
			foreach ($following as $user => $follower) {
				$follower->sync();
				self::assertSameState(SyncClient::fetchAll(self::as($user)), $follower->state, "For $user.");
			}
		};
		$sync();

		// A combo of alice's that bob sees, until it holds frank's hat,
		// and again when it no longer does. So with the combo around it.
		$inner = self::make('/combos', ['name' => 'Inner', 'members' => [['type' => 'item', 'item' => $jacket]]]);
		$outer = self::make('/combos', ['name' => 'Outer', 'listed' => true, 'members' => [['type' => 'combo', 'combo' => $inner]]]);
		$wear = self::make('/wear-events', ['date' => '2026-02-02', 'outfit' => $outer, 'items' => [['item' => $jacket]]]);
		$sync();
		self::assertArrayHasKey("combo $alices $outer", $following['bob']->state);
		self::assertSame($outer, $following['bob']->state["wear_event $alices $wear"]['outfit']);

		$body = $alice->get("/combos/$inner")->json();
		self::assertSame(200, $alice->put("/combos/$inner", ['members' => [['type' => 'item', 'item' => $jacket], ['type' => 'item', 'item' => $hat]]] + $body)->status);
		$sync();
		self::assertArrayNotHasKey("combo $alices $inner", $following['bob']->state);
		self::assertArrayNotHasKey("combo $alices $outer", $following['bob']->state);
		self::assertNull($following['bob']->state["wear_event $alices $wear"]['outfit']);
		self::assertArrayHasKey("combo $alices $outer", $following['alice']->state);

		self::assertSame(200, $alice->put("/combos/$inner", ['members' => [['type' => 'item', 'item' => $jacket]]] + $body)->status);
		$sync();
		self::assertArrayHasKey("combo $alices $outer", $following['bob']->state);
		self::assertSame($outer, $following['bob']->state["wear_event $alices $wear"]['outfit']);

		// bob wears alice's jacket in his own wardrobe: alice is told,
		// with what she may see of it, and told again when it is over.
		$bobsWear = self::make('/wear-events', ['date' => '2026-02-03', 'note' => 'Borrowed.', 'items' => [['item' => $jacket]]], 'bob');
		$sync();
		$hers = $following['alice']->state["wear_event $bobs $bobsWear"];
		self::assertSame([true, null, [$jacket]], [$hers['partial'], $hers['note'], array_column($hers['items'], 'item')]);
		self::assertSame(2, $following['alice']->state["item $alices $jacket"]['wear_count']);
		self::assertArrayNotHasKey("wear_event $bobs $bobsWear", $following['frank']->state);

		$event = $bob->get("/wear-events/$bobsWear")->json();
		$own = self::item([], 'bob');
		self::assertSame(200, $bob->put("/wear-events/$bobsWear", ['items' => [['item' => $own]]] + $event)->status);
		$sync();
		self::assertArrayNotHasKey("wear_event $bobs $bobsWear", $following['alice']->state);
		self::assertSame(1, $following['alice']->state["item $alices $jacket"]['wear_count']);

		self::assertSame(200, $bob->put("/wear-events/$bobsWear", ['items' => [['item' => $jacket]]] + $event)->status);
		$sync();
		self::assertArrayHasKey("wear_event $bobs $bobsWear", $following['alice']->state);
		self::assertSame(204, $bob->delete("/wear-events/$bobsWear")->status);
		$sync();
		self::assertArrayNotHasKey("wear_event $bobs $bobsWear", $following['alice']->state);
		// Nothing of bob's wardrobe was ever told to frank, nor of frank's to bob.
		foreach ([['frank', $bobs], ['bob', self::wardrobeId('frank')]] as [$user, $hidden]) {
			$all = self::as($user)->get('/changes', ['limit' => 500]);
			self::assertStringNotContainsString($hidden, $all->body);
		}
		self::assertStringNotContainsString($hat, $bob->get('/changes', ['limit' => 500])->body);
	}
}

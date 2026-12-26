<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: Copyright 2026  Heinz Wiesinger, Amsterdam, The Netherlands
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Wardrobe\Service;

use OCA\Wardrobe\Db\Db;
use OCA\Wardrobe\Db\Tables;
use OCA\Wardrobe\Util\Time;

/**
 * The server-wide sequence of changes (docs/spec.md §10). Every service
 * that creates, changes or deletes an entity says so here, in the same
 * transaction; the change feed reads it.
 *
 * It keeps one row per entity: the last change, or the deletion as a
 * tombstone.
 */
class ChangeLog {
	/** Who is told that a wear event of another wardrobe is gone for them: nobody, */
	public const GONE_NOBODY = 0;
	/** the owner of the wardrobe the row is for, */
	public const GONE_OWNER = 1;
	/** or everyone who may edit that wardrobe. */
	public const GONE_ALL = 2;

	/** The kinds of entities that someone logged, and that not everyone who sees the wardrobe sees. */
	private const LOGGED = ['wear_event' => Tables::WEARS, 'care_event' => Tables::CARES];

	public function __construct(
		private readonly Db $db,
		private readonly Time $time,
		private readonly ComboNeeds $comboNeeds,
	) {
	}

	public function changed(int $wardrobeId, string $kind, string $uuid): void {
		$this->record($wardrobeId, $kind, $uuid, false, null, self::GONE_ALL);
	}

	public function deleted(int $wardrobeId, string $kind, string $uuid): void {
		$this->record($wardrobeId, $kind, $uuid, true, null, self::GONE_ALL);
	}

	/**
	 * Tells those who see another wardrobe about an entity: a wear event
	 * that holds, or held, an item of that wardrobe (docs/spec.md §9), or
	 * something that shows what is in that wardrobe. Whether they get the
	 * entity, or learn that it is gone for them, is decided when they read
	 * the feed.
	 *
	 * @param string $home the id of the wardrobe the entity is in
	 * @param self::GONE_* $gone who may have seen a wear event before, and
	 *                           is told when they don't any more
	 */
	public function told(int $audienceWardrobeId, string $kind, string $uuid, string $home, bool $deleted, int $gone = self::GONE_NOBODY): void {
		$this->record($audienceWardrobeId, $kind, $uuid, $deleted, $home, $gone);
	}

	/**
	 * The position of the last change.
	 */
	public function position(): int {
		$row = $this->db->selectOne(Tables::COUNTERS, ['name' => 'changes']);
		return $row === null ? 0 : (int)$row['value'];
	}

	private function record(int $wardrobeId, string $kind, string $uuid, bool $deleted, ?string $home, int $gone): void {
		$this->db->transaction(function () use ($wardrobeId, $kind, $uuid, $deleted, $home, $gone): void {
			$where = ['wardrobe_id' => $wardrobeId, 'kind' => $kind, 'uuid' => $uuid, 'home' => $home];
			$before = $this->db->selectOne(Tables::CHANGES, $where);
			$needs = null;
			if ($home === null && isset(self::LOGGED[$kind])) {
				// Who logged it may have seen it, and so is told when it is
				// gone. A row that is deleted already is known from before.
				$event = $this->db->selectOne(self::LOGGED[$kind], ['wardrobe_id' => $wardrobeId, 'uuid' => $uuid]);
				$needs = $event === null ? ($before['needs'] ?? null) : (string)$event['logged_by'];
			} elseif ($kind === 'combo') {
				$needs = $this->needs($before, $wardrobeId, $uuid, $deleted, $home);
			} elseif ($home !== null) {
				// Who may have seen it once may have it still.
				$needs = (string)max($gone, $before === null ? self::GONE_NOBODY : self::gone($before));
			}
			$this->db->delete(Tables::CHANGES, $where);
			$this->db->insert(Tables::CHANGES, [
				'needs' => $needs,
				'wardrobe_id' => $wardrobeId,
				'kind' => $kind,
				'uuid' => $uuid,
				'deleted' => $deleted,
				'changed_at' => $this->time->nowMs(),
				'home' => $home,
				'pos' => $this->next(),
			]);
		});
	}

	/**
	 * Who may have seen a wear event of another wardrobe that a row tells
	 * of.
	 *
	 * @param array<string, mixed> $row
	 */
	public static function gone(array $row): int {
		return $row['needs'] === null ? self::GONE_ALL : (int)$row['needs'];
	}

	/**
	 * Who logged the wear or care event that a row of its own wardrobe is
	 * about, or null if that isn't known.
	 *
	 * @param array<string, mixed> $row
	 */
	public static function loggedBy(array $row): ?string {
		return $row['needs'] === null ? null : (string)$row['needs'];
	}

	/**
	 * A combo exists for others than its owner only if they see everything
	 * in it, so not everybody who sees its wardrobe has ever seen it, and
	 * who hasn't must not learn of it, not even that it is gone. The row
	 * keeps every set of other wardrobes that was ever enough to see the
	 * combo: who sees none of them whole is told nothing.
	 *
	 * The row of the combo's own wardrobe has the sets of all its rows, as
	 * that is the one that tells when the combo is deleted.
	 *
	 * @param array<string, mixed>|null $before the row so far
	 * @param ?string $home the id of the combo's wardrobe if it isn't the row's
	 * @return string JSON: a list of lists of wardrobe ids
	 */
	private function needs(?array $before, int $wardrobeId, string $uuid, bool $deleted, ?string $home): string {
		// Before the feed kept this, a combo was told to everybody.
		$sets = $before === null ? [] : self::sets($before);
		$main = null;
		if ($home !== null) {
			$wardrobe = $this->db->selectOne(Tables::WARDROBES, ['uuid' => $home]);
			$wardrobeId = $wardrobe === null ? 0 : (int)$wardrobe['id'];
			$main = $this->db->selectOne(Tables::CHANGES, ['wardrobe_id' => $wardrobeId, 'kind' => 'combo', 'uuid' => $uuid, 'home' => null]);
			$sets = [...$sets, ...($main === null ? [] : self::sets($main))];
		}
		$combo = $deleted ? null : $this->db->selectOne(Tables::COMBOS, ['wardrobe_id' => $wardrobeId, 'uuid' => $uuid]);
		if ($combo !== null) {
			$sets[] = $this->comboNeeds->of((int)$combo['id'], $wardrobeId);
		}
		$needs = json_encode(array_values(array_unique($sets, SORT_REGULAR)), JSON_THROW_ON_ERROR);
		if ($main !== null && $main['needs'] !== null) {
			$this->db->update(Tables::CHANGES, ['needs' => $needs], ['wardrobe_id' => $wardrobeId, 'kind' => 'combo', 'uuid' => $uuid, 'home' => null]);
		}
		return $needs;
	}

	/**
	 * The sets of other wardrobes of which one was enough, at some time,
	 * to see what a row is about.
	 *
	 * @param array<string, mixed> $row
	 * @return list<list<int>>
	 */
	public static function sets(array $row): array {
		if ($row['needs'] === null) {
			return [[]];
		}
		/** @var list<list<int>> $sets */
		$sets = json_decode((string)$row['needs'], true, 4, JSON_THROW_ON_ERROR);
		return $sets;
	}

	/**
	 * The next position. The row of the counter stays locked until the
	 * transaction ends, so positions become visible in their order: a
	 * reader that has seen position n will never be shown a lower one
	 * later.
	 */
	private function next(): int {
		$qb = $this->db->qb();
		$qb->update(Tables::COUNTERS)
			->set('value', $qb->func()->add('value', $qb->createNamedParameter(1, \OCP\DB\QueryBuilder\IQueryBuilder::PARAM_INT)))
			->where($qb->expr()->eq('name', $qb->createNamedParameter('changes')));
		if ($qb->executeStatement() === 0) {
			$this->db->insert(Tables::COUNTERS, ['name' => 'changes', 'value' => 1]);
			return 1;
		}
		return $this->position();
	}
}

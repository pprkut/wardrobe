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
	public function __construct(
		private readonly Db $db,
		private readonly Time $time,
		private readonly ComboNeeds $comboNeeds,
	) {
	}

	public function changed(int $wardrobeId, string $kind, string $uuid): void {
		$this->record($wardrobeId, $kind, $uuid, false, null);
	}

	public function deleted(int $wardrobeId, string $kind, string $uuid): void {
		$this->record($wardrobeId, $kind, $uuid, true, null);
	}

	/**
	 * Tells those who see another wardrobe about an entity: a wear event
	 * that holds, or held, an item of that wardrobe (docs/spec.md §9).
	 * Whether they get the entity or learn that it is gone for them is
	 * decided when they read the feed.
	 *
	 * @param string $home the id of the wardrobe the entity is in
	 */
	public function told(int $audienceWardrobeId, string $kind, string $uuid, string $home, bool $deleted): void {
		$this->record($audienceWardrobeId, $kind, $uuid, $deleted, $home);
	}

	/**
	 * The position of the last change.
	 */
	public function position(): int {
		$row = $this->db->selectOne(Tables::COUNTERS, ['name' => 'changes']);
		return $row === null ? 0 : (int)$row['value'];
	}

	private function record(int $wardrobeId, string $kind, string $uuid, bool $deleted, ?string $home): void {
		$this->db->transaction(function () use ($wardrobeId, $kind, $uuid, $deleted, $home): void {
			$where = ['wardrobe_id' => $wardrobeId, 'kind' => $kind, 'uuid' => $uuid, 'home' => $home];
			$needs = $kind === 'combo' && $home === null ? $this->needs($this->db->selectOne(Tables::CHANGES, $where), $wardrobeId, $uuid, $deleted) : null;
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
	 * A combo exists only for those who see everything in it, so not
	 * everybody who sees its wardrobe has ever seen it, and who hasn't
	 * must not learn of it, not even that it is gone. The row keeps every
	 * set of other wardrobes that was ever enough to see the combo: who
	 * sees none of them whole is told nothing.
	 *
	 * @param array<string, mixed>|null $before the row so far
	 * @return string JSON: a list of lists of wardrobe ids
	 */
	private function needs(?array $before, int $wardrobeId, string $uuid, bool $deleted): string {
		// Before the feed kept this, a combo was told to everybody.
		$sets = $before === null ? [] : self::sets($before);
		$combo = $deleted ? null : $this->db->selectOne(Tables::COMBOS, ['wardrobe_id' => $wardrobeId, 'uuid' => $uuid]);
		if ($combo !== null) {
			$now = $this->comboNeeds->of((int)$combo['id'], $wardrobeId);
			if (!in_array($now, $sets, true)) {
				$sets[] = $now;
			}
		}
		return json_encode($sets, JSON_THROW_ON_ERROR);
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

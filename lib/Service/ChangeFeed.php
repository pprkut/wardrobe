<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: Copyright 2026  Heinz Wiesinger, Amsterdam, The Netherlands
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Wardrobe\Service;

use OCA\Wardrobe\Access\Viewer;
use OCA\Wardrobe\Access\WardrobeAccess;
use OCA\Wardrobe\Db\Db;
use OCA\Wardrobe\Db\Tables;
use OCA\Wardrobe\Http\ApiException;
use OCA\Wardrobe\Util\Page;
use OCA\Wardrobe\Util\Time;

/**
 * The change feed (docs/spec.md §10): what changed for a user since a
 * cursor, in the order of the change log.
 *
 * The log says that something changed, not what. What a user gets for a
 * row is decided here, when they read: the entity as they may see it
 * now, through the service every other path uses, or that it is gone.
 * So the feed never sends what the user may no longer see, and has no
 * rules of its own about who sees what.
 *
 * A cursor holds a position in the log and a fingerprint of what the
 * user could see when it was made. When the fingerprint no longer fits
 * (a grant was made, removed or changed), or the position is older than
 * the tombstones that are kept, the answer is `reset`.
 */
class ChangeFeed {
	/** How long a deletion is remembered: a phone may be off for months. */
	public const TOMBSTONE_DAYS = 400;

	private const BATCH = 500;

	public function __construct(
		private readonly Db $db,
		private readonly Time $time,
		private readonly GrantService $grants,
		private readonly LayerService $layers,
		private readonly StoragePlaceService $places,
		private readonly CareKindService $careKinds,
		private readonly CategoryService $categories,
		private readonly AttributeService $attributes,
		private readonly ItemService $items,
		private readonly ConditionService $conditions,
		private readonly PhotoService $photos,
		private readonly ComboService $combos,
		private readonly WearService $wears,
		private readonly CareService $cares,
		private readonly PackingService $packing,
	) {
	}

	/**
	 * @return array<string, EntityService>
	 */
	private function services(): array {
		return [
			'layer' => $this->layers,
			'storage_place' => $this->places,
			'care_kind' => $this->careKinds,
			'category' => $this->categories,
			'attribute' => $this->attributes,
			'item' => $this->items,
			'condition' => $this->conditions,
			'photo' => $this->photos,
			'combo' => $this->combos,
			'wear_event' => $this->wears,
			'care_event' => $this->cares,
			'packing_list' => $this->packing,
		];
	}

	/**
	 * @return array{reset: bool, changes: list<array<string, mixed>>, cursor: string, has_more: bool}
	 */
	public function read(Viewer $viewer, mixed $since, mixed $limit): array {
		$limit = Page::limit($limit);
		$fingerprint = self::fingerprint($viewer);
		$position = 0;
		$now = intdiv($this->time->nowMs(), 1000);
		$caughtUp = $now;
		$cursor = Page::decode($since);
		if ($cursor !== null) {
			if (!is_int($cursor['p'] ?? null) || $cursor['p'] < 0 || !is_string($cursor['f'] ?? null) || !is_int($cursor['t'] ?? null)) {
				throw ApiException::badRequest('since is not a cursor of this server.');
			}
			if (!hash_equals($fingerprint, $cursor['f']) || $cursor['t'] < $now - self::TOMBSTONE_DAYS * 86_400) {
				// From here on, after the client has fetched everything
				// again: what changes while it does is told once more.
				// The position is that of the last change the viewer may
				// know of, so it says nothing about what others do.
				return [
					'reset' => true,
					'changes' => [],
					'cursor' => Page::encode(['p' => $this->last($viewer), 'f' => $fingerprint, 't' => $now]),
					'has_more' => false,
				];
			}
			$position = $cursor['p'];
			$caughtUp = $cursor['t'];
		}

		// The cursor is at the last change that was told, not at the last
		// row that was looked at: where a user is in the feed must not
		// move with what they are not told.
		$changes = [];
		$more = false;
		$scanned = $position;
		do {
			$rows = $this->rows($viewer, $scanned, false);
			foreach ($rows as $row) {
				$scanned = (int)$row['pos'];
				$change = $this->change($viewer, $row);
				if ($change === null) {
					continue;
				}
				if (count($changes) === $limit) {
					$more = true;
					break 2;
				}
				$changes[] = $change;
				$position = $scanned;
			}
		} while (count($rows) === self::BATCH);
		return [
			'reset' => false,
			'changes' => $changes,
			// A client in the middle of a long read was last up to date
			// when it started.
			'cursor' => Page::encode(['p' => $position, 'f' => $fingerprint, 't' => $more ? $caughtUp : $now]),
			'has_more' => $more,
		];
	}

	/**
	 * The next rows of the log in the wardrobes a viewer sees, after a
	 * position, or the last ones before it.
	 *
	 * @return list<array<string, mixed>>
	 */
	private function rows(Viewer $viewer, int $position, bool $backwards): array {
		$qb = $this->db->qb();
		$qb->select('*')->from(Tables::CHANGES)
			->where($qb->expr()->{$backwards ? 'lt' : 'gt'}('pos', $qb->createNamedParameter($position, \OCP\DB\QueryBuilder\IQueryBuilder::PARAM_INT)))
			->orderBy('pos', $backwards ? 'DESC' : 'ASC')
			->setMaxResults(self::BATCH);
		$this->db->where($qb, ['wardrobe_id' => $viewer->wardrobeIds()]);
		return $this->db->rows($qb);
	}

	/**
	 * The position of the last change a viewer is told.
	 */
	private function last(Viewer $viewer): int {
		$position = PHP_INT_MAX;
		do {
			$rows = $this->rows($viewer, $position, true);
			foreach ($rows as $row) {
				$position = (int)$row['pos'];
				if ($this->change($viewer, $row) !== null) {
					return $position;
				}
			}
		} while (count($rows) === self::BATCH);
		return 0;
	}

	/**
	 * Whether a viewer may ever have seen what a row is about. If not,
	 * that it is hidden or gone is not theirs to know.
	 *
	 * @param array<string, mixed> $row
	 */
	private function mayHaveSeen(Viewer $viewer, array $row): bool {
		$wardrobe = $viewer->wardrobe((int)$row['wardrobe_id']);
		if ($wardrobe !== null && $row['home'] === null && in_array($row['kind'], ['wear_event', 'care_event'], true)) {
			return $viewer->history($wardrobe, ChangeLog::loggedBy($row));
		}
		foreach (ChangeLog::sets($row) as $set) {
			$all = true;
			foreach ($set as $wardrobeId) {
				$all = $all && $viewer->wardrobe($wardrobeId) !== null;
			}
			if ($all) {
				return true;
			}
		}
		return false;
	}

	/**
	 * What a row of the log is for a viewer, or null if it is nothing to
	 * them.
	 *
	 * @param array<string, mixed> $row
	 * @return array<string, mixed>|null
	 */
	private function change(Viewer $viewer, array $row): ?array {
		$kind = (string)$row['kind'];
		$uuid = (string)$row['uuid'];
		$wardrobe = $viewer->wardrobe((int)$row['wardrobe_id']);
		if ($wardrobe === null) {
			return null;
		}
		$entity = null;
		$home = $wardrobe->uuid;
		if ($row['home'] !== null) {
			// About something in another wardrobe that shows what is in
			// this one.
			$home = (string)$row['home'];
			$entity = $this->elsewhere($viewer, $row);
			if ($entity === null && !$this->toldGone($viewer, $row, $wardrobe)) {
				return null;
			}
		} elseif ($kind === GrantService::KIND) {
			// The grants of a wardrobe are its owner's alone.
			if (!$wardrobe->isOwn()) {
				return null;
			}
			if (!(bool)$row['deleted']) {
				try {
					$entity = $this->grants->getMade($viewer, $uuid);
				} catch (ApiException) {
					$entity = null;
				}
			}
		} else {
			$service = $this->services()[$kind] ?? null;
			if ($service === null) {
				return null;
			}
			if (!(bool)$row['deleted']) {
				$found = $service->find($viewer, $uuid, $wardrobe->uuid);
				$entity = $found === null ? null : $service->present($found[0], $found[1]);
				if ($found === null && $kind === 'wear_event') {
					// Not as a whole, but perhaps through an item in it.
					$entity = $this->elsewhere($viewer, ['home' => $home] + $row);
				}
			}
			if ($entity === null && !$wardrobe->isOwn() && !$this->mayHaveSeen($viewer, $row)) {
				return null;
			}
		}
		return [
			'kind' => $kind,
			'id' => $uuid,
			'wardrobe' => $home,
			'deleted' => $entity === null,
			'entity' => $entity,
		];
	}

	/**
	 * The entity a row of the log is about that is in another wardrobe
	 * than the row, as the viewer may see it.
	 *
	 * @param array<string, mixed> $row
	 * @return array<string, mixed>|null
	 */
	private function elsewhere(Viewer $viewer, array $row): ?array {
		$service = match ((string)$row['kind']) {
			'combo' => $this->combos,
			'wear_event' => $this->wears,
			'packing_list' => $this->packing,
			default => null,
		};
		if ($service === null || (bool)$row['deleted']) {
			return null;
		}
		try {
			return $service->get($viewer, (string)$row['uuid'], (string)$row['home']);
		} catch (ApiException) {
			return null;
		}
	}

	/**
	 * Whether a viewer is told that what is in another wardrobe is gone
	 * for them. Who sees all that is logged in that wardrobe is told by
	 * its own row, but for a combo, which may be hidden from them by what
	 * changed here.
	 *
	 * @param array<string, mixed> $row
	 * @param WardrobeAccess $wardrobe the row's wardrobe
	 */
	private function toldGone(Viewer $viewer, array $row, WardrobeAccess $wardrobe): bool {
		$home = $viewer->wardrobeByUuid((string)$row['home']);
		if ($row['kind'] === 'combo') {
			return $home !== null && ($home->isOwn() || $this->mayHaveSeen($viewer, $row));
		}
		return ($home === null || !$viewer->history($home)) && match (ChangeLog::gone($row)) {
			ChangeLog::GONE_ALL => $viewer->history($wardrobe),
			ChangeLog::GONE_OWNER => $wardrobe->isOwn(),
			default => false,
		};
	}

	/**
	 * What decides what a viewer may see: the wardrobes, and how. It
	 * changes with every grant that is made, removed or changed for them.
	 */
	private static function fingerprint(Viewer $viewer): string {
		// The number changes when the rules do: every client starts over.
		$parts = ['rules:2'];
		foreach ($viewer->wardrobes() as $wardrobe) {
			$parts[] = $wardrobe->uuid . ':' . $wardrobe->permission->value . ':' . ($wardrobe->merged ? '1' : '0');
		}
		sort($parts);
		return substr(hash('sha256', implode('|', $parts)), 0, 32);
	}

	/**
	 * Forgets the deletions that are older than the time they are kept
	 * for. A cursor that was last up to date before that gets `reset`.
	 *
	 * @return int how many were forgotten
	 */
	public function prune(): int {
		$before = $this->time->nowMs() - self::TOMBSTONE_DAYS * 86_400_000;
		$qb = $this->db->qb();
		$qb->delete(Tables::CHANGES)
			->where($qb->expr()->eq('deleted', $qb->createNamedParameter(true, \OCP\DB\QueryBuilder\IQueryBuilder::PARAM_BOOL)))
			->andWhere($qb->expr()->lt('changed_at', $qb->createNamedParameter($before, \OCP\DB\QueryBuilder\IQueryBuilder::PARAM_INT)));
		return $qb->executeStatement();
	}
}

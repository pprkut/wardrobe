<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: Copyright 2026  Heinz Wiesinger, Amsterdam, The Netherlands
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Wardrobe\Service;

use OCA\Wardrobe\Db\Db;
use OCA\Wardrobe\Db\Refs;
use OCA\Wardrobe\Db\Tables;
use OCA\Wardrobe\Util\Time;
use OCA\Wardrobe\Util\Uuid;

/**
 * What happens to wear events and care events when something they refer
 * to goes, changes or moves, and to items when what they are counted
 * from changes. Wear events reach across wardrobes, so this works on
 * whatever event holds the thing; it is called by the service that has
 * already decided that the thing itself may be deleted, changed or moved.
 */
class ItemEvents {
	public function __construct(
		private readonly Db $db,
		private readonly Refs $refs,
		private readonly ChangeLog $changes,
		private readonly Time $time,
		private readonly PackingMembers $packing,
	) {
	}

	/**
	 * Says that items changed because what they are shown with did (how
	 * often they were worn, whether care is due), so that clients fetch
	 * them again.
	 *
	 * @param list<int> $itemIds
	 */
	public function touchItems(array $itemIds): void {
		foreach (array_chunk(array_values(array_unique($itemIds)), 500) as $chunk) {
			foreach ($this->db->select(Tables::ITEMS, ['id' => $chunk]) as $item) {
				$this->db->update(Tables::ITEMS, [
					'etag' => bin2hex(random_bytes(16)),
					'updated_at' => $this->time->nowMs(),
				], ['id' => (int)$item['id']]);
				$this->changes->changed((int)$item['wardrobe_id'], 'item', (string)$item['uuid']);
			}
		}
	}

	/**
	 * An item that is deleted leaves the events it is in. A care event
	 * that cared for nothing else goes with it.
	 */
	public function removeItem(int $itemId): void {
		$this->packing->removeItem($itemId);
		$entries = $this->db->select(Tables::WEAR_ITEMS, ['item_id' => $itemId]);
		$this->db->delete(Tables::WEAR_ITEMS, ['item_id' => $itemId]);
		$this->touchEvents(
			Tables::WEARS,
			'wear_event',
			array_map(static fn (array $row): int => (int)$row['wear_id'], $entries),
			array_values(array_unique(array_map(static fn (array $row): int => (int)$row['item_wardrobe_id'], $entries))),
		);

		$careIds = array_map(
			static fn (array $row): int => (int)$row['care_id'],
			$this->db->select(Tables::CARE_ITEMS, ['item_id' => $itemId]),
		);
		$this->db->delete(Tables::CARE_ITEMS, ['item_id' => $itemId]);
		$this->dropEmptyCares($careIds);
	}

	/**
	 * An outfit that is deleted is no longer what a wear event started
	 * from; what was worn stays.
	 */
	public function removeCombo(int $comboId): void {
		$this->packing->removeCombo($comboId);
		$wearIds = array_map(
			static fn (array $row): int => (int)$row['id'],
			$this->db->select(Tables::WEARS, ['combo_id' => $comboId]),
		);
		$this->db->update(Tables::WEARS, ['combo_id' => null], ['combo_id' => $comboId]);
		$this->touchEvents(Tables::WEARS, 'wear_event', $wearIds);
	}

	/**
	 * A wardrobe that is deleted takes its items out of the wear events
	 * of other wardrobes, and its own events no longer count for the
	 * items of others.
	 */
	public function removeWardrobe(int $wardrobeId): void {
		$wearIds = [];
		$worn = [];
		foreach ($this->db->select(Tables::WEAR_ITEMS, ['item_wardrobe_id' => $wardrobeId]) as $row) {
			if ((int)$row['wardrobe_id'] !== $wardrobeId) {
				$wearIds[] = (int)$row['wear_id'];
			}
		}
		$own = [];
		foreach ($this->db->select(Tables::WEAR_ITEMS, ['wardrobe_id' => $wardrobeId]) as $row) {
			if ((int)$row['item_wardrobe_id'] !== $wardrobeId) {
				$worn[] = (int)$row['item_id'];
				$own[(int)$row['wear_id']] = true;
			}
		}
		// Its own events are gone for those who saw them through an item.
		foreach (array_chunk(array_keys($own), 500) as $chunk) {
			foreach ($this->db->select(Tables::WEARS, ['id' => $chunk]) as $wear) {
				$this->tellWear($wear, true);
			}
		}
		$this->db->delete(Tables::WEAR_ITEMS, ['item_wardrobe_id' => $wardrobeId]);
		$this->db->delete(Tables::WEAR_ITEMS, ['wardrobe_id' => $wardrobeId]);
		$this->touchEvents(Tables::WEARS, 'wear_event', $wearIds);
		$this->touchItems($worn);

		$qb = $this->db->qb();
		$qb->select('id')->from(Tables::COMBOS);
		$this->db->where($qb, ['wardrobe_id' => $wardrobeId]);
		foreach ($this->db->rows($qb) as $combo) {
			$this->removeCombo((int)$combo['id']);
		}
	}

	/**
	 * The items that were cared for with a kind are counted anew when the
	 * kind begins or stops to reset the counter.
	 */
	public function kindChanged(int $kindId): void {
		$careIds = array_map(
			static fn (array $row): int => (int)$row['id'],
			$this->db->select(Tables::CARES, ['kind_id' => $kindId]),
		);
		$itemIds = [];
		foreach (array_chunk($careIds, 500) as $chunk) {
			foreach ($this->db->select(Tables::CARE_ITEMS, ['care_id' => $chunk]) as $row) {
				$itemIds[] = (int)$row['item_id'];
			}
		}
		$this->touchItems($itemIds);
	}

	/**
	 * Whether care is due depends on the item's category.
	 */
	public function categoryChanged(int $categoryId): void {
		$qb = $this->db->qb();
		$qb->select('id')->from(Tables::ITEMS);
		$this->db->where($qb, ['category_id' => $categoryId]);
		$this->touchItems(array_map(static fn (array $row): int => (int)$row['id'], $this->db->rows($qb)));
	}

	/**
	 * An item that moves to another wardrobe keeps its history
	 * (docs/spec.md §9). The wear events stay where they are and go on
	 * referring to it. The care events come along, since they are of the
	 * item's wardrobe: an event for this item alone moves, one that it
	 * shares with others is split. The kind of care is the one of the
	 * same name in the new wardrobe, made there if there is none.
	 */
	public function moveItem(int $itemId, int $fromId, int $toId): void {
		// A packing list holds things of its own wardrobe only.
		$this->packing->removeItem($itemId);
		$wearIds = array_map(
			static fn (array $row): int => (int)$row['wear_id'],
			$this->db->select(Tables::WEAR_ITEMS, ['item_id' => $itemId]),
		);
		$this->db->update(Tables::WEAR_ITEMS, ['item_wardrobe_id' => $toId], ['item_id' => $itemId]);
		$this->touchEvents(Tables::WEARS, 'wear_event', $wearIds, [$fromId]);

		$now = $this->time->nowMs();
		foreach ($this->db->select(Tables::CARE_ITEMS, ['item_id' => $itemId], ['id' => 'ASC']) as $careItem) {
			$care = $this->db->selectOne(Tables::CARES, ['id' => (int)$careItem['care_id']]);
			if ($care === null) {
				$this->db->delete(Tables::CARE_ITEMS, ['id' => (int)$careItem['id']]);
				continue;
			}
			$kindId = $this->kindIn($toId, (int)$care['kind_id']);
			if ($this->db->count(Tables::CARE_ITEMS, ['care_id' => (int)$care['id']]) === 1) {
				$this->db->update(Tables::CARES, [
					'wardrobe_id' => $toId,
					'kind_id' => $kindId,
					'etag' => bin2hex(random_bytes(16)),
					'updated_at' => $now,
				], ['id' => (int)$care['id']]);
				$this->db->update(Tables::CARE_ITEMS, ['wardrobe_id' => $toId], ['id' => (int)$careItem['id']]);
				$this->changes->deleted($fromId, 'care_event', (string)$care['uuid']);
				$this->changes->changed($toId, 'care_event', (string)$care['uuid']);
				continue;
			}
			$this->db->delete(Tables::CARE_ITEMS, ['id' => (int)$careItem['id']]);
			$this->touchEvents(Tables::CARES, 'care_event', [(int)$care['id']]);
			$uuid = Uuid::random();
			$newId = $this->db->insert(Tables::CARES, [
				'wardrobe_id' => $toId,
				'uuid' => $uuid,
				'etag' => bin2hex(random_bytes(16)),
				'created_at' => (int)$care['created_at'],
				'updated_at' => $now,
				'kind_id' => $kindId,
				'care_date' => (string)$care['care_date'],
				'note' => $care['note'] === null ? null : (string)$care['note'],
				'logged_by' => (string)$care['logged_by'],
				'items_hash' => null,
			]);
			$this->db->insert(Tables::CARE_ITEMS, [
				'wardrobe_id' => $toId,
				'care_id' => $newId,
				'item_id' => $itemId,
				'position' => 0,
			]);
			$this->changes->changed($toId, 'care_event', $uuid);
		}
		$this->refs->forget(Tables::CARES);
	}

	/**
	 * The kind of care of another wardrobe that stands for one of this:
	 * the one of the same name, or a new one like it.
	 */
	private function kindIn(int $wardrobeId, int $kindId): int {
		$kind = $this->db->selectOne(Tables::CARE_KINDS, ['id' => $kindId]);
		$name = $kind === null ? '' : (string)$kind['name'];
		$position = 0;
		foreach ($this->db->select(Tables::CARE_KINDS, ['wardrobe_id' => $wardrobeId]) as $candidate) {
			if (mb_strtolower((string)$candidate['name']) === mb_strtolower($name)) {
				return (int)$candidate['id'];
			}
			$position = max($position, (int)$candidate['position'] + 1);
		}
		$now = $this->time->nowMs();
		$uuid = Uuid::random();
		$id = $this->db->insert(Tables::CARE_KINDS, [
			'wardrobe_id' => $wardrobeId,
			'uuid' => $uuid,
			'etag' => bin2hex(random_bytes(16)),
			'created_at' => $now,
			'updated_at' => $now,
			'name' => $name,
			'resets_wear_counter' => $kind !== null && (bool)$kind['resets_wear_counter'],
			'position' => $position,
		]);
		$this->refs->forget(Tables::CARE_KINDS);
		$this->changes->changed($wardrobeId, 'care_kind', $uuid);
		return $id;
	}

	/**
	 * @param list<int> $careIds
	 */
	private function dropEmptyCares(array $careIds): void {
		$touch = [];
		foreach (array_unique($careIds) as $careId) {
			if ($this->db->count(Tables::CARE_ITEMS, ['care_id' => $careId]) > 0) {
				$touch[] = $careId;
				continue;
			}
			$care = $this->db->selectOne(Tables::CARES, ['id' => $careId]);
			if ($care !== null) {
				$this->db->delete(Tables::CARES, ['id' => $careId]);
				$this->changes->deleted((int)$care['wardrobe_id'], 'care_event', (string)$care['uuid']);
			}
		}
		$this->touchEvents(Tables::CARES, 'care_event', $touch);
		$this->refs->forget(Tables::CARES);
	}

	/**
	 * Tells those who see a wear event through an item of their wardrobe
	 * that it changed or is gone: the wardrobes of its items, and those
	 * that are named because an item of theirs was in it before.
	 *
	 * @param array<string, mixed> $wear the event's row
	 * @param list<int> $formerly wardrobes whose items were in the event
	 */
	public function tellWear(array $wear, bool $deleted, array $formerly = []): void {
		$home = $this->db->selectOne(Tables::WARDROBES, ['id' => (int)$wear['wardrobe_id']]);
		if ($home === null) {
			return;
		}
		$audience = array_fill_keys($formerly, true);
		foreach ($this->db->select(Tables::WEAR_ITEMS, ['wear_id' => (int)$wear['id']]) as $entry) {
			$audience[(int)$entry['item_wardrobe_id']] = true;
		}
		unset($audience[(int)$wear['wardrobe_id']]);
		// Of a plan only the owner of an item knows.
		$gone = $wear['status'] === 'worn' ? ChangeLog::GONE_ALL : ChangeLog::GONE_OWNER;
		foreach (array_keys($audience) as $wardrobeId) {
			$this->changes->told($wardrobeId, 'wear_event', (string)$wear['uuid'], (string)$home['uuid'], $deleted, $gone);
		}
	}

	/**
	 * @param list<int> $ids
	 * @param list<int> $formerly for wear events, wardrobes whose items were in them
	 */
	private function touchEvents(string $table, string $kind, array $ids, array $formerly = []): void {
		foreach (array_unique($ids) as $id) {
			$event = $this->db->selectOne($table, ['id' => $id]);
			if ($event === null) {
				continue;
			}
			$this->db->update($table, [
				'etag' => bin2hex(random_bytes(16)),
				'updated_at' => $this->time->nowMs(),
				// The items are no longer what was sent.
				'items_hash' => null,
			], ['id' => $id]);
			$this->changes->changed((int)$event['wardrobe_id'], $kind, (string)$event['uuid']);
			if ($table === Tables::WEARS) {
				$this->tellWear($event, false, $formerly);
			}
		}
	}
}

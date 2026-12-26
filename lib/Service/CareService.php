<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: Copyright 2026  Heinz Wiesinger, Amsterdam, The Netherlands
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Wardrobe\Service;

use OCA\Wardrobe\Access\AccessService;
use OCA\Wardrobe\Access\Viewer;
use OCA\Wardrobe\Access\WardrobeAccess;
use OCA\Wardrobe\Db\Db;
use OCA\Wardrobe\Db\Refs;
use OCA\Wardrobe\Db\Tables;
use OCA\Wardrobe\Http\ApiException;
use OCA\Wardrobe\Util\Input;
use OCA\Wardrobe\Util\Time;
use OCP\DB\QueryBuilder\IQueryBuilder;

/**
 * Care events (docs/spec.md §8): one or several items of a wardrobe, a
 * kind of care of that wardrobe, and a date. They are seen by who may
 * edit the wardrobe and by who logged them (Viewer::history()), with the
 * items they may see.
 */
class CareService extends EntityService {
	private const MAX_ITEMS = 200;

	/** @var list<int>|null the items of the body that is being written */
	private ?array $pending = null;

	public function __construct(
		Db $db,
		AccessService $access,
		Refs $refs,
		ChangeLog $changes,
		Time $time,
		private readonly ItemService $items,
		private readonly ItemEvents $events,
	) {
		parent::__construct($db, $access, $refs, $changes, $time);
	}

	#[\Override]
	public function kind(): string {
		return 'care_event';
	}

	#[\Override]
	protected function table(): string {
		return Tables::CARES;
	}

	#[\Override]
	protected function order(): array {
		return ['care_date' => 'DESC', 'id' => 'DESC'];
	}

	#[\Override]
	protected function sees(Viewer $viewer, array $row, WardrobeAccess $wardrobe): bool {
		return $viewer->history($wardrobe, (string)$row['logged_by']) && $this->visibleItems($viewer, (int)$row['id']) !== [];
	}

	/**
	 * Who may see an item may log care for it, as they may log wearing it
	 * (docs/decisions/0006), and correct what they logged. What others
	 * logged needs the permission to edit.
	 */
	#[\Override]
	protected function needWrite(Viewer $viewer, WardrobeAccess $wardrobe, ?array $existing): void {
		if ($existing !== null && $existing['logged_by'] !== $viewer->userId) {
			parent::needWrite($viewer, $wardrobe, $existing);
		}
	}

	/**
	 * The event is logged where its items are.
	 */
	#[\Override]
	protected function wardrobeFor(Viewer $viewer, array $body): ?WardrobeAccess {
		$first = is_array($body['items'] ?? null) ? ($body['items'][0] ?? null) : null;
		return is_string($first) ? ($this->items->find($viewer, $first)[1] ?? null) : null;
	}

	#[\Override]
	protected function validate(WardrobeAccess $wardrobe, Input $input, ?array $existing): array {
		$viewer = $this->access->viewer();
		$kindId = null;
		$kind = $input->uuid('kind', true);
		if ($kind !== null) {
			$kindId = $this->refs->id(Tables::CARE_KINDS, $wardrobe->id, $kind);
			if ($kindId === null) {
				$input->error('kind', 'There is no such kind of care.');
			}
		}
		$before = $existing === null ? [] : $this->itemIds((int)$existing['id']);
		$ids = [];
		foreach ($input->list('items', self::MAX_ITEMS) ?? [] as $i => $uuid) {
			$found = is_string($uuid) ? $this->items->find($viewer, $uuid, $wardrobe->uuid) : null;
			if ($found === null) {
				$input->error("items.$i", 'There is no such item in the event\'s wardrobe.');
				continue;
			}
			$id = (int)$found[0]['id'];
			if (isset($ids[$id])) {
				$input->error("items.$i", 'An item is cared for once in an event.');
			} elseif ($found[0]['state'] === 'wanted' && !in_array($id, $before, true)) {
				$input->error("items.$i", 'An item that is wanted can\'t have been cared for.');
			}
			$ids[$id] = $id;
		}
		// What the writer can't see stays as it is.
		foreach ($before as $id) {
			$item = $this->items->row($id);
			if (!isset($ids[$id]) && $item !== null && $viewer->item($item) === null) {
				$ids[$id] = $id;
			}
		}
		$ids = array_values($ids);
		if ($ids === [] && $input->errors() === []) {
			$input->error('items', 'Is required.');
		}
		$this->pending = $ids;
		return [
			'kind_id' => $kindId,
			'care_date' => $input->date('date') ?? ($existing === null
				? gmdate('Y-m-d', intdiv($this->time->nowMs(), 1000))
				: (string)$existing['care_date']),
			'note' => $input->string('note', false, 10_000),
			'logged_by' => $existing === null ? $viewer->userId : (string)$existing['logged_by'],
			'items_hash' => sha1(json_encode($ids, JSON_THROW_ON_ERROR)),
		];
	}

	#[\Override]
	protected function afterPut(array $row, ?array $existing, WardrobeAccess $wardrobe, Input $input): void {
		$careId = (int)$row['id'];
		$old = $existing === null ? [] : $this->itemIds($careId);
		$this->db->delete(Tables::CARE_ITEMS, ['care_id' => $careId]);
		foreach ($this->pending ?? [] as $position => $itemId) {
			$this->db->insert(Tables::CARE_ITEMS, [
				'wardrobe_id' => $wardrobe->id,
				'care_id' => $careId,
				'item_id' => $itemId,
				'position' => $position,
			]);
		}
		if ($existing === null
			|| $existing['items_hash'] !== $row['items_hash']
			|| $existing['care_date'] !== $row['care_date']
			|| (int)$existing['kind_id'] !== (int)$row['kind_id']) {
			$this->events->touchItems([...$old, ...($this->pending ?? [])]);
			$this->items->forgetIndex();
		}
	}

	#[\Override]
	protected function afterDelete(array $row, WardrobeAccess $wardrobe): void {
		$old = $this->itemIds((int)$row['id']);
		$this->db->delete(Tables::CARE_ITEMS, ['care_id' => (int)$row['id']]);
		$this->events->touchItems($old);
		$this->items->forgetIndex();
	}

	#[\Override]
	protected function fields(array $row, WardrobeAccess $wardrobe): array {
		return [
			'items' => array_map(
				static fn (array $item): string => (string)$item['uuid'],
				$this->visibleItems($this->access->viewer(), (int)$row['id']),
			),
			'kind' => $this->refs->uuid(Tables::CARE_KINDS, $wardrobe->id, $row['kind_id']),
			'date' => (string)$row['care_date'],
			'note' => $row['note'] === null ? null : (string)$row['note'],
			'logged_by' => (string)$row['logged_by'],
		];
	}

	/**
	 * `item` narrows to the events of one item, `kind` to one kind of
	 * care, `from` and `to` to dates.
	 */
	#[\Override]
	protected function filter(IQueryBuilder $qb, array $query, array $wardrobes): void {
		foreach (['item' => [Tables::ITEMS, null], 'kind' => [Tables::CARE_KINDS, 'kind_id']] as $name => [$table, $column]) {
			$uuid = $query[$name] ?? null;
			if ($uuid === null || $uuid === '') {
				continue;
			}
			$ids = [];
			foreach ($wardrobes as $wardrobe) {
				$id = $this->refs->id($table, $wardrobe->id, $uuid);
				if ($id !== null) {
					$ids[] = $id;
				}
			}
			if ($column === null) {
				$ids = array_values(array_unique(array_map(
					static fn (array $row): int => (int)$row['care_id'],
					$this->db->select(Tables::CARE_ITEMS, ['item_id' => $ids]),
				)));
				$column = 'id';
			}
			$this->db->where($qb, [$column => $ids]);
		}
		foreach (['from' => 'gte', 'to' => 'lte'] as $name => $compare) {
			$date = $query[$name] ?? null;
			if ($date === null || $date === '') {
				continue;
			}
			if (!Time::isDate($date)) {
				throw ApiException::badRequest("$name must be a date like 2026-12-15.");
			}
			$qb->andWhere($qb->expr()->$compare('care_date', $qb->createNamedParameter($date)));
		}
	}

	/**
	 * @return list<int>
	 */
	private function itemIds(int $careId): array {
		return array_map(
			static fn (array $row): int => (int)$row['item_id'],
			$this->db->select(Tables::CARE_ITEMS, ['care_id' => $careId], ['position' => 'ASC', 'id' => 'ASC']),
		);
	}

	/**
	 * @return list<array<string, mixed>> the rows of the items
	 */
	private function visibleItems(Viewer $viewer, int $careId): array {
		$items = [];
		foreach ($this->itemIds($careId) as $itemId) {
			$item = $this->items->row($itemId);
			if ($item !== null && $viewer->item($item) !== null) {
				$items[] = $item;
			}
		}
		return $items;
	}
}

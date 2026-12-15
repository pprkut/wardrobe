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
use OCA\Wardrobe\Util\Input;
use OCA\Wardrobe\Util\Time;
use OCP\DB\QueryBuilder\IQueryBuilder;

/**
 * Conditions (docs/spec.md §5): dated remarks on an item. They are seen
 * by whoever may see their item.
 */
class ConditionService extends EntityService {
	public const KINDS = ['damaged', 'no_longer_fits', 'other'];

	public function __construct(
		Db $db,
		AccessService $access,
		Refs $refs,
		ChangeLog $changes,
		Time $time,
		private readonly ItemService $items,
	) {
		parent::__construct($db, $access, $refs, $changes, $time);
	}

	#[\Override]
	public function kind(): string {
		return 'condition';
	}

	#[\Override]
	protected function table(): string {
		return Tables::CONDITIONS;
	}

	#[\Override]
	protected function order(): array {
		return ['since' => 'DESC', 'id' => 'DESC'];
	}

	#[\Override]
	protected function sees(Viewer $viewer, array $row, WardrobeAccess $wardrobe): bool {
		$item = $this->items->row((int)$row['item_id']);
		return $item !== null && $viewer->item($item) !== null;
	}

	#[\Override]
	protected function wardrobeFor(Viewer $viewer, array $body): ?WardrobeAccess {
		return is_string($body['item'] ?? null) ? ($this->items->find($viewer, $body['item'])[1] ?? null) : null;
	}

	#[\Override]
	protected function validate(WardrobeAccess $wardrobe, Input $input, ?array $existing): array {
		$itemId = null;
		$item = $input->uuid('item', true);
		if ($item !== null) {
			$itemId = $this->refs->id(Tables::ITEMS, $wardrobe->id, $item);
			if ($itemId === null) {
				$input->error('item', 'There is no such item.');
			} elseif ($existing !== null && (int)$existing['item_id'] !== $itemId) {
				$input->error('item', 'A condition stays with its item.');
			}
		}
		$since = $input->date('since') ?? ($existing === null
			? gmdate('Y-m-d', intdiv($this->time->nowMs(), 1000))
			: (string)$existing['since']);
		$resolved = $input->date('resolved_at');
		if ($resolved !== null && $resolved < $since) {
			$input->error('resolved_at', 'Can\'t be before the condition began.');
		}
		return [
			'item_id' => $itemId,
			'kind' => $input->enum('kind', self::KINDS, true),
			'since' => $since,
			'note' => $input->string('note', false, 10_000),
			'resolved_at' => $resolved,
		];
	}

	#[\Override]
	protected function fields(array $row, WardrobeAccess $wardrobe): array {
		return [
			'item' => $this->refs->uuid(Tables::ITEMS, $wardrobe->id, $row['item_id']),
			'kind' => (string)$row['kind'],
			'since' => (string)$row['since'],
			'note' => $row['note'] === null ? null : (string)$row['note'],
			'resolved_at' => $row['resolved_at'] === null ? null : (string)$row['resolved_at'],
		];
	}

	/**
	 * `item` narrows to the conditions of one item, `open=true` to those
	 * that are not resolved.
	 */
	#[\Override]
	protected function filter(IQueryBuilder $qb, array $query, array $wardrobes): void {
		$item = $query['item'] ?? null;
		if ($item !== null && $item !== '') {
			$ids = [];
			foreach ($wardrobes as $wardrobe) {
				$id = $this->refs->id(Tables::ITEMS, $wardrobe->id, $item);
				if ($id !== null) {
					$ids[] = $id;
				}
			}
			$this->db->where($qb, ['item_id' => $ids]);
		}
		if (in_array($query['open'] ?? null, ['true', '1', true], true)) {
			$this->db->where($qb, ['resolved_at' => null]);
		}
	}

	#[\Override]
	protected function afterPut(array $row, ?array $existing, WardrobeAccess $wardrobe, Input $input): void {
		$this->touchItem($row);
	}

	#[\Override]
	protected function afterDelete(array $row, WardrobeAccess $wardrobe): void {
		// Photos of the damage stay, as photos of the item.
		foreach ($this->db->select(Tables::PHOTOS, ['condition_id' => (int)$row['id']]) as $photo) {
			$this->db->update(Tables::PHOTOS, [
				'condition_id' => null,
				'etag' => bin2hex(random_bytes(16)),
				'updated_at' => $this->time->nowMs(),
			], ['id' => (int)$photo['id']]);
			$this->changes->changed($wardrobe->id, 'photo', (string)$photo['uuid']);
		}
		$this->touchItem($row);
	}

	/**
	 * An item is shown with the number of its open conditions.
	 *
	 * @param array<string, mixed> $row
	 */
	private function touchItem(array $row): void {
		$item = $this->items->row((int)$row['item_id']);
		if ($item !== null) {
			$this->items->touch($item);
		}
	}
}

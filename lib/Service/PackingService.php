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
use OCA\Wardrobe\Util\Uuid;
use OCP\DB\QueryBuilder\IQueryBuilder;

/**
 * Packing lists (docs/spec.md §8): a name, optional dates, and items and
 * combos with a mark for what is packed.
 *
 * A list holds things of its own wardrobe only
 * (docs/decisions/0011-calendar-packing-statistics.md), and is seen by
 * whoever may see that wardrobe. A member is shown to those for whom
 * the thing itself exists: a combo with an item of another wardrobe
 * that the viewer may not see is not on the list for them.
 */
class PackingService extends EntityService {
	public const KINDS = ['item', 'combo'];
	private const MAX_MEMBERS = 500;

	/** @var list<array<string, scalar|null>>|null the members of the body that is being written */
	private ?array $pending = null;

	public function __construct(
		Db $db,
		AccessService $access,
		Refs $refs,
		ChangeLog $changes,
		Time $time,
		private readonly ComboService $combos,
	) {
		parent::__construct($db, $access, $refs, $changes, $time);
	}

	#[\Override]
	public function kind(): string {
		return 'packing_list';
	}

	#[\Override]
	protected function table(): string {
		return Tables::PACKING;
	}

	#[\Override]
	protected function order(): array {
		return ['name' => 'ASC', 'id' => 'ASC'];
	}

	#[\Override]
	protected function validate(WardrobeAccess $wardrobe, Input $input, ?array $existing): array {
		$viewer = $this->access->viewer();
		$from = $input->date('from');
		$to = $input->date('to');
		if ($from !== null && $to !== null && $to < $from) {
			$input->error('to', 'Can\'t be before the first day.');
		}

		$members = [];
		$ids = [];
		$things = [];
		foreach ($input->list('members', self::MAX_MEMBERS) ?? [] as $i => $entry) {
			if (!is_array($entry) || ($entry !== [] && array_is_list($entry))) {
				$input->error("members.$i", 'Must be an object.');
				continue;
			}
			$member = new Input($entry, "members.$i.");
			$values = $this->member($viewer, $wardrobe, $member);
			if (isset($ids[(string)$values['uuid']])) {
				$member->error('id', 'Two members have this id.');
			}
			$ids[(string)$values['uuid']] = true;
			$thing = $values['kind'] . ':' . ($values['item_id'] ?? $values['combo_id'] ?? '');
			if (($values['item_id'] ?? $values['combo_id']) !== null) {
				if (isset($things[$thing])) {
					$member->error((string)$values['kind'], 'Is on the list already.');
				}
				$things[$thing] = true;
			}
			$input->adopt($member);
			$members[] = $values;
		}
		// What the writer can't see stays on the list, and where it was.
		foreach ($existing === null ? [] : $this->membersOf((int)$existing['id']) as $position => $member) {
			if ($this->shown($viewer, $member, $wardrobe) === null && !isset($ids[(string)$member['uuid']])) {
				array_splice($members, min($position, count($members)), 0, [[
					'uuid' => (string)$member['uuid'],
					'kind' => (string)$member['kind'],
					'item_id' => $member['item_id'] === null ? null : (int)$member['item_id'],
					'combo_id' => $member['combo_id'] === null ? null : (int)$member['combo_id'],
					'packed' => (bool)$member['packed'],
				]]);
			}
		}
		$this->pending = $members;

		return [
			'name' => $input->string('name', true),
			'date_from' => $from,
			'date_to' => $to,
			'note' => $input->string('note', false, 10_000),
			'members_hash' => sha1(json_encode($members, JSON_THROW_ON_ERROR)),
		];
	}

	/**
	 * `mine`: only the lists of the viewer's own wardrobe and of the
	 * wardrobes they merged.
	 *
	 * @param array<string, mixed> $query
	 * @param list<WardrobeAccess> $wardrobes
	 */
	#[\Override]
	protected function filter(IQueryBuilder $qb, array $query, array $wardrobes): void {
		if (in_array($query['mine'] ?? null, ['true', '1', true], true)) {
			$ids = [];
			foreach ($wardrobes as $wardrobe) {
				if ($wardrobe->isOwn() || $wardrobe->merged) {
					$ids[] = $wardrobe->id;
				}
			}
			$this->db->where($qb, ['wardrobe_id' => $ids]);
		}
	}

	/**
	 * The columns of a member, or what is wrong with it.
	 *
	 * @return array{uuid: string, kind: ?string, item_id: ?int, combo_id: ?int, packed: bool}
	 */
	private function member(Viewer $viewer, WardrobeAccess $wardrobe, Input $member): array {
		$kind = $member->enum('type', self::KINDS, true);
		$itemId = null;
		$comboId = null;
		if ($kind === 'item') {
			$uuid = $member->uuid('item', true);
			if ($uuid !== null) {
				$row = $this->db->selectOne(Tables::ITEMS, ['wardrobe_id' => $wardrobe->id, 'uuid' => $uuid]);
				if ($row === null || $viewer->item($row) === null) {
					$member->error('item', 'There is no such item in the list\'s wardrobe.');
				} else {
					$itemId = (int)$row['id'];
				}
			}
		} elseif ($kind === 'combo') {
			$uuid = $member->uuid('combo', true);
			if ($uuid !== null) {
				$found = $this->combos->find($viewer, $uuid, $wardrobe->uuid);
				if ($found === null) {
					$member->error('combo', 'There is no such combo in the list\'s wardrobe.');
				} else {
					$comboId = (int)$found[0]['id'];
				}
			}
		}
		return [
			'uuid' => $member->uuid('id') ?? Uuid::random(),
			'kind' => $kind,
			'item_id' => $itemId,
			'combo_id' => $comboId,
			'packed' => $member->bool('packed'),
		];
	}

	#[\Override]
	protected function afterPut(array $row, ?array $existing, WardrobeAccess $wardrobe, Input $input): void {
		if ($existing !== null && $existing['members_hash'] === $row['members_hash']) {
			return;
		}
		$this->db->delete(Tables::PACKING_MEMBERS, ['packing_id' => (int)$row['id']]);
		foreach ($this->pending ?? [] as $position => $member) {
			$this->db->insert(Tables::PACKING_MEMBERS, $member + [
				'wardrobe_id' => $wardrobe->id,
				'packing_id' => (int)$row['id'],
				'position' => $position,
			]);
		}
		$this->pending = null;
	}

	#[\Override]
	protected function afterDelete(array $row, WardrobeAccess $wardrobe): void {
		$this->db->delete(Tables::PACKING_MEMBERS, ['packing_id' => (int)$row['id']]);
	}

	#[\Override]
	protected function fields(array $row, WardrobeAccess $wardrobe): array {
		$viewer = $this->access->viewer();
		$members = [];
		foreach ($this->membersOf((int)$row['id']) as $member) {
			$uuid = $this->shown($viewer, $member, $wardrobe);
			if ($uuid === null) {
				continue;
			}
			$members[] = [
				'id' => (string)$member['uuid'],
				'type' => (string)$member['kind'],
				'item' => $member['kind'] === 'item' ? $uuid : null,
				'combo' => $member['kind'] === 'combo' ? $uuid : null,
				'packed' => (bool)$member['packed'],
			];
		}
		return [
			'name' => (string)$row['name'],
			'from' => $row['date_from'] === null ? null : (string)$row['date_from'],
			'to' => $row['date_to'] === null ? null : (string)$row['date_to'],
			'note' => $row['note'] === null ? null : (string)$row['note'],
			'members' => $members,
		];
	}

	/**
	 * Who doesn't see all that is on a list has another version of it,
	 * which changes when a combo comes to exist for them or ceases to.
	 * So nothing is written to the list then: that would tell its other
	 * readers of something that is hidden from them.
	 */
	#[\Override]
	protected function etag(array $row): string {
		$viewer = $this->access->viewer();
		$wardrobe = $viewer->wardrobe((int)$row['wardrobe_id']);
		if ($wardrobe === null) {
			throw ApiException::notFound();
		}
		$shown = [];
		$hidden = false;
		foreach ($this->membersOf((int)$row['id']) as $member) {
			if ($this->shown($viewer, $member, $wardrobe) === null) {
				$hidden = true;
			} else {
				$shown[] = (string)$member['uuid'];
			}
		}
		return $hidden ? md5($row['etag'] . ' ' . implode(' ', $shown)) : (string)$row['etag'];
	}

	/**
	 * @return list<array<string, mixed>>
	 */
	private function membersOf(int $listId): array {
		return $this->db->select(Tables::PACKING_MEMBERS, ['packing_id' => $listId], ['position' => 'ASC', 'id' => 'ASC']);
	}

	/**
	 * The id of the item or the combo of a member, if it exists for the
	 * viewer.
	 *
	 * @param array<string, mixed> $member
	 */
	private function shown(Viewer $viewer, array $member, WardrobeAccess $wardrobe): ?string {
		if ($member['kind'] === 'item') {
			$item = $member['item_id'] === null ? null : $this->db->selectOne(Tables::ITEMS, ['id' => (int)$member['item_id']]);
			return $item === null || $viewer->item($item) === null ? null : (string)$item['uuid'];
		}
		$uuid = $this->refs->uuid(Tables::COMBOS, $wardrobe->id, $member['combo_id']);
		return $uuid === null || $this->combos->find($viewer, $uuid, $wardrobe->uuid) === null ? null : $uuid;
	}
}

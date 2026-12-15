<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: Copyright 2026  Heinz Wiesinger, Amsterdam, The Netherlands
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Wardrobe\Service;

use OCA\Wardrobe\Access\AccessService;
use OCA\Wardrobe\Access\Permission;
use OCA\Wardrobe\Access\Viewer;
use OCA\Wardrobe\Access\WardrobeAccess;
use OCA\Wardrobe\Db\Db;
use OCA\Wardrobe\Db\Refs;
use OCA\Wardrobe\Db\Tables;
use OCA\Wardrobe\Http\ApiException;
use OCA\Wardrobe\Http\Preconditions;
use OCA\Wardrobe\Util\Input;
use OCA\Wardrobe\Util\Page;
use OCA\Wardrobe\Util\Time;
use OCA\Wardrobe\Util\Uuid;
use OCP\AppFramework\Http;
use OCP\DB\QueryBuilder\IQueryBuilder;

/**
 * What the services of the simple entities share: entities that belong
 * to one wardrobe and are seen by whoever may see that wardrobe as a
 * whole (layers, storage places, kinds of care, categories and their
 * attributes).
 *
 * Every read and write here starts from the Viewer: the rows come from
 * the wardrobes it names and from nowhere else.
 */
abstract class EntityService {
	public function __construct(
		protected readonly Db $db,
		protected readonly AccessService $access,
		protected readonly Refs $refs,
		protected readonly ChangeLog $changes,
		protected readonly Time $time,
	) {
	}

	/** The name of the kind of entity, as the change feed and the errors say it. */
	abstract public function kind(): string;

	abstract protected function table(): string;

	/**
	 * The values of the columns for a body, or what is wrong with it.
	 *
	 * @param array<string, mixed>|null $existing the row that is replaced
	 * @return array<string, scalar|null>
	 */
	abstract protected function validate(WardrobeAccess $wardrobe, Input $input, ?array $existing): array;

	/**
	 * The entity as the API shows it, without what all entities share.
	 *
	 * @param array<string, mixed> $row
	 * @return array<string, mixed>
	 */
	abstract protected function fields(array $row, WardrobeAccess $wardrobe): array;

	/**
	 * @return array<string, 'ASC'|'DESC'>
	 */
	protected function order(): array {
		return ['position' => 'ASC', 'id' => 'ASC'];
	}

	/**
	 * Narrows a list by the query of the request.
	 *
	 * @param array<string, mixed> $query
	 * @param list<WardrobeAccess> $wardrobes the wardrobes the list is taken from
	 */
	protected function filter(IQueryBuilder $qb, array $query, array $wardrobes): void {
	}

	/**
	 * Whether the viewer may see a row of a wardrobe they may see. The
	 * entities of the lists are seen with their wardrobe; what hangs on an
	 * item asks the access check about the item.
	 *
	 * @param array<string, mixed> $row
	 */
	protected function sees(Viewer $viewer, array $row, WardrobeAccess $wardrobe): bool {
		return true;
	}

	/**
	 * Refuses who may see the wardrobe but not make, replace or delete
	 * this in it.
	 *
	 * @param array<string, mixed>|null $existing the row that is replaced or deleted
	 */
	protected function needWrite(Viewer $viewer, WardrobeAccess $wardrobe, ?array $existing): void {
		AccessService::need($wardrobe, Permission::Edit);
	}

	/**
	 * The wardrobe a new entity belongs in when the body doesn't name
	 * one: null for the viewer's own.
	 *
	 * @param array<string, mixed> $body
	 */
	protected function wardrobeFor(Viewer $viewer, array $body): ?WardrobeAccess {
		return null;
	}

	/**
	 * After a row was made or changed, in the same transaction.
	 *
	 * @param array<string, mixed> $row
	 * @param array<string, mixed>|null $existing
	 */
	protected function afterPut(array $row, ?array $existing, WardrobeAccess $wardrobe, Input $input): void {
	}

	/**
	 * Before a row is deleted, in the same transaction: the place to
	 * refuse.
	 *
	 * @param array<string, mixed> $row
	 */
	protected function beforeDelete(array $row, WardrobeAccess $wardrobe): void {
	}

	/**
	 * @param array<string, mixed> $row
	 */
	protected function afterDelete(array $row, WardrobeAccess $wardrobe): void {
	}

	/**
	 * The rows of a list, before paging: the place to filter and sort by
	 * what a query can't.
	 *
	 * @param list<array<string, mixed>> $rows
	 * @param array<string, mixed> $query
	 * @param array<int, WardrobeAccess> $wardrobes by id
	 * @return list<array<string, mixed>>
	 */
	protected function refine(array $rows, array $query, array $wardrobes): array {
		return $rows;
	}

	/**
	 * @param array<string, mixed> $query the query of the request
	 * @return array{items: list<array<string, mixed>>, next_cursor: ?string}
	 */
	public function list(Viewer $viewer, array $query): array {
		$wardrobes = $this->wardrobesOf($viewer, $query['wardrobe'] ?? null);
		$byId = [];
		foreach ($wardrobes as $wardrobe) {
			$byId[$wardrobe->id] = $wardrobe;
		}
		$qb = $this->db->qb();
		$qb->select('*')->from($this->table());
		$this->db->where($qb, ['wardrobe_id' => array_keys($byId)]);
		$this->filter($qb, $query, $wardrobes);
		foreach ($this->order() as $column => $direction) {
			$qb->addOrderBy($column, $direction);
		}
		$rows = $this->db->rows($qb);
		// The viewer's own wardrobe first, then the others, each in order.
		$position = array_flip(array_keys($byId));
		usort($rows, static fn (array $a, array $b): int => $position[(int)$a['wardrobe_id']] <=> $position[(int)$b['wardrobe_id']]);
		$rows = array_values(array_filter(
			$rows,
			fn (array $row): bool => $this->sees($viewer, $row, $byId[(int)$row['wardrobe_id']]),
		));
		$rows = $this->refine($rows, $query, $byId);
		return Page::slice(
			array_map(fn (array $row): array => $this->present($row, $byId[(int)$row['wardrobe_id']]), $rows),
			$query['limit'] ?? null,
			$query['cursor'] ?? null,
		);
	}

	/**
	 * @return array<string, mixed>
	 */
	public function get(Viewer $viewer, string $uuid, mixed $wardrobeUuid = null): array {
		[$row, $wardrobe] = $this->find($viewer, $uuid, $wardrobeUuid) ?? throw ApiException::notFound();
		return $this->present($row, $wardrobe);
	}

	/**
	 * Makes or replaces an entity. It is made in the wardrobe the body
	 * names, or else in the viewer's own.
	 *
	 * @param array<string, mixed> $body
	 * @return array{0: array<string, mixed>, 1: bool} the entity, and whether it was made now
	 */
	public function put(Viewer $viewer, string $uuid, array $body, Preconditions $preconditions): array {
		Uuid::require($uuid);
		$wardrobeUuid = $body['wardrobe'] ?? null;
		if ($wardrobeUuid !== null) {
			$wardrobe = is_string($wardrobeUuid) ? $viewer->wardrobeByUuid($wardrobeUuid) : null;
			if ($wardrobe === null) {
				throw ApiException::validation(['wardrobe' => 'There is no such wardrobe.']);
			}
		} else {
			$wardrobe = ($this->find($viewer, $uuid)[1] ?? null) ?? $this->wardrobeFor($viewer, $body) ?? $viewer->own();
		}

		return $this->db->transaction(function () use ($viewer, $uuid, $body, $wardrobe, $preconditions): array {
			$existing = $this->db->selectOne($this->table(), ['wardrobe_id' => $wardrobe->id, 'uuid' => $uuid]);
			$this->needWrite($viewer, $wardrobe, $existing);
			if ($existing !== null && !$this->sees($viewer, $existing, $wardrobe)) {
				// The id is taken by something the viewer may not see.
				throw new ApiException(Http::STATUS_FORBIDDEN, 'forbidden', 'You may not change this.');
			}
			$preconditions->check(
				$existing === null ? null : $this->etag($existing),
				fn (): ?array => $existing === null ? null : $this->present($existing, $wardrobe),
			);
			$input = new Input($body);
			$values = $this->validate($wardrobe, $input, $existing);
			$input->check();

			$now = $this->time->nowMs();
			if ($existing === null) {
				$this->db->insert($this->table(), $values + [
					'wardrobe_id' => $wardrobe->id,
					'uuid' => $uuid,
					'etag' => bin2hex(random_bytes(16)),
					'created_at' => $now,
					'updated_at' => $now,
				]);
			} else {
				$changed = array_filter(
					$values,
					static fn (mixed $value, string $column): bool => !self::same($value, $existing[$column] ?? null),
					ARRAY_FILTER_USE_BOTH,
				);
				if ($changed === []) {
					return [$this->present($existing, $wardrobe), false];
				}
				$this->db->update($this->table(), $changed + [
					'etag' => bin2hex(random_bytes(16)),
					'updated_at' => $now,
				], ['id' => (int)$existing['id']]);
			}
			$this->refs->forget($this->table());
			$row = $this->db->selectOne($this->table(), ['wardrobe_id' => $wardrobe->id, 'uuid' => $uuid]) ?? [];
			$this->afterPut($row, $existing, $wardrobe, $input);
			// After what belongs to the entity is stored: the log looks
			// at it.
			$this->changes->changed($wardrobe->id, $this->kind(), $uuid);
			return [$this->present($row, $wardrobe), $existing === null];
		});
	}

	public function delete(Viewer $viewer, string $uuid, mixed $wardrobeUuid, Preconditions $preconditions): void {
		[$row, $wardrobe] = $this->find($viewer, $uuid, $wardrobeUuid) ?? throw ApiException::notFound();
		$this->needWrite($viewer, $wardrobe, $row);
		$this->db->transaction(function () use ($row, $wardrobe, $preconditions): void {
			$preconditions->check($this->etag($row), fn (): array => $this->present($row, $wardrobe));
			$count = $this->usedBy((int)$row['id']);
			if ($count > 0) {
				throw new ApiException(
					Http::STATUS_CONFLICT,
					'in_use',
					'This ' . str_replace('_', ' ', $this->kind()) . ' is in use and can\'t be deleted.',
					[],
					['count' => $count],
				);
			}
			$this->beforeDelete($row, $wardrobe);
			$this->db->delete($this->table(), ['id' => (int)$row['id']]);
			$this->refs->forget($this->table());
			$this->changes->deleted($wardrobe->id, $this->kind(), (string)$row['uuid']);
			$this->afterDelete($row, $wardrobe);
		});
	}

	/**
	 * The entity of an id that the viewer may see, with its wardrobe. If
	 * several wardrobes have the id, the viewer's own wins, then the
	 * others in their order (docs/decisions/0002).
	 *
	 * @return array{0: array<string, mixed>, 1: WardrobeAccess}|null
	 */
	public function find(Viewer $viewer, string $uuid, mixed $wardrobeUuid = null): ?array {
		$wardrobes = $this->wardrobesOf($viewer, $wardrobeUuid);
		$rows = [];
		foreach ($this->db->select($this->table(), [
			'uuid' => $uuid,
			'wardrobe_id' => array_map(static fn (WardrobeAccess $wardrobe): int => $wardrobe->id, $wardrobes),
		]) as $row) {
			$rows[(int)$row['wardrobe_id']] = $row;
		}
		foreach ($wardrobes as $wardrobe) {
			if (isset($rows[$wardrobe->id]) && $this->sees($viewer, $rows[$wardrobe->id], $wardrobe)) {
				return [$rows[$wardrobe->id], $wardrobe];
			}
		}
		return null;
	}

	/**
	 * @param array<string, mixed> $row
	 * @return array<string, mixed>
	 */
	public function present(array $row, WardrobeAccess $wardrobe): array {
		return ['id' => (string)$row['uuid'], 'wardrobe' => $wardrobe->uuid]
			+ $this->fields($row, $wardrobe)
			+ [
				'created_at' => Time::format((int)$row['created_at']),
				'updated_at' => Time::format((int)$row['updated_at']),
				'etag' => $this->etag($row),
			];
	}

	/**
	 * The etag of the entity as the viewer sees it. Of an entity that
	 * isn't the same for everyone, or that shows something of another,
	 * it is more than what the row has.
	 *
	 * @param array<string, mixed> $row
	 */
	protected function etag(array $row): string {
		return (string)$row['etag'];
	}

	/**
	 * How many rows refer to one of this table.
	 */
	protected function usedBy(int $id): int {
		$count = 0;
		foreach (Tables::USED_BY[$this->table()] ?? [] as [$table, $column]) {
			$count += $this->db->count($table, [$column => $id]);
		}
		return $count;
	}

	/**
	 * The wardrobes the viewer may see as a whole, or the one a request
	 * names among them. A wardrobe the viewer may not see is like one
	 * that doesn't exist: it has nothing in it.
	 *
	 * @return list<WardrobeAccess>
	 */
	protected function wardrobesOf(Viewer $viewer, mixed $wardrobeUuid): array {
		if ($wardrobeUuid === null || $wardrobeUuid === '') {
			return $viewer->wardrobes();
		}
		$wardrobe = is_string($wardrobeUuid) ? $viewer->wardrobeByUuid($wardrobeUuid) : null;
		return $wardrobe === null ? [] : [$wardrobe];
	}

	/**
	 * The position of a new entity when the body gives none: after the
	 * last one.
	 */
	protected function nextPosition(WardrobeAccess $wardrobe): int {
		$qb = $this->db->qb();
		$qb->select($qb->func()->max('position'))->from($this->table());
		$this->db->where($qb, ['wardrobe_id' => $wardrobe->id]);
		$max = array_values($this->db->rows($qb)[0] ?? [])[0] ?? null;
		return $max === null ? 0 : (int)$max + 1;
	}

	/**
	 * Refuses a parent that is the entity itself or one of its
	 * descendants.
	 *
	 * @param array<string, mixed>|null $existing
	 */
	protected function checkNoCycle(Input $input, string $key, ?int $parentId, ?array $existing): void {
		if ($parentId === null || $existing === null) {
			return;
		}
		$seen = [];
		$current = $parentId;
		while ($current !== null && !isset($seen[$current])) {
			if ($current === (int)$existing['id']) {
				$input->error($key, 'Can\'t be the ' . str_replace('_', ' ', $this->kind()) . ' itself or one below it.');
				return;
			}
			$seen[$current] = true;
			$row = $this->db->selectOne($this->table(), ['id' => $current]);
			$current = $row === null || $row['parent_id'] === null ? null : (int)$row['parent_id'];
		}
	}

	private static function same(mixed $new, mixed $old): bool {
		if ($new === null || $old === null) {
			return $new === $old;
		}
		if (is_bool($new)) {
			return $new === (bool)$old;
		}
		return (string)$new === (string)$old;
	}
}

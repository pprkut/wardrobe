<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: Copyright 2026  Heinz Wiesinger, Amsterdam, The Netherlands
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Wardrobe\Db;

use OCP\DB\Exception as DbException;
use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\IDBConnection;

/**
 * A thin layer over Nextcloud's query builder, which is the only way the
 * app talks to the database (AGENTS.md): rows are arrays, and the types of
 * parameters follow from their values.
 *
 * This class knows nothing about who may see what. Queries that return
 * anything to a user are built by services that ask the AccessService.
 */
class Db {
	public function __construct(
		private readonly IDBConnection $connection,
	) {
	}

	public function qb(): IQueryBuilder {
		return $this->connection->getQueryBuilder();
	}

	/**
	 * @param array<string, scalar|null> $values
	 * @return int the id of the new row
	 */
	public function insert(string $table, array $values): int {
		$qb = $this->qb();
		$qb->insert($table);
		foreach ($values as $column => $value) {
			$qb->setValue($column, $qb->createNamedParameter($value, self::type($value)));
		}
		$qb->executeStatement();
		return $qb->getLastInsertId();
	}

	/**
	 * @param array<string, scalar|null> $values
	 * @param array<string, scalar|null|list<int>|list<string>> $where
	 */
	public function update(string $table, array $values, array $where): int {
		if ($values === []) {
			return 0;
		}
		$qb = $this->qb();
		$qb->update($table);
		foreach ($values as $column => $value) {
			$qb->set($column, $qb->createNamedParameter($value, self::type($value)));
		}
		$this->where($qb, $where);
		return $qb->executeStatement();
	}

	/**
	 * @param array<string, scalar|null|list<int>|list<string>> $where
	 */
	public function delete(string $table, array $where): int {
		$qb = $this->qb();
		$qb->delete($table);
		$this->where($qb, $where);
		return $qb->executeStatement();
	}

	/**
	 * @param array<string, scalar|null|list<int>|list<string>> $where
	 * @param array<string, 'ASC'|'DESC'> $order
	 * @return list<array<string, mixed>>
	 */
	public function select(string $table, array $where = [], array $order = [], ?int $limit = null): array {
		$qb = $this->qb();
		$qb->select('*')->from($table);
		$this->where($qb, $where);
		foreach ($order as $column => $direction) {
			$qb->addOrderBy($column, $direction);
		}
		if ($limit !== null) {
			$qb->setMaxResults($limit);
		}
		return $this->rows($qb);
	}

	/**
	 * @param array<string, scalar|null|list<int>|list<string>> $where
	 * @return array<string, mixed>|null
	 */
	public function selectOne(string $table, array $where): ?array {
		return $this->select($table, $where, [], 1)[0] ?? null;
	}

	/**
	 * @param array<string, scalar|null|list<int>|list<string>> $where
	 */
	public function count(string $table, array $where = []): int {
		$qb = $this->qb();
		$qb->select($qb->func()->count('*', 'n'))->from($table);
		$this->where($qb, $where);
		return (int)($this->rows($qb)[0]['n'] ?? 0);
	}

	/**
	 * Adds conditions joined by AND: a scalar is compared for equality,
	 * null is IS NULL, a list is IN (an empty list matches nothing).
	 *
	 * @param array<string, scalar|null|list<int>|list<string>> $where
	 */
	public function where(IQueryBuilder $qb, array $where): void {
		foreach ($where as $column => $value) {
			if ($value === null) {
				$qb->andWhere($qb->expr()->isNull($column));
			} elseif (is_array($value)) {
				if ($value === []) {
					$qb->andWhere('1 = 0');
				} else {
					$type = is_int($value[0]) ? IQueryBuilder::PARAM_INT_ARRAY : IQueryBuilder::PARAM_STR_ARRAY;
					$qb->andWhere($qb->expr()->in($column, $qb->createNamedParameter($value, $type)));
				}
			} else {
				$qb->andWhere($qb->expr()->eq($column, $qb->createNamedParameter($value, self::type($value))));
			}
		}
	}

	/**
	 * @return list<array<string, mixed>>
	 */
	public function rows(IQueryBuilder $qb): array {
		$result = $qb->executeQuery();
		try {
			/** @var list<array<string, mixed>> $rows */
			$rows = $result->fetchAll();
			return $rows;
		} finally {
			$result->closeCursor();
		}
	}

	/**
	 * Runs a function in a transaction, or in the one that is already open.
	 *
	 * @template T
	 * @param callable(): T $work
	 * @return T
	 */
	public function transaction(callable $work): mixed {
		if ($this->connection->inTransaction()) {
			return $work();
		}
		$this->connection->beginTransaction();
		try {
			$result = $work();
			$this->connection->commit();
			return $result;
		} catch (\Throwable $e) {
			$this->connection->rollBack();
			throw $e;
		}
	}

	public static function isUniqueViolation(\Throwable $e): bool {
		return $e instanceof DbException && $e->getReason() === DbException::REASON_UNIQUE_CONSTRAINT_VIOLATION;
	}

	private static function type(mixed $value): int|string {
		return match (true) {
			is_int($value) => IQueryBuilder::PARAM_INT,
			is_bool($value) => IQueryBuilder::PARAM_BOOL,
			$value === null => IQueryBuilder::PARAM_NULL,
			default => IQueryBuilder::PARAM_STR,
		};
	}
}

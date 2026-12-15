<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: Copyright 2026  Heinz Wiesinger, Amsterdam, The Netherlands
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Wardrobe\Migration;

use Closure;
use OCA\Wardrobe\Db\Tables;
use OCP\DB\ISchemaWrapper;
use OCP\DB\Types;
use OCP\Migration\IOutput;
use OCP\Migration\SimpleMigrationStep;

/**
 * The change feed (docs/spec.md §10): a position that follows the order
 * in which changes become visible, and whom a change is told to when it
 * happened in a wardrobe they can't see.
 */
class Version000600Date20261215050000 extends SimpleMigrationStep {
	public function __construct(
		private readonly \OCP\IDBConnection $connection,
	) {
	}

	#[\Override]
	public function changeSchema(IOutput $output, Closure $schemaClosure, array $options): ?ISchemaWrapper {
		/** @var ISchemaWrapper $schema */
		$schema = $schemaClosure();

		$table = $schema->getTable(Tables::CHANGES);
		if (!$table->hasColumn('pos')) {
			// The place in the feed. Given under a lock, so that a change
			// with a lower position is never committed after one with a
			// higher position was read.
			$table->addColumn('pos', Types::BIGINT, ['notnull' => false]);
			// The id of the wardrobe the entity is in, when the row tells
			// another wardrobe about it; null when it is the row's own.
			$table->addColumn('home', Types::STRING, ['notnull' => false, 'length' => 36]);
			// JSON, for what doesn't exist for everybody who sees its
			// wardrobe: the sets of other wardrobes of which one was
			// enough, at some time, to see it.
			$table->addColumn('needs', Types::TEXT, ['notnull' => false]);
			$table->addIndex(['wardrobe_id', 'pos'], 'wdr_changes_pos');
		}

		if (!$schema->hasTable(Tables::COUNTERS)) {
			$table = $schema->createTable(Tables::COUNTERS);
			$table->addColumn('name', Types::STRING, ['notnull' => true, 'length' => 32]);
			$table->addColumn('value', Types::BIGINT, ['notnull' => true, 'default' => 0]);
			$table->setPrimaryKey(['name']);
		}

		return $schema;
	}

	/**
	 * What was recorded before keeps its order.
	 */
	#[\Override]
	public function postSchemaChange(IOutput $output, Closure $schemaClosure, array $options): void {
		$qb = $this->connection->getQueryBuilder();
		$qb->update(Tables::CHANGES)->set('pos', 'seq')->where($qb->expr()->isNull('pos'));
		$qb->executeStatement();

		$qb = $this->connection->getQueryBuilder();
		$qb->select($qb->func()->count('*', 'n'))->from(Tables::COUNTERS)
			->where($qb->expr()->eq('name', $qb->createNamedParameter('changes')));
		$result = $qb->executeQuery();
		$exists = (int)$result->fetchOne() > 0;
		$result->closeCursor();
		if ($exists) {
			return;
		}
		$qb = $this->connection->getQueryBuilder();
		$qb->select($qb->func()->max('seq'))->from(Tables::CHANGES);
		$result = $qb->executeQuery();
		$max = (int)$result->fetchOne();
		$result->closeCursor();
		$qb = $this->connection->getQueryBuilder();
		$qb->insert(Tables::COUNTERS)->values([
			'name' => $qb->createNamedParameter('changes'),
			'value' => $qb->createNamedParameter($max, \OCP\DB\QueryBuilder\IQueryBuilder::PARAM_INT),
		]);
		$qb->executeStatement();
	}
}

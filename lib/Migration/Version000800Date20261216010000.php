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
 * Packing lists and their members (docs/spec.md §8).
 */
class Version000800Date20261216010000 extends SimpleMigrationStep {
	#[\Override]
	public function changeSchema(IOutput $output, Closure $schemaClosure, array $options): ?ISchemaWrapper {
		/** @var ISchemaWrapper $schema */
		$schema = $schemaClosure();

		if (!$schema->hasTable(Tables::PACKING)) {
			$table = $schema->createTable(Tables::PACKING);
			$table->addColumn('id', Types::BIGINT, ['autoincrement' => true, 'notnull' => true]);
			$table->addColumn('wardrobe_id', Types::BIGINT, ['notnull' => true]);
			$table->addColumn('uuid', Types::STRING, ['notnull' => true, 'length' => 36]);
			$table->addColumn('etag', Types::STRING, ['notnull' => true, 'length' => 32]);
			$table->addColumn('created_at', Types::BIGINT, ['notnull' => true]);
			$table->addColumn('updated_at', Types::BIGINT, ['notnull' => true]);
			$table->addColumn('name', Types::STRING, ['notnull' => true, 'length' => 255]);
			$table->addColumn('date_from', Types::STRING, ['notnull' => false, 'length' => 10]);
			$table->addColumn('date_to', Types::STRING, ['notnull' => false, 'length' => 10]);
			$table->addColumn('note', Types::TEXT, ['notnull' => false]);
			// Of the members as they are stored, to tell whether a body
			// changes them.
			$table->addColumn('members_hash', Types::STRING, ['notnull' => false, 'length' => 40]);
			$table->setPrimaryKey(['id']);
			$table->addUniqueIndex(['wardrobe_id', 'uuid'], 'wdr_packing_uuid');
		}

		if (!$schema->hasTable(Tables::PACKING_MEMBERS)) {
			$table = $schema->createTable(Tables::PACKING_MEMBERS);
			$table->addColumn('id', Types::BIGINT, ['autoincrement' => true, 'notnull' => true]);
			// The wardrobe of the list, and of the item or the combo.
			$table->addColumn('wardrobe_id', Types::BIGINT, ['notnull' => true]);
			$table->addColumn('packing_id', Types::BIGINT, ['notnull' => true]);
			$table->addColumn('uuid', Types::STRING, ['notnull' => true, 'length' => 36]);
			$table->addColumn('position', Types::INTEGER, ['notnull' => true, 'default' => 0]);
			$table->addColumn('kind', Types::STRING, ['notnull' => true, 'length' => 8]);
			$table->addColumn('item_id', Types::BIGINT, ['notnull' => false]);
			$table->addColumn('combo_id', Types::BIGINT, ['notnull' => false]);
			$table->addColumn('packed', Types::BOOLEAN, ['notnull' => false, 'default' => false]);
			$table->setPrimaryKey(['id']);
			$table->addIndex(['packing_id'], 'wdr_packing_m_list');
			$table->addIndex(['item_id'], 'wdr_packing_m_item');
			$table->addIndex(['combo_id'], 'wdr_packing_m_combo');
			$table->addIndex(['wardrobe_id'], 'wdr_packing_m_wardrobe');
		}

		return $schema;
	}
}

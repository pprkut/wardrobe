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
 * Combos and their members (docs/spec.md §8).
 */
class Version000400Date20261215030000 extends SimpleMigrationStep {
	#[\Override]
	public function changeSchema(IOutput $output, Closure $schemaClosure, array $options): ?ISchemaWrapper {
		/** @var ISchemaWrapper $schema */
		$schema = $schemaClosure();

		if (!$schema->hasTable(Tables::COMBOS)) {
			$table = $schema->createTable(Tables::COMBOS);
			$table->addColumn('id', Types::BIGINT, ['autoincrement' => true, 'notnull' => true]);
			$table->addColumn('wardrobe_id', Types::BIGINT, ['notnull' => true]);
			$table->addColumn('uuid', Types::STRING, ['notnull' => true, 'length' => 36]);
			$table->addColumn('etag', Types::STRING, ['notnull' => true, 'length' => 32]);
			$table->addColumn('created_at', Types::BIGINT, ['notnull' => true]);
			$table->addColumn('updated_at', Types::BIGINT, ['notnull' => true]);
			$table->addColumn('name', Types::STRING, ['notnull' => true, 'length' => 255]);
			$table->addColumn('note', Types::TEXT, ['notnull' => false]);
			// JSON: a list of tags.
			$table->addColumn('tags', Types::TEXT, ['notnull' => false]);
			$table->addColumn('listed', Types::BOOLEAN, ['notnull' => false, 'default' => false]);
			// Of the members as they were sent, to tell whether a body
			// changes them.
			$table->addColumn('members_hash', Types::STRING, ['notnull' => false, 'length' => 40]);
			$table->setPrimaryKey(['id']);
			$table->addUniqueIndex(['wardrobe_id', 'uuid'], 'wdr_combos_uuid');
		}

		if (!$schema->hasTable(Tables::COMBO_MEMBERS)) {
			$table = $schema->createTable(Tables::COMBO_MEMBERS);
			$table->addColumn('id', Types::BIGINT, ['autoincrement' => true, 'notnull' => true]);
			// The wardrobe of the combo. The item or the combo of a member
			// may be in another one.
			$table->addColumn('wardrobe_id', Types::BIGINT, ['notnull' => true]);
			$table->addColumn('combo_id', Types::BIGINT, ['notnull' => true]);
			$table->addColumn('uuid', Types::STRING, ['notnull' => true, 'length' => 36]);
			$table->addColumn('position', Types::INTEGER, ['notnull' => true, 'default' => 0]);
			$table->addColumn('kind', Types::STRING, ['notnull' => true, 'length' => 8]);
			$table->addColumn('item_id', Types::BIGINT, ['notnull' => false]);
			$table->addColumn('child_combo_id', Types::BIGINT, ['notnull' => false]);
			$table->addColumn('category_id', Types::BIGINT, ['notnull' => false]);
			$table->addColumn('layer_id', Types::BIGINT, ['notnull' => false]);
			$table->addColumn('keep_layers', Types::BOOLEAN, ['notnull' => false, 'default' => true]);
			// JSON: where the member is in the picture.
			$table->addColumn('placement', Types::TEXT, ['notnull' => false]);
			$table->setPrimaryKey(['id']);
			$table->addIndex(['combo_id'], 'wdr_combo_members_combo');
			$table->addIndex(['item_id'], 'wdr_combo_members_item');
			$table->addIndex(['child_combo_id'], 'wdr_combo_members_child');
			$table->addIndex(['wardrobe_id'], 'wdr_combo_members_wardrobe');
		}

		return $schema;
	}
}

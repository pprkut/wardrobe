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
 * Wear events and care events, with their items (docs/spec.md §8).
 */
class Version000500Date20261215040000 extends SimpleMigrationStep {
	#[\Override]
	public function changeSchema(IOutput $output, Closure $schemaClosure, array $options): ?ISchemaWrapper {
		/** @var ISchemaWrapper $schema */
		$schema = $schemaClosure();

		if (!$schema->hasTable(Tables::WEARS)) {
			$table = $schema->createTable(Tables::WEARS);
			$this->entity($table);
			$table->addColumn('wear_date', Types::STRING, ['notnull' => true, 'length' => 10]);
			$table->addColumn('wear_time', Types::STRING, ['notnull' => false, 'length' => 5]);
			$table->addColumn('status', Types::STRING, ['notnull' => true, 'length' => 8]);
			// The outfit it started from, of any wardrobe.
			$table->addColumn('combo_id', Types::BIGINT, ['notnull' => false]);
			$table->addColumn('note', Types::TEXT, ['notnull' => false]);
			$table->addColumn('rating', Types::SMALLINT, ['notnull' => false]);
			$table->addColumn('occasion', Types::STRING, ['notnull' => false, 'length' => 255]);
			$table->addColumn('logged_by', Types::STRING, ['notnull' => true, 'length' => 64]);
			// When it was said to have been worn; null while planned.
			$table->addColumn('worn_at', Types::BIGINT, ['notnull' => false]);
			// Of the items as they are stored, to tell whether a body
			// changes them.
			$table->addColumn('items_hash', Types::STRING, ['notnull' => false, 'length' => 40]);
			$table->addUniqueIndex(['wardrobe_id', 'uuid'], 'wdr_wears_uuid');
			$table->addIndex(['combo_id'], 'wdr_wears_combo');
		}

		if (!$schema->hasTable(Tables::WEAR_ITEMS)) {
			$table = $schema->createTable(Tables::WEAR_ITEMS);
			$table->addColumn('id', Types::BIGINT, ['autoincrement' => true, 'notnull' => true]);
			// The wardrobe of the event. The item may be in another one.
			$table->addColumn('wardrobe_id', Types::BIGINT, ['notnull' => true]);
			$table->addColumn('wear_id', Types::BIGINT, ['notnull' => true]);
			$table->addColumn('item_id', Types::BIGINT, ['notnull' => true]);
			$table->addColumn('item_wardrobe_id', Types::BIGINT, ['notnull' => true]);
			$table->addColumn('layer_id', Types::BIGINT, ['notnull' => false]);
			$table->addColumn('position', Types::INTEGER, ['notnull' => true, 'default' => 0]);
			// Copies of the event's, so that the wears of an item are
			// counted from this table alone.
			$table->addColumn('wear_date', Types::STRING, ['notnull' => true, 'length' => 10]);
			$table->addColumn('worn', Types::BOOLEAN, ['notnull' => false, 'default' => false]);
			$table->addColumn('logged_at', Types::BIGINT, ['notnull' => true]);
			$table->setPrimaryKey(['id']);
			$table->addIndex(['wear_id'], 'wdr_wear_items_wear');
			$table->addIndex(['item_id'], 'wdr_wear_items_item');
			$table->addIndex(['item_wardrobe_id'], 'wdr_wear_items_iw');
			$table->addIndex(['wardrobe_id'], 'wdr_wear_items_wardrobe');
		}

		if (!$schema->hasTable(Tables::CARES)) {
			$table = $schema->createTable(Tables::CARES);
			$this->entity($table);
			$table->addColumn('kind_id', Types::BIGINT, ['notnull' => true]);
			$table->addColumn('care_date', Types::STRING, ['notnull' => true, 'length' => 10]);
			$table->addColumn('note', Types::TEXT, ['notnull' => false]);
			$table->addColumn('logged_by', Types::STRING, ['notnull' => true, 'length' => 64]);
			$table->addColumn('items_hash', Types::STRING, ['notnull' => false, 'length' => 40]);
			$table->addUniqueIndex(['wardrobe_id', 'uuid'], 'wdr_cares_uuid');
		}

		if (!$schema->hasTable(Tables::CARE_ITEMS)) {
			$table = $schema->createTable(Tables::CARE_ITEMS);
			$table->addColumn('id', Types::BIGINT, ['autoincrement' => true, 'notnull' => true]);
			$table->addColumn('wardrobe_id', Types::BIGINT, ['notnull' => true]);
			$table->addColumn('care_id', Types::BIGINT, ['notnull' => true]);
			$table->addColumn('item_id', Types::BIGINT, ['notnull' => true]);
			$table->addColumn('position', Types::INTEGER, ['notnull' => true, 'default' => 0]);
			$table->setPrimaryKey(['id']);
			$table->addIndex(['care_id'], 'wdr_care_items_care');
			$table->addIndex(['item_id'], 'wdr_care_items_item');
			$table->addIndex(['wardrobe_id'], 'wdr_care_items_wardrobe');
		}

		return $schema;
	}

	/**
	 * No native type: the schema of Nextcloud 34 gives Doctrine's table,
	 * the one of 35 the server's own interface.
	 *
	 * @param \OCP\DB\Schema\ITable $table
	 */
	private function entity($table): void {
		$table->addColumn('id', Types::BIGINT, ['autoincrement' => true, 'notnull' => true]);
		$table->addColumn('wardrobe_id', Types::BIGINT, ['notnull' => true]);
		$table->addColumn('uuid', Types::STRING, ['notnull' => true, 'length' => 36]);
		$table->addColumn('etag', Types::STRING, ['notnull' => true, 'length' => 32]);
		$table->addColumn('created_at', Types::BIGINT, ['notnull' => true]);
		$table->addColumn('updated_at', Types::BIGINT, ['notnull' => true]);
		$table->setPrimaryKey(['id']);
	}
}

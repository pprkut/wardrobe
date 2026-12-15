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
use OCP\DB\Schema\ITable;
use OCP\DB\Types;
use OCP\Migration\IOutput;
use OCP\Migration\SimpleMigrationStep;

/**
 * Items with the history of their states, conditions and photos
 * (docs/spec.md §5 and §6).
 */
class Version000300Date20261215020000 extends SimpleMigrationStep {
	#[\Override]
	public function changeSchema(IOutput $output, Closure $schemaClosure, array $options): ?ISchemaWrapper {
		/** @var ISchemaWrapper $schema */
		$schema = $schemaClosure();

		if (!$schema->hasTable(Tables::ITEMS)) {
			$table = $schema->createTable(Tables::ITEMS);
			$this->entityColumns($table, 'wdr_items');
			$table->addColumn('name', Types::STRING, ['notnull' => false, 'length' => 255]);
			$table->addColumn('category_id', Types::BIGINT, ['notnull' => true]);
			$table->addColumn('quantity', Types::INTEGER, ['notnull' => true, 'default' => 1]);
			$table->addColumn('brand', Types::STRING, ['notnull' => false, 'length' => 255]);
			$table->addColumn('size_label', Types::STRING, ['notnull' => false, 'length' => 64]);
			// JSON: lists of colours, materials and tags, and the values of
			// the attributes by key.
			$table->addColumn('colours', Types::TEXT, ['notnull' => false]);
			$table->addColumn('materials', Types::TEXT, ['notnull' => false]);
			$table->addColumn('tags', Types::TEXT, ['notnull' => false]);
			$table->addColumn('attr_values', Types::TEXT, ['notnull' => false]);
			$table->addColumn('notes', Types::TEXT, ['notnull' => false]);
			$table->addColumn('storage_place_id', Types::BIGINT, ['notnull' => false]);
			$table->addColumn('purchase_date', Types::STRING, ['notnull' => false, 'length' => 10]);
			$table->addColumn('purchase_price', Types::BIGINT, ['notnull' => false]);
			$table->addColumn('purchase_currency', Types::STRING, ['notnull' => false, 'length' => 3]);
			$table->addColumn('purchase_shop', Types::STRING, ['notnull' => false, 'length' => 255]);
			$table->addColumn('second_hand', Types::BOOLEAN, ['notnull' => false, 'default' => false]);
			$table->addColumn('state', Types::STRING, ['notnull' => true, 'length' => 16]);
			$table->addColumn('state_note', Types::STRING, ['notnull' => false, 'length' => 255]);
			$table->addColumn('retired_reason', Types::STRING, ['notnull' => false, 'length' => 16]);
			$table->addColumn('state_since', Types::STRING, ['notnull' => true, 'length' => 10]);
			$table->addIndex(['category_id'], 'wdr_items_category');
			$table->addIndex(['storage_place_id'], 'wdr_items_place');
		}

		if (!$schema->hasTable(Tables::ITEM_STATES)) {
			$table = $schema->createTable(Tables::ITEM_STATES);
			$table->addColumn('id', Types::BIGINT, ['autoincrement' => true, 'notnull' => true]);
			$table->addColumn('wardrobe_id', Types::BIGINT, ['notnull' => true]);
			$table->addColumn('item_id', Types::BIGINT, ['notnull' => true]);
			$table->addColumn('state', Types::STRING, ['notnull' => true, 'length' => 16]);
			$table->addColumn('note', Types::STRING, ['notnull' => false, 'length' => 255]);
			$table->addColumn('retired_reason', Types::STRING, ['notnull' => false, 'length' => 16]);
			$table->addColumn('since', Types::STRING, ['notnull' => true, 'length' => 10]);
			$table->addColumn('recorded_at', Types::BIGINT, ['notnull' => true]);
			$table->setPrimaryKey(['id']);
			$table->addIndex(['item_id'], 'wdr_item_states_item');
			$table->addIndex(['wardrobe_id'], 'wdr_item_states_wardrobe');
		}

		if (!$schema->hasTable(Tables::CONDITIONS)) {
			$table = $schema->createTable(Tables::CONDITIONS);
			$this->entityColumns($table, 'wdr_conditions');
			$table->addColumn('item_id', Types::BIGINT, ['notnull' => true]);
			$table->addColumn('kind', Types::STRING, ['notnull' => true, 'length' => 16]);
			$table->addColumn('since', Types::STRING, ['notnull' => true, 'length' => 10]);
			$table->addColumn('note', Types::TEXT, ['notnull' => false]);
			$table->addColumn('resolved_at', Types::STRING, ['notnull' => false, 'length' => 10]);
			$table->addIndex(['item_id'], 'wdr_conditions_item');
		}

		if (!$schema->hasTable(Tables::PHOTOS)) {
			$table = $schema->createTable(Tables::PHOTOS);
			$this->entityColumns($table, 'wdr_photos');
			$table->addColumn('item_id', Types::BIGINT, ['notnull' => true]);
			$table->addColumn('condition_id', Types::BIGINT, ['notnull' => false]);
			$table->addColumn('role', Types::STRING, ['notnull' => true, 'length' => 16]);
			$table->addColumn('position', Types::INTEGER, ['notnull' => true, 'default' => 0]);
			// The files, in the files of the wardrobe's owner, by file id.
			$table->addColumn('original_file', Types::BIGINT, ['notnull' => false]);
			$table->addColumn('mask_file', Types::BIGINT, ['notnull' => false]);
			$table->addColumn('cutout_file', Types::BIGINT, ['notnull' => false]);
			$table->addColumn('original_hash', Types::STRING, ['notnull' => false, 'length' => 64]);
			$table->addColumn('mime', Types::STRING, ['notnull' => false, 'length' => 32]);
			// Of the image as it is looked at, after its orientation.
			$table->addColumn('width', Types::INTEGER, ['notnull' => false]);
			$table->addColumn('height', Types::INTEGER, ['notnull' => false]);
			// Counts the changes of what is displayed.
			$table->addColumn('version', Types::INTEGER, ['notnull' => true, 'default' => 0]);
			$table->addColumn('missing', Types::BOOLEAN, ['notnull' => false, 'default' => false]);
			$table->addIndex(['item_id'], 'wdr_photos_item');
		}

		return $schema;
	}

	/**
	 * See the migration of the lists.
	 *
	 * @param ITable $table
	 */
	private function entityColumns($table, string $indexPrefix): void {
		$table->addColumn('id', Types::BIGINT, ['autoincrement' => true, 'notnull' => true]);
		$table->addColumn('wardrobe_id', Types::BIGINT, ['notnull' => true]);
		$table->addColumn('uuid', Types::STRING, ['notnull' => true, 'length' => 36]);
		$table->addColumn('etag', Types::STRING, ['notnull' => true, 'length' => 32]);
		$table->addColumn('created_at', Types::BIGINT, ['notnull' => true]);
		$table->addColumn('updated_at', Types::BIGINT, ['notnull' => true]);
		$table->setPrimaryKey(['id']);
		$table->addUniqueIndex(['wardrobe_id', 'uuid'], $indexPrefix . '_uuid');
	}
}

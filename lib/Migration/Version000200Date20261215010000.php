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
 * The user-defined lists (docs/spec.md §4): layers, storage places, kinds
 * of care, categories and their attribute definitions.
 */
class Version000200Date20261215010000 extends SimpleMigrationStep {
	#[\Override]
	public function changeSchema(IOutput $output, Closure $schemaClosure, array $options): ?ISchemaWrapper {
		/** @var ISchemaWrapper $schema */
		$schema = $schemaClosure();

		if (!$schema->hasTable(Tables::LAYERS)) {
			$table = $schema->createTable(Tables::LAYERS);
			$this->entityColumns($table, 'wdr_layers');
			$table->addColumn('name', Types::STRING, ['notnull' => true, 'length' => 255]);
			$table->addColumn('position', Types::INTEGER, ['notnull' => true, 'default' => 0]);
		}

		if (!$schema->hasTable(Tables::STORAGE_PLACES)) {
			$table = $schema->createTable(Tables::STORAGE_PLACES);
			$this->entityColumns($table, 'wdr_places');
			$table->addColumn('name', Types::STRING, ['notnull' => true, 'length' => 255]);
			$table->addColumn('parent_id', Types::BIGINT, ['notnull' => false]);
			$table->addColumn('note', Types::TEXT, ['notnull' => false]);
		}

		if (!$schema->hasTable(Tables::CARE_KINDS)) {
			$table = $schema->createTable(Tables::CARE_KINDS);
			$this->entityColumns($table, 'wdr_care_kinds');
			$table->addColumn('name', Types::STRING, ['notnull' => true, 'length' => 255]);
			$table->addColumn('resets_wear_counter', Types::BOOLEAN, ['notnull' => false, 'default' => false]);
			$table->addColumn('position', Types::INTEGER, ['notnull' => true, 'default' => 0]);
		}

		if (!$schema->hasTable(Tables::CATEGORIES)) {
			$table = $schema->createTable(Tables::CATEGORIES);
			$this->entityColumns($table, 'wdr_categories');
			$table->addColumn('name', Types::STRING, ['notnull' => true, 'length' => 255]);
			$table->addColumn('parent_id', Types::BIGINT, ['notnull' => false]);
			$table->addColumn('position', Types::INTEGER, ['notnull' => true, 'default' => 0]);
			$table->addColumn('default_layer_id', Types::BIGINT, ['notnull' => false]);
			$table->addColumn('wears_before_care', Types::INTEGER, ['notnull' => false]);
			$table->addColumn('icon', Types::STRING, ['notnull' => false, 'length' => 64]);
			$table->addColumn('body_zone', Types::STRING, ['notnull' => false, 'length' => 16]);
			$table->addIndex(['parent_id'], 'wdr_categories_parent');
		}

		if (!$schema->hasTable(Tables::ATTRIBUTES)) {
			$table = $schema->createTable(Tables::ATTRIBUTES);
			$this->entityColumns($table, 'wdr_attributes');
			$table->addColumn('category_id', Types::BIGINT, ['notnull' => true]);
			// "key" is a reserved word in some databases.
			$table->addColumn('attr_key', Types::STRING, ['notnull' => true, 'length' => 64]);
			$table->addColumn('label', Types::STRING, ['notnull' => true, 'length' => 255]);
			$table->addColumn('type', Types::STRING, ['notnull' => true, 'length' => 16]);
			// JSON: the options of a choice.
			$table->addColumn('options', Types::TEXT, ['notnull' => false]);
			$table->addColumn('unit', Types::STRING, ['notnull' => false, 'length' => 16]);
			$table->addColumn('position', Types::INTEGER, ['notnull' => true, 'default' => 0]);
			$table->addUniqueIndex(['wardrobe_id', 'attr_key'], 'wdr_attributes_key');
			$table->addIndex(['category_id'], 'wdr_attributes_category');
		}

		return $schema;
	}

	/**
	 * What every table of entities has: the database's key, the wardrobe,
	 * the UUID that is unique within it, and what the API returns with
	 * every entity.
	 *
	 * The parameter has no declared type: the schema wrapper of Nextcloud
	 * 34 gives Doctrine's table, the one of 35 the server's own interface.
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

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
 * Wardrobes, grants and the log of changes.
 *
 * Every entity has the database's integer key, which never leaves the
 * server, and the UUID its creator gave it. A UUID is unique within its
 * wardrobe, not across the server: see docs/decisions/0002.
 */
class Version000100Date20261215000000 extends SimpleMigrationStep {
	#[\Override]
	public function changeSchema(IOutput $output, Closure $schemaClosure, array $options): ?ISchemaWrapper {
		/** @var ISchemaWrapper $schema */
		$schema = $schemaClosure();

		if (!$schema->hasTable(Tables::WARDROBES)) {
			$table = $schema->createTable(Tables::WARDROBES);
			$table->addColumn('id', Types::BIGINT, ['autoincrement' => true, 'notnull' => true]);
			$table->addColumn('uuid', Types::STRING, ['notnull' => true, 'length' => 36]);
			$table->addColumn('owner', Types::STRING, ['notnull' => true, 'length' => 64]);
			$table->addColumn('etag', Types::STRING, ['notnull' => true, 'length' => 32]);
			$table->addColumn('created_at', Types::BIGINT, ['notnull' => true]);
			$table->addColumn('updated_at', Types::BIGINT, ['notnull' => true]);
			$table->setPrimaryKey(['id']);
			$table->addUniqueIndex(['uuid'], 'wdr_wardrobes_uuid');
			$table->addUniqueIndex(['owner'], 'wdr_wardrobes_owner');
		}

		if (!$schema->hasTable(Tables::GRANTS)) {
			$table = $schema->createTable(Tables::GRANTS);
			$table->addColumn('id', Types::BIGINT, ['autoincrement' => true, 'notnull' => true]);
			$table->addColumn('uuid', Types::STRING, ['notnull' => true, 'length' => 36]);
			$table->addColumn('wardrobe_id', Types::BIGINT, ['notnull' => true]);
			// wardrobe, category or item; scope_ref is the UUID of the
			// category or item, and "-" for a whole wardrobe.
			$table->addColumn('scope', Types::STRING, ['notnull' => true, 'length' => 16]);
			$table->addColumn('scope_ref', Types::STRING, ['notnull' => true, 'length' => 36]);
			// user or group
			$table->addColumn('grantee_type', Types::STRING, ['notnull' => true, 'length' => 8]);
			$table->addColumn('grantee', Types::STRING, ['notnull' => true, 'length' => 64]);
			// view or edit
			$table->addColumn('permission', Types::STRING, ['notnull' => true, 'length' => 8]);
			$table->addColumn('etag', Types::STRING, ['notnull' => true, 'length' => 32]);
			$table->addColumn('created_at', Types::BIGINT, ['notnull' => true]);
			$table->addColumn('updated_at', Types::BIGINT, ['notnull' => true]);
			$table->setPrimaryKey(['id']);
			$table->addUniqueIndex(['wardrobe_id', 'uuid'], 'wdr_grants_uuid');
			$table->addUniqueIndex(['wardrobe_id', 'scope', 'scope_ref', 'grantee_type', 'grantee'], 'wdr_grants_target');
			$table->addIndex(['grantee_type', 'grantee'], 'wdr_grants_grantee');
		}

		// What a grantee chose for a grant they received. A grant to a
		// group has one row per member who chose something.
		if (!$schema->hasTable(Tables::GRANT_PREFS)) {
			$table = $schema->createTable(Tables::GRANT_PREFS);
			$table->addColumn('id', Types::BIGINT, ['autoincrement' => true, 'notnull' => true]);
			$table->addColumn('grant_id', Types::BIGINT, ['notnull' => true]);
			$table->addColumn('user_id', Types::STRING, ['notnull' => true, 'length' => 64]);
			$table->addColumn('merged', Types::BOOLEAN, ['notnull' => false, 'default' => false]);
			$table->setPrimaryKey(['id']);
			$table->addUniqueIndex(['grant_id', 'user_id'], 'wdr_grant_prefs_key');
			$table->addIndex(['user_id'], 'wdr_grant_prefs_user');
		}

		// The server-wide sequence of changes, which the change feed
		// reads (docs/spec.md §10). One row per entity: its last change,
		// or its deletion.
		if (!$schema->hasTable(Tables::CHANGES)) {
			$table = $schema->createTable(Tables::CHANGES);
			$table->addColumn('seq', Types::BIGINT, ['autoincrement' => true, 'notnull' => true]);
			$table->addColumn('wardrobe_id', Types::BIGINT, ['notnull' => true]);
			$table->addColumn('kind', Types::STRING, ['notnull' => true, 'length' => 24]);
			$table->addColumn('uuid', Types::STRING, ['notnull' => true, 'length' => 36]);
			$table->addColumn('deleted', Types::BOOLEAN, ['notnull' => false, 'default' => false]);
			$table->addColumn('changed_at', Types::BIGINT, ['notnull' => true]);
			$table->setPrimaryKey(['seq']);
			$table->addIndex(['wardrobe_id', 'seq'], 'wdr_changes_wardrobe');
			$table->addIndex(['wardrobe_id', 'kind', 'uuid'], 'wdr_changes_entity');
		}

		return $schema;
	}
}

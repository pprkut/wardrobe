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
 * The prettifier (docs/spec.md §7): the attempts, and what a photo knows
 * about its pretty image.
 */
class Version000700Date20261216000000 extends SimpleMigrationStep {
	#[\Override]
	public function changeSchema(IOutput $output, Closure $schemaClosure, array $options): ?ISchemaWrapper {
		/** @var ISchemaWrapper $schema */
		$schema = $schemaClosure();

		$table = $schema->getTable(Tables::PHOTOS);
		if (!$table->hasColumn('pretty_file')) {
			// The accepted pretty image, in the owner's files like the
			// other files of the photo.
			$table->addColumn('pretty_file', Types::BIGINT, ['notnull' => false]);
			$table->addColumn('pretty_stale', Types::BOOLEAN, ['notnull' => false, 'default' => false]);
			// The attempt it came from, if it came from one.
			$table->addColumn('pretty_attempt', Types::STRING, ['notnull' => false, 'length' => 36]);
			// Counts the changes of the mask, so that an attempt knows
			// whether it was made from the cut-out there is now.
			$table->addColumn('cutout_rev', Types::INTEGER, ['notnull' => true, 'default' => 0]);
		}

		if (!$schema->hasTable(Tables::PRETTY)) {
			$table = $schema->createTable(Tables::PRETTY);
			$table->addColumn('id', Types::BIGINT, ['autoincrement' => true, 'notnull' => true]);
			$table->addColumn('wardrobe_id', Types::BIGINT, ['notnull' => true]);
			$table->addColumn('uuid', Types::STRING, ['notnull' => true, 'length' => 36]);
			$table->addColumn('photo_id', Types::BIGINT, ['notnull' => true]);
			// Who asked, and whose limit it counts against.
			$table->addColumn('user_id', Types::STRING, ['notnull' => true, 'length' => 64]);
			// The calendar month it was asked in, as 2026-12.
			$table->addColumn('month', Types::STRING, ['notnull' => true, 'length' => 7]);
			$table->addColumn('status', Types::STRING, ['notnull' => true, 'length' => 16]);
			$table->addColumn('error', Types::STRING, ['notnull' => false, 'length' => 32]);
			$table->addColumn('hint', Types::STRING, ['notnull' => false, 'length' => 1200]);
			$table->addColumn('provider', Types::STRING, ['notnull' => true, 'length' => 32]);
			$table->addColumn('cutout_rev', Types::INTEGER, ['notnull' => true, 'default' => 0]);
			// When a process took it to work on, and how often one did.
			$table->addColumn('claimed_at', Types::BIGINT, ['notnull' => false]);
			$table->addColumn('tries', Types::INTEGER, ['notnull' => true, 'default' => 0]);
			$table->addColumn('created_at', Types::BIGINT, ['notnull' => true]);
			$table->addColumn('finished_at', Types::BIGINT, ['notnull' => false]);
			// Discarded: gone for the user, but still counted for its month.
			$table->addColumn('deleted_at', Types::BIGINT, ['notnull' => false]);
			$table->setPrimaryKey(['id']);
			$table->addUniqueIndex(['wardrobe_id', 'uuid'], 'wdr_pretty_uuid');
			$table->addIndex(['photo_id'], 'wdr_pretty_photo');
			$table->addIndex(['user_id', 'month'], 'wdr_pretty_user');
			$table->addIndex(['status'], 'wdr_pretty_status');
		}

		return $schema;
	}
}

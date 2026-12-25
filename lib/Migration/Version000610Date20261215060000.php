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
 * After how many wears an item wants care, if it isn't what its category
 * says (docs/spec.md §5).
 */
class Version000610Date20261215060000 extends SimpleMigrationStep {
	#[\Override]
	public function changeSchema(IOutput $output, Closure $schemaClosure, array $options): ?ISchemaWrapper {
		/** @var ISchemaWrapper $schema */
		$schema = $schemaClosure();
		$table = $schema->getTable(Tables::ITEMS);
		if (!$table->hasColumn('wears_before_care')) {
			$table->addColumn('wears_before_care', Types::INTEGER, ['notnull' => false]);
		}
		return $schema;
	}
}

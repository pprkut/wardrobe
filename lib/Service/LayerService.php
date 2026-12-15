<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: Copyright 2026  Heinz Wiesinger, Amsterdam, The Netherlands
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Wardrobe\Service;

use OCA\Wardrobe\Access\WardrobeAccess;
use OCA\Wardrobe\Db\Tables;
use OCA\Wardrobe\Util\Input;

/**
 * Layers: the levels of an outfit, ordered from the body outwards
 * (docs/spec.md §4).
 */
class LayerService extends EntityService {
	#[\Override]
	public function kind(): string {
		return 'layer';
	}

	#[\Override]
	protected function table(): string {
		return Tables::LAYERS;
	}

	#[\Override]
	protected function validate(WardrobeAccess $wardrobe, Input $input, ?array $existing): array {
		return [
			'name' => $input->string('name', true),
			'position' => $input->int('position', 0, 1_000_000)
				?? ($existing === null ? $this->nextPosition($wardrobe) : (int)$existing['position']),
		];
	}

	#[\Override]
	protected function fields(array $row, WardrobeAccess $wardrobe): array {
		return ['name' => (string)$row['name'], 'position' => (int)$row['position']];
	}
}

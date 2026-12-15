<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: Copyright 2026  Heinz Wiesinger, Amsterdam, The Netherlands
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Wardrobe\Service;

use OCA\Wardrobe\Access\AccessService;
use OCA\Wardrobe\Access\Viewer;
use OCA\Wardrobe\Access\WardrobeAccess;
use OCA\Wardrobe\Util\Page;
use OCA\Wardrobe\Util\Time;

/**
 * Wardrobes as a viewer sees them.
 */
class WardrobeService {
	public function __construct(
		private readonly AccessService $access,
		private readonly WardrobeProvisioner $provisioner,
		private readonly Principals $principals,
	) {
	}

	/**
	 * @return array<string, mixed>
	 */
	public function own(Viewer $viewer): array {
		return $this->present($viewer->own());
	}

	/**
	 * @return array<string, mixed>
	 */
	public function get(Viewer $viewer, string $uuid): array {
		return $this->present($this->access->wardrobe($viewer, $uuid));
	}

	/**
	 * @return array{items: list<array<string, mixed>>, next_cursor: ?string}
	 */
	public function list(Viewer $viewer, mixed $limit, mixed $cursor): array {
		return Page::slice(array_map($this->present(...), $viewer->wardrobes()), $limit, $cursor);
	}

	/**
	 * Deletes the viewer's own wardrobe. A new one is made with their
	 * next request.
	 */
	public function deleteOwn(Viewer $viewer): void {
		$this->provisioner->delete($viewer->userId);
		$this->access->forget();
	}

	/**
	 * @return array<string, mixed>
	 */
	public function present(WardrobeAccess $access): array {
		return [
			'id' => $access->uuid,
			'owner' => $this->principals->user($access->owner),
			'permission' => $access->permission->value,
			'shared' => !$access->isOwn(),
			'merged' => $access->merged,
			'created_at' => Time::format((int)$access->row['created_at']),
			'updated_at' => Time::format((int)$access->row['updated_at']),
			'etag' => (string)$access->row['etag'],
		];
	}
}

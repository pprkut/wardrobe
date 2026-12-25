<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: Copyright 2026  Heinz Wiesinger, Amsterdam, The Netherlands
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Wardrobe\Service;

use OCP\IGroupManager;
use OCP\IUserManager;

/**
 * Users and groups as the API shows them.
 */
class Principals {
	public function __construct(
		private readonly IUserManager $userManager,
		private readonly IGroupManager $groupManager,
	) {
	}

	/**
	 * @return array{id: string, display_name: string}
	 */
	public function user(string $userId): array {
		return ['id' => $userId, 'display_name' => $this->userManager->getDisplayName($userId) ?? $userId];
	}

	/**
	 * @return array{type: string, id: string, display_name: string}
	 */
	public function grantee(string $type, string $id): array {
		$name = $type === 'group' ? $this->groupManager->getDisplayName($id) : $this->userManager->getDisplayName($id);
		return ['type' => $type, 'id' => $id, 'display_name' => $name ?? $id];
	}

	/**
	 * The id of a user or group as the server writes it, or null if there
	 * is none. The server finds a user whatever the case of the id, but
	 * everything that is stored is compared as it is.
	 */
	public function find(string $type, string $id): ?string {
		return $type === 'group'
			? $this->groupManager->get($id)?->getGID()
			: $this->userManager->get($id)?->getUID();
	}
}

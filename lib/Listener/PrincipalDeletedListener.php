<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: Copyright 2026  Heinz Wiesinger, Amsterdam, The Netherlands
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Wardrobe\Listener;

use OCA\Wardrobe\Db\Db;
use OCA\Wardrobe\Db\Tables;
use OCA\Wardrobe\Service\ChangeLog;
use OCA\Wardrobe\Service\GrantService;
use OCA\Wardrobe\Service\WardrobeProvisioner;
use OCP\EventDispatcher\Event;
use OCP\EventDispatcher\IEventListener;
use OCP\Group\Events\GroupDeletedEvent;
use OCP\User\Events\UserDeletedEvent;

/**
 * When a user is deleted, their wardrobe goes with them, and so do the
 * grants made to them. When a group is deleted, the grants made to it go:
 * a group of the same name made later must not inherit them. The owners of
 * those grants are told, as if they had removed them.
 *
 * @template-implements IEventListener<Event>
 */
class PrincipalDeletedListener implements IEventListener {
	public function __construct(
		private readonly Db $db,
		private readonly WardrobeProvisioner $provisioner,
		private readonly ChangeLog $changes,
	) {
	}

	#[\Override]
	public function handle(Event $event): void {
		if ($event instanceof UserDeletedEvent) {
			$userId = $event->getUser()->getUID();
			$this->provisioner->delete($userId);
			$this->deleteGrantsTo('user', $userId);
			$this->db->delete(Tables::GRANT_PREFS, ['user_id' => $userId]);
		} elseif ($event instanceof GroupDeletedEvent) {
			$this->deleteGrantsTo('group', $event->getGroup()->getGID());
		}
	}

	private function deleteGrantsTo(string $type, string $id): void {
		$this->db->transaction(function () use ($type, $id): void {
			$rows = $this->db->select(Tables::GRANTS, ['grantee_type' => $type, 'grantee' => $id]);
			$ids = array_map(static fn (array $row): int => (int)$row['id'], $rows);
			$this->db->delete(Tables::GRANT_PREFS, ['grant_id' => $ids]);
			$this->db->delete(Tables::GRANTS, ['id' => $ids]);
			foreach ($rows as $row) {
				$this->changes->deleted((int)$row['wardrobe_id'], GrantService::KIND, (string)$row['uuid']);
			}
		});
	}
}

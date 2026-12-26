<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: Copyright 2026  Heinz Wiesinger, Amsterdam, The Netherlands
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Wardrobe\Listener;

use OCA\Wardrobe\Db\Db;
use OCA\Wardrobe\Db\Tables;
use OCA\Wardrobe\Service\GrantService;
use OCA\Wardrobe\Service\SharingRules;
use OCP\EventDispatcher\Event;
use OCP\EventDispatcher\IEventListener;
use OCP\Group\Events\UserRemovedEvent;

/**
 * Where users may share only within their groups, a grant between two
 * users ends when one leaves the last group they had in common, as the
 * server's own shares do (decision 0013). A grant to a group needs
 * nothing: it applies to who is in the group.
 *
 * @template-implements IEventListener<Event>
 */
class UserLeftGroupListener implements IEventListener {
	public function __construct(
		private readonly Db $db,
		private readonly GrantService $grants,
		private readonly SharingRules $rules,
	) {
	}

	#[\Override]
	public function handle(Event $event): void {
		if (!$event instanceof UserRemovedEvent) {
			return;
		}
		$userId = $event->getUser()->getUID();
		$ended = [];
		foreach ($this->db->select(Tables::GRANTS, ['grantee_type' => 'user', 'grantee' => $userId]) as $row) {
			$owner = $this->db->selectOne(Tables::WARDROBES, ['id' => (int)$row['wardrobe_id']]);
			if ($owner !== null && $this->rules->separated((string)$owner['owner'], $userId)) {
				$ended[] = $row;
			}
		}
		$own = $this->db->selectOne(Tables::WARDROBES, ['owner' => $userId]);
		if ($own !== null) {
			foreach ($this->db->select(Tables::GRANTS, ['grantee_type' => 'user', 'wardrobe_id' => (int)$own['id']]) as $row) {
				if ($this->rules->separated($userId, (string)$row['grantee'])) {
					$ended[] = $row;
				}
			}
		}
		$this->grants->end($ended);
	}
}

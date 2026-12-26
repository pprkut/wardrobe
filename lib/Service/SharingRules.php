<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: Copyright 2026  Heinz Wiesinger, Amsterdam, The Netherlands
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Wardrobe\Service;

use OCA\Wardrobe\Http\ApiException;
use OCP\AppFramework\Http;
use OCP\IGroupManager;
use OCP\Interaction\Actions\ShareAction;
use OCP\Interaction\Receivers\GroupReceiver;
use OCP\Interaction\Receivers\UserReceiver;
use OCP\Interaction\RestrictInteractionEvent;
use OCP\IUserManager;
use OCP\Share\IManager;

/**
 * What the administrator allows when sharing (decision 0013). The server
 * decides, by the same event its own shares go through, so the settings
 * and whatever other apps restrict hold here without being copied.
 */
class SharingRules {
	public function __construct(
		private readonly IManager $shares,
		private readonly IUserManager $userManager,
		private readonly IGroupManager $groupManager,
	) {
	}

	/**
	 * Refuses a grant the server wouldn't allow as a share. The message is
	 * the server's, in the user's language.
	 */
	public function require(string $owner, string $granteeType, string $grantee): void {
		$receiver = $granteeType === 'group' ? new GroupReceiver($grantee) : new UserReceiver($grantee);
		$refusal = (new RestrictInteractionEvent($owner, null, [], new ShareAction(), [$receiver]))->isInteractionRestricted();
		if ($refusal !== false) {
			throw new ApiException(
				Http::STATUS_FORBIDDEN,
				'sharing_restricted',
				$refusal !== '' ? $refusal : 'The administrator doesn\'t allow this.',
			);
		}
	}

	/**
	 * Whether two users may share only within their groups, and have none
	 * in common any more that counts.
	 */
	public function separated(string $one, string $other): bool {
		if (!$this->shares->shareWithGroupMembersOnly()) {
			return false;
		}
		$common = array_intersect($this->groupsOf($one), $this->groupsOf($other));
		return array_diff($common, $this->shares->shareWithGroupMembersOnlyExcludeGroupsList()) === [];
	}

	/**
	 * @return array<string>
	 */
	private function groupsOf(string $userId): array {
		$user = $this->userManager->get($userId);
		return $user === null ? [] : $this->groupManager->getUserGroupIds($user);
	}
}

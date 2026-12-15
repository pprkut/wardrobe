<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: Copyright 2026  Heinz Wiesinger, Amsterdam, The Netherlands
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Wardrobe\Access;

use OCA\Wardrobe\Db\Db;
use OCA\Wardrobe\Db\Tables;
use OCA\Wardrobe\Http\ApiException;
use OCA\Wardrobe\Service\WardrobeProvisioner;
use OCP\AppFramework\Http;
use OCP\IGroupManager;
use OCP\IUserManager;
use OCP\IUserSession;

/**
 * The access check (docs/spec.md §9). The one place that decides what a
 * user may see and do; every query goes through it, and no controller,
 * mapper or job decides visibility on its own.
 *
 * It answers with a Viewer: the user's own wardrobe and the grants that
 * apply to them now. Nothing is cached between requests, so a grant that
 * is removed, and a group that is left, take effect with the next one.
 *
 * A change here needs a test that shows the wall still holds
 * (tests/Api/Wall).
 */
class AccessService {
	/** @var array<string, Viewer> */
	private array $viewers = [];

	public function __construct(
		private readonly Db $db,
		private readonly IUserSession $userSession,
		private readonly IUserManager $userManager,
		private readonly IGroupManager $groupManager,
		private readonly WardrobeProvisioner $provisioner,
	) {
	}

	/**
	 * The user of the request.
	 */
	public function viewer(): Viewer {
		$user = $this->userSession->getUser();
		if ($user === null) {
			throw new ApiException(Http::STATUS_UNAUTHORIZED, 'unauthorised', 'Current user is not logged in');
		}
		return $this->viewerFor($user->getUID());
	}

	/**
	 * A user by id, for work that is done without a request (jobs).
	 */
	public function viewerFor(string $userId): Viewer {
		return $this->viewers[$userId] ??= $this->load($userId);
	}

	/**
	 * Forgets what was loaded, after something that decides access changed
	 * within the request.
	 */
	public function forget(): void {
		$this->viewers = [];
	}

	/**
	 * A wardrobe the viewer may see as a whole, with at least a
	 * permission. A wardrobe they may not see doesn't exist for them.
	 */
	public function wardrobe(Viewer $viewer, string $uuid, Permission $needed = Permission::View): WardrobeAccess {
		$access = $viewer->wardrobeByUuid($uuid);
		if ($access === null) {
			throw ApiException::notFound();
		}
		self::need($access, $needed);
		return $access;
	}

	/**
	 * Refuses what the viewer may see but not do.
	 */
	public static function need(WardrobeAccess $access, Permission $needed): void {
		if (!$access->permission->allows($needed)) {
			throw new ApiException(
				Http::STATUS_FORBIDDEN,
				'forbidden',
				$needed === Permission::Owner ? 'Only the owner of the wardrobe can do this.' : 'This needs the permission to edit.',
			);
		}
	}

	private function load(string $userId): Viewer {
		$own = $this->provisioner->ensure($userId);

		$groupIds = [];
		$user = $this->userManager->get($userId);
		if ($user !== null) {
			$groupIds = array_values($this->groupManager->getUserGroupIds($user));
		}

		$qb = $this->db->qb();
		$qb->select('g.id', 'g.uuid', 'g.wardrobe_id', 'g.scope', 'g.scope_ref', 'g.permission', 'p.merged')
			->from(Tables::GRANTS, 'g')
			->leftJoin('g', Tables::GRANT_PREFS, 'p', $qb->expr()->andX(
				$qb->expr()->eq('p.grant_id', 'g.id'),
				$qb->expr()->eq('p.user_id', $qb->createNamedParameter($userId)),
			))
			->orderBy('g.id', 'ASC');
		$forUser = $qb->expr()->andX(
			$qb->expr()->eq('g.grantee_type', $qb->createNamedParameter('user')),
			$qb->expr()->eq('g.grantee', $qb->createNamedParameter($userId)),
		);
		if ($groupIds === []) {
			$qb->where($forUser);
		} else {
			$qb->where($qb->expr()->orX($forUser, $qb->expr()->andX(
				$qb->expr()->eq('g.grantee_type', $qb->createNamedParameter('group')),
				$qb->expr()->in('g.grantee', $qb->createNamedParameter($groupIds, \OCP\DB\QueryBuilder\IQueryBuilder::PARAM_STR_ARRAY)),
			)));
		}

		$grants = [];
		$wardrobeIds = [];
		foreach ($this->db->rows($qb) as $row) {
			$scope = Scope::tryFrom((string)$row['scope']);
			$permission = Permission::tryFrom((string)$row['permission']);
			// A row this code doesn't understand gives nothing.
			if ($scope === null || $permission === null || $permission === Permission::Owner) {
				continue;
			}
			$grants[] = new AppliedGrant(
				(int)$row['id'],
				(string)$row['uuid'],
				(int)$row['wardrobe_id'],
				$scope,
				$row['scope_ref'] === Scope::NO_REF ? null : (string)$row['scope_ref'],
				$permission,
				(bool)$row['merged'],
			);
			$wardrobeIds[(int)$row['wardrobe_id']] = true;
		}

		$rows = [];
		foreach ($this->db->select(Tables::WARDROBES, ['id' => array_keys($wardrobeIds)]) as $row) {
			$rows[(int)$row['id']] = $row;
		}
		return new Viewer($userId, $own, $grants, $rows);
	}
}

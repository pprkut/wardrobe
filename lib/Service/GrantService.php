<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: Copyright 2026  Heinz Wiesinger, Amsterdam, The Netherlands
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Wardrobe\Service;

use OCA\Wardrobe\Access\AccessService;
use OCA\Wardrobe\Access\Scope;
use OCA\Wardrobe\Access\Viewer;
use OCA\Wardrobe\Db\Db;
use OCA\Wardrobe\Db\Tables;
use OCA\Wardrobe\Http\ApiException;
use OCA\Wardrobe\Http\Preconditions;
use OCA\Wardrobe\Util\Page;
use OCA\Wardrobe\Util\Time;
use OCA\Wardrobe\Util\Uuid;
use OCP\AppFramework\Http;

/**
 * Grants: made by the owner of a wardrobe, and as their grantees see
 * them (docs/spec.md §9). Only the owner makes and removes grants, so
 * everything about "made" works on the viewer's own wardrobe and nothing
 * else.
 */
class GrantService {
	public const KIND = 'grant';

	public function __construct(
		private readonly Db $db,
		private readonly AccessService $access,
		private readonly Principals $principals,
		private readonly ChangeLog $changes,
		private readonly SharingRules $rules,
		private readonly Time $time,
	) {
	}

	/**
	 * @return array{items: list<array<string, mixed>>, next_cursor: ?string}
	 */
	public function listMade(Viewer $viewer, mixed $limit, mixed $cursor): array {
		$rows = $this->db->select(Tables::GRANTS, ['wardrobe_id' => $viewer->own()->id], ['id' => 'ASC']);
		return Page::slice(
			array_map(fn (array $row): array => $this->presentMade($viewer, $row), $rows),
			$limit,
			$cursor,
		);
	}

	/**
	 * @return array<string, mixed>
	 */
	public function getMade(Viewer $viewer, string $uuid): array {
		$row = $this->madeRow($viewer, $uuid);
		if ($row === null) {
			throw ApiException::notFound();
		}
		return $this->presentMade($viewer, $row);
	}

	/**
	 * Makes or replaces a grant on the viewer's own wardrobe.
	 *
	 * @param array<string, mixed> $body
	 * @return array{0: array<string, mixed>, 1: bool} the grant, and whether it was made now
	 */
	public function put(Viewer $viewer, string $uuid, array $body, Preconditions $preconditions): array {
		Uuid::require($uuid);
		$values = $this->validate($viewer, $body);
		$wardrobeId = $viewer->own()->id;

		return $this->db->transaction(function () use ($viewer, $uuid, $values, $wardrobeId, $preconditions): array {
			$row = $this->madeRow($viewer, $uuid);
			$preconditions->check(
				$row === null ? null : (string)$row['etag'],
				fn (): ?array => $row === null ? null : $this->presentMade($viewer, $row),
			);

			$same = $this->db->selectOne(Tables::GRANTS, [
				'wardrobe_id' => $wardrobeId,
				'scope' => $values['scope'],
				'scope_ref' => $values['scope_ref'],
				'grantee_type' => $values['grantee_type'],
				'grantee' => $values['grantee'],
			]);
			if ($same !== null && ($row === null || (int)$same['id'] !== (int)$row['id'])) {
				throw new ApiException(Http::STATUS_CONFLICT, 'grant_exists', 'There is a grant for this grantee and scope already.');
			}

			// Taking something back is always possible; giving more needs
			// the administrator's leave.
			if ($row === null
				|| $row['scope'] !== $values['scope'] || $row['scope_ref'] !== $values['scope_ref']
				|| $row['grantee_type'] !== $values['grantee_type'] || $row['grantee'] !== $values['grantee']
				|| ($row['permission'] !== 'edit' && $values['permission'] === 'edit')) {
				$this->rules->require($viewer->userId, $values['grantee_type'], $values['grantee']);
			}

			$now = $this->time->nowMs();
			if ($row === null) {
				$this->db->insert(Tables::GRANTS, $values + [
					'uuid' => $uuid,
					'wardrobe_id' => $wardrobeId,
					'etag' => bin2hex(random_bytes(16)),
					'created_at' => $now,
					'updated_at' => $now,
				]);
				$this->changes->changed($wardrobeId, self::KIND, $uuid);
				$this->access->forget();
				return [$this->getMade($viewer, $uuid), true];
			}

			$changed = false;
			foreach ($values as $column => $value) {
				$changed = $changed || (string)$row[$column] !== $value;
			}
			if ($changed) {
				// Another grantee is another grant for whoever chose
				// something for the old one.
				if ($row['grantee_type'] !== $values['grantee_type'] || $row['grantee'] !== $values['grantee']) {
					$this->db->delete(Tables::GRANT_PREFS, ['grant_id' => (int)$row['id']]);
				}
				$this->db->update(Tables::GRANTS, $values + [
					'etag' => bin2hex(random_bytes(16)),
					'updated_at' => $now,
				], ['id' => (int)$row['id']]);
				$this->changes->changed($wardrobeId, self::KIND, $uuid);
				$this->access->forget();
			}
			return [$this->getMade($viewer, $uuid), false];
		});
	}

	public function delete(Viewer $viewer, string $uuid, Preconditions $preconditions): void {
		$this->db->transaction(function () use ($viewer, $uuid, $preconditions): void {
			$row = $this->madeRow($viewer, $uuid);
			if ($row === null) {
				throw ApiException::notFound();
			}
			$preconditions->check((string)$row['etag'], fn (): array => $this->presentMade($viewer, $row));
			$this->db->delete(Tables::GRANT_PREFS, ['grant_id' => (int)$row['id']]);
			$this->db->delete(Tables::GRANTS, ['id' => (int)$row['id']]);
			$this->changes->deleted($viewer->own()->id, self::KIND, $uuid);
			$this->access->forget();
		});
	}

	/**
	 * Ends grants that lost their ground, whoever made them. Their owners
	 * are told, as if they had removed them.
	 *
	 * @param list<array<string, mixed>> $rows
	 */
	public function end(array $rows): void {
		if ($rows === []) {
			return;
		}
		$this->db->transaction(function () use ($rows): void {
			$ids = array_map(static fn (array $row): int => (int)$row['id'], $rows);
			$this->db->delete(Tables::GRANT_PREFS, ['grant_id' => $ids]);
			$this->db->delete(Tables::GRANTS, ['id' => $ids]);
			foreach ($rows as $row) {
				$this->changes->deleted((int)$row['wardrobe_id'], self::KIND, (string)$row['uuid']);
			}
			$this->access->forget();
		});
	}

	/**
	 * @return array{items: list<array<string, mixed>>, next_cursor: ?string}
	 */
	public function listReceived(Viewer $viewer, mixed $limit, mixed $cursor): array {
		return Page::slice(
			array_map(fn (array $row): array => $this->presentReceived($viewer, $row), $this->receivedRows($viewer)),
			$limit,
			$cursor,
		);
	}

	/**
	 * @return array<string, mixed>
	 */
	public function getReceived(Viewer $viewer, string $wardrobeUuid, string $uuid): array {
		return $this->presentReceived($viewer, $this->receivedRow($viewer, $wardrobeUuid, $uuid));
	}

	/**
	 * The grantee's own choice for a grant they received.
	 *
	 * @param array<string, mixed> $body
	 * @return array<string, mixed>
	 */
	public function patchReceived(Viewer $viewer, string $wardrobeUuid, string $uuid, array $body): array {
		$row = $this->receivedRow($viewer, $wardrobeUuid, $uuid);
		if (!is_bool($body['merged'] ?? null)) {
			throw ApiException::validation(['merged' => 'Must be true or false.']);
		}
		$key = ['grant_id' => (int)$row['id'], 'user_id' => $viewer->userId];
		$this->db->transaction(function () use ($key, $body): void {
			if ($this->db->update(Tables::GRANT_PREFS, ['merged' => $body['merged']], $key) === 0
				&& $this->db->selectOne(Tables::GRANT_PREFS, $key) === null) {
				$this->db->insert(Tables::GRANT_PREFS, $key + ['merged' => $body['merged']]);
			}
		});
		$this->access->forget();
		return $this->getReceived($this->access->viewerFor($viewer->userId), $wardrobeUuid, $uuid);
	}

	/**
	 * @return array<string, mixed>|null
	 */
	private function madeRow(Viewer $viewer, string $uuid): ?array {
		return $this->db->selectOne(Tables::GRANTS, ['wardrobe_id' => $viewer->own()->id, 'uuid' => $uuid]);
	}

	/**
	 * The rows of the grants that apply to the viewer, as the access
	 * service found them.
	 *
	 * @return list<array<string, mixed>>
	 */
	private function receivedRows(Viewer $viewer): array {
		$applied = [];
		foreach ($viewer->grants() as $grant) {
			if ($grant->wardrobeId !== $viewer->own()->id) {
				$applied[$grant->id] = $grant;
			}
		}
		$rows = $this->db->select(Tables::GRANTS, ['id' => array_keys($applied)], ['id' => 'ASC']);
		foreach ($rows as &$row) {
			$row['merged'] = $applied[(int)$row['id']]->merged;
		}
		return $rows;
	}

	/**
	 * @return array<string, mixed>
	 */
	private function receivedRow(Viewer $viewer, string $wardrobeUuid, string $uuid): array {
		foreach ($this->receivedRows($viewer) as $row) {
			if ($row['uuid'] === $uuid && $this->wardrobeUuid((int)$row['wardrobe_id']) === $wardrobeUuid) {
				return $row;
			}
		}
		throw ApiException::notFound();
	}

	/**
	 * @param array<string, mixed> $body
	 * @return array{scope: string, scope_ref: string, grantee_type: string, grantee: string, permission: string}
	 */
	private function validate(Viewer $viewer, array $body): array {
		$errors = [];

		$scope = is_string($body['scope'] ?? null) ? Scope::tryFrom($body['scope']) : null;
		if ($scope === null) {
			$errors['scope'] = 'Must be one of wardrobe, category, item.';
		}
		$scopeRef = $body['scope_ref'] ?? null;
		if ($scope === Scope::Wardrobe && $scopeRef !== null) {
			$errors['scope_ref'] = 'Must be null for the scope wardrobe.';
		} elseif ($scope !== null && $scope !== Scope::Wardrobe && !Uuid::isValid($scopeRef)) {
			$errors['scope_ref'] = 'Must be the id of the category or item.';
		}

		$grantee = $body['grantee'] ?? null;
		$type = is_array($grantee) ? ($grantee['type'] ?? null) : null;
		$id = is_array($grantee) ? ($grantee['id'] ?? null) : null;
		if (!in_array($type, ['user', 'group'], true)) {
			$errors['grantee.type'] = 'Must be one of user, group.';
		}
		if (!is_string($id) || $id === '' || strlen($id) > 64) {
			$errors['grantee.id'] = 'Must be the id of a user or group.';
		} elseif (is_string($type) && !isset($errors['grantee.type'])) {
			$id = $this->principals->find($type, $id);
			if ($type === 'user' && $id === $viewer->userId) {
				$errors['grantee.id'] = 'A wardrobe can\'t be granted to its owner.';
			} elseif ($id === null) {
				$errors['grantee.id'] = $type === 'group' ? 'There is no such group.' : 'There is no such user.';
			}
		}

		$permission = $body['permission'] ?? null;
		if (!in_array($permission, ['view', 'edit'], true)) {
			$errors['permission'] = 'Must be one of view, edit.';
		}

		if ($errors !== []) {
			throw ApiException::validation($errors);
		}
		/** @var Scope $scope */
		if (!$scope->isImplemented()) {
			throw new ApiException(
				Http::STATUS_UNPROCESSABLE_ENTITY,
				'scope_not_implemented',
				'Grants of the scope ' . $scope->value . ' are not implemented yet.',
			);
		}
		/** @var string $type */
		/** @var string $id */
		/** @var string $permission */
		return [
			'scope' => $scope->value,
			'scope_ref' => is_string($scopeRef) ? $scopeRef : Scope::NO_REF,
			'grantee_type' => $type,
			'grantee' => $id,
			'permission' => $permission,
		];
	}

	/**
	 * @param array<string, mixed> $row
	 * @return array<string, mixed>
	 */
	private function presentMade(Viewer $viewer, array $row): array {
		return [
			'id' => (string)$row['uuid'],
			'wardrobe' => $viewer->own()->uuid,
			'scope' => (string)$row['scope'],
			'scope_ref' => $row['scope_ref'] === Scope::NO_REF ? null : (string)$row['scope_ref'],
			'grantee' => $this->principals->grantee((string)$row['grantee_type'], (string)$row['grantee']),
			'permission' => (string)$row['permission'],
			'created_at' => Time::format((int)$row['created_at']),
			'updated_at' => Time::format((int)$row['updated_at']),
			'etag' => (string)$row['etag'],
		];
	}

	/**
	 * @param array<string, mixed> $row
	 * @return array<string, mixed>
	 */
	private function presentReceived(Viewer $viewer, array $row): array {
		$owner = $this->db->selectOne(Tables::WARDROBES, ['id' => (int)$row['wardrobe_id']]);
		return [
			'id' => (string)$row['uuid'],
			'wardrobe' => [
				'id' => (string)($owner['uuid'] ?? ''),
				'owner' => $this->principals->user((string)($owner['owner'] ?? '')),
			],
			'scope' => (string)$row['scope'],
			'scope_ref' => $row['scope_ref'] === Scope::NO_REF ? null : (string)$row['scope_ref'],
			'grantee' => $this->principals->grantee((string)$row['grantee_type'], (string)$row['grantee']),
			'permission' => (string)$row['permission'],
			'merged' => (bool)$row['merged'],
			'created_at' => Time::format((int)$row['created_at']),
			'updated_at' => Time::format((int)$row['updated_at']),
		];
	}

	private function wardrobeUuid(int $wardrobeId): ?string {
		$row = $this->db->selectOne(Tables::WARDROBES, ['id' => $wardrobeId]);
		return $row === null ? null : (string)$row['uuid'];
	}
}

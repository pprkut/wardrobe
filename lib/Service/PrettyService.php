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
use OCA\Wardrobe\Db\Db;
use OCA\Wardrobe\Db\Tables;
use OCA\Wardrobe\Http\ApiException;
use OCA\Wardrobe\Photo\Images;
use OCA\Wardrobe\Photo\PhotoFiles;
use OCA\Wardrobe\Prettifier\PrettifierConfig;
use OCA\Wardrobe\Prettifier\ProviderException;
use OCA\Wardrobe\Util\Input;
use OCA\Wardrobe\Util\Time;
use OCA\Wardrobe\Util\Uuid;
use OCP\AppFramework\Http;
use OCP\Lock\LockedException;
use Psr\Log\LoggerInterface;

/**
 * The attempts to make a pretty image of a photo (docs/spec.md §7).
 *
 * An attempt hangs on a photo, and is for those who may change that
 * photo: every way to one leads through PhotoService, which asks the
 * access check. That holds for the work after the answer too, which
 * acts as the user who asked.
 *
 * What a provider answers, and the key, never get into an attempt, an
 * error or the log: of a failure only its kind is kept.
 */
class PrettyService {
	public const HINT_LENGTH = 300;

	/** How often an attempt is taken up before it is given up. */
	private const TRIES = 3;

	/** After this time, work that didn't finish is taken to have died. */
	private const CLAIM_MS = 5 * 60 * 1000;

	/** What every request says. The hint follows it. */
	private const INSTRUCTION = 'This is a cut-out photo of one garment or personal item on a transparent background. '
		. 'Make a clean product photo of exactly this item, as in the catalogue of an online shop: '
		. 'the same item with its exact colours, pattern, print, material, details and proportions, '
		. 'neatly arranged and without creases from lying around, evenly lit, on a plain white background. '
		. 'No person, no mannequin, no text, no other objects.';

	public function __construct(
		private readonly Db $db,
		private readonly AccessService $access,
		private readonly PhotoService $photos,
		private readonly PhotoFiles $files,
		private readonly PrettifierConfig $config,
		private readonly Time $time,
		private readonly LoggerInterface $logger,
	) {
	}

	/**
	 * @return array{available: bool, monthly_limit: int, used: int, left: int}
	 */
	public function status(Viewer $viewer): array {
		$limit = $this->config->monthlyLimit();
		$used = $this->used($viewer->userId);
		return [
			'available' => $this->config->available(),
			'monthly_limit' => $limit,
			'used' => $used,
			'left' => max(0, $limit - $used),
		];
	}

	/**
	 * The attempts of one photo that were not discarded, the newest
	 * first.
	 *
	 * @return array{items: list<array<string, mixed>>, next_cursor: null}
	 */
	public function list(Viewer $viewer, mixed $photoUuid, mixed $wardrobeUuid): array {
		if (!is_string($photoUuid) || !Uuid::isValid($photoUuid)) {
			throw ApiException::badRequest('photo must be the id of a photo.');
		}
		[$photo, $wardrobe] = $this->photos->forWriting($viewer, $photoUuid, $wardrobeUuid);
		$rows = $this->db->select(
			Tables::PRETTY,
			['photo_id' => (int)$photo['id'], 'deleted_at' => null],
			['created_at' => 'DESC', 'id' => 'DESC'],
		);
		return [
			'items' => array_map(fn (array $row): array => $this->present($row, $photo, $wardrobe), $rows),
			'next_cursor' => null,
		];
	}

	/**
	 * @return array<string, mixed>
	 */
	public function get(Viewer $viewer, string $uuid): array {
		return $this->present(...$this->find($viewer, $uuid));
	}

	/**
	 * Asks for a pretty image of a photo. An id that is an attempt
	 * already asks for nothing.
	 *
	 * @param array<string, mixed> $body
	 * @return array{0: array<string, mixed>, 1: bool} the attempt, and whether it was made now
	 */
	public function request(Viewer $viewer, string $uuid, array $body): array {
		Uuid::require($uuid);
		$input = new Input($body);
		$photoUuid = $input->uuid('photo', true);
		$hint = $input->string('hint', false, self::HINT_LENGTH);
		if ($hint !== null && preg_match('/[\x00-\x1F\x7F]/', $hint) === 1) {
			$input->error('hint', 'Must be one line.');
		}
		$input->check();

		[$photo, $wardrobe] = $this->photos->forWriting($viewer, (string)$photoUuid, $body['wardrobe'] ?? null);
		$existing = $this->db->selectOne(Tables::PRETTY, ['wardrobe_id' => $wardrobe->id, 'uuid' => $uuid]);
		if ($existing !== null) {
			if ($existing['deleted_at'] !== null || (int)$existing['photo_id'] !== (int)$photo['id']) {
				throw ApiException::validation(['id' => 'This id was used for another attempt.']);
			}
			return [$this->present($existing, $photo, $wardrobe), false];
		}
		if (!$this->config->available()) {
			throw new ApiException(Http::STATUS_CONFLICT, 'prettifier_not_configured', 'The prettifier is not set up on this server.');
		}
		if ($photo['original_file'] === null || $photo['mask_file'] === null || (bool)$photo['missing']) {
			throw new ApiException(Http::STATUS_CONFLICT, 'no_cutout', 'The photo has no cut-out: it needs a mask first.');
		}

		$row = $this->db->transaction(function () use ($viewer, $uuid, $photo, $wardrobe, $hint): array {
			$limit = $this->config->monthlyLimit();
			$used = $this->used($viewer->userId);
			if ($used >= $limit) {
				throw new ApiException(
					Http::STATUS_TOO_MANY_REQUESTS,
					'prettifier_limit_reached',
					'This month\'s attempts are used up.',
					[],
					['limit' => $limit, 'used' => $used],
				);
			}
			$now = $this->time->nowMs();
			$this->db->insert(Tables::PRETTY, [
				'wardrobe_id' => $wardrobe->id,
				'uuid' => $uuid,
				'photo_id' => (int)$photo['id'],
				'user_id' => $viewer->userId,
				'month' => self::month($now),
				'status' => 'pending',
				'hint' => $hint,
				'provider' => (string)$this->config->provider()?->id(),
				'cutout_rev' => (int)$photo['cutout_rev'],
				'tries' => 0,
				'created_at' => $now,
			]);
			return $this->db->selectOne(Tables::PRETTY, ['wardrobe_id' => $wardrobe->id, 'uuid' => $uuid]) ?? [];
		});
		return [$this->present($row, $photo, $wardrobe), true];
	}

	/**
	 * The database id of an attempt the viewer may see, for the work
	 * after the answer.
	 */
	public function idOf(Viewer $viewer, string $uuid): int {
		return (int)$this->find($viewer, $uuid)[0]['id'];
	}

	/**
	 * The image of an attempt that is done, or with a size a smaller one.
	 *
	 * @return array{data: string, mime: string, etag: string}
	 */
	public function image(Viewer $viewer, string $uuid, mixed $size = null): array {
		[$row] = $this->find($viewer, $uuid);
		if ($size !== null && $size !== '' && !in_array((string)$size, array_map(strval(...), Images::SIZES), true)) {
			throw ApiException::badRequest('size must be one of ' . implode(', ', Images::SIZES) . '.');
		}
		$data = $row['status'] === 'done' ? $this->files->attemptImage((int)$row['id']) : null;
		if ($data === null) {
			throw ApiException::notFound();
		}
		$etag = 'attempt-' . $row['uuid'];
		if ($size !== null && $size !== '') {
			return Images::thumbnail($data, (int)$size) + ['etag' => $etag . '-' . (int)$size];
		}
		return ['data' => $data, 'mime' => 'image/png', 'etag' => $etag];
	}

	/**
	 * Makes the image of an attempt the pretty image of its photo.
	 *
	 * @return array<string, mixed> the photo
	 */
	public function accept(Viewer $viewer, string $uuid): array {
		[$row, $photo, $wardrobe] = $this->find($viewer, $uuid);
		$data = $row['status'] === 'done' ? $this->files->attemptImage((int)$row['id']) : null;
		if ($data === null) {
			throw new ApiException(Http::STATUS_CONFLICT, 'attempt_not_done', 'The attempt has no image.');
		}
		return $this->photos->setPretty(
			$viewer,
			(string)$photo['uuid'],
			$wardrobe->uuid,
			$data,
			(string)$row['uuid'],
			(int)$row['cutout_rev'] !== (int)$photo['cutout_rev'],
		);
	}

	/**
	 * Discards an attempt. Its row stays for the month's count.
	 */
	public function discard(Viewer $viewer, string $uuid): void {
		[$row] = $this->find($viewer, $uuid);
		$this->drop($row);
	}

	/**
	 * Works on an attempt that is pending: sends the cut-out and keeps
	 * what comes back. Safe to call for any id at any time; an attempt
	 * that someone else is working on is left alone.
	 */
	public function work(int $id): void {
		$row = $this->db->selectOne(Tables::PRETTY, ['id' => $id]);
		if ($row === null || $row['status'] !== 'pending') {
			return;
		}
		$now = $this->time->nowMs();
		if ($row['claimed_at'] !== null && (int)$row['claimed_at'] > $now - self::CLAIM_MS) {
			return;
		}
		if ((int)$row['tries'] >= self::TRIES) {
			$this->finish($row, ProviderException::FAILED);
			return;
		}
		// Whoever changes the count of tries first has the attempt.
		$claimed = $this->db->update(
			Tables::PRETTY,
			['claimed_at' => $now, 'tries' => (int)$row['tries'] + 1],
			['id' => $id, 'status' => 'pending', 'tries' => (int)$row['tries']],
		);
		if ($claimed !== 1) {
			return;
		}
		if ($row['deleted_at'] !== null) {
			// Discarded before anything was sent: nothing was spent.
			$this->finish($row, 'photo_gone');
			return;
		}

		$provider = $this->config->provider();
		if ($provider === null || !$this->config->available() || $provider->id() !== $row['provider']) {
			$this->finish($row, 'not_configured');
			return;
		}
		try {
			// As the user who asked, and through the access check: a
			// grant that ended in the meantime ends the attempt.
			$viewer = $this->access->viewerFor((string)$row['user_id']);
			[, $photo, $wardrobe] = $this->located($viewer, $row);
			$this->photos->forWriting($viewer, (string)$photo['uuid'], $wardrobe->uuid);
			$cutout = $this->photos->file($viewer, (string)$photo['uuid'], $wardrobe->uuid, 'cutout')['data'];
		} catch (ApiException) {
			$this->finish($row, 'photo_gone');
			return;
		} catch (LockedException) {
			// Nothing was sent, so this was no try: the next run takes it
			// up again.
			$this->db->update(Tables::PRETTY, ['claimed_at' => null, 'tries' => (int)$row['tries']], ['id' => $id, 'claimed_at' => $now]);
			return;
		}
		$this->db->update(Tables::PRETTY, ['cutout_rev' => (int)$photo['cutout_rev']], ['id' => $id]);

		try {
			$image = Images::clean($provider->prettify(
				$this->config->key(),
				$this->config->model() ?? $provider->defaultModel(),
				$cutout,
				self::instruction($row['hint'] === null ? null : (string)$row['hint']),
			));
		} catch (ProviderException $e) {
			$this->finish($row, $e->kind);
			return;
		} catch (\Throwable $e) {
			// Not its message: it may repeat what was sent, or the key.
			$this->finish($row, ProviderException::FAILED, $e::class);
			return;
		}
		$this->files->keepAttemptImage($id, $image);
		$this->db->update(Tables::PRETTY, ['status' => 'done', 'finished_at' => $this->time->nowMs()], ['id' => $id]);
		$after = $this->db->selectOne(Tables::PRETTY, ['id' => $id]);
		if ($after === null || $after['deleted_at'] !== null) {
			// Discarded while the provider worked.
			$this->files->forgetAttemptImage($id);
		}
	}

	/**
	 * What a provider is told: the same for every request, and the
	 * user's hint.
	 */
	public static function instruction(?string $hint): string {
		return self::INSTRUCTION . ($hint === null ? '' : ' The owner adds: ' . $hint);
	}

	/**
	 * Works on what is pending and nobody is working on, the oldest
	 * first.
	 *
	 * @return int how many attempts were taken up
	 */
	public function workPending(int $most): int {
		$rows = $this->db->select(Tables::PRETTY, ['status' => 'pending'], ['id' => 'ASC'], $most);
		foreach ($rows as $row) {
			$this->work((int)$row['id']);
		}
		return count($rows);
	}

	/**
	 * Tidies up: the attempts of photos that are gone, the images
	 * nothing refers to, and the discarded attempts of earlier months,
	 * which no limit counts any more.
	 */
	public function sweep(): void {
		$qb = $this->db->qb();
		$qb->select('p.*')
			->from(Tables::PRETTY, 'p')
			->leftJoin('p', Tables::PHOTOS, 'f', $qb->expr()->eq('f.id', 'p.photo_id'))
			->where($qb->expr()->isNull('f.id'))
			->andWhere($qb->expr()->isNull('p.deleted_at'));
		foreach ($this->db->rows($qb) as $row) {
			$this->drop($row);
		}

		$month = self::month($this->time->nowMs());
		$qb = $this->db->qb();
		$qb->delete(Tables::PRETTY)
			->where($qb->expr()->isNotNull('deleted_at'))
			->andWhere($qb->expr()->lt('month', $qb->createNamedParameter($month)))
			->andWhere($qb->expr()->neq('status', $qb->createNamedParameter('pending')));
		$qb->executeStatement();

		foreach ($this->files->attemptImages() as $id) {
			$row = $this->db->selectOne(Tables::PRETTY, ['id' => $id]);
			if ($row === null || $row['deleted_at'] !== null) {
				$this->files->forgetAttemptImage($id);
			}
		}
	}

	/**
	 * @param array<string, mixed> $row
	 */
	private function drop(array $row): void {
		$this->db->update(Tables::PRETTY, ['deleted_at' => $this->time->nowMs()], ['id' => (int)$row['id']]);
		$this->files->forgetAttemptImage((int)$row['id']);
	}

	/**
	 * @param array<string, mixed> $row
	 */
	private function finish(array $row, string $error, ?string $thrown = null): void {
		$this->db->update(
			Tables::PRETTY,
			['status' => 'failed', 'error' => $error, 'finished_at' => $this->time->nowMs()],
			['id' => (int)$row['id'], 'status' => 'pending'],
		);
		// Ids and kinds, and nothing of what was sent or answered.
		$this->logger->warning('An attempt of the prettifier failed: {error}', [
			'app' => 'wardrobe',
			'attempt' => (string)$row['uuid'],
			'error' => $error,
			'provider' => (string)$row['provider'],
		] + ($thrown === null ? [] : ['thrown' => $thrown]));
	}

	/**
	 * How many attempts of this month count against a user's limit: all
	 * that did not fail, discarded or not.
	 */
	private function used(string $userId): int {
		return $this->db->count(Tables::PRETTY, [
			'user_id' => $userId,
			'month' => self::month($this->time->nowMs()),
			'status' => ['pending', 'done'],
		]);
	}

	/**
	 * An attempt the viewer may see, with its photo and wardrobe: one of
	 * a photo they may change. Anything else is not found.
	 *
	 * @return array{0: array<string, mixed>, 1: array<string, mixed>, 2: WardrobeAccess}
	 */
	private function find(Viewer $viewer, string $uuid): array {
		$rows = [];
		foreach ($this->db->select(Tables::PRETTY, [
			'uuid' => $uuid,
			'deleted_at' => null,
			'wardrobe_id' => array_map(static fn (WardrobeAccess $wardrobe): int => $wardrobe->id, $viewer->wardrobes()),
		]) as $row) {
			$rows[(int)$row['wardrobe_id']] = $row;
		}
		foreach ($viewer->wardrobes() as $wardrobe) {
			if (!isset($rows[$wardrobe->id]) || !$wardrobe->canEdit()) {
				continue;
			}
			try {
				return $this->located($viewer, $rows[$wardrobe->id]);
			} catch (ApiException) {
				continue;
			}
		}
		throw ApiException::notFound();
	}

	/**
	 * The photo and the wardrobe of an attempt, as the viewer sees them.
	 *
	 * @param array<string, mixed> $row
	 * @return array{0: array<string, mixed>, 1: array<string, mixed>, 2: WardrobeAccess}
	 */
	private function located(Viewer $viewer, array $row): array {
		$wardrobe = null;
		foreach ($viewer->wardrobes() as $candidate) {
			if ($candidate->id === (int)$row['wardrobe_id']) {
				$wardrobe = $candidate;
			}
		}
		$stored = $this->db->selectOne(Tables::PHOTOS, ['id' => (int)$row['photo_id']]);
		if ($wardrobe === null || $stored === null) {
			throw ApiException::notFound();
		}
		// The row was only read for its id: whether the viewer sees the
		// photo is the photo service's answer.
		[$photo] = $this->photos->find($viewer, (string)$stored['uuid'], $wardrobe->uuid) ?? throw ApiException::notFound();
		return [$row, $photo, $wardrobe];
	}

	/**
	 * @param array<string, mixed> $row
	 * @param array<string, mixed> $photo
	 * @return array<string, mixed>
	 */
	private function present(array $row, array $photo, WardrobeAccess $wardrobe): array {
		return [
			'id' => (string)$row['uuid'],
			'wardrobe' => $wardrobe->uuid,
			'photo' => (string)$photo['uuid'],
			'status' => (string)$row['status'],
			'hint' => $row['hint'] === null ? null : (string)$row['hint'],
			'error' => $row['error'] === null ? null : (string)$row['error'],
			'stale' => (int)$row['cutout_rev'] !== (int)$photo['cutout_rev'],
			'accepted' => $photo['pretty_file'] !== null && $photo['pretty_attempt'] === $row['uuid'],
			'requested_by' => (string)$row['user_id'],
			'created_at' => Time::format((int)$row['created_at']),
			'finished_at' => $row['finished_at'] === null ? null : Time::format((int)$row['finished_at']),
		];
	}

	private static function month(int $ms): string {
		return gmdate('Y-m', intdiv($ms, 1000));
	}
}

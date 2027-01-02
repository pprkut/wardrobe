<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: Copyright 2026  Heinz Wiesinger, Amsterdam, The Netherlands
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Wardrobe\Service;

use OCA\Wardrobe\Access\AccessService;
use OCA\Wardrobe\Access\Permission;
use OCA\Wardrobe\Access\Viewer;
use OCA\Wardrobe\Access\WardrobeAccess;
use OCA\Wardrobe\Db\Db;
use OCA\Wardrobe\Db\Refs;
use OCA\Wardrobe\Db\Tables;
use OCA\Wardrobe\Http\ApiException;
use OCA\Wardrobe\Photo\Images;
use OCA\Wardrobe\Photo\PhotoFiles;
use OCA\Wardrobe\Photo\White;
use OCA\Wardrobe\Util\Input;
use OCA\Wardrobe\Util\Time;
use OCP\AppFramework\Http;
use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\Lock\LockedException;

/**
 * Photos (docs/spec.md §6): the record of a photo, and its files. A photo
 * is seen by whoever may see its item, and its files are read from the
 * owner's storage only after that was checked here.
 */
class PhotoService extends EntityService {
	public const ROLES = ['main', 'label', 'detail', 'damage', 'worn'];
	/** The files of a photo that can be asked for. */
	public const FILES = ['original', 'mask', 'cutout', 'pretty', 'displayed'];
	/** How often something is stored again after someone else was faster. */
	private const TRIES = 5;

	/** Whether photos are shown with a look at their files. */
	private bool $live = false;

	public function __construct(
		Db $db,
		AccessService $access,
		Refs $refs,
		ChangeLog $changes,
		Time $time,
		private readonly ItemService $items,
		private readonly PhotoFiles $files,
	) {
		parent::__construct($db, $access, $refs, $changes, $time);
	}

	#[\Override]
	public function kind(): string {
		return 'photo';
	}

	#[\Override]
	protected function table(): string {
		return Tables::PHOTOS;
	}

	#[\Override]
	protected function order(): array {
		return ['item_id' => 'ASC', 'position' => 'ASC', 'id' => 'ASC'];
	}

	#[\Override]
	protected function sees(Viewer $viewer, array $row, WardrobeAccess $wardrobe): bool {
		$item = $this->items->row((int)$row['item_id']);
		return $item !== null && $viewer->item($item) !== null;
	}

	#[\Override]
	protected function wardrobeFor(Viewer $viewer, array $body): ?WardrobeAccess {
		return is_string($body['item'] ?? null) ? ($this->items->find($viewer, $body['item'])[1] ?? null) : null;
	}

	#[\Override]
	protected function validate(WardrobeAccess $wardrobe, Input $input, ?array $existing): array {
		$itemId = null;
		$item = $input->uuid('item', true);
		if ($item !== null) {
			$itemId = $this->refs->id(Tables::ITEMS, $wardrobe->id, $item);
			if ($itemId === null) {
				$input->error('item', 'There is no such item.');
			} elseif ($existing !== null && (int)$existing['item_id'] !== $itemId) {
				$input->error('item', 'A photo stays with its item.');
			}
		}
		$conditionId = null;
		$condition = $input->uuid('condition');
		if ($condition !== null) {
			$row = $this->db->selectOne(Tables::CONDITIONS, ['wardrobe_id' => $wardrobe->id, 'uuid' => $condition]);
			if ($row === null || (int)$row['item_id'] !== $itemId) {
				$input->error('condition', 'The item has no such condition.');
			} else {
				$conditionId = (int)$row['id'];
			}
		}
		return [
			'item_id' => $itemId,
			'condition_id' => $conditionId,
			'role' => $input->enum('role', self::ROLES) ?? 'main',
			'position' => $input->int('position', 0, 1_000_000)
				?? ($existing === null ? $this->nextPositionIn($itemId) : (int)$existing['position']),
		];
	}

	private function nextPositionIn(?int $itemId): int {
		if ($itemId === null) {
			return 0;
		}
		$positions = array_map(
			static fn (array $row): int => (int)$row['position'],
			$this->db->select(Tables::PHOTOS, ['item_id' => $itemId]),
		);
		return $positions === [] ? 0 : max($positions) + 1;
	}

	#[\Override]
	protected function fields(array $row, WardrobeAccess $wardrobe): array {
		if ($this->live) {
			$row = $this->look($row, $wardrobe);
		}
		$hasOriginal = $row['original_file'] !== null;
		$missing = (bool)$row['missing'];
		$hasMask = $hasOriginal && !$missing && $row['mask_file'] !== null;
		$hasPretty = $hasOriginal && !$missing && $row['pretty_file'] !== null;
		return [
			'item' => $this->refs->uuid(Tables::ITEMS, $wardrobe->id, $row['item_id']),
			'condition' => $this->refs->uuid(Tables::CONDITIONS, $wardrobe->id, $row['condition_id']),
			'role' => (string)$row['role'],
			'position' => (int)$row['position'],
			'width' => $row['width'] === null ? null : (int)$row['width'],
			'height' => $row['height'] === null ? null : (int)$row['height'],
			'has_original' => $hasOriginal,
			'has_mask' => $hasMask,
			'has_pretty' => $hasPretty,
			'pretty_stale' => $hasPretty && (bool)$row['pretty_stale'],
			'white' => $row['white'] === null ? null : (string)$row['white'],
			'missing' => $missing,
			'displayed' => match (true) {
				!$hasOriginal, $missing => null,
				$hasPretty => 'pretty',
				$hasMask => 'cutout',
				default => 'original',
			},
			'version' => (int)$row['version'],
		];
	}

	/**
	 * Looks whether the files of a photo are still there, and records
	 * what changed: an original that was deleted outside the app makes
	 * the photo missing, a mask that was deleted is no mask.
	 *
	 * @param array<string, mixed> $row
	 * @return array<string, mixed>
	 */
	private function look(array $row, WardrobeAccess $wardrobe): array {
		for ($tries = 0; $tries < self::TRIES && $row['original_file'] !== null; $tries++) {
			$found = $this->found($row, $wardrobe);
			if ($found === []) {
				return $row;
			}
			// Only if the photo is still as it was read: a file that isn't
			// there may have been replaced since.
			$changed = $this->change($row, $found, ['version' => (int)$row['version'], 'wardrobe_id' => (int)$row['wardrobe_id']]);
			if ($changed !== null) {
				return $changed;
			}
			$now = $this->now($row);
			if ($now === null) {
				return $row;
			}
			$row = $now;
		}
		return $row;
	}

	/**
	 * What is to be recorded about the files of a photo that has an
	 * original; nothing if all is as its row says.
	 *
	 * @param array<string, mixed> $row
	 * @return array<string, scalar|null>
	 */
	private function found(array $row, WardrobeAccess $wardrobe): array {
		$changed = [];
		$missing = !$this->files->exists($wardrobe->owner, $row['original_file']);
		if ($missing !== (bool)$row['missing']) {
			$changed['missing'] = $missing;
		}
		if (!$missing && $row['mask_file'] !== null && !$this->files->exists($wardrobe->owner, $row['mask_file'])) {
			$changed['mask_file'] = null;
			$changed['cutout_file'] = null;
			$changed += $this->newCutout($row);
		}
		if (!$missing && $row['pretty_file'] !== null && !$this->files->exists($wardrobe->owner, $row['pretty_file'])) {
			$changed = ['pretty_file' => null, 'pretty_attempt' => null, 'pretty_stale' => false] + $changed;
		}
		return $changed;
	}

	/**
	 * A photo that was read before, as it is now; null if it is gone or
	 * was moved to another wardrobe, where its files are someone else's.
	 *
	 * @param array<string, mixed> $row
	 * @return array<string, mixed>|null
	 */
	private function now(array $row): ?array {
		return $this->db->selectOne(Tables::PHOTOS, ['id' => (int)$row['id'], 'wardrobe_id' => (int)$row['wardrobe_id']]);
	}

	/**
	 * What changes with the cut-out: attempts of the prettifier made
	 * before are of another cut-out, and so is an accepted pretty image.
	 *
	 * @param array<string, mixed> $row
	 * @return array<string, scalar|null>
	 */
	private function newCutout(array $row): array {
		return ['cutout_rev' => (int)$row['cutout_rev'] + 1] + ($row['pretty_file'] !== null ? ['pretty_stale' => true] : []);
	}

	/**
	 * Stores what a cut-out is made from, if nobody else did since the
	 * photo was read; otherwise on top of what they stored. Until
	 * cutAgain() the photo has no cut-out, and whoever asks for it
	 * meanwhile, or after a failure, has it made. A mask that was replaced
	 * is deleted.
	 *
	 * @param array<string, mixed> $row
	 * @param array<string, scalar|null> $values what to store
	 * @return array<string, mixed> the photo as it is now
	 */
	private function claim(array $row, WardrobeAccess $wardrobe, array $values): array {
		for ($tries = 0; $tries < self::TRIES; $tries++) {
			$changed = $this->change(
				$row,
				$values + ['cutout_file' => null] + $this->newCutout($row),
				['cutout_rev' => (int)$row['cutout_rev'], 'wardrobe_id' => (int)$row['wardrobe_id']],
			);
			if ($changed !== null) {
				if ($changed['mask_file'] !== $row['mask_file']) {
					$this->files->delete($wardrobe->owner, [$row['mask_file']]);
				}
				return $changed;
			}
			$row = $this->now($row) ?? throw ApiException::notFound();
		}
		throw new LockedException((string)$row['uuid']);
	}

	/**
	 * Makes the cut-out from the original, the mask and the correction that
	 * are stored. Its file has the same name each time, so after writing it
	 * is looked at whether it still belongs to them; if not, it may have
	 * replaced a newer one, and is made again.
	 *
	 * A cut-out that can't be stored, as when the owner's quota is used up,
	 * is no less the cut-out: it is returned, and the photo goes on without
	 * a file of it.
	 *
	 * @param array<string, mixed> $row
	 * @param array{white: mixed, data: string}|null $made a cut-out of the mask that was just stored, and the correction it has
	 * @return array{row: array<string, mixed>, data: ?string} the photo as it is now, and its cut-out, if it has one
	 * @throws LockedException if what it is made from is in use at the moment
	 */
	private function cutAgain(array $row, WardrobeAccess $wardrobe, ?array $made = null): array {
		$stored = ['id' => (int)$row['id'], 'wardrobe_id' => (int)$row['wardrobe_id']];
		for ($tries = 0; $tries < self::TRIES; $tries++) {
			if ($row['mask_file'] === null) {
				return ['row' => $row, 'data' => null];
			}
			if ($made !== null && $made['white'] === $row['white']) {
				$data = $made['data'];
			} else {
				$original = $this->files->read($wardrobe->owner, $row['original_file']);
				$mask = $this->files->read($wardrobe->owner, $row['mask_file']);
				if ($original === null || $mask === null) {
					$now = $this->now($row) ?? throw ApiException::notFound();
					if ((int)$now['cutout_rev'] === (int)$row['cutout_rev']) {
						return ['row' => $row, 'data' => null];
					}
					// The mask was replaced since the photo was read, and what
					// was made is of the one before.
					$made = null;
					$row = $now;
					continue;
				}
				$data = Images::cutout($original, $mask, White::parse($row['white']));
			}
			$made = null;
			$item = $this->items->row((int)$row['item_id']) ?? throw ApiException::notFound();
			try {
				$file = $this->files->write($wardrobe->owner, (string)$item['uuid'], $row['uuid'] . '.cutout.png', $data);
			} catch (ApiException|LockedException) {
				// What is in the file now is unknown, so none is recorded.
				$file = null;
			}
			if ($this->db->update(Tables::PHOTOS, ['cutout_file' => $file], $stored + ['cutout_rev' => (int)$row['cutout_rev']]) > 0) {
				return ['row' => ['cutout_file' => $file] + $row, 'data' => $data];
			}
			// No longer wanted, and whatever it replaced is gone.
			$this->db->update(Tables::PHOTOS, ['cutout_file' => null], $stored);
			$this->files->forgetThumbnails($stored['id']);
			$now = $this->now($row);
			if ($now === null || $now['mask_file'] === null) {
				$this->files->deleteCutout($wardrobe->owner, (string)$item['uuid'], ['cutout_file' => $file] + $row);
			}
			$row = $now ?? throw ApiException::notFound();
		}
		throw new LockedException((string)$row['uuid']);
	}

	/**
	 * Makes the cut-out after what it is made from was stored. That is
	 * what was asked for, so files in use at the moment are no failure:
	 * the cut-out is made when it is asked for.
	 *
	 * @param array<string, mixed> $row
	 * @param array{white: mixed, data: string}|null $made as in cutAgain()
	 * @return array<string, mixed> the photo as it is now
	 */
	private function cutIfPossible(array $row, WardrobeAccess $wardrobe, ?array $made = null): array {
		try {
			return $this->cutAgain($row, $wardrobe, $made)['row'];
		} catch (LockedException) {
			return $this->now($row) ?? throw ApiException::notFound();
		}
	}

	/**
	 * Records a change of what a photo is displayed with.
	 *
	 * @param array<string, mixed> $row
	 * @param array<string, scalar|null> $values
	 * @param array<string, scalar|null>|null $if change it only if this is still so
	 * @return ($if is null ? array<string, mixed> : array<string, mixed>|null) null if it isn't
	 */
	private function change(array $row, array $values, ?array $if = null): ?array {
		$values += [
			'version' => (int)$row['version'] + 1,
			'etag' => bin2hex(random_bytes(16)),
			'updated_at' => $this->time->nowMs(),
		];
		$changed = $this->db->update(Tables::PHOTOS, $values, ['id' => (int)$row['id']] + ($if ?? []));
		if ($if !== null && $changed === 0) {
			return null;
		}
		$this->files->forgetThumbnails((int)$row['id']);
		$this->changes->changed((int)$row['wardrobe_id'], 'photo', (string)$row['uuid']);
		$item = $this->items->row((int)$row['item_id']);
		if ($item !== null) {
			$this->items->touch($item);
		}
		return $values + $row;
	}

	/**
	 * `item` narrows to the photos of one item; then their files are
	 * looked at.
	 */
	#[\Override]
	protected function filter(IQueryBuilder $qb, array $query, array $wardrobes): void {
		$item = $query['item'] ?? null;
		if ($item === null || $item === '') {
			return;
		}
		$ids = [];
		foreach ($wardrobes as $wardrobe) {
			$id = $this->refs->id(Tables::ITEMS, $wardrobe->id, $item);
			if ($id !== null) {
				$ids[] = $id;
			}
		}
		$this->db->where($qb, ['item_id' => $ids]);
		$this->live = true;
	}

	#[\Override]
	public function get(Viewer $viewer, string $uuid, mixed $wardrobeUuid = null): array {
		$this->live = true;
		return parent::get($viewer, $uuid, $wardrobeUuid);
	}

	#[\Override]
	protected function afterPut(array $row, ?array $existing, WardrobeAccess $wardrobe, Input $input): void {
		$this->touchItem($row);
	}

	#[\Override]
	protected function afterDelete(array $row, WardrobeAccess $wardrobe): void {
		$item = $this->items->row((int)$row['item_id']);
		$this->files->deletePhoto($wardrobe->owner, (string)($item['uuid'] ?? ''), $row);
		$this->files->forgetThumbnails((int)$row['id']);
		// The attempts of the prettifier go with their photo; their rows
		// stay for the month's count, and the job takes the images.
		$this->db->update(Tables::PRETTY, ['deleted_at' => $this->time->nowMs()], ['photo_id' => (int)$row['id'], 'deleted_at' => null]);
		$this->touchItem($row);
	}

	/**
	 * @param array<string, mixed> $row
	 */
	private function touchItem(array $row): void {
		$item = $this->items->row((int)$row['item_id']);
		if ($item !== null) {
			$this->items->touch($item);
		}
	}

	/**
	 * Stores the original of a photo. It is stored once and never
	 * changed; the same image again is accepted, so an upload can be
	 * repeated.
	 *
	 * @return array<string, mixed> the photo
	 */
	public function putOriginal(Viewer $viewer, string $uuid, mixed $wardrobeUuid, string $data): array {
		[$row, $wardrobe] = $this->forWriting($viewer, $uuid, $wardrobeUuid);
		$probe = Images::probe($data);
		$hash = hash('sha256', $data);
		$there = $row['original_file'] !== null && $this->files->exists($wardrobe->owner, $row['original_file']);
		if ($there) {
			if ($row['original_hash'] !== $hash) {
				throw new ApiException(Http::STATUS_CONFLICT, 'original_exists', 'The photo has an original, which is never changed. Make a new photo.');
			}
			return $this->present($row, $wardrobe);
		}
		// Decoded once, so that what is stored can be shown.
		Images::load($data, Images::CUTOUT_SIDE);
		$item = $this->items->row((int)$row['item_id']) ?? throw ApiException::notFound();
		$fileId = $this->files->write($wardrobe->owner, (string)$item['uuid'], $uuid . '.' . Images::TYPES[$probe['mime']], $data);
		$old = $row;
		$row = $this->change($row, [
			'original_file' => $fileId,
			'original_hash' => $hash,
			'mime' => $probe['mime'],
			'width' => $probe['width'],
			'height' => $probe['height'],
			'mask_file' => null,
			'cutout_file' => null,
			'white' => null,
			'missing' => false,
		] + $this->newCutout($row));
		// They were of the original that is gone.
		$this->files->delete($wardrobe->owner, [$old['mask_file']]);
		$this->files->deleteCutout($wardrobe->owner, (string)$item['uuid'], $old);
		return $this->present($row, $wardrobe);
	}

	/**
	 * Stores a new mask and makes the cut-out from it.
	 *
	 * @return array<string, mixed> the photo
	 */
	public function putMask(Viewer $viewer, string $uuid, mixed $wardrobeUuid, string $mask): array {
		[$row, $wardrobe] = $this->forWriting($viewer, $uuid, $wardrobeUuid);
		$original = $this->files->read($wardrobe->owner, $row['original_file']);
		if ($original === null) {
			throw new ApiException(Http::STATUS_CONFLICT, 'no_original', 'The photo has no original to mask.');
		}
		Images::checkMask($mask, (int)$row['width'], (int)$row['height']);
		// Made before anything is stored, as it refuses a mask that hides all.
		$made = ['white' => $row['white'], 'data' => Images::cutout($original, $mask, White::parse($row['white']))];
		$item = $this->items->row((int)$row['item_id']) ?? throw ApiException::notFound();
		// Each mask has a file of its own: who replaces or removes another
		// one at the same time deletes that one, and not this.
		$file = $this->files->write($wardrobe->owner, (string)$item['uuid'], $uuid . '.' . bin2hex(random_bytes(4)) . '.mask.png', $mask);
		try {
			$row = $this->claim($row, $wardrobe, ['mask_file' => $file, 'missing' => false]);
		} catch (\Throwable $e) {
			$this->files->delete($wardrobe->owner, [$file]);
			throw $e;
		}
		return $this->present($this->cutIfPossible($row, $wardrobe, $made), $wardrobe);
	}

	/**
	 * Removes the mask: the photo is shown as it is again.
	 *
	 * @return array<string, mixed> the photo
	 */
	public function deleteMask(Viewer $viewer, string $uuid, mixed $wardrobeUuid): array {
		[$row, $wardrobe] = $this->forWriting($viewer, $uuid, $wardrobeUuid);
		if ($row['mask_file'] !== null) {
			$old = $row;
			$row = $this->claim($row, $wardrobe, ['mask_file' => null]);
			$item = $this->items->row((int)$row['item_id']);
			$this->files->deleteCutout($wardrobe->owner, (string)($item['uuid'] ?? ''), $old);
		}
		return $this->present($row, $wardrobe);
	}

	/**
	 * Corrects the colours of a photo with something white in it, or with
	 * null shows them as they were taken again. The original stays what
	 * it is; the cut-out is made anew.
	 *
	 * @param mixed $white the colour the white thing has in the original, as `#rrggbb`
	 * @return array<string, mixed> the photo
	 */
	public function setWhite(Viewer $viewer, string $uuid, mixed $wardrobeUuid, mixed $white): array {
		[$row, $wardrobe] = $this->forWriting($viewer, $uuid, $wardrobeUuid);
		$colour = null;
		if ($white !== null) {
			$white = is_string($white) ? strtolower($white) : $white;
			$colour = White::parse($white) ?? throw ApiException::validation(['white' => 'Must be a colour like #c8a478.']);
			$problem = White::problem($colour);
			if ($problem !== null) {
				throw new ApiException(Http::STATUS_UNPROCESSABLE_ENTITY, 'not_white', 'The colours can\'t be corrected with this.', [], ['reason' => $problem]);
			}
		}
		if ($row['white'] === $white) {
			return $this->present($row, $wardrobe);
		}
		if (($colour !== null || $row['mask_file'] !== null) && !$this->files->exists($wardrobe->owner, $row['original_file'])) {
			throw new ApiException(Http::STATUS_CONFLICT, 'no_original', 'The photo has no original to correct.');
		}
		$row = $this->claim($row, $wardrobe, ['white' => $white]);
		return $this->present($this->cutIfPossible($row, $wardrobe), $wardrobe);
	}

	/**
	 * Makes an image the pretty image of a photo (docs/spec.md §7).
	 *
	 * @param string $image a PNG without metadata
	 * @param ?string $attempt the id of the attempt it came from
	 * @param bool $stale whether it was made from another cut-out than the photo has now
	 * @return array<string, mixed> the photo
	 */
	public function setPretty(Viewer $viewer, string $uuid, mixed $wardrobeUuid, string $image, ?string $attempt, bool $stale): array {
		[$row, $wardrobe] = $this->forWriting($viewer, $uuid, $wardrobeUuid);
		if ($row['original_file'] === null) {
			throw new ApiException(Http::STATUS_CONFLICT, 'no_original', 'The photo has no original.');
		}
		$item = $this->items->row((int)$row['item_id']) ?? throw ApiException::notFound();
		$row = $this->change($row, [
			'pretty_file' => $this->files->write($wardrobe->owner, (string)$item['uuid'], $uuid . '.pretty.png', $image),
			'pretty_attempt' => $attempt,
			'pretty_stale' => $stale,
		]);
		return $this->present($row, $wardrobe);
	}

	/**
	 * Takes the pretty image away: the photo is shown with its cut-out
	 * or its original again.
	 *
	 * @return array<string, mixed> the photo
	 */
	public function removePretty(Viewer $viewer, string $uuid, mixed $wardrobeUuid): array {
		[$row, $wardrobe] = $this->forWriting($viewer, $uuid, $wardrobeUuid);
		if ($row['pretty_file'] !== null) {
			$this->files->delete($wardrobe->owner, [$row['pretty_file']]);
			$row = $this->change($row, ['pretty_file' => null, 'pretty_attempt' => null, 'pretty_stale' => false]);
		}
		return $this->present($row, $wardrobe);
	}

	/**
	 * Dismisses the mark that the pretty image is older than the cut-out.
	 *
	 * @return array<string, mixed> the photo
	 */
	public function keepPretty(Viewer $viewer, string $uuid, mixed $wardrobeUuid): array {
		[$row, $wardrobe] = $this->forWriting($viewer, $uuid, $wardrobeUuid);
		if ($row['pretty_file'] !== null && (bool)$row['pretty_stale']) {
			$row = $this->change($row, ['pretty_stale' => false]);
		}
		return $this->present($row, $wardrobe);
	}

	/**
	 * A file of a photo: `original`, `mask`, `cutout`, or `displayed` for
	 * the one that is shown. With a size, a thumbnail of it.
	 *
	 * @return array{data: string, mime: string, etag: string}
	 */
	public function file(Viewer $viewer, string $uuid, mixed $wardrobeUuid, string $which, mixed $size = null): array {
		// The one place where the bytes of a photo leave the app: after
		// find(), which asks the access check about the item.
		[$row, $wardrobe] = $this->find($viewer, $uuid, $wardrobeUuid) ?? throw ApiException::notFound();
		if (!in_array($which, self::FILES, true)) {
			throw ApiException::notFound();
		}
		if ($size !== null && $size !== '' && !in_array((string)$size, array_map(strval(...), Images::SIZES), true)) {
			throw ApiException::badRequest('size must be one of ' . implode(', ', Images::SIZES) . '.');
		}
		$row = $this->look($row, $wardrobe);
		$shown = $which === 'displayed';
		if ($shown) {
			$which = match (true) {
				$row['pretty_file'] !== null => 'pretty',
				$row['mask_file'] !== null => 'cutout',
				default => 'original',
			};
		}
		$needed = $which === 'pretty' ? 'pretty_file' : ($which === 'original' ? 'original_file' : 'mask_file');
		if ($row['original_file'] === null || (bool)$row['missing'] || $row[$needed] === null) {
			throw ApiException::notFound();
		}
		// What is shown of a photo without a mask has its colours corrected;
		// the original itself is served as it was taken.
		$white = $shown && $which === 'original' ? White::parse($row['white']) : null;
		if ($white !== null) {
			$which = 'corrected';
			$size = $size === null || $size === '' ? Images::CUTOUT_SIDE : $size;
		}
		$etag = $which . '-' . (int)$row['version'] . '-' . (string)$row['etag'];

		if ($size !== null && $size !== '') {
			$name = $which . '-' . (int)$row['version'] . '-' . (int)$size;
			$thumbnail = $this->files->thumbnail((int)$row['id'], $name . '.webp') ?? $this->files->thumbnail((int)$row['id'], $name . '.png');
			if ($thumbnail === null) {
				$thumbnail = $white === null
					? Images::thumbnail($this->content($row, $wardrobe, $which), (int)$size)
					: Images::inTrueColours($this->content($row, $wardrobe, 'original'), (int)$size, $white);
				$this->files->keepThumbnail((int)$row['id'], $name . ($thumbnail['mime'] === 'image/webp' ? '.webp' : '.png'), $thumbnail);
			}
			return $thumbnail + ['etag' => $etag . '-' . (int)$size];
		}
		return [
			'data' => $this->content($row, $wardrobe, $which),
			'mime' => $which === 'original' ? (string)$row['mime'] : 'image/png',
			'etag' => $etag,
		];
	}

	/**
	 * @param array<string, mixed> $row
	 */
	private function content(array $row, WardrobeAccess $wardrobe, string $which): string {
		$data = $this->files->read($wardrobe->owner, $row[$which . '_file']);
		if ($data === null && $which === 'cutout') {
			// The cut-out can be made again from what it was made from.
			$data = $this->cutAgain($row, $wardrobe)['data'];
		} elseif ($data === null && $which === 'mask') {
			// Another one may have taken its place since the photo was read.
			$data = $this->files->read($wardrobe->owner, $this->now($row)['mask_file'] ?? null);
		}
		return $data ?? throw ApiException::notFound();
	}

	/**
	 * A photo for someone who wants to change it: found through the
	 * access check, and refused to who may only look.
	 *
	 * @return array{0: array<string, mixed>, 1: WardrobeAccess}
	 */
	public function forWriting(Viewer $viewer, string $uuid, mixed $wardrobeUuid): array {
		[$row, $wardrobe] = $this->find($viewer, $uuid, $wardrobeUuid) ?? throw ApiException::notFound();
		AccessService::need($wardrobe, Permission::Edit);
		return [$row, $wardrobe];
	}
}

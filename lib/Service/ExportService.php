<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: Copyright 2026  Heinz Wiesinger, Amsterdam, The Netherlands
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Wardrobe\Service;

use OCA\Wardrobe\Access\Viewer;
use OCA\Wardrobe\Db\Db;
use OCA\Wardrobe\Db\Tables;
use OCA\Wardrobe\Photo\PhotoFiles;
use OCA\Wardrobe\Util\Time;
use OCP\App\IAppManager;
use OCP\Lock\LockedException;

/**
 * The export of a user's own wardrobe (docs/spec.md §11): one archive
 * with a `wardrobe.json` and the files of the photos. The format is
 * described in docs/export-format.md; a change to what is written here
 * is a change to that document and, if old archives would be read
 * differently, a new version.
 *
 * The entities are written as the API shows them to their owner, so the
 * export goes through the access check like everything else, and holds
 * nothing of other wardrobes: a reference to something of another
 * wardrobe is left out.
 */
class ExportService {
	public const FORMAT = 'wardrobe-export';
	public const VERSION = 1;

	/** What the API shows and an archive doesn't need: it is computed, or of the place. */
	private const LEFT_OUT = [
		'wardrobe', 'etag', 'updated_at',
		'wear_count', 'last_worn', 'wears_since_care', 'care_due', 'cost_per_wear', 'open_conditions', 'photo',
		'has_original', 'has_mask', 'has_pretty', 'missing', 'displayed', 'version', 'width', 'height',
		'unavailable_items', 'partial', 'logged_by',
	];

	public function __construct(
		private readonly Db $db,
		private readonly Time $time,
		private readonly IAppManager $appManager,
		private readonly PhotoFiles $files,
		private readonly LayerService $layers,
		private readonly StoragePlaceService $places,
		private readonly CareKindService $careKinds,
		private readonly CategoryService $categories,
		private readonly AttributeService $attributes,
		private readonly ItemService $items,
		private readonly ConditionService $conditions,
		private readonly PhotoService $photos,
		private readonly ComboService $combos,
		private readonly WearService $wears,
		private readonly CareService $cares,
		private readonly PackingService $packing,
	) {
	}

	/**
	 * Writes the archive of the viewer's own wardrobe into a file.
	 */
	public function write(Viewer $viewer, string $path): void {
		$zip = new \ZipArchive();
		if ($zip->open($path, \ZipArchive::CREATE | \ZipArchive::OVERWRITE) !== true) {
			throw new \RuntimeException('The archive could not be made.');
		}
		$own = $viewer->own();
		$data = [
			'format' => self::FORMAT,
			'version' => self::VERSION,
			'exported_at' => Time::format($this->time->nowMs()),
			'app_version' => $this->appManager->getAppVersion('wardrobe'),
		];
		foreach ([
			'layers' => [$this->layers, Tables::LAYERS],
			'storage_places' => [$this->places, Tables::STORAGE_PLACES],
			'care_kinds' => [$this->careKinds, Tables::CARE_KINDS],
			'categories' => [$this->categories, Tables::CATEGORIES],
			'attributes' => [$this->attributes, Tables::ATTRIBUTES],
			'items' => [$this->items, Tables::ITEMS],
			'conditions' => [$this->conditions, Tables::CONDITIONS],
			'photos' => [$this->photos, Tables::PHOTOS],
			'combos' => [$this->combos, Tables::COMBOS],
			'wear_events' => [$this->wears, Tables::WEARS],
			'care_events' => [$this->cares, Tables::CARES],
			'packing_lists' => [$this->packing, Tables::PACKING],
		] as $name => [$service, $table]) {
			$data[$name] = [];
			foreach ($this->db->select($table, ['wardrobe_id' => $own->id], ['id' => 'ASC']) as $row) {
				$found = $service->find($viewer, (string)$row['uuid'], $own->uuid);
				if ($found === null) {
					continue;
				}
				$entity = array_diff_key($service->present($found[0], $own), array_flip(self::LEFT_OUT));
				$entity = match ($name) {
					'items' => $entity + ['states' => $this->states((int)$row['id'])],
					'photos' => $this->photo($zip, $own->owner, $found[0], $entity),
					'combos' => self::combo($entity, $own->uuid),
					'wear_events' => self::wear($entity, $own->uuid, $row),
					default => $entity,
				};
				if ($entity !== null) {
					$data[$name][] = $entity;
				}
			}
		}
		$zip->addFromString('wardrobe.json', json_encode($data, JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . "\n");
		if (!$zip->close()) {
			throw new \RuntimeException('The archive could not be written.');
		}
	}

	/**
	 * @return list<array<string, mixed>>
	 */
	private function states(int $itemId): array {
		$states = [];
		foreach ($this->db->select(Tables::ITEM_STATES, ['item_id' => $itemId], ['id' => 'ASC']) as $state) {
			$states[] = [
				'state' => (string)$state['state'],
				'state_note' => $state['note'] === null ? null : (string)$state['note'],
				'retired_reason' => $state['retired_reason'] === null ? null : (string)$state['retired_reason'],
				'since' => (string)$state['since'],
				'recorded_at' => Time::format((int)$state['recorded_at']),
			];
		}
		return $states;
	}

	/**
	 * The record of a photo with the names of its files in the archive.
	 * The cut-out is not exported: it is made again from the mask. The
	 * attempts of the prettifier are not exported either, only the image
	 * that was accepted.
	 *
	 * @param array<string, mixed> $row
	 * @param array<string, mixed> $entity
	 * @return array<string, mixed>
	 */
	private function photo(\ZipArchive $zip, string $owner, array $row, array $entity): array {
		$files = ['original' => null, 'mask' => null, 'pretty' => null];
		$original = $row['original_file'] === null ? null : $this->files->mustRead($owner, $row['original_file']);
		if ($original !== null) {
			$extension = match ((string)$row['mime']) {
				'image/jpeg' => 'jpg',
				'image/webp' => 'webp',
				default => 'png',
			};
			$files['original'] = 'photos/' . $row['uuid'] . '.' . $extension;
			$zip->addFromString($files['original'], $original);
			// Stored as they are: images don't get smaller.
			$zip->setCompressionName($files['original'], \ZipArchive::CM_STORE);
			$mask = $this->mask($owner, $row);
			if ($mask !== null) {
				$files['mask'] = 'photos/' . $row['uuid'] . '.mask.png';
				$zip->addFromString($files['mask'], $mask);
				$zip->setCompressionName($files['mask'], \ZipArchive::CM_STORE);
			}
			$pretty = $row['pretty_file'] === null ? null : $this->files->mustRead($owner, $row['pretty_file']);
			if ($pretty !== null) {
				$files['pretty'] = 'photos/' . $row['uuid'] . '.pretty.png';
				$zip->addFromString($files['pretty'], $pretty);
				$zip->setCompressionName($files['pretty'], \ZipArchive::CM_STORE);
			}
		}
		return $entity + ['files' => $files];
	}

	/**
	 * The mask of a photo. Another one may have taken its place since the
	 * photo was read; then it is that one.
	 *
	 * @param array<string, mixed> $row
	 */
	private function mask(string $owner, array $row): ?string {
		for ($tries = 0; $tries < 5; $tries++) {
			if ($row['mask_file'] === null) {
				return null;
			}
			$mask = $this->files->mustRead($owner, $row['mask_file']);
			$now = $mask === null ? $this->db->selectOne(Tables::PHOTOS, ['id' => (int)$row['id'], 'wardrobe_id' => (int)$row['wardrobe_id']]) : null;
			if ($now === null || $now['mask_file'] === $row['mask_file']) {
				return $mask;
			}
			$row = $now;
		}
		throw new LockedException((string)$row['uuid']);
	}

	/**
	 * A combo without the members that are of other wardrobes, or that its
	 * owner may not see any more.
	 *
	 * @param array<string, mixed> $entity
	 * @return array<string, mixed>
	 */
	private static function combo(array $entity, string $own): array {
		$members = [];
		foreach ($entity['members'] as $member) {
			if ($member['missing'] || ($member['item_wardrobe'] ?? $own) !== $own || ($member['combo_wardrobe'] ?? $own) !== $own) {
				continue;
			}
			unset($member['missing'], $member['item_wardrobe'], $member['combo_wardrobe']);
			$members[] = $member;
		}
		$entity['members'] = $members;
		return $entity;
	}

	/**
	 * A wear event without the items and the outfit that are of other
	 * wardrobes; null if it says that something was worn and nothing of
	 * this wardrobe was.
	 *
	 * @param array<string, mixed> $entity
	 * @param array<string, mixed> $row
	 * @return array<string, mixed>|null
	 */
	private static function wear(array $entity, string $own, array $row): ?array {
		$items = [];
		foreach ($entity['items'] as $item) {
			if ($item['item_wardrobe'] === $own) {
				unset($item['item_wardrobe']);
				$items[] = $item;
			}
		}
		if ($items === [] && $entity['status'] === 'worn') {
			return null;
		}
		$entity['items'] = $items;
		if ($entity['outfit_wardrobe'] !== $own) {
			$entity['outfit'] = null;
		}
		unset($entity['outfit_wardrobe']);
		// When it was said to have been worn: the order of a wear and a
		// care of the same day depends on it.
		$entity['worn_at'] = $row['worn_at'] === null ? null : Time::format((int)$row['worn_at']);
		return $entity;
	}
}

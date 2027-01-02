<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: Copyright 2026  Heinz Wiesinger, Amsterdam, The Netherlands
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Wardrobe\Service;

use OCA\Wardrobe\Access\Viewer;
use OCA\Wardrobe\Db\Db;
use OCA\Wardrobe\Db\Refs;
use OCA\Wardrobe\Db\Tables;
use OCA\Wardrobe\Http\ApiException;
use OCA\Wardrobe\Http\Preconditions;
use OCA\Wardrobe\Photo\Images;
use OCA\Wardrobe\Photo\PhotoFiles;
use OCA\Wardrobe\Util\Time;
use OCA\Wardrobe\Util\Uuid;
use OCP\AppFramework\Http;

/**
 * The import of an archive into the user's own wardrobe (docs/spec.md
 * §11, docs/export-format.md).
 *
 * Everything is written through the services the API uses, so an
 * archive is checked like requests are, and can do nothing a client
 * couldn't. The archive is read entry by entry and never unpacked.
 */
class ImportService {
	public const MODES = ['skip', 'replace'];
	private const MAX_JSON_BYTES = 256 * 1024 * 1024;

	/** The lists of an archive in the order they are read, with the kind of their entities. */
	private const LISTS = [
		'layers' => 'layer',
		'storage_places' => 'storage_place',
		'care_kinds' => 'care_kind',
		'categories' => 'category',
		'attributes' => 'attribute',
		'items' => 'item',
		'conditions' => 'condition',
		'photos' => 'photo',
		'combos' => 'combo',
		'wear_events' => 'wear_event',
		'care_events' => 'care_event',
		'packing_lists' => 'packing_list',
	];

	/** What a wardrobe is seeded with: an import into an empty wardrobe replaces it. */
	private const SEEDED = [
		Tables::ATTRIBUTES => 'attribute',
		Tables::CATEGORIES => 'category',
		Tables::CARE_KINDS => 'care_kind',
		Tables::LAYERS => 'layer',
	];

	/** What makes a wardrobe one with content. */
	private const CONTENT = [
		Tables::ITEMS, Tables::COMBOS, Tables::WEARS, Tables::CARES, Tables::STORAGE_PLACES, Tables::PACKING,
	];

	public function __construct(
		private readonly Db $db,
		private readonly Refs $refs,
		private readonly ChangeLog $changes,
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
		private readonly PhotoFiles $photoFiles,
		private readonly PackingService $packing,
	) {
	}

	/**
	 * @return array<string, array{EntityService, string}> kind => service and table
	 */
	private function services(): array {
		return [
			'layer' => [$this->layers, Tables::LAYERS],
			'storage_place' => [$this->places, Tables::STORAGE_PLACES],
			'care_kind' => [$this->careKinds, Tables::CARE_KINDS],
			'category' => [$this->categories, Tables::CATEGORIES],
			'attribute' => [$this->attributes, Tables::ATTRIBUTES],
			'item' => [$this->items, Tables::ITEMS],
			'condition' => [$this->conditions, Tables::CONDITIONS],
			'photo' => [$this->photos, Tables::PHOTOS],
			'combo' => [$this->combos, Tables::COMBOS],
			'wear_event' => [$this->wears, Tables::WEARS],
			'care_event' => [$this->cares, Tables::CARES],
			'packing_list' => [$this->packing, Tables::PACKING],
		];
	}

	/**
	 * Reads an archive into the viewer's own wardrobe: into an empty one
	 * as it is, into one with content by id, where `mode` says whether
	 * what is there already is skipped or replaced.
	 *
	 * @return array{empty: bool, created: array<string, int>, replaced: array<string, int>, skipped: array<string, int>, dropped_references: int}
	 */
	public function read(Viewer $viewer, string $path, mixed $mode): array {
		$zip = new \ZipArchive();
		if ($zip->open($path, \ZipArchive::RDONLY) !== true) {
			throw new ApiException(Http::STATUS_UNPROCESSABLE_ENTITY, 'not_an_archive', 'The file is not an archive of a wardrobe.');
		}
		try {
			$data = self::upgrade($this->json($zip));
			$own = $viewer->own();
			$empty = true;
			foreach (self::CONTENT as $table) {
				$empty = $empty && $this->db->count($table, ['wardrobe_id' => $own->id]) === 0;
			}
			if (!$empty && !in_array($mode, self::MODES, true)) {
				throw ApiException::badRequest('The wardrobe has content: mode must be skip or replace.');
			}
			// The files of photos that are replaced are deleted only when
			// the rest of the archive is in, too.
			return $this->photoFiles->keeping(fn (): array => $this->db->transaction(function () use ($viewer, $zip, $data, $empty, $mode): array {
				if ($empty) {
					$this->clear($viewer);
				}
				return ['empty' => $empty] + $this->write($viewer, $zip, $data, $empty || $mode === 'replace');
			}));
		} finally {
			$zip->close();
		}
	}

	/**
	 * @return array<string, mixed>
	 */
	private function json(\ZipArchive $zip): array {
		$stat = $zip->statName('wardrobe.json');
		if ($stat === false || $stat['size'] > self::MAX_JSON_BYTES) {
			throw new ApiException(Http::STATUS_UNPROCESSABLE_ENTITY, 'not_an_archive', 'The file is not an archive of a wardrobe.');
		}
		$raw = $zip->getFromName('wardrobe.json');
		$data = is_string($raw) ? json_decode($raw, true, 64) : null;
		if (!is_array($data) || ($data['format'] ?? null) !== ExportService::FORMAT || !is_int($data['version'] ?? null)) {
			throw new ApiException(Http::STATUS_UNPROCESSABLE_ENTITY, 'not_an_archive', 'The file is not an archive of a wardrobe.');
		}
		/** @var array<string, mixed> $data */
		return $data;
	}

	/**
	 * Brings the data of an older version of the format to this one. A
	 * new version adds its step here, so that every archive ever written
	 * is still read.
	 *
	 * @param array<string, mixed> $data
	 * @return array<string, mixed>
	 */
	private static function upgrade(array $data): array {
		$version = (int)$data['version'];
		if ($version < 1 || $version > ExportService::VERSION) {
			throw new ApiException(
				Http::STATUS_UNPROCESSABLE_ENTITY,
				'unsupported_version',
				'The archive was written by a newer version of the app.',
			);
		}
		// if ($version === 1) { ...; $version = 2; }
		return $data;
	}

	/**
	 * Empties the lists a new wardrobe was seeded with, so that the
	 * archive's take their place.
	 */
	private function clear(Viewer $viewer): void {
		$own = $viewer->own();
		foreach (self::SEEDED as $table => $kind) {
			foreach ($this->db->select($table, ['wardrobe_id' => $own->id]) as $row) {
				$this->changes->deleted($own->id, $kind, (string)$row['uuid']);
			}
			$this->db->delete($table, ['wardrobe_id' => $own->id]);
			$this->refs->forget($table);
		}
	}

	/**
	 * @param array<string, mixed> $data
	 * @return array{created: array<string, int>, replaced: array<string, int>, skipped: array<string, int>, dropped_references: int}
	 */
	private function write(Viewer $viewer, \ZipArchive $zip, array $data, bool $replace): array {
		$own = $viewer->own();
		/** @var array<string, int> $created */
		$created = [];
		/** @var array<string, int> $replaced */
		$replaced = [];
		/** @var array<string, int> $skipped */
		$skipped = [];
		$dropped = 0;
		$none = new Preconditions();
		$this->wears->restoring();
		foreach (self::LISTS as $name => $kind) {
			[$service, $table] = $this->services()[$kind];
			$entities = $data[$name] ?? [];
			if (!is_array($entities) || !array_is_list($entities)) {
				throw ApiException::validation([$name => 'Must be a list.']);
			}
			$created[$name] = $replaced[$name] = $skipped[$name] = 0;
			foreach ($this->ordered($name, $entities) as $index => $entity) {
				$uuid = is_array($entity) ? ($entity['id'] ?? null) : null;
				if (!is_array($entity) || !Uuid::isValid($uuid)) {
					throw ApiException::validation(["$name.$index.id" => 'Must be an id.']);
				}
				/** @var string $uuid */
				/** @var array<string, mixed> $entity */
				$existing = $this->db->selectOne($table, ['wardrobe_id' => $own->id, 'uuid' => $uuid]);
				if ($existing !== null && !$replace) {
					$skipped[$name]++;
					continue;
				}
				$body = ['wardrobe' => $own->uuid] + $this->body($viewer, $name, $entity, $dropped);
				try {
					if ($name === 'photos' && $existing !== null && $this->hasOriginal($zip, $entity)) {
						// The files of a photo are replaced with it. An
						// archive without them takes none away.
						$service->delete($viewer, $uuid, $own->uuid, $none);
					}
					$service->put($viewer, $uuid, $body, $none);
					if ($name === 'photos') {
						$this->files($viewer, $zip, $uuid, $entity);
					}
				} catch (ApiException $e) {
					throw $this->located($e, $name, $uuid);
				}
				$this->after($table, $name, $own->id, $uuid, $entity);
				if ($existing === null) {
					$created[$name]++;
				} else {
					$replaced[$name]++;
				}
			}
		}
		$this->items->forgetIndex();
		return ['created' => $created, 'replaced' => $replaced, 'skipped' => $skipped, 'dropped_references' => $dropped];
	}

	/**
	 * The entities of a list in an order in which each comes after what
	 * it refers to in the same list: a category after its parent, a combo
	 * after the combos in it.
	 *
	 * @param list<mixed> $entities
	 * @return list<mixed>
	 */
	private function ordered(string $name, array $entities): array {
		$needs = match ($name) {
			'categories', 'storage_places' => static fn (array $entity): array => [$entity['parent'] ?? null],
			'combos' => static fn (array $entity): array => array_map(
				static fn (mixed $member): mixed => is_array($member) ? ($member['combo'] ?? null) : null,
				is_array($entity['members'] ?? null) ? $entity['members'] : [],
			),
			default => null,
		};
		if ($needs === null) {
			return $entities;
		}
		$byId = [];
		foreach ($entities as $entity) {
			if (is_array($entity) && is_string($entity['id'] ?? null)) {
				$byId[$entity['id']] = $entity;
			}
		}
		$ordered = [];
		$done = [];
		$visit = function (array $entity) use (&$visit, &$ordered, &$done, $byId, $needs): void {
			$id = $entity['id'];
			if (isset($done[$id])) {
				return;
			}
			// Marked before its needs: a cycle ends here, and is refused
			// when the entity is written.
			$done[$id] = true;
			foreach ($needs($entity) as $needed) {
				if (is_string($needed) && isset($byId[$needed])) {
					$visit($byId[$needed]);
				}
			}
			$ordered[] = $entity;
		};
		foreach ($entities as $entity) {
			if (is_array($entity) && is_string($entity['id'] ?? null)) {
				$visit($entity);
			} else {
				$ordered[] = $entity;
			}
		}
		return $ordered;
	}

	/**
	 * What is sent to the service for an entity of an archive. Members
	 * of a combo and items of an event that the wardrobe doesn't have
	 * are left out, and counted.
	 *
	 * @param array<string, mixed> $entity
	 * @return array<string, mixed>
	 */
	private function body(Viewer $viewer, string $name, array $entity, int &$dropped): array {
		$own = $viewer->own();
		if ($name === 'combos' && is_array($entity['members'] ?? null)) {
			$members = [];
			foreach ($entity['members'] as $member) {
				if (is_array($member)) {
					$missing = match ($member['type'] ?? null) {
						'item' => $this->refs->id(Tables::ITEMS, $own->id, $member['item'] ?? null) === null,
						'combo' => $this->refs->id(Tables::COMBOS, $own->id, $member['combo'] ?? null) === null,
						default => false,
					};
					if ($missing) {
						$dropped++;
						continue;
					}
					$member = ['item_wardrobe' => $own->uuid, 'combo_wardrobe' => $own->uuid] + $member;
				}
				$members[] = $member;
			}
			$entity['members'] = $members;
		}
		if ($name === 'wear_events') {
			$items = [];
			foreach (is_array($entity['items'] ?? null) ? $entity['items'] : [] as $item) {
				if (is_array($item)) {
					if ($this->refs->id(Tables::ITEMS, $own->id, $item['item'] ?? null) === null) {
						$dropped++;
						continue;
					}
					$item = ['item_wardrobe' => $own->uuid] + $item;
				}
				$items[] = $item;
			}
			$entity['items'] = $items;
			if (is_string($entity['outfit'] ?? null)) {
				if ($this->refs->id(Tables::COMBOS, $own->id, $entity['outfit']) === null) {
					$entity['outfit'] = null;
					$dropped++;
				} else {
					$entity['outfit_wardrobe'] = $own->uuid;
				}
			}
		}
		if ($name === 'packing_lists' && is_array($entity['members'] ?? null)) {
			$members = [];
			foreach ($entity['members'] as $member) {
				if (is_array($member)) {
					$missing = match ($member['type'] ?? null) {
						'item' => $this->refs->id(Tables::ITEMS, $own->id, $member['item'] ?? null) === null,
						'combo' => $this->refs->id(Tables::COMBOS, $own->id, $member['combo'] ?? null) === null,
						default => false,
					};
					if ($missing) {
						$dropped++;
						continue;
					}
				}
				$members[] = $member;
			}
			$entity['members'] = $members;
		}
		if ($name === 'care_events' && is_array($entity['items'] ?? null)) {
			$items = [];
			foreach ($entity['items'] as $item) {
				if ($this->refs->id(Tables::ITEMS, $own->id, $item) === null) {
					$dropped++;
					continue;
				}
				$items[] = $item;
			}
			$entity['items'] = $items;
		}
		return $entity;
	}

	/**
	 * The files of a photo, from the archive.
	 *
	 * @param array<string, mixed> $entity
	 */
	private function files(Viewer $viewer, \ZipArchive $zip, string $uuid, array $entity): void {
		$files = is_array($entity['files'] ?? null) ? $entity['files'] : [];
		$original = $this->entry($zip, $files['original'] ?? null);
		if ($original === null) {
			return;
		}
		$own = $viewer->own();
		$this->photos->putOriginal($viewer, $uuid, $own->uuid, $original);
		if (($entity['white'] ?? null) !== null) {
			// Before the mask, so that the cut-out is made once.
			$this->photos->setWhite($viewer, $uuid, $own->uuid, $entity['white']);
		}
		$mask = $this->entry($zip, $files['mask'] ?? null);
		if ($mask !== null) {
			$this->photos->putMask($viewer, $uuid, $own->uuid, $mask);
		}
		$pretty = $this->entry($zip, $files['pretty'] ?? null);
		if ($pretty !== null) {
			try {
				// As every image from outside: only its pixels are kept.
				$pretty = Images::clean($pretty);
			} catch (\Throwable) {
				throw new ApiException(Http::STATUS_UNPROCESSABLE_ENTITY, 'invalid_image', 'A pretty image of the archive is not an image.');
			}
			$this->photos->setPretty($viewer, $uuid, $own->uuid, $pretty, null, ($entity['pretty_stale'] ?? false) === true);
		}
	}

	/**
	 * @param array<string, mixed> $entity
	 */
	private function hasOriginal(\ZipArchive $zip, array $entity): bool {
		$name = is_array($entity['files'] ?? null) ? ($entity['files']['original'] ?? null) : null;
		return is_string($name) && str_starts_with($name, 'photos/') && $zip->statName($name) !== false;
	}

	/**
	 * An entry of the archive by its name, or null if there is none. It
	 * is read into memory, never written to a path that the archive
	 * names.
	 */
	private function entry(\ZipArchive $zip, mixed $name): ?string {
		if (!is_string($name) || !str_starts_with($name, 'photos/')) {
			return null;
		}
		$stat = $zip->statName($name);
		if ($stat === false) {
			return null;
		}
		if ($stat['size'] > Images::MAX_BYTES) {
			throw new ApiException(Http::STATUS_REQUEST_ENTITY_TOO_LARGE, 'image_too_large', 'An image of the archive is larger than 32 MB.');
		}
		$data = $zip->getFromName($name);
		return is_string($data) ? $data : null;
	}

	/**
	 * What an archive holds that a request can't say: when an entity
	 * was made, the states an item had, and when an event was said to
	 * have been worn.
	 *
	 * @param array<string, mixed> $entity
	 */
	private function after(string $table, string $name, int $wardrobeId, string $uuid, array $entity): void {
		$row = $this->db->selectOne($table, ['wardrobe_id' => $wardrobeId, 'uuid' => $uuid]);
		if ($row === null) {
			return;
		}
		$id = (int)$row['id'];
		$values = [];
		$created = Time::parse($entity['created_at'] ?? null);
		if ($created !== null) {
			$values['created_at'] = $created;
		}
		if ($name === 'wear_events' && $row['worn_at'] !== null) {
			$wornAt = Time::parse($entity['worn_at'] ?? null);
			if ($wornAt !== null) {
				$values['worn_at'] = $wornAt;
				$this->db->update(Tables::WEAR_ITEMS, ['logged_at' => $wornAt], ['wear_id' => $id]);
			}
		}
		$this->db->update($table, $values, ['id' => $id]);

		if ($name === 'items' && is_array($entity['states'] ?? null) && $entity['states'] !== []) {
			$states = [];
			foreach ($entity['states'] as $state) {
				$recorded = is_array($state) ? Time::parse($state['recorded_at'] ?? null) : null;
				if (!is_array($state) || $recorded === null
					|| !in_array($state['state'] ?? null, ItemService::STATES, true)
					|| !Time::isDate($state['since'] ?? null)) {
					// A history that can't be read is not worth refusing
					// the item for: it keeps the one state it has.
					return;
				}
				$states[] = [
					'wardrobe_id' => $wardrobeId,
					'item_id' => $id,
					'state' => (string)$state['state'],
					'note' => is_string($state['state_note'] ?? null) ? mb_substr($state['state_note'], 0, 255) : null,
					'retired_reason' => in_array($state['retired_reason'] ?? null, ItemService::RETIRED_REASONS, true) ? (string)$state['retired_reason'] : null,
					'since' => (string)$state['since'],
					'recorded_at' => $recorded,
				];
			}
			$this->db->delete(Tables::ITEM_STATES, ['item_id' => $id]);
			foreach ($states as $state) {
				$this->db->insert(Tables::ITEM_STATES, $state);
			}
		}
	}

	/**
	 * An error of a service, with the place in the archive it is about.
	 */
	private function located(ApiException $e, string $name, string $uuid): ApiException {
		if ($e->getStatus() >= Http::STATUS_INTERNAL_SERVER_ERROR) {
			// Nothing is wrong with the archive.
			return $e;
		}
		$body = $e->toBody();
		$fields = [];
		foreach (is_array($body['fields'] ?? null) ? $body['fields'] : [] as $field => $message) {
			$fields["$name.$uuid.$field"] = (string)$message;
		}
		if ($fields === []) {
			$fields["$name.$uuid"] = (string)($body['message'] ?? 'Could not be imported.');
		}
		return ApiException::validation($fields);
	}
}

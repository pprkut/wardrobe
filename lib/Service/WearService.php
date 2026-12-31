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
use OCA\Wardrobe\Util\Input;
use OCA\Wardrobe\Util\Page;
use OCA\Wardrobe\Util\Time;
use OCP\IDateTimeZone;

/**
 * Wear events (docs/spec.md §8): a date, and the items that were worn,
 * each with its layer. That list is what wear counts come from.
 *
 * An event belongs to the wardrobe it was logged in and may hold items
 * of other wardrobes. It is shown per item (§9): who may edit its
 * wardrobe, or logged it, sees the event with those of its items they
 * may see; who may edit only the wardrobe of an item in it sees that the
 * item was worn, when and by whom, and nothing else of the event. Who may
 * only look sees neither (Viewer::history()). What is shown is decided
 * in show(), and every path here goes through it.
 */
class WearService extends EntityService {
	public const STATUSES = ['planned', 'worn'];
	private const MAX_ITEMS = 200;

	/** @var array<int, list<array<string, mixed>>> wear id => its items in order */
	private array $wearItems = [];
	/** @var array<int, array<string, mixed>|null> item id => row */
	private array $itemRows = [];
	/** @var list<array<string, scalar|null>>|null the items of the body that is being written */
	private ?array $pending = null;
	/** Whether events are restored from an archive, and not logged now. */
	private bool $restoring = false;

	public function __construct(
		Db $db,
		AccessService $access,
		Refs $refs,
		ChangeLog $changes,
		Time $time,
		private readonly ItemService $items,
		private readonly ComboService $combos,
		private readonly ItemEvents $events,
		private readonly IDateTimeZone $timeZone,
	) {
		parent::__construct($db, $access, $refs, $changes, $time);
	}

	/**
	 * From now on, events come from an archive: what they did to their
	 * items is in the archive, too, and isn't done again.
	 */
	public function restoring(): void {
		$this->restoring = true;
	}

	#[\Override]
	public function kind(): string {
		return 'wear_event';
	}

	#[\Override]
	protected function table(): string {
		return Tables::WEARS;
	}

	/**
	 * The whole event. Who doesn't see it may still see it through an
	 * item, see throughItems().
	 */
	#[\Override]
	protected function sees(Viewer $viewer, array $row, WardrobeAccess $wardrobe): bool {
		return $viewer->history($wardrobe, (string)$row['logged_by']);
	}

	#[\Override]
	protected function validate(WardrobeAccess $wardrobe, Input $input, ?array $existing): array {
		$viewer = $this->access->viewer();
		$status = $input->enum('status', self::STATUSES) ?? 'worn';
		$time = $input->string('time', false, 5);
		if ($time !== null && preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $time) !== 1) {
			$input->error('time', 'Must be a time like 08:30.');
			$time = null;
		}

		$before = [];
		foreach ($existing === null ? [] : $this->itemsOf((int)$existing['id']) as $entry) {
			$before[(int)$entry['item_id']] = $entry;
		}

		$comboId = null;
		$outfit = $input->uuid('outfit');
		if ($outfit !== null) {
			$found = $this->combos->find($viewer, $outfit, $input->raw('outfit_wardrobe'))
				?? ($input->has('outfit_wardrobe') ? null : $this->combos->find($viewer, $outfit));
			if ($found === null) {
				$input->error('outfit', 'There is no such outfit.');
			} else {
				$comboId = (int)$found[0]['id'];
			}
		} elseif ($existing !== null && $existing['combo_id'] !== null && $this->outfit($viewer, $existing) === null) {
			// An outfit the writer can't see is not theirs to take away.
			$comboId = (int)$existing['combo_id'];
		}

		$entries = [];
		foreach ($input->list('items', self::MAX_ITEMS) ?? [] as $i => $entry) {
			if (!is_array($entry) || ($entry !== [] && array_is_list($entry))) {
				$input->error("items.$i", 'Must be an object.');
				continue;
			}
			$one = new Input($entry, "items.$i.");
			$values = $this->entry($viewer, $wardrobe, $one, $status, $before, $existing !== null && $existing['status'] === 'worn');
			if ($values !== null) {
				if (isset($entries[(int)$values['item_id']])) {
					$one->error('item', 'An item is worn once in an event.');
				}
				$entries[(int)$values['item_id']] = $values;
			}
			$input->adopt($one);
		}
		// What the writer can't see stays as it is, and where it was.
		$entries = array_values($entries);
		$position = 0;
		foreach ($before as $itemId => $entry) {
			$item = $this->itemRow($itemId);
			if ($item !== null && $viewer->item($item) === null) {
				array_splice($entries, min($position, count($entries)), 0, [[
					'item_id' => $itemId,
					'item_wardrobe_id' => (int)$item['wardrobe_id'],
					'layer_id' => $entry['layer_id'] === null ? null : (int)$entry['layer_id'],
				]]);
			}
			$position++;
		}
		if ($status === 'worn' && $entries === [] && !$input->failed('items')) {
			$input->error('items', 'Something must have been worn.');
		}
		$this->pending = $entries;

		$wornAt = null;
		if ($status === 'worn') {
			$wornAt = $existing !== null && $existing['worn_at'] !== null ? (int)$existing['worn_at'] : $this->time->nowMs();
		}
		return [
			'wear_date' => $input->date('date', true),
			'wear_time' => $time,
			'status' => $status,
			'combo_id' => $comboId,
			'note' => $input->string('note', false, 10_000),
			'rating' => $input->int('rating', 1, 5),
			'occasion' => $input->string('occasion'),
			'logged_by' => $existing === null ? $viewer->userId : (string)$existing['logged_by'],
			'worn_at' => $wornAt,
			'items_hash' => sha1(json_encode($entries, JSON_THROW_ON_ERROR)),
		];
	}

	/**
	 * The columns of one worn item, or what is wrong with it.
	 *
	 * @param array<int, array<string, mixed>> $before the items the event has, by item id
	 * @param bool $wasWorn whether the event counted as worn already
	 * @return array{item_id: int, item_wardrobe_id: int, layer_id: ?int}|null
	 */
	private function entry(Viewer $viewer, WardrobeAccess $wardrobe, Input $entry, string $status, array $before, bool $wasWorn): ?array {
		$uuid = $entry->uuid('item', true);
		$layerId = null;
		$layer = $entry->uuid('layer');
		if ($layer !== null) {
			$layerId = $this->refs->id(Tables::LAYERS, $wardrobe->id, $layer);
			if ($layerId === null) {
				$entry->error('layer', 'There is no such layer in the event\'s wardrobe.');
			}
		}
		if ($uuid === null) {
			return null;
		}
		// Any item the writer may see: in the event's own wardrobe unless
		// the entry says where.
		$found = $entry->has('item_wardrobe')
			? $this->items->find($viewer, $uuid, $entry->raw('item_wardrobe'))
			: ($this->items->find($viewer, $uuid, $wardrobe->uuid) ?? $this->items->find($viewer, $uuid));
		if ($found === null) {
			$entry->error('item', 'There is no such item.');
			return null;
		}
		// Seeing it is enough: what is borrowed is worn too, and counts for
		// the item (docs/decisions/0006).
		[$item] = $found;
		$known = isset($before[(int)$item['id']]);
		if ($status === 'worn' && $item['state'] === 'wanted' && !($known && $wasWorn)) {
			$entry->error('item', 'An item that is wanted can\'t have been worn.');
		}
		if ($layer === null && (int)$item['wardrobe_id'] === $wardrobe->id) {
			// Where things of the category usually go.
			$category = $this->db->selectOne(Tables::CATEGORIES, ['id' => (int)$item['category_id']]);
			$layerId = $category === null || $category['default_layer_id'] === null ? null : (int)$category['default_layer_id'];
		}
		return ['item_id' => (int)$item['id'], 'item_wardrobe_id' => (int)$item['wardrobe_id'], 'layer_id' => $layerId];
	}

	#[\Override]
	protected function afterPut(array $row, ?array $existing, WardrobeAccess $wardrobe, Input $input): void {
		$wearId = (int)$row['id'];
		$before = $existing === null ? [] : $this->itemsOf($wearId);
		$old = array_map(static fn (array $entry): int => (int)$entry['item_id'], $before);
		$this->db->delete(Tables::WEAR_ITEMS, ['wear_id' => $wearId]);
		$new = [];
		foreach ($this->pending ?? [] as $position => $entry) {
			$this->db->insert(Tables::WEAR_ITEMS, $entry + [
				'wardrobe_id' => $wardrobe->id,
				'wear_id' => $wearId,
				'position' => $position,
				'wear_date' => (string)$row['wear_date'],
				'worn' => $row['status'] === 'worn',
				'logged_at' => (int)($row['worn_at'] ?? 0),
			]);
			$new[] = (int)$entry['item_id'];
		}
		unset($this->wearItems[$wearId]);
		$this->events->tellWear($row, false, array_values(array_unique(array_map(
			static fn (array $entry): int => (int)$entry['item_wardrobe_id'],
			$before,
		))));
		$counted = $row['status'] === 'worn' || ($existing !== null && $existing['status'] === 'worn');
		$changed = $existing === null
			|| $existing['items_hash'] !== $row['items_hash']
			|| $existing['wear_date'] !== $row['wear_date']
			|| $existing['status'] !== $row['status'];
		if (!$this->restoring) {
			$this->putOn($row, $existing, $old, $new);
		}
		if ($counted && $changed) {
			$this->events->touchItems([...$old, ...$new]);
			$this->items->forgetIndex();
		}
	}

	/**
	 * What is worn today by this event and wasn't before is out of the
	 * closet now (docs/decisions/0015). A plan or a day that is past says
	 * nothing about where an item is.
	 *
	 * @param array<string, mixed> $row
	 * @param array<string, mixed>|null $existing
	 * @param list<int> $old
	 * @param list<int> $new
	 */
	private function putOn(array $row, ?array $existing, array $old, array $new): void {
		$viewer = $this->access->viewer();
		$now = intdiv($this->time->nowMs(), 1000);
		$today = $this->time->dayIn($this->timeZone->getTimeZone($now, $viewer->userId));
		$wornToday = static fn (?array $event): bool => $event !== null && $event['status'] === 'worn' && $event['wear_date'] === $today;
		if ($wornToday($row)) {
			$this->items->wornToday($viewer, array_values(array_diff($new, $wornToday($existing) ? $old : [])), $today);
		}
	}

	#[\Override]
	protected function afterDelete(array $row, WardrobeAccess $wardrobe): void {
		$wearId = (int)$row['id'];
		$before = $this->itemsOf($wearId);
		$old = array_map(static fn (array $entry): int => (int)$entry['item_id'], $before);
		$this->db->delete(Tables::WEAR_ITEMS, ['wear_id' => $wearId]);
		unset($this->wearItems[$wearId]);
		$this->events->tellWear($row, true, array_values(array_unique(array_map(
			static fn (array $entry): int => (int)$entry['item_wardrobe_id'],
			$before,
		))));
		if ($row['status'] === 'worn') {
			$this->events->touchItems($old);
			$this->items->forgetIndex();
		}
	}

	#[\Override]
	protected function fields(array $row, WardrobeAccess $wardrobe): array {
		return $this->show($row, $this->access->viewer(), $wardrobe);
	}

	/**
	 * What a viewer sees of an event: all of it but the items and the
	 * outfit they may not see if they see it as a whole, and otherwise
	 * only that the items they may see were worn, when and by whom.
	 * That they are planned to be worn is told only of the viewer's own.
	 *
	 * @param array<string, mixed> $row
	 * @param ?WardrobeAccess $wardrobe the event's wardrobe, if the viewer sees the whole event
	 * @return array<string, mixed>
	 */
	private function show(array $row, Viewer $viewer, ?WardrobeAccess $wardrobe): array {
		$items = [];
		foreach ($this->itemsOf((int)$row['id']) as $entry) {
			$item = $this->itemRow((int)$entry['item_id']);
			$access = $item === null ? null : $viewer->item($item);
			if ($item === null || $access === null || ($wardrobe === null && !self::showsThrough($viewer, $entry, $access))) {
				continue;
			}
			$items[] = [
				'item' => (string)$item['uuid'],
				'item_wardrobe' => $access->uuid,
				'layer' => $wardrobe === null ? null : $this->refs->uuid(Tables::LAYERS, $wardrobe->id, $entry['layer_id']),
			];
		}
		$outfit = $this->outfit($viewer, $row);
		return [
			'date' => (string)$row['wear_date'],
			'time' => $row['wear_time'] === null ? null : (string)$row['wear_time'],
			'status' => (string)$row['status'],
			'outfit' => $outfit === null ? null : $outfit[0],
			'outfit_wardrobe' => $outfit === null ? null : $outfit[1],
			'note' => $wardrobe === null || $row['note'] === null ? null : (string)$row['note'],
			'rating' => $wardrobe === null || $row['rating'] === null ? null : (int)$row['rating'],
			'occasion' => $wardrobe === null || $row['occasion'] === null ? null : (string)$row['occasion'],
			'logged_by' => (string)$row['logged_by'],
			'items' => $items,
			'partial' => $wardrobe === null,
		];
	}

	/**
	 * Whether an item shows an event to someone who may see the item but
	 * not the event as a whole: that it was worn to who may edit the
	 * item's wardrobe, a plan only to the item's owner.
	 *
	 * @param array<string, mixed> $entry the item in the event
	 */
	private static function showsThrough(Viewer $viewer, array $entry, WardrobeAccess $access): bool {
		return $access->isOwn() || ((bool)$entry['worn'] && $viewer->history($access));
	}

	/**
	 * The outfit an event started from, if it exists for the viewer: its
	 * id and its wardrobe's.
	 *
	 * @param array<string, mixed> $row
	 * @return array{string, string}|null
	 */
	private function outfit(Viewer $viewer, array $row): ?array {
		if ($row['combo_id'] === null) {
			return null;
		}
		$combo = $this->db->selectOne(Tables::COMBOS, ['id' => (int)$row['combo_id']]);
		$wardrobe = $combo === null ? null : $viewer->wardrobe((int)$combo['wardrobe_id']);
		if ($combo === null || $wardrobe === null || $this->combos->find($viewer, (string)$combo['uuid'], $wardrobe->uuid) === null) {
			return null;
		}
		return [(string)$combo['uuid'], $wardrobe->uuid];
	}

	/**
	 * An event the viewer sees only through its items.
	 *
	 * @param array<string, mixed> $row
	 * @return array<string, mixed>
	 */
	private function presentPartial(array $row, Viewer $viewer, string $wardrobeUuid): array {
		return ['id' => (string)$row['uuid'], 'wardrobe' => $wardrobeUuid]
			+ $this->show($row, $viewer, null)
			+ [
				'created_at' => Time::format((int)$row['created_at']),
				'updated_at' => Time::format((int)$row['updated_at']),
				'etag' => (string)$row['etag'],
			];
	}

	/**
	 * The events the viewer doesn't see as a whole, but through an item
	 * that was worn in them: the rows, and the ids of their wardrobes.
	 *
	 * @param array<string, scalar|null|list<int>|list<string>> $where narrows the events
	 * @return array{0: list<array<string, mixed>>, 1: array<int, string>} rows, and wardrobe id => uuid
	 */
	private function throughItems(Viewer $viewer, array $where = []): array {
		$whole = $viewer->wardrobeIds(Permission::Edit);
		$wearIds = [];
		foreach ($this->db->select(Tables::WEAR_ITEMS, ['item_wardrobe_id' => $whole]) as $entry) {
			if (in_array((int)$entry['wardrobe_id'], $whole, true)) {
				continue;
			}
			$item = $this->itemRow((int)$entry['item_id']);
			$access = $item === null ? null : $viewer->item($item);
			if ($access !== null && self::showsThrough($viewer, $entry, $access)) {
				$wearIds[(int)$entry['wear_id']] = true;
			}
		}
		$rows = [];
		foreach (array_chunk(array_keys($wearIds), 500) as $chunk) {
			foreach ($this->db->select(Tables::WEARS, ['id' => $chunk] + $where) as $row) {
				$wardrobe = $viewer->wardrobe((int)$row['wardrobe_id']);
				if ($wardrobe === null || !$this->sees($viewer, $row, $wardrobe)) {
					$rows[] = $row;
				}
			}
		}
		$uuids = [];
		$wardrobeIds = array_values(array_unique(array_map(static fn (array $row): int => (int)$row['wardrobe_id'], $rows)));
		foreach (array_chunk($wardrobeIds, 500) as $chunk) {
			foreach ($this->db->select(Tables::WARDROBES, ['id' => $chunk]) as $wardrobe) {
				$uuids[(int)$wardrobe['id']] = (string)$wardrobe['uuid'];
			}
		}
		return [$rows, $uuids];
	}

	/**
	 * The list: `status`, `from` and `to` (dates), `item`, `outfit`,
	 * `mine`, `wardrobe`; the newest first, or the oldest with
	 * `sort=date`.
	 */
	#[\Override]
	public function list(Viewer $viewer, array $query): array {
		$status = $query['status'] ?? null;
		if (!in_array($status, [null, '', ...self::STATUSES], true)) {
			throw ApiException::badRequest('status must be planned or worn.');
		}
		foreach (['from', 'to'] as $name) {
			if (($query[$name] ?? '') !== '' && !Time::isDate($query[$name])) {
				throw ApiException::badRequest("$name must be a date like 2026-12-15.");
			}
		}
		$sort = $query['sort'] ?? '-date';
		if (!in_array($sort, ['', 'date', '-date'], true)) {
			throw ApiException::badRequest('sort must be date or -date.');
		}
		$mine = in_array($query['mine'] ?? null, ['true', '1', true], true);
		$wardrobeUuid = $query['wardrobe'] ?? null;

		$wardrobes = [];
		foreach ($this->wardrobesOf($viewer, $wardrobeUuid) as $wardrobe) {
			if (!$mine || $wardrobe->isOwn() || $wardrobe->merged) {
				$wardrobes[$wardrobe->id] = $wardrobe;
			}
		}
		/** @var list<array{0: array<string, mixed>, 1: WardrobeAccess|string}> $found */
		$found = [];
		foreach ($this->db->select(Tables::WEARS, ['wardrobe_id' => array_keys($wardrobes)]) as $row) {
			$wardrobe = $wardrobes[(int)$row['wardrobe_id']];
			if ($this->sees($viewer, $row, $wardrobe)) {
				$found[] = [$row, $wardrobe];
			}
		}
		if (!$mine) {
			[$rows, $uuids] = $this->throughItems($viewer);
			foreach ($rows as $row) {
				$uuid = $uuids[(int)$row['wardrobe_id']] ?? null;
				if ($uuid !== null && ($wardrobeUuid === null || $wardrobeUuid === '' || $wardrobeUuid === $uuid)) {
					$found[] = [$row, $uuid];
				}
			}
		}
		$this->preload(array_map(static fn (array $one): int => (int)$one[0]['id'], $found));

		$item = null;
		if (is_string($query['item'] ?? null) && $query['item'] !== '') {
			$item = $this->items->find($viewer, $query['item'], $query['item_wardrobe'] ?? null);
			if ($item === null) {
				return Page::slice([], $query['limit'] ?? null, $query['cursor'] ?? null);
			}
		}
		$outfit = is_string($query['outfit'] ?? null) && $query['outfit'] !== '' ? $query['outfit'] : null;
		$from = ($query['from'] ?? '') === '' ? null : (string)$query['from'];
		$to = ($query['to'] ?? '') === '' ? null : (string)$query['to'];

		$shown = [];
		foreach ($found as [$row, $wardrobe]) {
			if ($status !== null && $status !== '' && $row['status'] !== $status) {
				continue;
			}
			if (($from !== null && (string)$row['wear_date'] < $from) || ($to !== null && (string)$row['wear_date'] > $to)) {
				continue;
			}
			if ($item !== null && array_filter(
				$this->itemsOf((int)$row['id']),
				static fn (array $entry): bool => (int)$entry['item_id'] === (int)$item[0]['id']
					&& ($wardrobe instanceof WardrobeAccess || self::showsThrough($viewer, $entry, $item[1])),
			) === []) {
				continue;
			}
			$entity = $wardrobe instanceof WardrobeAccess
				? $this->present($row, $wardrobe)
				: $this->presentPartial($row, $viewer, $wardrobe);
			if ($outfit !== null && $entity['outfit'] !== $outfit) {
				continue;
			}
			$shown[] = [$row, $entity];
		}
		$direction = $sort === 'date' ? 1 : -1;
		usort($shown, static function (array $a, array $b) use ($direction): int {
			$order = [(string)$a[0]['wear_date'], (string)$a[0]['wear_time'], (int)$a[0]['id']]
				<=> [(string)$b[0]['wear_date'], (string)$b[0]['wear_time'], (int)$b[0]['id']];
			return $direction * $order;
		});
		return Page::slice(
			array_map(static fn (array $one): array => $one[1], $shown),
			$query['limit'] ?? null,
			$query['cursor'] ?? null,
		);
	}

	#[\Override]
	public function get(Viewer $viewer, string $uuid, mixed $wardrobeUuid = null): array {
		$found = $this->find($viewer, $uuid, $wardrobeUuid);
		if ($found !== null) {
			return $this->present($found[0], $found[1]);
		}
		[$rows, $uuids] = $this->throughItems($viewer, ['uuid' => $uuid]);
		foreach ($rows as $row) {
			$wardrobe = $uuids[(int)$row['wardrobe_id']] ?? null;
			if ($wardrobe !== null && ($wardrobeUuid === null || $wardrobeUuid === '' || $wardrobeUuid === $wardrobe)) {
				return $this->presentPartial($row, $viewer, $wardrobe);
			}
		}
		throw ApiException::notFound();
	}

	/**
	 * Earlier occasions, the most used first, from the events the viewer
	 * sees as a whole.
	 *
	 * @param array<string, mixed> $query
	 * @return array{items: list<array<string, mixed>>, next_cursor: null}
	 */
	public function occasions(Viewer $viewer, array $query): array {
		$prefix = is_string($query['q'] ?? null) && trim($query['q']) !== '' ? mb_strtolower(trim($query['q'])) : null;
		$counts = [];
		$wardrobes = [];
		foreach ($this->wardrobesOf($viewer, $query['wardrobe'] ?? null) as $wardrobe) {
			$wardrobes[$wardrobe->id] = $wardrobe;
		}
		foreach ($this->db->select(Tables::WEARS, ['wardrobe_id' => array_keys($wardrobes)]) as $row) {
			$value = $row['occasion'];
			if (!$this->sees($viewer, $row, $wardrobes[(int)$row['wardrobe_id']])
				|| !is_string($value) || $value === '' || ($prefix !== null && !str_starts_with(mb_strtolower($value), $prefix))) {
				continue;
			}
			$counts[$value] = ($counts[$value] ?? 0) + 1;
		}
		uksort($counts, static fn (string $a, string $b): int => [$counts[$b], mb_strtolower($a)] <=> [$counts[$a], mb_strtolower($b)]);
		$items = [];
		foreach (array_slice($counts, 0, 100, true) as $value => $count) {
			$items[] = ['value' => (string)$value, 'count' => $count];
		}
		return ['items' => $items, 'next_cursor' => null];
	}

	/**
	 * @return list<array<string, mixed>>
	 */
	private function itemsOf(int $wearId): array {
		if (!isset($this->wearItems[$wearId])) {
			$this->preload([$wearId]);
		}
		return $this->wearItems[$wearId] ?? [];
	}

	/**
	 * Reads the items of several events at once.
	 *
	 * @param list<int> $wearIds
	 */
	private function preload(array $wearIds): void {
		$wearIds = array_values(array_filter($wearIds, fn (int $id): bool => !isset($this->wearItems[$id])));
		$itemIds = [];
		foreach (array_chunk($wearIds, 500) as $chunk) {
			foreach ($chunk as $id) {
				$this->wearItems[$id] = [];
			}
			foreach ($this->db->select(Tables::WEAR_ITEMS, ['wear_id' => $chunk], ['position' => 'ASC', 'id' => 'ASC']) as $entry) {
				$this->wearItems[(int)$entry['wear_id']][] = $entry;
				$itemIds[(int)$entry['item_id']] = true;
			}
		}
		$itemIds = array_values(array_filter(array_keys($itemIds), fn (int $id): bool => !array_key_exists($id, $this->itemRows)));
		foreach (array_chunk($itemIds, 500) as $chunk) {
			foreach ($this->db->select(Tables::ITEMS, ['id' => $chunk]) as $item) {
				$this->itemRows[(int)$item['id']] = $item;
			}
		}
	}

	/**
	 * @return array<string, mixed>|null
	 */
	private function itemRow(int $id): ?array {
		if (!array_key_exists($id, $this->itemRows)) {
			$this->itemRows[$id] = $this->items->row($id);
		}
		return $this->itemRows[$id];
	}
}

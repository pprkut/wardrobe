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
use OCA\Wardrobe\Http\ApiException;
use OCA\Wardrobe\Util\Time;

/**
 * Statistics (docs/spec.md §8): for the wardrobes a viewer sees, or one
 * of them, and a period.
 *
 * Everything here is counted from the items the access check lets the
 * viewer see, and from what hangs on those items; nothing is counted
 * first and narrowed afterwards. So a user without access gets the
 * numbers they would get if the things didn't exist (§9).
 */
class StatisticsService {
	private const DEFAULT_LIMIT = 10;
	private const MAX_LIMIT = 100;
	private const DEFAULT_NOT_WORN_FOR = 180;

	public function __construct(
		private readonly Db $db,
		private readonly Time $time,
		private readonly ItemService $items,
	) {
	}

	/**
	 * @param array<string, mixed> $query
	 * @return array<string, mixed>
	 */
	public function get(Viewer $viewer, array $query): array {
		$from = self::date($query, 'from');
		$to = self::date($query, 'to');
		if ($from !== null && $to !== null && $to < $from) {
			throw ApiException::badRequest('to can\'t be before from.');
		}
		$today = self::date($query, 'today') ?? gmdate('Y-m-d', intdiv($this->time->nowMs(), 1000));
		$limit = self::number($query, 'limit', self::MAX_LIMIT) ?? self::DEFAULT_LIMIT;
		$notWornFor = self::number($query, 'not_worn_for', 36_500) ?? self::DEFAULT_NOT_WORN_FOR;

		/** @var array<int, array<string, mixed>> $rows */
		$rows = [];
		$wardrobeIds = [];
		$mine = in_array($query['mine'] ?? null, ['true', '1', true], true);
		foreach ($this->items->visibleRows($viewer, $query['wardrobe'] ?? null) as $row) {
			$wardrobe = $viewer->wardrobe((int)$row['wardrobe_id']);
			if ($mine && ($wardrobe === null || (!$wardrobe->isOwn() && !$wardrobe->merged))) {
				continue;
			}
			$rows[(int)$row['id']] = $row;
			$wardrobeIds[(int)$row['wardrobe_id']] = true;
		}
		$wardrobeIds = array_keys($wardrobeIds);

		// The wears of those items: in the period for the counts, all of
		// them for the day an item was last worn.
		$inPeriod = [];
		$last = [];
		$events = [];
		$layers = [];
		foreach ($this->db->select(Tables::WEAR_ITEMS, ['item_wardrobe_id' => $wardrobeIds, 'worn' => true]) as $entry) {
			$itemId = (int)$entry['item_id'];
			if (!isset($rows[$itemId])) {
				continue;
			}
			$date = (string)$entry['wear_date'];
			if (!isset($last[$itemId]) || $date > $last[$itemId]) {
				$last[$itemId] = $date;
			}
			if (($from !== null && $date < $from) || ($to !== null && $date > $to)) {
				continue;
			}
			$inPeriod[$itemId] = ($inPeriod[$itemId] ?? 0) + 1;
			$events[(int)$entry['wear_id']] = true;
			// The layer is of the event's wardrobe: named only for those
			// who see that wardrobe.
			$layer = $entry['layer_id'] === null || $viewer->wardrobe((int)$entry['wardrobe_id']) === null ? 0 : (int)$entry['layer_id'];
			$layers[$layer] = ($layers[$layer] ?? 0) + 1;
		}

		$owned = array_filter($rows, static fn (array $row): bool => $row['state'] !== 'wanted');
		$current = array_filter($owned, static fn (array $row): bool => $row['state'] !== 'retired');
		$name = static fn (array $row): string => mb_strtolower((string)$row['name']);
		$present = function (array $row) use ($viewer): array {
			$access = $viewer->item($row) ?? throw new \LogicException('Counted an item that is not seen.');
			return $this->items->present($row, $access);
		};

		$mostWorn = array_keys($inPeriod);
		usort($mostWorn, static fn (int $a, int $b): int => [$inPeriod[$b], $name($rows[$a]), $a] <=> [$inPeriod[$a], $name($rows[$b]), $b]);
		$leastWorn = array_keys($current);
		usort($leastWorn, static fn (int $a, int $b): int => [$inPeriod[$a] ?? 0, $name($rows[$a]), $a] <=> [$inPeriod[$b] ?? 0, $name($rows[$b]), $b]);

		$limitDay = gmdate('Y-m-d', (int)strtotime($today . ' 00:00:00 UTC') - $notWornFor * 86_400);
		$notWorn = array_values(array_filter(array_keys($current), static fn (int $id): bool => ($last[$id] ?? '') < $limitDay));
		usort($notWorn, static fn (int $a, int $b): int => [$last[$a] ?? '', $name($rows[$a]), $a] <=> [$last[$b] ?? '', $name($rows[$b]), $b]);

		$costs = [];
		foreach ($owned as $id => $row) {
			if ($row['purchase_price'] !== null && ($inPeriod[$id] ?? 0) > 0) {
				$costs[$id] = (int)round((int)$row['purchase_price'] / $inPeriod[$id]);
			}
		}
		$cheapest = array_keys($costs);
		usort($cheapest, static fn (int $a, int $b): int => [$costs[$a], $a] <=> [$costs[$b], $b]);
		$cost = static fn (int $id): array => [
			'item' => $present($rows[$id]),
			'wears' => $inPeriod[$id],
			'cost_per_wear' => $costs[$id],
			'currency' => $rows[$id]['purchase_currency'] === null ? null : (string)$rows[$id]['purchase_currency'],
		];

		return [
			'from' => $from,
			'to' => $to,
			'today' => $today,
			'not_worn_for' => $notWornFor,
			'totals' => [
				'items' => count($owned),
				'wears' => array_sum($inPeriod),
				'events' => count($events),
				'worn_items' => count($inPeriod),
				'not_worn_items' => count($notWorn),
			],
			'most_worn' => array_map(
				static fn (int $id): array => ['item' => $present($rows[$id]), 'wears' => $inPeriod[$id]],
				array_slice($mostWorn, 0, $limit),
			),
			'least_worn' => array_map(
				static fn (int $id): array => ['item' => $present($rows[$id]), 'wears' => $inPeriod[$id] ?? 0],
				array_slice($leastWorn, 0, $limit),
			),
			'not_worn' => array_map(
				static fn (int $id): array => ['item' => $present($rows[$id]), 'last_worn' => $last[$id] ?? null],
				array_slice($notWorn, 0, $limit),
			),
			'cost_per_wear' => [
				'lowest' => array_map($cost, array_slice($cheapest, 0, $limit)),
				'highest' => array_map($cost, array_slice(array_reverse($cheapest), 0, $limit)),
			],
			'by_category' => $this->byCategory($viewer, $rows, $inPeriod, $wardrobeIds),
			'by_layer' => $this->byLayer($viewer, $layers),
			'care' => $this->care($viewer, $rows, $wardrobeIds, $from, $to),
		];
	}

	/**
	 * @param array<int, array<string, mixed>> $rows
	 * @param array<int, int> $wears item id => wears
	 * @param list<int> $wardrobeIds
	 * @return list<array<string, mixed>>
	 */
	private function byCategory(Viewer $viewer, array $rows, array $wears, array $wardrobeIds): array {
		$counts = [];
		foreach ($wears as $itemId => $count) {
			$categoryId = (int)$rows[$itemId]['category_id'];
			$counts[$categoryId] ??= ['wears' => 0, 'items' => 0];
			$counts[$categoryId]['wears'] += $count;
			$counts[$categoryId]['items']++;
		}
		$shown = [];
		foreach ($this->db->select(Tables::CATEGORIES, ['wardrobe_id' => $wardrobeIds], ['id' => 'ASC']) as $category) {
			$wardrobe = $viewer->wardrobe((int)$category['wardrobe_id']);
			if ($wardrobe === null || !isset($counts[(int)$category['id']])) {
				continue;
			}
			$shown[] = [
				'category' => (string)$category['uuid'],
				'wardrobe' => $wardrobe->uuid,
				'name' => (string)$category['name'],
			] + $counts[(int)$category['id']];
		}
		usort($shown, static fn (array $a, array $b): int => $b['wears'] <=> $a['wears']);
		return $shown;
	}

	/**
	 * @param array<int, int> $counts layer id => wears, 0 for no layer
	 * @return list<array<string, mixed>>
	 */
	private function byLayer(Viewer $viewer, array $counts): array {
		$shown = [];
		$without = $counts[0] ?? 0;
		unset($counts[0]);
		foreach (array_chunk(array_keys($counts), 500) as $chunk) {
			foreach ($this->db->select(Tables::LAYERS, ['id' => $chunk], ['position' => 'ASC', 'id' => 'ASC']) as $layer) {
				$wardrobe = $viewer->wardrobe((int)$layer['wardrobe_id']);
				if ($wardrobe === null) {
					$without += $counts[(int)$layer['id']];
					continue;
				}
				$shown[] = [
					'layer' => (string)$layer['uuid'],
					'wardrobe' => $wardrobe->uuid,
					'name' => (string)$layer['name'],
					'wears' => $counts[(int)$layer['id']],
				];
				unset($counts[(int)$layer['id']]);
			}
		}
		// A layer that is gone counts as none.
		$without += array_sum($counts);
		usort($shown, static fn (array $a, array $b): int => $b['wears'] <=> $a['wears']);
		if ($without > 0) {
			$shown[] = ['layer' => null, 'wardrobe' => null, 'name' => null, 'wears' => $without];
		}
		return $shown;
	}

	/**
	 * How often each kind of care was given to the items.
	 *
	 * @param array<int, array<string, mixed>> $rows
	 * @param list<int> $wardrobeIds
	 * @return list<array<string, mixed>>
	 */
	private function care(Viewer $viewer, array $rows, array $wardrobeIds, ?string $from, ?string $to): array {
		$cares = [];
		foreach ($this->db->select(Tables::CARES, ['wardrobe_id' => $wardrobeIds]) as $care) {
			$date = (string)$care['care_date'];
			if (($from === null || $date >= $from) && ($to === null || $date <= $to)) {
				$cares[(int)$care['id']] = (int)$care['kind_id'];
			}
		}
		$counts = [];
		$seen = [];
		foreach ($this->db->select(Tables::CARE_ITEMS, ['wardrobe_id' => $wardrobeIds]) as $entry) {
			$careId = (int)$entry['care_id'];
			if (!isset($cares[$careId], $rows[(int)$entry['item_id']])) {
				continue;
			}
			$kindId = $cares[$careId];
			$counts[$kindId] ??= ['events' => 0, 'items' => 0];
			$counts[$kindId]['items']++;
			if (!isset($seen[$careId])) {
				$seen[$careId] = true;
				$counts[$kindId]['events']++;
			}
		}
		$shown = [];
		foreach ($this->db->select(Tables::CARE_KINDS, ['wardrobe_id' => $wardrobeIds], ['position' => 'ASC', 'id' => 'ASC']) as $kind) {
			$wardrobe = $viewer->wardrobe((int)$kind['wardrobe_id']);
			if ($wardrobe === null || !isset($counts[(int)$kind['id']])) {
				continue;
			}
			$shown[] = [
				'kind' => (string)$kind['uuid'],
				'wardrobe' => $wardrobe->uuid,
				'name' => (string)$kind['name'],
			] + $counts[(int)$kind['id']];
		}
		return $shown;
	}

	/**
	 * @param array<string, mixed> $query
	 */
	private static function date(array $query, string $name): ?string {
		$value = $query[$name] ?? null;
		if ($value === null || $value === '') {
			return null;
		}
		if (!Time::isDate($value)) {
			throw ApiException::badRequest("$name must be a date like 2026-12-15.");
		}
		/** @var string $value */
		return $value;
	}

	/**
	 * @param array<string, mixed> $query
	 */
	private static function number(array $query, string $name, int $max): ?int {
		$value = $query[$name] ?? null;
		if ($value === null || $value === '') {
			return null;
		}
		if ((!is_int($value) && !(is_string($value) && ctype_digit($value))) || (int)$value < 1 || (int)$value > $max) {
			throw ApiException::badRequest("$name must be a number from 1 to $max.");
		}
		return (int)$value;
	}
}

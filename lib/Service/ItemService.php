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
use OCA\Wardrobe\Photo\PhotoFiles;
use OCA\Wardrobe\Util\Input;
use OCA\Wardrobe\Util\Time;
use OCP\AppFramework\Http;
use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\Lock\LockedException;

/**
 * Items (docs/spec.md §5): the fixed fields, the values of the
 * category's attributes, the state with its history, and the list with
 * its filters.
 *
 * An item is seen through Viewer::item(), and so is everything that
 * hangs on one: conditions and photos ask here.
 */
class ItemService extends EntityService {
	public const STATES = ['active', 'wearing', 'stored', 'in_care', 'at_repair', 'lent', 'wanted', 'retired'];
	public const RETIRED_REASONS = ['sold', 'donated', 'discarded', 'other'];
	public const SORTS = ['created_at', 'updated_at', 'name', 'brand', 'purchase_date', 'wear_count', 'last_worn'];
	/** The fields earlier values are suggested for. */
	public const SUGGESTED = ['brand', 'tag', 'colour', 'material', 'shop', 'size_label'];

	/** @var array<int, array<string, array<string, mixed>>> category id => key => definition */
	private array $definitions = [];
	/** @var array<int, array{conditions: array<int, int>, photos: array<int, array<string, mixed>>, worn: array<int, array{count: int, last: ?string, since: int}>, care_after: array<int, int>}> by wardrobe id */
	private array $index = [];

	public function __construct(
		Db $db,
		AccessService $access,
		Refs $refs,
		ChangeLog $changes,
		Time $time,
		private readonly CategoryService $categories,
		private readonly AttributeService $attributes,
		private readonly PhotoFiles $files,
		private readonly ComboMembers $comboMembers,
		private readonly ItemEvents $events,
	) {
		parent::__construct($db, $access, $refs, $changes, $time);
	}

	#[\Override]
	public function kind(): string {
		return 'item';
	}

	#[\Override]
	protected function table(): string {
		return Tables::ITEMS;
	}

	#[\Override]
	protected function sees(Viewer $viewer, array $row, WardrobeAccess $wardrobe): bool {
		return $viewer->item($row) !== null;
	}

	#[\Override]
	protected function validate(WardrobeAccess $wardrobe, Input $input, ?array $existing): array {
		$categoryId = null;
		$category = $input->uuid('category', true);
		if ($category !== null) {
			$categoryId = $this->refs->id(Tables::CATEGORIES, $wardrobe->id, $category);
			if ($categoryId === null) {
				$input->error('category', 'There is no such category.');
			}
		}
		$placeId = null;
		$place = $input->uuid('storage_place');
		if ($place !== null) {
			$placeId = $this->refs->id(Tables::STORAGE_PLACES, $wardrobe->id, $place);
			if ($placeId === null) {
				$input->error('storage_place', 'There is no such storage place.');
			}
		}

		$purchase = $input->object('purchase') ?? new Input([], 'purchase.');
		$price = $purchase->int('price', 0, 100_000_000_000);
		$currency = $purchase->string('currency', false, 3);
		if ($currency !== null && preg_match('/^[A-Z]{3}$/', $currency) !== 1) {
			$purchase->error('currency', 'Must be a currency code like EUR.');
			$currency = null;
		}
		if ($price !== null && $currency === null && !$purchase->failed('currency')) {
			$purchase->error('currency', 'A price needs its currency.');
		}
		$purchaseValues = [
			'purchase_date' => $purchase->date('date'),
			'purchase_price' => $price,
			'purchase_currency' => $currency,
			'purchase_shop' => $purchase->string('shop'),
			'second_hand' => $purchase->bool('second_hand'),
		];
		$input->adopt($purchase);

		$state = $input->enum('state', self::STATES) ?? 'active';
		$reason = $input->enum('retired_reason', self::RETIRED_REASONS);
		$reason = $state === 'retired' ? ($reason ?? 'other') : null;
		$note = $input->string('state_note');
		$since = $input->date('state_since');
		if ($since === null) {
			$since = $existing !== null && $existing['state'] === $state
				? (string)$existing['state_since']
				: gmdate('Y-m-d', intdiv($this->time->nowMs(), 1000));
		}

		return [
			'name' => $input->string('name'),
			'category_id' => $categoryId,
			'quantity' => $input->int('quantity', 1, 100_000) ?? 1,
			'brand' => $input->string('brand'),
			'size_label' => $input->string('size_label', false, 64),
			'colours' => self::json($this->colours($input)),
			'materials' => self::json($this->materials($input)),
			'tags' => self::json($this->tags($input)),
			'attr_values' => self::json($this->values($input, $categoryId, $existing), true),
			'notes' => $input->string('notes', false, 10_000),
			'storage_place_id' => $placeId,
			// Later than the other fields: a client that doesn't know it
			// leaves it out, and must not take it away.
			'wears_before_care' => $input->given('wears_before_care') || $existing === null
				? $input->int('wears_before_care', 1, 10_000)
				: self::number($existing['wears_before_care']),
		] + $purchaseValues + [
			'state' => $state,
			'state_note' => $note,
			'retired_reason' => $reason,
			'state_since' => $since,
		];
	}

	/**
	 * @return list<array{name: string, rgb: ?string}>
	 */
	private function colours(Input $input): array {
		$colours = [];
		foreach ($input->list('colours', 20) ?? [] as $i => $entry) {
			$colour = new Input(is_array($entry) ? $entry : [], "colours.$i.");
			if (!is_array($entry)) {
				$input->error("colours.$i", 'Must be an object.');
				continue;
			}
			$name = $colour->string('name', true, 64);
			$rgb = $colour->string('rgb', false, 7);
			if ($rgb !== null && preg_match('/^#[0-9a-fA-F]{6}$/', $rgb) !== 1) {
				$colour->error('rgb', 'Must be a colour like #1a2b3c.');
			}
			$input->adopt($colour);
			if ($name !== null) {
				$colours[] = ['name' => $name, 'rgb' => $rgb === null ? null : strtolower($rgb)];
			}
		}
		return $colours;
	}

	/**
	 * @return list<array{material: string, percentage: ?int}>
	 */
	private function materials(Input $input): array {
		$materials = [];
		foreach ($input->list('materials', 20) ?? [] as $i => $entry) {
			$material = new Input(is_array($entry) ? $entry : [], "materials.$i.");
			if (!is_array($entry)) {
				$input->error("materials.$i", 'Must be an object.');
				continue;
			}
			$name = $material->string('material', true, 64);
			$percentage = $material->int('percentage', 1, 100);
			$input->adopt($material);
			if ($name !== null) {
				$materials[] = ['material' => $name, 'percentage' => $percentage];
			}
		}
		return $materials;
	}

	/**
	 * @return list<string>
	 */
	private function tags(Input $input): array {
		$tags = [];
		foreach ($input->list('tags', 50) ?? [] as $i => $tag) {
			$tag = is_string($tag) ? trim($tag) : null;
			if ($tag === null || $tag === '' || mb_strlen($tag) > 64) {
				$input->error("tags.$i", 'Must be a text of at most 64 characters.');
				continue;
			}
			$tags[$tag] = $tag;
		}
		return array_values($tags);
	}

	/**
	 * The values of the attributes to store: those of the body that fit
	 * the definitions of the category, and the orphans, which are kept
	 * until the user drops them (docs/spec.md §4).
	 *
	 * @param array<string, mixed>|null $existing
	 * @return array<string, mixed>
	 */
	private function values(Input $input, ?int $categoryId, ?array $existing): array {
		$sent = $input->raw('attributes') ?? [];
		if (!is_array($sent) || ($sent !== [] && array_is_list($sent))) {
			$input->error('attributes', 'Must be an object.');
			return [];
		}
		if ($categoryId === null) {
			return [];
		}
		$definitions = $this->definitionsFor($categoryId);
		$stored = $existing === null ? [] : self::decode($existing['attr_values']);
		$values = [];
		foreach ($sent as $key => $value) {
			$key = (string)$key;
			if ($value === null) {
				continue;
			}
			$definition = $definitions[$key] ?? null;
			$wrong = $definition === null
				? 'This category has no such attribute.'
				: AttributeTypes::checkValue((string)$definition['type'], AttributeService::options($definition) ?? [], $value);
			if ($wrong === null || (array_key_exists($key, $stored) && $stored[$key] === $value)) {
				// A value that doesn't fit, but is what the item has already,
				// is an orphan that the client sent back.
				$values[$key] = $value;
			} else {
				$input->error("attributes.$key", $wrong);
			}
		}

		// What the item has and the body doesn't mention: a value that
		// was shown as an attribute and is left out is cleared, if it
		// still could be one. Everything else is or becomes an orphan,
		// and orphans stay unless the body says which of them to keep.
		$before = $existing === null ? [] : $this->definitionsFor((int)$existing['category_id']);
		$keep = $input->raw('orphaned');
		foreach ($stored as $key => $value) {
			if (array_key_exists($key, $values) || array_key_exists($key, $sent)) {
				continue;
			}
			$wasAttribute = self::fits($before[$key] ?? null, $value);
			if ($wasAttribute && self::fits($definitions[$key] ?? null, $value)) {
				continue;
			}
			if ($wasAttribute || !is_array($keep) || array_key_exists($key, $keep)) {
				$values[$key] = $value;
			}
		}
		if ($keep !== null && (!is_array($keep) || ($keep !== [] && array_is_list($keep)))) {
			$input->error('orphaned', 'Must be an object.');
		}
		ksort($values);
		return $values;
	}

	/**
	 * @param array<string, mixed>|null $definition
	 */
	private static function fits(?array $definition, mixed $value): bool {
		return $definition !== null
			&& AttributeTypes::checkValue((string)$definition['type'], AttributeService::options($definition) ?? [], $value) === null;
	}

	/**
	 * @return array<string, array<string, mixed>> key => definition
	 */
	private function definitionsFor(int $categoryId): array {
		if (!isset($this->definitions[$categoryId])) {
			$this->definitions[$categoryId] = [];
			foreach ($this->attributes->definitionsFor($categoryId) as $definition) {
				$this->definitions[$categoryId][(string)$definition['attr_key']] = $definition;
			}
		}
		return $this->definitions[$categoryId];
	}

	#[\Override]
	protected function fields(array $row, WardrobeAccess $wardrobe): array {
		$definitions = $this->definitionsFor((int)$row['category_id']);
		$attributes = [];
		$orphaned = [];
		foreach (self::decode($row['attr_values']) as $key => $value) {
			if (self::fits($definitions[$key] ?? null, $value)) {
				$attributes[$key] = $value;
			} else {
				$orphaned[$key] = $value;
			}
		}
		$index = $this->index($wardrobe->id);
		$photo = $index['photos'][(int)$row['id']] ?? null;
		return [
			'name' => self::text($row['name']),
			'category' => $this->refs->uuid(Tables::CATEGORIES, $wardrobe->id, $row['category_id']),
			'quantity' => (int)$row['quantity'],
			'brand' => self::text($row['brand']),
			'size_label' => self::text($row['size_label']),
			'colours' => array_values(self::decode($row['colours'])),
			'materials' => array_values(self::decode($row['materials'])),
			'tags' => array_values(self::decode($row['tags'])),
			'notes' => self::text($row['notes']),
			'storage_place' => $this->refs->uuid(Tables::STORAGE_PLACES, $wardrobe->id, $row['storage_place_id']),
			'wears_before_care' => self::number($row['wears_before_care']),
			'purchase' => [
				'date' => self::text($row['purchase_date']),
				'price' => $row['purchase_price'] === null ? null : (int)$row['purchase_price'],
				'currency' => self::text($row['purchase_currency']),
				'shop' => self::text($row['purchase_shop']),
				'second_hand' => (bool)$row['second_hand'],
			],
			'state' => (string)$row['state'],
			'state_note' => self::text($row['state_note']),
			'retired_reason' => self::text($row['retired_reason']),
			'state_since' => (string)$row['state_since'],
			'attributes' => $attributes === [] ? new \stdClass() : $attributes,
			'orphaned' => $orphaned === [] ? new \stdClass() : $orphaned,
			'open_conditions' => $index['conditions'][(int)$row['id']] ?? 0,
			'photo' => $photo === null ? null : ['id' => (string)$photo['uuid'], 'version' => (int)$photo['version'], 'has_mask' => $photo['mask_file'] !== null, 'has_pretty' => $photo['pretty_file'] !== null],
		] + $this->derived($row);
	}

	private static function number(mixed $value): ?int {
		return $value === null ? null : (int)$value;
	}

	/**
	 * What is computed for an item and never stored (docs/spec.md §5).
	 * It is the same for everyone who may see the item: every wear counts,
	 * in whoever's wardrobe it was logged.
	 *
	 * @param array<string, mixed> $row
	 * @return array{wear_count: int, last_worn: ?string, wears_since_care: int, care_due: bool, cost_per_wear: ?int}
	 */
	private function derived(array $row): array {
		$index = $this->index((int)$row['wardrobe_id']);
		$worn = $index['worn'][(int)$row['id']] ?? ['count' => 0, 'last' => null, 'since' => 0];
		$after = self::number($row['wears_before_care']) ?? $index['care_after'][(int)$row['category_id']] ?? null;
		return [
			'wear_count' => $worn['count'],
			'last_worn' => $worn['last'],
			'wears_since_care' => $worn['since'],
			'care_due' => $after !== null && $worn['since'] >= $after,
			'cost_per_wear' => $row['purchase_price'] === null || $worn['count'] === 0
				? null
				: (int)round((int)$row['purchase_price'] / $worn['count']),
		];
	}

	/**
	 * What the items of a wardrobe are shown with, read once per request:
	 * how many open conditions each has, the photo that stands for it,
	 * how often it was worn, and after how many wears its category wants
	 * care.
	 *
	 * A wear counts since the last care that resets the counter if it was
	 * on a later day, or on the same day and said to have been worn after
	 * the care was logged.
	 *
	 * @return array{conditions: array<int, int>, photos: array<int, array<string, mixed>>, worn: array<int, array{count: int, last: ?string, since: int}>, care_after: array<int, int>}
	 */
	private function index(int $wardrobeId): array {
		if (!isset($this->index[$wardrobeId])) {
			$conditions = [];
			foreach ($this->db->select(Tables::CONDITIONS, ['wardrobe_id' => $wardrobeId, 'resolved_at' => null]) as $condition) {
				$conditions[(int)$condition['item_id']] = ($conditions[(int)$condition['item_id']] ?? 0) + 1;
			}
			$photos = [];
			foreach ($this->db->select(Tables::PHOTOS, ['wardrobe_id' => $wardrobeId, 'role' => 'main'], ['position' => 'ASC', 'id' => 'ASC']) as $photo) {
				if ($photo['original_file'] !== null) {
					$photos[(int)$photo['item_id']] ??= $photo;
				}
			}
			$resets = [];
			foreach ($this->db->select(Tables::CARE_KINDS, ['wardrobe_id' => $wardrobeId]) as $kind) {
				$resets[(int)$kind['id']] = (bool)$kind['resets_wear_counter'];
			}
			$cares = [];
			foreach ($this->db->select(Tables::CARES, ['wardrobe_id' => $wardrobeId]) as $care) {
				if ($resets[(int)$care['kind_id']] ?? false) {
					$cares[(int)$care['id']] = [(string)$care['care_date'], (int)$care['created_at']];
				}
			}
			$reset = [];
			foreach ($this->db->select(Tables::CARE_ITEMS, ['wardrobe_id' => $wardrobeId]) as $entry) {
				$care = $cares[(int)$entry['care_id']] ?? null;
				if ($care !== null && $care > ($reset[(int)$entry['item_id']] ?? ['', 0])) {
					$reset[(int)$entry['item_id']] = $care;
				}
			}
			$worn = [];
			foreach ($this->db->select(Tables::WEAR_ITEMS, ['item_wardrobe_id' => $wardrobeId, 'worn' => true]) as $entry) {
				$itemId = (int)$entry['item_id'];
				$date = (string)$entry['wear_date'];
				$one = $worn[$itemId] ?? ['count' => 0, 'last' => null, 'since' => 0];
				$one['count']++;
				$one['last'] = $one['last'] === null || $date > $one['last'] ? $date : $one['last'];
				if ([$date, (int)$entry['logged_at']] > ($reset[$itemId] ?? ['', 0])) {
					$one['since']++;
				}
				$worn[$itemId] = $one;
			}
			$careAfter = [];
			foreach ($this->db->select(Tables::CATEGORIES, ['wardrobe_id' => $wardrobeId]) as $category) {
				if ($category['wears_before_care'] !== null) {
					$careAfter[(int)$category['id']] = (int)$category['wears_before_care'];
				}
			}
			$this->index[$wardrobeId] = ['conditions' => $conditions, 'photos' => $photos, 'worn' => $worn, 'care_after' => $careAfter];
		}
		return $this->index[$wardrobeId];
	}

	/**
	 * After a condition or a photo changed.
	 */
	public function forgetIndex(): void {
		$this->index = [];
	}

	/**
	 * Says that an item changed because something that it is shown with
	 * did, so that clients fetch it again.
	 *
	 * @param array<string, mixed> $item
	 */
	public function touch(array $item): void {
		$this->forgetIndex();
		$this->db->update(Tables::ITEMS, [
			'etag' => bin2hex(random_bytes(16)),
			'updated_at' => $this->time->nowMs(),
		], ['id' => (int)$item['id']]);
		$this->changes->changed((int)$item['wardrobe_id'], 'item', (string)$item['uuid']);
	}

	/**
	 * The row of an item by its database id, for what hangs on it.
	 *
	 * @return array<string, mixed>|null
	 */
	public function row(int $id): ?array {
		return $this->db->selectOne(Tables::ITEMS, ['id' => $id]);
	}

	#[\Override]
	protected function order(): array {
		return ['id' => 'ASC'];
	}

	/**
	 * What a query can narrow by: the category with those below it, the
	 * states, the storage place with those in it.
	 */
	#[\Override]
	protected function filter(IQueryBuilder $qb, array $query, array $wardrobes): void {
		$states = self::stateFilter($query['state'] ?? null);
		if ($states !== null) {
			$this->db->where($qb, ['state' => $states]);
		}
		foreach ([
			'category' => [Tables::CATEGORIES, 'category_id'],
			'storage_place' => [Tables::STORAGE_PLACES, 'storage_place_id'],
		] as $name => [$table, $column]) {
			$uuid = $query[$name] ?? null;
			if ($uuid === null || $uuid === '') {
				continue;
			}
			$ids = [];
			foreach ($wardrobes as $wardrobe) {
				$id = $this->refs->id($table, $wardrobe->id, $uuid);
				if ($id !== null) {
					array_push($ids, ...$this->categories->below($table, $wardrobe->id, $id));
				}
			}
			$this->db->where($qb, [$column => $ids]);
		}
	}

	/**
	 * The states a list is narrowed to: all but retired unless the query
	 * says otherwise, null for all.
	 *
	 * @return list<string>|null
	 */
	private static function stateFilter(mixed $value): ?array {
		if ($value === null || $value === '') {
			return array_values(array_diff(self::STATES, ['retired']));
		}
		if ($value === 'all') {
			return null;
		}
		$states = is_string($value) ? explode(',', $value) : [];
		if ($states === [] || array_diff($states, self::STATES) !== []) {
			throw ApiException::badRequest('state must be all, or states separated by commas: ' . implode(', ', self::STATES) . '.');
		}
		return $states;
	}

	/**
	 * What only the rows can be narrowed by, and the order.
	 */
	#[\Override]
	protected function refine(array $rows, array $query, array $wardrobes): array {
		$mine = self::flag($query, 'mine');
		$owner = self::term($query['owner'] ?? null);
		$brand = self::term($query['brand'] ?? null);
		$tag = self::term($query['tag'] ?? null);
		$colour = self::term($query['colour'] ?? null);
		$condition = $query['condition'] ?? null;
		if (!in_array($condition, [null, '', 'open', 'none'], true)) {
			throw ApiException::badRequest('condition must be open or none.');
		}
		$careDue = match ($query['care_due'] ?? null) {
			null, '' => null,
			'true', '1', true => true,
			'false', '0', false => false,
			default => throw ApiException::badRequest('care_due must be true or false.'),
		};
		$attributes = $query['attr'] ?? [];
		if (!is_array($attributes)) {
			throw ApiException::badRequest('attr must be given as attr[key]=value.');
		}
		$words = array_values(array_filter(preg_split('/\s+/', mb_strtolower(is_string($query['q'] ?? null) ? $query['q'] : '')) ?: []));

		$rows = array_values(array_filter($rows, function (array $row) use ($wardrobes, $mine, $owner, $brand, $tag, $colour, $condition, $careDue, $attributes, $words): bool {
			$wardrobe = $wardrobes[(int)$row['wardrobe_id']];
			if ($careDue !== null && $this->derived($row)['care_due'] !== $careDue) {
				return false;
			}
			if ($mine && !$wardrobe->isOwn() && !$wardrobe->merged) {
				return false;
			}
			if ($owner !== null && mb_strtolower($wardrobe->owner) !== $owner) {
				return false;
			}
			if ($brand !== null && mb_strtolower((string)$row['brand']) !== $brand) {
				return false;
			}
			if ($tag !== null && !in_array($tag, array_map(mb_strtolower(...), self::decode($row['tags'])), true)) {
				return false;
			}
			if ($colour !== null && !in_array($colour, array_map(
				static fn (array $one): string => mb_strtolower((string)$one['name']),
				self::decode($row['colours']),
			), true)) {
				return false;
			}
			if ($condition !== null && $condition !== '') {
				$open = ($this->index((int)$row['wardrobe_id'])['conditions'][(int)$row['id']] ?? 0) > 0;
				if ($open !== ($condition === 'open')) {
					return false;
				}
			}
			if ($attributes !== []) {
				$definitions = $this->definitionsFor((int)$row['category_id']);
				$values = self::decode($row['attr_values']);
				foreach ($attributes as $key => $wanted) {
					$value = $values[$key] ?? null;
					if (!self::fits($definitions[$key] ?? null, $value) || !self::matches($value, $wanted)) {
						return false;
					}
				}
			}
			if ($words !== []) {
				$text = mb_strtolower(implode(' ', [
					(string)$row['name'], (string)$row['brand'], (string)$row['size_label'], (string)$row['notes'],
					implode(' ', self::decode($row['tags'])),
					implode(' ', array_column(self::decode($row['colours']), 'name')),
					implode(' ', array_column(self::decode($row['materials']), 'material')),
					(string)$row['purchase_shop'],
				]));
				foreach ($words as $word) {
					if (!str_contains($text, $word)) {
						return false;
					}
				}
			}
			return true;
		}));

		$sort = is_string($query['sort'] ?? null) && $query['sort'] !== '' ? $query['sort'] : '-created_at';
		$descending = str_starts_with($sort, '-');
		$column = ltrim($sort, '-');
		if (!in_array($column, self::SORTS, true)) {
			throw ApiException::badRequest('sort must be one of ' . implode(', ', self::SORTS) . ', with - before it for the reverse.');
		}
		$numeric = in_array($column, ['created_at', 'updated_at'], true);
		$numeric = $numeric || $column === 'wear_count';
		$computed = in_array($column, ['wear_count', 'last_worn'], true);
		usort($rows, function (array $a, array $b) use ($column, $descending, $numeric, $computed): int {
			$x = $computed ? $this->derived($a)[$column] : $a[$column];
			$y = $computed ? $this->derived($b)[$column] : $b[$column];
			// What has no value comes last, whatever the direction.
			if ($x === null || $y === null) {
				$order = ($x === null) <=> ($y === null);
				return $order !== 0 ? $order : (int)$a['id'] <=> (int)$b['id'];
			}
			$order = $numeric ? (int)$x <=> (int)$y : strcmp(mb_strtolower((string)$x), mb_strtolower((string)$y));
			$order = $descending ? -$order : $order;
			return $order !== 0 ? $order : (int)$a['id'] <=> (int)$b['id'];
		});
		return $rows;
	}

	private static function matches(mixed $value, mixed $wanted): bool {
		if (!is_string($wanted)) {
			return false;
		}
		if (is_array($value)) {
			return in_array($wanted, $value, true);
		}
		if (is_bool($value)) {
			return $wanted === ($value ? 'true' : 'false');
		}
		if (is_int($value) || is_float($value)) {
			return is_numeric($wanted) && (float)$wanted === (float)$value;
		}
		return is_string($value) && mb_strtolower($value) === mb_strtolower($wanted);
	}

	/**
	 * A change of state is recorded with its date (docs/spec.md §5).
	 */
	#[\Override]
	protected function afterPut(array $row, ?array $existing, WardrobeAccess $wardrobe, Input $input): void {
		foreach (['state', 'state_note', 'retired_reason', 'state_since'] as $column) {
			if ($existing === null || $existing[$column] !== $row[$column]) {
				$this->recordState($row);
				if ($existing !== null && $existing['state'] !== $row['state']) {
					$this->comboMembers->itemChanged((int)$row['id']);
				}
				return;
			}
		}
	}

	/**
	 * @param array<string, mixed> $row the item with its new state
	 */
	private function recordState(array $row): void {
		$this->db->insert(Tables::ITEM_STATES, [
			'wardrobe_id' => (int)$row['wardrobe_id'],
			'item_id' => (int)$row['id'],
			'state' => (string)$row['state'],
			'note' => $row['state_note'],
			'retired_reason' => $row['retired_reason'],
			'since' => (string)$row['state_since'],
			'recorded_at' => $this->time->nowMs(),
		]);
	}

	/**
	 * Items that were put on today are out of the closet
	 * (docs/decisions/0015): those that were in it or in storage, and that
	 * the viewer may edit. Every other state was set on purpose and stays.
	 * That the items changed is for the caller to tell
	 * (ItemEvents::touchItems()), who has more to say about them.
	 *
	 * @param list<int> $itemIds
	 * @param string $today the viewer's day
	 */
	public function wornToday(Viewer $viewer, array $itemIds, string $today): void {
		foreach ($itemIds as $itemId) {
			$row = $this->row($itemId);
			if ($row === null
				|| $viewer->item($row)?->canEdit() !== true
				|| !in_array($row['state'], ['active', 'stored'], true)) {
				continue;
			}
			$state = ['state' => 'wearing', 'state_note' => null, 'retired_reason' => null, 'state_since' => $today];
			$this->db->update(Tables::ITEMS, $state, ['id' => $itemId]);
			$this->recordState($state + $row);
			$this->comboMembers->itemChanged($itemId);
		}
	}

	/**
	 * What hangs on an item goes with it: the history of its states, its
	 * conditions, and its photos with their files.
	 */
	#[\Override]
	protected function afterDelete(array $row, WardrobeAccess $wardrobe): void {
		$id = (int)$row['id'];
		// It leaves the combos it is in, whoever they belong to: nobody's
		// outfit keeps someone from deleting what is theirs.
		$this->comboMembers->removeItem($id);
		$this->events->removeItem($id);
		$this->db->delete(Tables::ITEM_STATES, ['item_id' => $id]);
		foreach ($this->db->select(Tables::CONDITIONS, ['item_id' => $id]) as $condition) {
			$this->changes->deleted($wardrobe->id, 'condition', (string)$condition['uuid']);
		}
		$this->db->delete(Tables::CONDITIONS, ['item_id' => $id]);
		// The rows first: who is storing something for one of the photos
		// finds it gone, and takes their file away themselves.
		$photos = $this->db->select(Tables::PHOTOS, ['item_id' => $id]);
		$this->db->delete(Tables::PHOTOS, ['item_id' => $id]);
		foreach ($photos as $photo) {
			$this->files->deletePhoto($wardrobe->owner, (string)$row['uuid'], $photo);
			$this->files->forgetThumbnails((int)$photo['id']);
			// The attempts of the prettifier go with their photo; their
			// rows stay for the month's count, and the job takes the images.
			$this->db->update(Tables::PRETTY, ['deleted_at' => $this->time->nowMs()], ['photo_id' => (int)$photo['id'], 'deleted_at' => null]);
			$this->changes->deleted($wardrobe->id, 'photo', (string)$photo['uuid']);
		}
		$this->refs->forget(Tables::CONDITIONS);
		$this->refs->forget(Tables::PHOTOS);
		$this->forgetIndex();
	}

	/**
	 * Moves an item of the viewer's own wardrobe to another one they may
	 * edit (docs/spec.md §9). Its photos move into the files of the new
	 * owner, and its history stays attached: states, conditions, care
	 * events, and the wear events and combos that refer to it.
	 *
	 * The body names the wardrobe and the category the item gets there,
	 * and may name a storage place. Sent again after it was done, it
	 * answers with the item where it is now.
	 *
	 * @param array<string, mixed> $body
	 * @return array<string, mixed>
	 */
	public function move(Viewer $viewer, string $uuid, array $body): array {
		$own = $viewer->own();
		$target = is_string($body['wardrobe'] ?? null) ? $viewer->wardrobeByUuid($body['wardrobe']) : null;
		if ($target === null) {
			throw ApiException::validation(['wardrobe' => 'There is no such wardrobe.']);
		}
		if ($target->id === $own->id) {
			throw ApiException::validation(['wardrobe' => 'Must be another wardrobe than your own.']);
		}
		AccessService::need($target, Permission::Edit);
		$row = $this->db->selectOne(Tables::ITEMS, ['wardrobe_id' => $own->id, 'uuid' => $uuid]);
		if ($row === null) {
			$moved = $this->find($viewer, $uuid, $target->uuid);
			return $moved === null ? throw ApiException::notFound() : $this->present($moved[0], $target);
		}
		$itemId = (int)$row['id'];
		$input = new Input($body);
		$category = $input->uuid('category', true);
		$categoryId = $category === null ? null : $this->refs->id(Tables::CATEGORIES, $target->id, $category);
		if ($category !== null && $categoryId === null) {
			$input->error('category', 'There is no such category in that wardrobe.');
		}
		$place = $input->uuid('storage_place');
		$placeId = $place === null ? null : $this->refs->id(Tables::STORAGE_PLACES, $target->id, $place);
		if ($place !== null && $placeId === null) {
			$input->error('storage_place', 'There is no such storage place in that wardrobe.');
		}
		$input->check();

		$conditions = $this->db->select(Tables::CONDITIONS, ['item_id' => $itemId]);
		$photos = $this->db->select(Tables::PHOTOS, ['item_id' => $itemId]);
		$attempts = $photos === [] ? [] : $this->db->select(Tables::PRETTY, ['photo_id' => array_map(static fn (array $photo): int => (int)$photo['id'], $photos), 'deleted_at' => null]);
		foreach ([[Tables::ITEMS, [$row]], [Tables::CONDITIONS, $conditions], [Tables::PHOTOS, $photos], [Tables::PRETTY, $attempts]] as [$table, $rows]) {
			$uuids = array_map(static fn (array $one): string => (string)$one['uuid'], $rows);
			if ($uuids !== [] && $this->db->count($table, ['wardrobe_id' => $target->id, 'uuid' => $uuids]) > 0) {
				throw new ApiException(Http::STATUS_CONFLICT, 'id_taken', 'That wardrobe has something with the same id.');
			}
		}

		// The files first: a copy that is left over is only a file, a
		// photo without its file is a loss.
		$copies = [];
		$written = [];
		try {
			foreach ($photos as $photo) {
				foreach (['original_file', 'mask_file', 'cutout_file', 'pretty_file'] as $column) {
					$copy = $photo[$column] === null ? null : $this->files->copy($own->owner, $target->owner, $uuid, $photo[$column]);
					$copies[(int)$photo['id']][$column] = $copy;
					if ($copy !== null) {
						$written[] = $copy;
					}
				}
			}
			$this->db->transaction(function () use ($row, $itemId, $own, $target, $categoryId, $placeId, $conditions, $photos, $attempts, $copies): void {
				$now = $this->time->nowMs();
				$fresh = static fn (): array => ['etag' => bin2hex(random_bytes(16)), 'updated_at' => $now];
				$this->db->update(Tables::ITEMS, [
					'wardrobe_id' => $target->id,
					'category_id' => $categoryId,
					'storage_place_id' => $placeId,
				] + $fresh(), ['id' => $itemId]);
				$this->db->update(Tables::ITEM_STATES, ['wardrobe_id' => $target->id], ['item_id' => $itemId]);
				foreach ($conditions as $condition) {
					$this->db->update(Tables::CONDITIONS, ['wardrobe_id' => $target->id] + $fresh(), ['id' => (int)$condition['id']]);
					$this->changes->deleted($own->id, 'condition', (string)$condition['uuid']);
					$this->changes->changed($target->id, 'condition', (string)$condition['uuid']);
				}
				foreach ($photos as $photo) {
					$files = $copies[(int)$photo['id']];
					$moved = $this->db->update(Tables::PHOTOS, [
						'wardrobe_id' => $target->id,
						'original_file' => $files['original_file'],
						// A cut-out without its mask is made again from
						// the mask; without either the original is shown.
						'mask_file' => $files['mask_file'],
						'cutout_file' => $files['mask_file'] === null ? null : $files['cutout_file'],
						'pretty_file' => $files['pretty_file'],
						'version' => (int)$photo['version'] + 1,
					] + ($files['pretty_file'] === null ? ['pretty_attempt' => null, 'pretty_stale' => false] : []) + $fresh(), ['id' => (int)$photo['id'], 'version' => (int)$photo['version']]);
					if ($moved === 0) {
						// Changed since its files were copied: these are
						// not the ones it has now.
						throw new LockedException((string)$photo['uuid']);
					}
					$this->changes->deleted($own->id, 'photo', (string)$photo['uuid']);
					$this->changes->changed($target->id, 'photo', (string)$photo['uuid']);
				}
				// The attempts of the prettifier are found in the wardrobe of
				// their photo. They still count for the user who asked.
				foreach ($attempts as $attempt) {
					$this->db->update(Tables::PRETTY, ['wardrobe_id' => $target->id], ['id' => (int)$attempt['id']]);
				}
				$this->events->moveItem($itemId, $own->id, $target->id);
				$this->comboMembers->itemMoved($itemId, $own->id, $target->id);
				$this->changes->deleted($own->id, 'item', (string)$row['uuid']);
				$this->changes->changed($target->id, 'item', (string)$row['uuid']);
			});
		} catch (\Throwable $e) {
			$this->files->delete($target->owner, $written);
			throw $e;
		}
		foreach ($photos as $photo) {
			$this->files->deletePhoto($own->owner, $uuid, $photo);
		}
		foreach ([Tables::ITEMS, Tables::CONDITIONS, Tables::PHOTOS] as $table) {
			$this->refs->forget($table);
		}
		$this->forgetIndex();
		return $this->present($this->row($itemId) ?? [], $target);
	}

	/**
	 * The states an item had, the first one first.
	 *
	 * @return array{items: list<array<string, mixed>>, next_cursor: ?string}
	 */
	public function states(Viewer $viewer, string $uuid, mixed $wardrobeUuid): array {
		[$row] = $this->find($viewer, $uuid, $wardrobeUuid) ?? throw ApiException::notFound();
		$states = [];
		foreach ($this->db->select(Tables::ITEM_STATES, ['item_id' => (int)$row['id']], ['id' => 'ASC']) as $state) {
			$states[] = [
				'state' => (string)$state['state'],
				'state_note' => self::text($state['note']),
				'retired_reason' => self::text($state['retired_reason']),
				'since' => (string)$state['since'],
				'recorded_at' => Time::format((int)$state['recorded_at']),
			];
		}
		return ['items' => $states, 'next_cursor' => null];
	}

	/**
	 * Earlier values of a field, the most used first, from the items the
	 * viewer may see.
	 *
	 * @param array<string, mixed> $query
	 * @return array{items: list<array<string, mixed>>, next_cursor: null}
	 */
	public function suggestions(Viewer $viewer, array $query): array {
		$field = $query['field'] ?? null;
		if (!in_array($field, self::SUGGESTED, true)) {
			throw ApiException::badRequest('field must be one of ' . implode(', ', self::SUGGESTED) . '.');
		}
		$prefix = self::term($query['q'] ?? null);
		$counts = [];
		$rgb = [];
		foreach ($this->visibleRows($viewer, $query['wardrobe'] ?? null) as $row) {
			$values = match ($field) {
				'brand' => [$row['brand']],
				'shop' => [$row['purchase_shop']],
				'size_label' => [$row['size_label']],
				'tag' => self::decode($row['tags']),
				'material' => array_column(self::decode($row['materials']), 'material'),
				'colour' => array_column(self::decode($row['colours']), 'name'),
			};
			foreach ($values as $value) {
				if (!is_string($value) || $value === '' || ($prefix !== null && !str_starts_with(mb_strtolower($value), $prefix))) {
					continue;
				}
				$counts[$value] = ($counts[$value] ?? 0) + 1;
			}
			if ($field === 'colour') {
				foreach (self::decode($row['colours']) as $colour) {
					if (($colour['rgb'] ?? null) !== null) {
						$rgb[(string)$colour['name']] ??= (string)$colour['rgb'];
					}
				}
			}
		}
		uksort($counts, static fn (string $a, string $b): int => [$counts[$b], mb_strtolower($a)] <=> [$counts[$a], mb_strtolower($b)]);
		$items = [];
		foreach (array_slice($counts, 0, 100, true) as $value => $count) {
			$items[] = ['value' => (string)$value, 'count' => $count] + ($field === 'colour' ? ['rgb' => $rgb[$value] ?? null] : []);
		}
		return ['items' => $items, 'next_cursor' => null];
	}

	/**
	 * Every row of an item the viewer may see.
	 *
	 * @return list<array<string, mixed>>
	 */
	public function visibleRows(Viewer $viewer, mixed $wardrobeUuid = null): array {
		$wardrobes = $this->wardrobesOf($viewer, $wardrobeUuid);
		$rows = $this->db->select(Tables::ITEMS, [
			'wardrobe_id' => array_map(static fn (WardrobeAccess $wardrobe): int => $wardrobe->id, $wardrobes),
		], ['id' => 'ASC']);
		return array_values(array_filter($rows, static fn (array $row): bool => $viewer->item($row) !== null));
	}

	/**
	 * @param array<string, mixed> $query
	 */
	private static function flag(array $query, string $name): bool {
		return in_array($query[$name] ?? null, ['true', '1', true], true);
	}

	private static function term(mixed $value): ?string {
		return is_string($value) && trim($value) !== '' ? mb_strtolower(trim($value)) : null;
	}

	private static function text(mixed $value): ?string {
		return $value === null ? null : (string)$value;
	}

	/**
	 * @param array<array-key, mixed> $value
	 */
	private static function json(array $value, bool $object = false): ?string {
		if ($value === []) {
			return null;
		}
		return json_encode($value, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | ($object ? JSON_FORCE_OBJECT : 0));
	}

	/**
	 * @return array<array-key, mixed>
	 */
	public static function decode(mixed $json): array {
		if (!is_string($json) || $json === '') {
			return [];
		}
		$value = json_decode($json, true, 16);
		return is_array($value) ? $value : [];
	}
}

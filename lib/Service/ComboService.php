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
use OCA\Wardrobe\Db\Refs;
use OCA\Wardrobe\Db\Tables;
use OCA\Wardrobe\Http\ApiException;
use OCA\Wardrobe\Util\Input;
use OCA\Wardrobe\Util\Time;
use OCA\Wardrobe\Util\Uuid;
use OCP\AppFramework\Http;

/**
 * Combos and outfits (docs/spec.md §8): a named set of items, other
 * combos and open slots, each in a layer and with a place in the picture.
 *
 * A combo may hold items of other wardrobes. It exists for a viewer only
 * if they may see its wardrobe and everything in it, at any depth (§9);
 * that is decided in visibility(), and every path here asks it.
 */
class ComboService extends EntityService {
	public const KINDS = ['item', 'combo', 'slot'];
	public const SORTS = ['created_at', 'updated_at', 'name'];
	private const MAX_MEMBERS = 200;
	/**
	 * The most items and slots a combo may hold, counted through the
	 * combos in it. A combo that holds another twice counts it twice, so
	 * without a limit a few nested combos would be more than a server can
	 * walk through.
	 */
	public const MAX_ENTRIES = 1000;

	/** @var array<string, array<int, bool>> user id => combo id => visible */
	private array $visible = [];
	/** @var array<int, array<string, mixed>> combo id => row, of what visibility() read */
	private array $combos = [];
	/** @var array<int, list<array<string, mixed>>> combo id => its members in order */
	private array $members = [];
	/** @var array<string, array<int, array{items: array<int, true>, gaps: array<string, true>}>> user id => combo id => what is in it at any depth */
	private array $contents = [];
	/** @var array<string, array<int, int>> user id => combo id => how many items and slots it holds */
	private array $sizes = [];
	/** @var array<int, array<string, mixed>> item id => row */
	private array $itemRows = [];
	/** @var array<int, array<string, mixed>> */
	private array $categoryRows = [];
	/** @var array<int, array<string, mixed>> */
	private array $layerRows = [];
	/** @var list<array<string, scalar|null>>|null the members of the body that is being written */
	private ?array $pending = null;
	private ?Viewer $writer = null;

	public function __construct(
		Db $db,
		AccessService $access,
		Refs $refs,
		ChangeLog $changes,
		Time $time,
		private readonly ItemService $items,
		private readonly ComboMembers $comboMembers,
		private readonly ItemEvents $events,
	) {
		parent::__construct($db, $access, $refs, $changes, $time);
	}

	#[\Override]
	public function kind(): string {
		return 'combo';
	}

	#[\Override]
	protected function table(): string {
		return Tables::COMBOS;
	}

	#[\Override]
	protected function order(): array {
		return ['id' => 'ASC'];
	}

	#[\Override]
	protected function sees(Viewer $viewer, array $row, WardrobeAccess $wardrobe): bool {
		return $this->visibility($viewer)[(int)$row['id']] ?? false;
	}

	/**
	 * Which combos exist for a viewer: all of their own wardrobe, and
	 * those of the other wardrobes they may see that are complete for
	 * them: whose items they may all see, at any depth, and whose slots
	 * name a category they may see.
	 *
	 * In a combo of their own, what they may not see is a gap(). To
	 * anyone else a gap would tell that there is something they may not
	 * see, so the combo doesn't exist for them; also if it is the
	 * viewer's own combo with a gap that is nested in someone else's.
	 *
	 * @return array<int, bool> combo id => visible
	 */
	private function visibility(Viewer $viewer): array {
		if (isset($this->visible[$viewer->userId])) {
			return $this->visible[$viewer->userId];
		}
		$wardrobeIds = $viewer->wardrobeIds();
		$candidates = [];
		foreach ($this->db->select(Tables::COMBOS, ['wardrobe_id' => $wardrobeIds]) as $combo) {
			$candidates[(int)$combo['id']] = $combo;
			$this->combos[(int)$combo['id']] = $combo;
			$this->members[(int)$combo['id']] = [];
		}
		$itemIds = [];
		$categoryIds = [];
		foreach ($this->db->select(Tables::COMBO_MEMBERS, ['wardrobe_id' => $wardrobeIds], ['position' => 'ASC', 'id' => 'ASC']) as $member) {
			if (!isset($candidates[(int)$member['combo_id']])) {
				continue;
			}
			$this->members[(int)$member['combo_id']][] = $member;
			if ($member['item_id'] !== null) {
				$itemIds[(int)$member['item_id']] = true;
			}
			if ($member['category_id'] !== null) {
				$categoryIds[(int)$member['category_id']] = true;
			}
		}
		$this->load(Tables::ITEMS, array_keys($itemIds), $this->itemRows);
		$this->load(Tables::CATEGORIES, array_keys($categoryIds), $this->categoryRows);

		$complete = [];
		$visiting = [];
		$decide = function (int $id) use (&$decide, &$complete, &$visiting, $candidates, $viewer): bool {
			if (isset($complete[$id])) {
				return $complete[$id];
			}
			if (!isset($candidates[$id]) || isset($visiting[$id])) {
				return false;
			}
			$visiting[$id] = true;
			$result = true;
			foreach ($this->members[$id] as $member) {
				if ($member['kind'] === 'item') {
					$item = $this->itemRows[(int)$member['item_id']] ?? null;
					// An item that is gone hides nothing; one that the
					// viewer may not see hides the combo.
					$result = $item === null || $viewer->item($item) !== null;
				} elseif ($member['kind'] === 'combo') {
					$result = $decide((int)$member['child_combo_id']);
				} else {
					$category = $this->categoryRows[(int)$member['category_id']] ?? null;
					$result = $category === null || $viewer->wardrobe((int)$category['wardrobe_id']) !== null;
				}
				if (!$result) {
					break;
				}
			}
			unset($visiting[$id]);
			return $complete[$id] = $result;
		};
		$visible = [];
		foreach ($candidates as $id => $combo) {
			$visible[$id] = (int)$combo['wardrobe_id'] === $viewer->own()->id || $decide($id);
		}
		return $this->visible[$viewer->userId] = $visible;
	}

	/**
	 * Whether a member of a combo that exists for the viewer is a gap to
	 * them: an item or a combo they may not see (any more). Nothing of it
	 * is shown but that it is there, not even its id.
	 *
	 * @param array<string, mixed> $member
	 */
	private function gap(Viewer $viewer, array $member): bool {
		if ($member['kind'] === 'item') {
			$item = $this->itemRows[(int)$member['item_id']] ?? null;
			return $item === null || $viewer->item($item) === null;
		}
		return $member['kind'] === 'combo' && !($this->visibility($viewer)[(int)$member['child_combo_id']] ?? false);
	}

	/**
	 * What a member refers to if the body leaves it out because it is a
	 * gap: the member stays as it is, whatever it is.
	 *
	 * @param array<string, mixed>|null $existing the combo's row
	 * @param 'item_id'|'child_combo_id' $column
	 */
	private function kept(Viewer $viewer, ?array $existing, string $uuid, string $kind, string $column): ?int {
		foreach ($existing === null ? [] : ($this->members[(int)$existing['id']] ?? []) as $member) {
			if ($member['uuid'] === $uuid && $member['kind'] === $kind && $this->gap($viewer, $member)) {
				return (int)$member[$column];
			}
		}
		return null;
	}

	/**
	 * @param list<int> $ids
	 * @param array<int, array<string, mixed>> $into
	 */
	private function load(string $table, array $ids, array &$into): void {
		$ids = array_values(array_filter($ids, static fn (int $id): bool => !isset($into[$id])));
		foreach (array_chunk($ids, 500) as $chunk) {
			foreach ($this->db->select($table, ['id' => $chunk]) as $row) {
				$into[(int)$row['id']] = $row;
			}
		}
	}

	private function forget(): void {
		$this->visible = [];
		$this->combos = [];
		$this->members = [];
		$this->contents = [];
		$this->sizes = [];
		$this->itemRows = [];
	}

	#[\Override]
	public function put(Viewer $viewer, string $uuid, array $body, \OCA\Wardrobe\Http\Preconditions $preconditions): array {
		$this->writer = $viewer;
		try {
			return parent::put($viewer, $uuid, $body, $preconditions);
		} finally {
			$this->writer = null;
			$this->pending = null;
		}
	}

	#[\Override]
	protected function validate(WardrobeAccess $wardrobe, Input $input, ?array $existing): array {
		$viewer = $this->writer ?? throw new \LogicException('A combo is written through put().');
		$tags = [];
		foreach ($input->list('tags', 50) ?? [] as $i => $tag) {
			$tag = is_string($tag) ? trim($tag) : null;
			if ($tag === null || $tag === '' || mb_strlen($tag) > 64) {
				$input->error("tags.$i", 'Must be a text of at most 64 characters.');
				continue;
			}
			$tags[$tag] = $tag;
		}

		$members = [];
		$seen = [];
		foreach ($input->list('members', self::MAX_MEMBERS) ?? [] as $i => $entry) {
			if (!is_array($entry) || ($entry !== [] && array_is_list($entry))) {
				$input->error("members.$i", 'Must be an object.');
				continue;
			}
			$member = new Input($entry, "members.$i.");
			$values = $this->member($viewer, $wardrobe, $member, $existing);
			if (isset($seen[(string)$values['uuid']])) {
				$member->error('id', 'Two members have this id.');
			}
			$seen[(string)$values['uuid']] = true;
			$input->adopt($member);
			$members[] = ['position' => $i] + $values;
		}
		$size = 0;
		foreach ($members as $member) {
			$size += $member['child_combo_id'] === null ? 1 : $this->size($viewer, (int)$member['child_combo_id']);
		}
		if ($size > self::MAX_ENTRIES) {
			$input->error('members', 'Must hold at most ' . self::MAX_ENTRIES . ' things, counted through the combos in it.');
		}
		$this->pending = $members;

		return [
			'name' => $input->string('name', true),
			'note' => $input->string('note', false, 10_000),
			'tags' => $tags === [] ? null : json_encode(array_values($tags), JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
			'listed' => $input->bool('listed'),
			'members_hash' => sha1(json_encode($members, JSON_THROW_ON_ERROR)),
		];
	}

	/**
	 * The columns of a member, or what is wrong with it.
	 *
	 * @param array<string, mixed>|null $existing the combo's row
	 * @return array<string, scalar|null>
	 */
	private function member(Viewer $viewer, WardrobeAccess $wardrobe, Input $member, ?array $existing): array {
		$uuid = $member->uuid('id') ?? Uuid::random();
		$kind = $member->enum('type', self::KINDS, true);
		$itemId = null;
		$comboId = null;
		$categoryId = null;

		if ($kind === 'item') {
			$itemId = $member->has('item') ? null : $this->kept($viewer, $existing, $uuid, 'item', 'item_id');
			$item = $itemId === null ? $member->uuid('item', true) : null;
			if ($item !== null) {
				// Any item the author may see, from any wardrobe: in the
				// combo's own unless the member says where.
				$found = $member->has('item_wardrobe')
					? $this->items->find($viewer, $item, $member->raw('item_wardrobe'))
					: ($this->items->find($viewer, $item, $wardrobe->uuid) ?? $this->items->find($viewer, $item));
				if ($found === null) {
					$member->error('item', 'There is no such item.');
				} else {
					$itemId = (int)$found[0]['id'];
				}
			}
		} elseif ($kind === 'combo') {
			$comboId = $member->has('combo') ? null : $this->kept($viewer, $existing, $uuid, 'combo', 'child_combo_id');
			$combo = $comboId === null ? $member->uuid('combo', true) : null;
			if ($combo !== null) {
				$found = $member->has('combo_wardrobe')
					? $this->find($viewer, $combo, $member->raw('combo_wardrobe'))
					: ($this->find($viewer, $combo, $wardrobe->uuid) ?? $this->find($viewer, $combo));
				if ($found === null) {
					$member->error('combo', 'There is no such combo.');
				} elseif ($existing !== null && $this->reaches((int)$found[0]['id'], (int)$existing['id'])) {
					$member->error('combo', 'A combo can\'t contain itself, at any depth.');
				} else {
					$comboId = (int)$found[0]['id'];
				}
			}
		} elseif ($kind === 'slot') {
			$category = $member->uuid('category', true);
			if ($category !== null) {
				// Of the combo's own wardrobe, so that nobody's outfit
				// keeps someone else from deleting a category.
				$categoryId = $this->refs->id(Tables::CATEGORIES, $wardrobe->id, $category);
				if ($categoryId === null) {
					$member->error('category', 'There is no such category in the combo\'s wardrobe.');
				}
			}
		}

		$layerId = null;
		$layer = $member->uuid('layer');
		if ($layer !== null) {
			$layerId = $this->refs->id(Tables::LAYERS, $wardrobe->id, $layer);
			if ($layerId === null) {
				$member->error('layer', 'There is no such layer in the combo\'s wardrobe.');
			}
		}

		$placement = null;
		$place = $member->object('placement');
		if ($place !== null) {
			$placement = [];
			foreach (['x' => [-10, 10, 0.5], 'y' => [-10, 10, 0.5], 'scale' => [0.01, 100, 1], 'rotation' => [-360, 360, 0]] as $name => [$min, $max, $default]) {
				$value = $place->raw($name) ?? $default;
				if ((!is_int($value) && !is_float($value)) || $value < $min || $value > $max) {
					$place->error($name, "Must be a number from $min to $max.");
					continue;
				}
				$placement[$name] = round((float)$value, 4);
			}
			$placement['z'] = $place->int('z', -100_000, 100_000) ?? 0;
			$member->adopt($place);
		}

		return [
			'uuid' => $uuid,
			'kind' => $kind,
			'item_id' => $itemId,
			'child_combo_id' => $comboId,
			'category_id' => $categoryId,
			'layer_id' => $layerId,
			// Only a nested combo has layers of its own to keep.
			'keep_layers' => $kind === 'combo' ? $member->bool('keep_layers', true) : true,
			'placement' => $placement === null ? null : json_encode($placement, JSON_THROW_ON_ERROR),
		];
	}

	/**
	 * Whether a combo contains another, at any depth, or is it.
	 */
	private function reaches(int $from, int $target): bool {
		$seen = [];
		$queue = [$from];
		while ($queue !== []) {
			$id = array_shift($queue);
			if ($id === $target) {
				return true;
			}
			if (isset($seen[$id])) {
				continue;
			}
			$seen[$id] = true;
			foreach ($this->db->select(Tables::COMBO_MEMBERS, ['combo_id' => $id, 'kind' => 'combo']) as $member) {
				$queue[] = (int)$member['child_combo_id'];
			}
		}
		return false;
	}

	#[\Override]
	protected function afterPut(array $row, ?array $existing, WardrobeAccess $wardrobe, Input $input): void {
		if ($existing === null || $existing['members_hash'] !== $row['members_hash']) {
			$this->db->delete(Tables::COMBO_MEMBERS, ['combo_id' => (int)$row['id']]);
			foreach ($this->pending ?? [] as $member) {
				$this->db->insert(Tables::COMBO_MEMBERS, $member + ['wardrobe_id' => $wardrobe->id, 'combo_id' => (int)$row['id']]);
			}
			if ($existing !== null) {
				$this->comboMembers->comboChanged((int)$row['id']);
			}
		}
		$this->forget();
	}

	#[\Override]
	protected function afterDelete(array $row, WardrobeAccess $wardrobe): void {
		$this->db->delete(Tables::COMBO_MEMBERS, ['combo_id' => (int)$row['id']]);
		$this->comboMembers->removeCombo((int)$row['id']);
		$this->events->removeCombo((int)$row['id']);
		$this->forget();
	}

	#[\Override]
	protected function fields(array $row, WardrobeAccess $wardrobe): array {
		$viewer = $this->access->viewer();
		$this->visibility($viewer);
		$members = [];
		foreach ($this->members[(int)$row['id']] ?? [] as $member) {
			$gap = $this->gap($viewer, $member);
			$item = $gap || $member['item_id'] === null ? null : ($this->itemRows[(int)$member['item_id']] ?? null);
			$combo = $gap || $member['child_combo_id'] === null ? null : ($this->combos[(int)$member['child_combo_id']] ?? null);
			$members[] = [
				'id' => (string)$member['uuid'],
				'type' => (string)$member['kind'],
				'missing' => $gap,
				'item' => $item === null ? null : (string)$item['uuid'],
				'item_wardrobe' => $item === null ? null : $viewer->wardrobe((int)$item['wardrobe_id'])?->uuid,
				'combo' => $combo === null ? null : (string)$combo['uuid'],
				'combo_wardrobe' => $combo === null ? null : $viewer->wardrobe((int)$combo['wardrobe_id'])?->uuid,
				'category' => $this->refs->uuid(Tables::CATEGORIES, $wardrobe->id, $member['category_id']),
				'layer' => $this->refs->uuid(Tables::LAYERS, $wardrobe->id, $member['layer_id']),
				'keep_layers' => (bool)$member['keep_layers'],
				'placement' => $member['placement'] === null ? null : json_decode((string)$member['placement'], true),
			];
		}
		return [
			'name' => (string)$row['name'],
			'note' => $row['note'] === null ? null : (string)$row['note'],
			'tags' => array_values(ItemService::decode($row['tags'])),
			'listed' => (bool)$row['listed'],
			'members' => $members,
			'unavailable_items' => count($this->unavailable($viewer, (int)$row['id'])),
		];
	}

	/**
	 * Two viewers may see a combo differently, and it shows the state of
	 * what is in it and the wardrobe it is in: its etag has all of it. So nothing is written to the
	 * combo when an item is retired or moved, which would tell its owner
	 * about an item they may not see any more.
	 */
	#[\Override]
	protected function etag(array $row): string {
		$viewer = $this->access->viewer();
		$this->visibility($viewer);
		$shown = $this->unavailable($viewer, (int)$row['id']);
		foreach (array_keys($this->contents($viewer, (int)$row['id'])['items']) as $itemId) {
			$wardrobeId = (int)$this->itemRows[$itemId]['wardrobe_id'];
			if ($wardrobeId !== (int)$row['wardrobe_id']) {
				$shown[] = 'item ' . $itemId . ' in ' . $wardrobeId;
			}
		}
		sort($shown);
		return $shown === [] ? (string)$row['etag'] : md5($row['etag'] . ' ' . implode(' ', $shown));
	}

	/**
	 * What is in a combo, at any depth, and can't be worn: the retired
	 * items and the gaps, each once.
	 *
	 * @return list<string>
	 */
	private function unavailable(Viewer $viewer, int $comboId): array {
		$contents = $this->contents($viewer, $comboId);
		$unavailable = array_keys($contents['gaps']);
		foreach (array_keys($contents['items']) as $itemId) {
			if (($this->itemRows[$itemId]['state'] ?? null) === 'retired') {
				$unavailable[] = 'item ' . $itemId;
			}
		}
		sort($unavailable);
		return $unavailable;
	}

	/**
	 * The items of a combo at any depth, each once, as database ids, and
	 * the gaps in it, as the members they are. Each combo is looked into
	 * once, however often it is nested.
	 *
	 * @return array{items: array<int, true>, gaps: array<string, true>}
	 */
	private function contents(Viewer $viewer, int $comboId): array {
		if (isset($this->contents[$viewer->userId][$comboId])) {
			return $this->contents[$viewer->userId][$comboId];
		}
		// Against cycles: a combo on the way adds nothing to itself.
		$this->contents[$viewer->userId][$comboId] = ['items' => [], 'gaps' => []];
		$items = [];
		$gaps = [];
		foreach ($this->members[$comboId] ?? [] as $member) {
			if ($this->gap($viewer, $member)) {
				$gaps['gap ' . $comboId . ' ' . $member['uuid']] = true;
			} elseif ($member['kind'] === 'item') {
				$items[(int)$member['item_id']] = true;
			} elseif ($member['kind'] === 'combo') {
				$nested = $this->contents($viewer, (int)$member['child_combo_id']);
				$items += $nested['items'];
				$gaps += $nested['gaps'];
			}
		}
		return $this->contents[$viewer->userId][$comboId] = ['items' => $items, 'gaps' => $gaps];
	}

	/**
	 * How many items and slots a combo holds, a combo that is nested
	 * twice counted twice, and a gap as one thing. Counting stops a little
	 * above the limit.
	 */
	private function size(Viewer $viewer, int $comboId): int {
		if (!($this->visibility($viewer)[$comboId] ?? false)) {
			return 1;
		}
		if (isset($this->sizes[$viewer->userId][$comboId])) {
			return $this->sizes[$viewer->userId][$comboId];
		}
		$this->sizes[$viewer->userId][$comboId] = 0;
		$size = 0;
		foreach ($this->members[$comboId] ?? [] as $member) {
			$size += $member['kind'] === 'combo' ? $this->size($viewer, (int)$member['child_combo_id']) : 1;
		}
		return $this->sizes[$viewer->userId][$comboId] = min($size, self::MAX_ENTRIES + 1);
	}

	/**
	 * Narrowing and order of the list: `listed`, `tag`, `item` (combos
	 * that hold the item, at any depth), `mine`, `owner`, `q`, `sort`.
	 */
	#[\Override]
	protected function refine(array $rows, array $query, array $wardrobes): array {
		$viewer = $this->access->viewer();
		$listed = match ($query['listed'] ?? null) {
			null, '' => null,
			'true', '1', true => true,
			'false', '0', false => false,
			default => throw ApiException::badRequest('listed must be true or false.'),
		};
		$mine = in_array($query['mine'] ?? null, ['true', '1', true], true);
		$owner = is_string($query['owner'] ?? null) && $query['owner'] !== '' ? mb_strtolower($query['owner']) : null;
		$tag = is_string($query['tag'] ?? null) && $query['tag'] !== '' ? mb_strtolower($query['tag']) : null;
		$words = array_values(array_filter(preg_split('/\s+/', mb_strtolower(is_string($query['q'] ?? null) ? $query['q'] : '')) ?: []));
		$itemId = null;
		if (is_string($query['item'] ?? null) && $query['item'] !== '') {
			$found = $this->items->find($viewer, $query['item'], $query['item_wardrobe'] ?? null);
			if ($found === null) {
				return [];
			}
			$itemId = (int)$found[0]['id'];
		}

		$rows = array_values(array_filter($rows, function (array $row) use ($viewer, $wardrobes, $listed, $mine, $owner, $tag, $words, $itemId): bool {
			$wardrobe = $wardrobes[(int)$row['wardrobe_id']];
			if ($listed !== null && (bool)$row['listed'] !== $listed) {
				return false;
			}
			if ($mine && !$wardrobe->isOwn() && !$wardrobe->merged) {
				return false;
			}
			if ($owner !== null && mb_strtolower($wardrobe->owner) !== $owner) {
				return false;
			}
			$tags = array_map(mb_strtolower(...), ItemService::decode($row['tags']));
			if ($tag !== null && !in_array($tag, $tags, true)) {
				return false;
			}
			if ($itemId !== null && !isset($this->contents($viewer, (int)$row['id'])['items'][$itemId])) {
				return false;
			}
			$text = mb_strtolower($row['name'] . ' ' . $row['note'] . ' ' . implode(' ', $tags));
			foreach ($words as $word) {
				if (!str_contains($text, $word)) {
					return false;
				}
			}
			return true;
		}));

		$sort = is_string($query['sort'] ?? null) && $query['sort'] !== '' ? $query['sort'] : 'name';
		$descending = str_starts_with($sort, '-');
		$column = ltrim($sort, '-');
		if (!in_array($column, self::SORTS, true)) {
			throw ApiException::badRequest('sort must be one of ' . implode(', ', self::SORTS) . ', with - before it for the reverse.');
		}
		usort($rows, static function (array $a, array $b) use ($column, $descending): int {
			$order = $column === 'name'
				? strcmp(mb_strtolower((string)$a['name']), mb_strtolower((string)$b['name']))
				: (int)$a[$column] <=> (int)$b[$column];
			$order = $descending ? -$order : $order;
			return $order !== 0 ? $order : (int)$a['id'] <=> (int)$b['id'];
		});
		return $rows;
	}

	/**
	 * A combo flattened: its items at any depth with the layer each is
	 * worn in, each item once, the slots that are still open, and the gaps.
	 *
	 * @return array{items: list<array<string, mixed>>, slots: list<array<string, mixed>>, missing: list<array<string, mixed>>}
	 */
	public function flatten(Viewer $viewer, string $uuid, mixed $wardrobeUuid): array {
		[$row] = $this->find($viewer, $uuid, $wardrobeUuid) ?? throw ApiException::notFound();
		if ($this->size($viewer, (int)$row['id']) > self::MAX_ENTRIES) {
			// It was within the limit when it was written, and a combo in
			// it has grown since.
			throw new ApiException(Http::STATUS_CONFLICT, 'combo_too_large', 'The combo holds more than ' . self::MAX_ENTRIES . ' things, counted through the combos in it.');
		}
		$entries = $this->walk($viewer, (int)$row['id'], null, [], []);

		$items = [];
		$slots = [];
		$missing = [];
		foreach ($entries as $entry) {
			$layer = $entry['layer'] === null ? null : ($this->layerRows[$entry['layer']] ?? null);
			$shown = $layer === null ? null : [
				'id' => (string)$layer['uuid'],
				'wardrobe' => $viewer->wardrobe((int)$layer['wardrobe_id'])?->uuid,
				'name' => (string)$layer['name'],
				'position' => (int)$layer['position'],
			];
			if ($entry['item'] !== null) {
				$item = $this->itemRows[$entry['item']];
				$items[$entry['item']] ??= [
					'item' => (string)$item['uuid'],
					'wardrobe' => $viewer->wardrobe((int)$item['wardrobe_id'])?->uuid,
					'state' => (string)$item['state'],
					'layer' => $shown,
					'path' => $entry['path'],
				];
			} elseif ($entry['category'] !== null) {
				$category = $this->categoryRows[$entry['category']];
				$slots[] = [
					'category' => (string)$category['uuid'],
					'wardrobe' => $viewer->wardrobe((int)$category['wardrobe_id'])?->uuid,
					'layer' => $shown,
					'path' => $entry['path'],
				];
			} else {
				$missing[] = ['layer' => $shown, 'path' => $entry['path']];
			}
		}
		return ['items' => array_values($items), 'slots' => $slots, 'missing' => $missing];
	}

	/**
	 * The items, slots and gaps of a combo in order, with the database id
	 * of the layer each is in. A gap has neither an item nor a category.
	 *
	 * @param ?int $into the layer a combo further up puts everything in
	 * @param list<string> $path the ids of the members that lead here
	 * @param array<int, true> $seen
	 * @return list<array{item: ?int, category: ?int, layer: ?int, path: list<string>}>
	 */
	private function walk(Viewer $viewer, int $comboId, ?int $into, array $path, array $seen): array {
		if (isset($seen[$comboId])) {
			return [];
		}
		$seen[$comboId] = true;
		$entries = [];
		foreach ($this->members[$comboId] ?? [] as $member) {
			$here = [...$path, (string)$member['uuid']];
			$own = $member['layer_id'] === null ? null : (int)$member['layer_id'];
			if ($this->gap($viewer, $member)) {
				// Only a layer the combo itself names: the usual one of the
				// item's category would tell something of the item.
				$layer = $into ?? $own;
				if ($layer !== null) {
					$this->load(Tables::LAYERS, [$layer], $this->layerRows);
				}
				$entries[] = ['item' => null, 'category' => null, 'layer' => $layer, 'path' => $here];
				continue;
			}
			if ($member['kind'] === 'combo') {
				$childId = (int)$member['child_combo_id'];
				if ($this->size($viewer, $childId) === 0) {
					// The limit doesn't count what holds nothing, however
					// often it is nested.
					continue;
				}
				$block = !(bool)$member['keep_layers'];
				$nested = $this->walk($viewer, $childId, $into ?? ($block ? $own : null), $here, $seen);
				if ($into === null && $block && $own === null) {
					// A block without a chosen layer is in the one most of
					// its items are in. Found in what was walked already:
					// walking twice would double with each level.
					$common = $this->commonLayer($nested);
					if ($common !== null) {
						$nested = array_map(static fn (array $entry): array => [...$entry, 'layer' => $common], $nested);
					}
				}
				array_push($entries, ...$nested);
				continue;
			}
			if ($member['kind'] === 'item') {
				$item = $this->itemRows[(int)$member['item_id']] ?? null;
				if ($item === null) {
					continue;
				}
				$categoryId = (int)$item['category_id'];
			} else {
				$categoryId = (int)$member['category_id'];
			}
			$this->load(Tables::CATEGORIES, [$categoryId], $this->categoryRows);
			if (!isset($this->categoryRows[$categoryId])) {
				continue;
			}
			// Where the combo says, else where things of the category
			// usually go.
			$default = $this->categoryRows[$categoryId]['default_layer_id'];
			$layer = $into ?? $own ?? ($default === null ? null : (int)$default);
			if ($layer !== null) {
				$this->load(Tables::LAYERS, [$layer], $this->layerRows);
			}
			$entries[] = [
				'item' => $member['kind'] === 'item' ? (int)$member['item_id'] : null,
				'category' => $member['kind'] === 'slot' ? $categoryId : null,
				'layer' => $layer,
				'path' => $here,
			];
		}
		return $entries;
	}

	/**
	 * The layer most entries are in; of several, the innermost.
	 *
	 * @param list<array{item: ?int, category: ?int, layer: ?int, path: list<string>}> $entries
	 */
	private function commonLayer(array $entries): ?int {
		$counts = [];
		foreach ($entries as $entry) {
			if ($entry['item'] !== null && $entry['layer'] !== null) {
				$counts[$entry['layer']] = ($counts[$entry['layer']] ?? 0) + 1;
			}
		}
		if ($counts === []) {
			return null;
		}
		$best = null;
		foreach ($counts as $layer => $count) {
			$position = (int)($this->layerRows[$layer]['position'] ?? 0);
			if ($best === null || $count > $best[1] || ($count === $best[1] && $position < $best[2])) {
				$best = [$layer, $count, $position];
			}
		}
		return $best[0];
	}
}

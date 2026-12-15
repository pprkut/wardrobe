<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: Copyright 2026  Heinz Wiesinger, Amsterdam, The Netherlands
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Wardrobe\Tests\Unit\Util;

use OCA\Wardrobe\Http\ApiException;
use OCA\Wardrobe\Util\Input;
use PHPUnit\Framework\TestCase;

final class InputTest extends TestCase {
	public function testMembersAreReadByTheirType(): void {
		$input = new Input([
			'name' => '  Sport ',
			'count' => 3,
			'on' => true,
			'zone' => 'top',
			'id' => '1d0c6a52-4b53-4b8e-9f6e-2f1f1f6d9a01',
			'day' => '2026-12-15',
			'tags' => ['a', 'b'],
		]);

		self::assertSame('Sport', $input->string('name', true));
		self::assertSame(3, $input->int('count', 0, 10));
		self::assertTrue($input->bool('on'));
		self::assertSame('top', $input->enum('zone', ['top', 'bottom']));
		self::assertSame('1d0c6a52-4b53-4b8e-9f6e-2f1f1f6d9a01', $input->uuid('id'));
		self::assertSame('2026-12-15', $input->date('day'));
		self::assertSame(['a', 'b'], $input->list('tags'));
		self::assertSame([], $input->errors());
		$input->check();
	}

	public function testWhatIsLeftOutIsNullOrTheDefault(): void {
		$input = new Input(['name' => null, 'note' => '']);

		self::assertNull($input->string('name'));
		self::assertNull($input->string('note'));
		self::assertNull($input->int('count'));
		self::assertFalse($input->bool('on'));
		self::assertTrue($input->bool('on', true));
		self::assertNull($input->enum('zone', ['top']));
		self::assertNull($input->uuid('id'));
		self::assertNull($input->date('day'));
		self::assertNull($input->list('tags'));
		self::assertNull($input->object('more'));
		self::assertSame([], $input->errors());
	}

	public function testEveryMistakeIsCollectedByItsMember(): void {
		$input = new Input([
			'name' => ['Sport'],
			'long' => str_repeat('a', 256),
			'count' => '3',
			'low' => -1,
			'on' => 'yes',
			'zone' => 'elbow',
			'id' => 'not-an-id',
			'day' => '15.12.2026',
			'tags' => ['a' => 'b'],
			'more' => 'text',
		]);

		$input->string('name');
		$input->string('long');
		$input->string('missing', true);
		$input->int('count');
		$input->int('low', 0);
		$input->bool('on');
		$input->enum('zone', ['top']);
		$input->uuid('id');
		$input->date('day');
		$input->list('tags');
		$input->object('more');

		self::assertSame(
			['name', 'long', 'missing', 'count', 'low', 'on', 'zone', 'id', 'day', 'tags', 'more'],
			array_keys($input->errors()),
		);
		self::assertTrue($input->failed('zone'));
		try {
			$input->check();
			self::fail('Nothing was refused.');
		} catch (ApiException $e) {
			self::assertSame(422, $e->getStatus());
			self::assertSame('validation_failed', $e->getErrorCode());
		}
	}

	public function testTheMessagesDoNotRepeatWhatWasSent(): void {
		$input = new Input(['name' => ['a-private-note'], 'zone' => 'a-private-note', 'day' => 'a-private-note']);
		$input->string('name');
		$input->enum('zone', ['top']);
		$input->date('day');

		self::assertStringNotContainsString('a-private-note', implode(' ', $input->errors()));
	}

	public function testTheMembersOfAnObjectAreNamedWithTheirPath(): void {
		$input = new Input(['price' => ['amount' => 'much', 'currency' => 'EUR']]);
		$price = $input->object('price');
		self::assertNotNull($price);
		$price->int('amount');
		self::assertSame('EUR', $price->string('currency'));
		$input->adopt($price);

		self::assertSame(['price.amount'], array_keys($input->errors()));
	}

	public function testTheFirstMessageForAMemberStays(): void {
		$input = new Input([]);
		$input->error('name', 'First.');
		$input->error('name', 'Second.');

		self::assertSame(['name' => 'First.'], $input->errors());
	}
}

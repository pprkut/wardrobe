<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: Copyright 2026  Heinz Wiesinger, Amsterdam, The Netherlands
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Wardrobe\Tests\Unit\Util;

use OCA\Wardrobe\Http\ApiException;
use OCA\Wardrobe\Http\Preconditions;
use OCA\Wardrobe\Util\Page;
use OCA\Wardrobe\Util\Time;
use OCA\Wardrobe\Util\Uuid;
use PHPUnit\Framework\TestCase;

final class UtilTest extends TestCase {
	public function testUuidsAreLowerCaseAndWellFormed(): void {
		self::assertTrue(Uuid::isValid('6f1c1f0e-3a55-4c39-9d0b-0f6f3f1f7a10'));
		self::assertFalse(Uuid::isValid('6F1C1F0E-3A55-4C39-9D0B-0F6F3F1F7A10'));
		self::assertFalse(Uuid::isValid('6f1c1f0e3a554c399d0b0f6f3f1f7a10'));
		self::assertFalse(Uuid::isValid("6f1c1f0e-3a55-4c39-9d0b-0f6f3f1f7a10\n"));
		self::assertFalse(Uuid::isValid(''));
		self::assertFalse(Uuid::isValid(null));
		self::assertFalse(Uuid::isValid(12));
		self::assertTrue(Uuid::isValid(Uuid::random()));
		self::assertNotSame(Uuid::random(), Uuid::random());
	}

	public function testANamedUuidIsTheSameEveryTime(): void {
		$namespace = '6f1c1f0e-3a55-4c39-9d0b-0f6f3f1f7a10';

		self::assertSame(Uuid::named($namespace, 'layer:main'), Uuid::named($namespace, 'layer:main'));
		self::assertNotSame(Uuid::named($namespace, 'layer:main'), Uuid::named($namespace, 'layer:outer'));
		self::assertTrue(Uuid::isValid(Uuid::named($namespace, 'layer:main')));
		// The example of RFC 4122 for the DNS namespace.
		self::assertSame('886313e1-3b8a-5372-9b90-0c9aee199e5d', Uuid::named('6ba7b810-9dad-11d1-80b4-00c04fd430c8', 'python.org'));
	}

	public function testTimestampsAreUtcWithMilliseconds(): void {
		self::assertSame('1970-01-01T00:00:00.000Z', Time::format(0));
		self::assertSame('2026-12-15T19:00:00.123Z', Time::format(1797361200123));
		self::assertSame(1797361200123, Time::parse('2026-12-15T19:00:00.123Z'));
		self::assertSame(1797361200000, Time::parse('2026-12-15T20:00:00+01:00'));
		self::assertNull(Time::parse("2026-12-15T19:00:00Z\n"));
		self::assertNull(Time::parse('2026-12-15'));
		self::assertNull(Time::parse('yesterday'));
		self::assertNull(Time::parse(1797361200));
	}

	public function testCalendarDatesAreChecked(): void {
		self::assertTrue(Time::isDate('2026-12-15'));
		self::assertTrue(Time::isDate('2028-02-29'));
		self::assertFalse(Time::isDate("2026-12-15\n"));
		self::assertFalse(Time::isDate('2026-02-29'));
		self::assertFalse(Time::isDate('2026-13-01'));
		self::assertFalse(Time::isDate('15.12.2026'));
		self::assertFalse(Time::isDate(null));
	}

	public function testAShortListIsPagedByItsCursor(): void {
		$all = ['a', 'b', 'c', 'd', 'e'];

		$first = Page::slice($all, 2, null);
		self::assertSame(['a', 'b'], $first['items']);
		self::assertNotNull($first['next_cursor']);
		$second = Page::slice($all, 2, $first['next_cursor']);
		self::assertSame(['c', 'd'], $second['items']);
		$third = Page::slice($all, 2, $second['next_cursor']);
		self::assertSame(['e'], $third['items']);
		self::assertNull($third['next_cursor']);

		self::assertNull(Page::slice($all, 5, null)['next_cursor']);
		self::assertSame($all, Page::slice($all, null, null)['items']);
	}

	public function testACursorOfAnotherKindIsRefused(): void {
		$this->expectException(ApiException::class);
		Page::slice(['a'], 1, Page::encode(['x' => 1]));
	}

	public function testALimitOutOfRangeIsRefused(): void {
		foreach ([0, -1, 501, 'x', '1.5'] as $limit) {
			try {
				Page::limit($limit);
				self::fail('Accepted ' . $limit);
			} catch (ApiException $e) {
				self::assertSame('bad_request', $e->getErrorCode());
			}
		}
		self::assertSame(1, Page::limit('1'));
		self::assertSame(500, Page::limit(500));
		self::assertSame(100, Page::limit(null));
	}

	public function testPreconditions(): void {
		$none = new Preconditions();
		$none->check(null, static fn () => null);
		$none->check('abc', static fn () => []);

		(new Preconditions('"abc"'))->check('abc', static fn () => []);
		(new Preconditions('W/"abc"'))->check('abc', static fn () => []);
		(new Preconditions('"x", "abc"'))->check('abc', static fn () => []);
		(new Preconditions('*'))->check('abc', static fn () => []);
		(new Preconditions(null, true))->check(null, static fn () => null);

		$failing = [
			[new Preconditions('"abc"'), 'other'],
			[new Preconditions('"abc"'), null],
			[new Preconditions('*'), null],
			[new Preconditions(null, true), 'abc'],
		];
		foreach ($failing as [$preconditions, $etag]) {
			try {
				$preconditions->check($etag, static fn () => $etag === null ? null : ['etag' => $etag]);
				self::fail('Accepted');
			} catch (ApiException $e) {
				self::assertSame(412, $e->getStatus());
				self::assertSame('etag_mismatch', $e->getErrorCode());
				self::assertSame($etag === null ? null : ['etag' => $etag], $e->toBody()['current']);
			}
		}
	}
}

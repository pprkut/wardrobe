<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: Copyright 2026  Heinz Wiesinger, Amsterdam, The Netherlands
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Wardrobe\Tests\Unit\Service;

use OCA\Wardrobe\Service\AttributeTypes;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class AttributeTypesTest extends TestCase {
	private const OPTIONS = [['value' => 'light', 'label' => 'Light'], ['value' => 'warm', 'label' => 'Warm']];

	/**
	 * @return iterable<string, array{string, mixed, bool}>
	 */
	public static function values(): iterable {
		yield 'text' => ['text', 'wool', true];
		yield 'empty text' => ['text', '', true];
		yield 'text that is a number' => ['text', 3, false];
		yield 'text too long' => ['text', str_repeat('a', 10_001), false];
		yield 'whole number' => ['number', 3, true];
		yield 'fraction' => ['number', 2.5, true];
		yield 'negative number' => ['number', -1, true];
		yield 'number as a string' => ['number', '3', false];
		yield 'number that is true' => ['number', true, false];
		yield 'infinite number' => ['number', INF, false];
		yield 'measurement' => ['measurement', 71.5, true];
		yield 'measurement of zero' => ['measurement', 0, true];
		yield 'negative measurement' => ['measurement', -0.5, false];
		yield 'measurement as a string' => ['measurement', '71 cm', false];
		yield 'true' => ['boolean', true, true];
		yield 'false' => ['boolean', false, true];
		yield 'one for true' => ['boolean', 1, false];
		yield 'date' => ['date', '2026-12-15', true];
		yield 'day that does not exist' => ['date', '2026-02-30', false];
		yield 'date with a time' => ['date', '2026-12-15T10:00:00Z', false];
		yield 'date as a number' => ['date', 20261215, false];
		yield 'choice' => ['choice', 'warm', true];
		yield 'choice of a label' => ['choice', 'Warm', false];
		yield 'choice that is not an option' => ['choice', 'hot', false];
		yield 'choice of a list' => ['choice', ['warm'], false];
		yield 'choices' => ['choices', ['light', 'warm'], true];
		yield 'no choices' => ['choices', [], true];
		yield 'choices with one that is not an option' => ['choices', ['light', 'hot'], false];
		yield 'the same choice twice' => ['choices', ['light', 'light'], false];
		yield 'choices that are one' => ['choices', 'light', false];
		yield 'choices as an object' => ['choices', ['a' => 'light'], false];
		yield 'a type nobody knows' => ['colour', 'red', false];
	}

	#[DataProvider('values')]
	public function testAValueIsCheckedAgainstItsType(string $type, mixed $value, bool $valid): void {
		$wrong = AttributeTypes::checkValue($type, self::OPTIONS, $value);

		self::assertSame($valid, $wrong === null, (string)$wrong);
	}

	public function testTheMessageNeverRepeatsTheValue(): void {
		// Messages end up in answers and logs; the content of an item doesn't.
		$secret = 'a-very-private-note';
		foreach (AttributeTypes::TYPES as $type) {
			$wrong = AttributeTypes::checkValue($type, self::OPTIONS, $type === 'text' ? [$secret] : $secret);

			self::assertNotNull($wrong, $type);
			self::assertStringNotContainsString($secret, $wrong);
		}
	}

	public function testOnlyAChoiceHasOptions(): void {
		self::assertNull(AttributeTypes::checkOptions('choice', self::OPTIONS));
		self::assertNull(AttributeTypes::checkOptions('choices', self::OPTIONS));
		self::assertNotNull(AttributeTypes::checkOptions('choice', null));
		self::assertNotNull(AttributeTypes::checkOptions('choice', []));
		self::assertNotNull(AttributeTypes::checkOptions('choice', [['value' => "light\n", 'label' => 'Light']]));
		self::assertNotNull(AttributeTypes::checkOptions('choice', ['light' => 'Light']));
		self::assertNotNull(AttributeTypes::checkOptions('choice', [...self::OPTIONS, self::OPTIONS[0]]));
		self::assertNotNull(AttributeTypes::checkOptions('choice', array_fill(0, 201, self::OPTIONS[0])));
		self::assertNull(AttributeTypes::checkOptions('text', null));
		self::assertNotNull(AttributeTypes::checkOptions('text', self::OPTIONS));
	}

	public function testAMeasurementNeedsAUnitAndANumberMayHaveOne(): void {
		foreach (AttributeTypes::MEASUREMENT_UNITS as $unit) {
			self::assertNull(AttributeTypes::checkUnit('measurement', $unit));
		}
		self::assertNotNull(AttributeTypes::checkUnit('measurement', null));
		self::assertNotNull(AttributeTypes::checkUnit('measurement', 'ell'));
		self::assertNull(AttributeTypes::checkUnit('number', null));
		self::assertNull(AttributeTypes::checkUnit('number', 'pairs'));
		self::assertNotNull(AttributeTypes::checkUnit('number', ''));
		self::assertNull(AttributeTypes::checkUnit('text', null));
		self::assertNotNull(AttributeTypes::checkUnit('text', 'cm'));
	}
}

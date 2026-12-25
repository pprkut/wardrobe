<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: Copyright 2026  Heinz Wiesinger, Amsterdam, The Netherlands
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Wardrobe\Service;

/**
 * The types of attributes and what a value of each must be
 * (docs/spec.md §4). No database: the rules are tested as they are.
 */
final class AttributeTypes {
	public const TYPES = ['text', 'number', 'boolean', 'date', 'choice', 'choices', 'measurement'];

	/** The units a measurement can be in: of length, and of weight. */
	public const MEASUREMENT_UNITS = ['mm', 'cm', 'm', 'in', 'g', 'kg', 'oz', 'lb'];

	/**
	 * What is wrong with the options of a definition, or null.
	 */
	public static function checkOptions(string $type, mixed $options): ?string {
		$needsOptions = $type === 'choice' || $type === 'choices';
		if (!$needsOptions) {
			return $options === null || $options === [] ? null : 'Only a choice has options.';
		}
		if (!is_array($options) || !array_is_list($options) || $options === []) {
			return 'A choice needs a list of options.';
		}
		if (count($options) > 200) {
			return 'Must have at most 200 options.';
		}
		$seen = [];
		foreach ($options as $option) {
			$value = is_array($option) ? ($option['value'] ?? null) : null;
			$label = is_array($option) ? ($option['label'] ?? null) : null;
			if (!is_string($value) || preg_match('/^[a-z0-9][a-z0-9_-]{0,63}$/D', $value) !== 1) {
				return 'The value of an option is lower-case letters, digits, hyphens and underscores.';
			}
			if (!is_string($label) || trim($label) === '' || mb_strlen($label) > 255) {
				return 'An option needs a label of at most 255 characters.';
			}
			if (isset($seen[$value])) {
				return 'The values of the options must differ.';
			}
			$seen[$value] = true;
		}
		return null;
	}

	/**
	 * What is wrong with the unit of a definition, or null.
	 */
	public static function checkUnit(string $type, mixed $unit): ?string {
		if ($type === 'measurement') {
			return in_array($unit, self::MEASUREMENT_UNITS, true)
				? null
				: 'A measurement needs one of the units ' . implode(', ', self::MEASUREMENT_UNITS) . '.';
		}
		if ($type === 'number') {
			return $unit === null || (is_string($unit) && $unit !== '' && mb_strlen($unit) <= 16)
				? null
				: 'Must be at most 16 characters.';
		}
		return $unit === null ? null : 'Only a number or a measurement has a unit.';
	}

	/**
	 * What is wrong with a value for a definition, or null. The message
	 * names the rule and never repeats the value.
	 *
	 * @param list<array{value: string, label: string}> $options
	 */
	public static function checkValue(string $type, array $options, mixed $value): ?string {
		$allowed = array_column($options, 'value');
		switch ($type) {
			case 'text':
				return is_string($value) && mb_strlen($value) <= 10_000 ? null : 'Must be a string of at most 10000 characters.';
			case 'number':
			case 'measurement':
				if (!is_int($value) && !is_float($value)) {
					return 'Must be a number.';
				}
				if (!is_finite((float)$value)) {
					return 'Must be a number.';
				}
				return $type === 'measurement' && $value < 0 ? 'Must not be negative.' : null;
			case 'boolean':
				return is_bool($value) ? null : 'Must be true or false.';
			case 'date':
				return \OCA\Wardrobe\Util\Time::isDate($value) ? null : 'Must be a date like 2026-12-15.';
			case 'choice':
				return is_string($value) && in_array($value, $allowed, true) ? null : 'Must be one of the options.';
			case 'choices':
				if (!is_array($value) || !array_is_list($value)) {
					return 'Must be a list of options.';
				}
				foreach ($value as $one) {
					if (!is_string($one) || !in_array($one, $allowed, true)) {
						return 'Must be a list of options.';
					}
				}
				return count($value) === count(array_unique($value)) ? null : 'An option can be chosen once.';
			default:
				return 'The type of this attribute is not known.';
		}
	}
}

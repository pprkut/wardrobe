<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: Copyright 2026  Heinz Wiesinger, Amsterdam, The Netherlands
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Wardrobe\Util;

use OCA\Wardrobe\Http\ApiException;

/**
 * Reads the members of a request's body and collects what is wrong with
 * them, field by field. The messages name the rule, never the value.
 */
final class Input {
	/** @var array<string, string> */
	private array $errors = [];

	/**
	 * @param array<array-key, mixed> $body
	 */
	public function __construct(
		private readonly array $body,
		private readonly string $prefix = '',
	) {
	}

	/**
	 * Whether a member is there and not null.
	 */
	public function has(string $key): bool {
		return isset($this->body[$key]);
	}

	/**
	 * Whether a member is there, also if it is null.
	 */
	public function given(string $key): bool {
		return array_key_exists($key, $this->body);
	}

	public function raw(string $key): mixed {
		return $this->body[$key] ?? null;
	}

	public function string(string $key, bool $required = false, int $max = 255): ?string {
		$value = $this->body[$key] ?? null;
		if ($value === null || $value === '') {
			if ($required) {
				$this->error($key, 'Is required.');
			}
			return null;
		}
		if (!is_string($value)) {
			$this->error($key, 'Must be a string.');
			return null;
		}
		$value = trim($value);
		if ($value === '') {
			if ($required) {
				$this->error($key, 'Is required.');
			}
			return null;
		}
		if (mb_strlen($value) > $max) {
			$this->error($key, "Must be at most $max characters.");
			return null;
		}
		return $value;
	}

	public function int(string $key, ?int $min = null, ?int $max = null, bool $required = false): ?int {
		$value = $this->body[$key] ?? null;
		if ($value === null) {
			if ($required) {
				$this->error($key, 'Is required.');
			}
			return null;
		}
		if (!is_int($value)) {
			$this->error($key, 'Must be a whole number.');
			return null;
		}
		if (($min !== null && $value < $min) || ($max !== null && $value > $max)) {
			$this->error($key, match (true) {
				$min !== null && $max !== null => "Must be from $min to $max.",
				$min !== null => "Must be at least $min.",
				default => "Must be at most $max.",
			});
			return null;
		}
		return $value;
	}

	public function bool(string $key, bool $default = false): bool {
		$value = $this->body[$key] ?? null;
		if ($value === null) {
			return $default;
		}
		if (!is_bool($value)) {
			$this->error($key, 'Must be true or false.');
			return $default;
		}
		return $value;
	}

	/**
	 * @param list<string> $allowed
	 */
	public function enum(string $key, array $allowed, bool $required = false): ?string {
		$value = $this->body[$key] ?? null;
		if ($value === null) {
			if ($required) {
				$this->error($key, 'Must be one of ' . implode(', ', $allowed) . '.');
			}
			return null;
		}
		if (!is_string($value) || !in_array($value, $allowed, true)) {
			$this->error($key, 'Must be one of ' . implode(', ', $allowed) . '.');
			return null;
		}
		return $value;
	}

	public function uuid(string $key, bool $required = false): ?string {
		$value = $this->body[$key] ?? null;
		if ($value === null) {
			if ($required) {
				$this->error($key, 'Is required.');
			}
			return null;
		}
		if (!Uuid::isValid($value)) {
			$this->error($key, 'Must be an id.');
			return null;
		}
		/** @var string $value */
		return $value;
	}

	public function date(string $key, bool $required = false): ?string {
		$value = $this->body[$key] ?? null;
		if ($value === null) {
			if ($required) {
				$this->error($key, 'Is required.');
			}
			return null;
		}
		if (!Time::isDate($value)) {
			$this->error($key, 'Must be a date like 2026-12-15.');
			return null;
		}
		/** @var string $value */
		return $value;
	}

	/**
	 * A member that is a list, or null if it is absent.
	 *
	 * @return list<mixed>|null
	 */
	public function list(string $key, int $max = 500): ?array {
		$value = $this->body[$key] ?? null;
		if ($value === null) {
			return null;
		}
		if (!is_array($value) || !array_is_list($value)) {
			$this->error($key, 'Must be a list.');
			return null;
		}
		if (count($value) > $max) {
			$this->error($key, "Must have at most $max entries.");
			return null;
		}
		return $value;
	}

	/**
	 * A member that is an object, to be read like the body itself.
	 */
	public function object(string $key): ?self {
		$value = $this->body[$key] ?? null;
		if ($value === null) {
			return null;
		}
		if (!is_array($value) || ($value !== [] && array_is_list($value))) {
			$this->error($key, 'Must be an object.');
			return null;
		}
		return new self($value, $this->prefix . $key . '.');
	}

	public function error(string $key, string $message): void {
		$this->errors[$this->prefix . $key] ??= $message;
	}

	/**
	 * Takes over what was found wrong in a member read with object().
	 */
	public function adopt(self $child): void {
		foreach ($child->errors as $field => $message) {
			$this->errors[$field] ??= $message;
		}
	}

	public function failed(string $key): bool {
		return isset($this->errors[$this->prefix . $key]);
	}

	/**
	 * @return array<string, string>
	 */
	public function errors(): array {
		return $this->errors;
	}

	/**
	 * Refuses the request if anything was wrong.
	 */
	public function check(): void {
		if ($this->errors !== []) {
			throw ApiException::validation($this->errors);
		}
	}
}

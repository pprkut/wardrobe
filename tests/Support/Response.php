<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: Copyright 2026  Heinz Wiesinger, Amsterdam, The Netherlands
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Wardrobe\Tests\Support;

/**
 * A response of the server under test.
 */
final class Response {
	/**
	 * @param array<string, string> $headers names in lower case
	 */
	public function __construct(
		public readonly int $status,
		public readonly array $headers,
		public readonly string $body,
	) {
	}

	public function header(string $name): ?string {
		return $this->headers[strtolower($name)] ?? null;
	}

	public function contentType(): string {
		return $this->header('content-type') ?? '';
	}

	public function isJson(): bool {
		return str_contains($this->contentType(), 'json');
	}

	/**
	 * The body as associative arrays, for assertions.
	 */
	public function json(): mixed {
		return json_decode($this->body, true, 512, JSON_THROW_ON_ERROR);
	}

	/**
	 * The body as the contract check wants it: objects as stdClass.
	 */
	public function decoded(): mixed {
		return json_decode($this->body, false, 512, JSON_THROW_ON_ERROR);
	}
}

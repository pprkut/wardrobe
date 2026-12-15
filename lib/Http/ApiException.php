<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: Copyright 2026  Heinz Wiesinger, Amsterdam, The Netherlands
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Wardrobe\Http;

use OCP\AppFramework\Http;

/**
 * An error the API answers with. The message is for people and must never
 * contain the content of an item: ids and kinds only.
 */
class ApiException extends \Exception {
	/**
	 * @param array<string, string> $fields for validation errors, the message per field
	 * @param array<string, mixed> $extra further members of the error body
	 */
	public function __construct(
		private readonly int $status,
		private readonly string $errorCode,
		string $message,
		private readonly array $fields = [],
		private readonly array $extra = [],
	) {
		parent::__construct($message);
	}

	public function getStatus(): int {
		return $this->status;
	}

	public function getErrorCode(): string {
		return $this->errorCode;
	}

	/** @return array<string, mixed> */
	public function toBody(): array {
		$body = ['code' => $this->errorCode, 'message' => $this->getMessage()];
		if ($this->fields !== []) {
			$body['fields'] = $this->fields;
		}
		return $body + $this->extra;
	}

	/**
	 * The one answer for "doesn't exist" and "not allowed to see": the two
	 * are never told apart (docs/spec.md §9).
	 */
	public static function notFound(): self {
		return new self(Http::STATUS_NOT_FOUND, 'not_found', 'Not found.');
	}

	/** @param array<string, string> $fields */
	public static function validation(array $fields): self {
		return new self(Http::STATUS_UNPROCESSABLE_ENTITY, 'validation_failed', 'The request is not valid.', $fields);
	}

	public static function badRequest(string $message): self {
		return new self(Http::STATUS_BAD_REQUEST, 'bad_request', $message);
	}
}

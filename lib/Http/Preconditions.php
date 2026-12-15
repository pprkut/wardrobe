<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: Copyright 2026  Heinz Wiesinger, Amsterdam, The Netherlands
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Wardrobe\Http;

use OCP\AppFramework\Http;
use OCP\IRequest;

/**
 * If-Match and If-None-Match of a write (docs/spec.md §10).
 */
final class Preconditions {
	public function __construct(
		public readonly ?string $ifMatch = null,
		public readonly bool $ifNoneMatch = false,
	) {
	}

	public static function of(IRequest $request): self {
		$ifMatch = trim($request->getHeader('If-Match'));
		$ifNoneMatch = trim($request->getHeader('If-None-Match'));
		if ($ifNoneMatch !== '' && $ifNoneMatch !== '*') {
			throw ApiException::badRequest('If-None-Match can only be *.');
		}
		return new self($ifMatch === '' ? null : $ifMatch, $ifNoneMatch === '*');
	}

	/**
	 * Refuses the write if the entity is not in the state the client
	 * expects, with the state it is in.
	 *
	 * @param ?string $etag the entity's etag, null if it doesn't exist
	 * @param callable(): (array<string, mixed>|null) $current the entity as the API shows it
	 */
	public function check(?string $etag, callable $current): void {
		$holds = true;
		if ($this->ifNoneMatch && $etag !== null) {
			$holds = false;
		}
		if ($this->ifMatch !== null) {
			if ($etag === null) {
				$holds = false;
			} elseif ($this->ifMatch !== '*') {
				$wanted = array_map(
					static fn (string $tag): string => trim(preg_replace('/^W\//', '', trim($tag)) ?? '', '"'),
					explode(',', $this->ifMatch),
				);
				$holds = $holds && in_array($etag, $wanted, true);
			}
		}
		if (!$holds) {
			throw new ApiException(
				Http::STATUS_PRECONDITION_FAILED,
				'etag_mismatch',
				'The entity is not in the state the request expects.',
				[],
				['current' => $current()],
			);
		}
	}
}

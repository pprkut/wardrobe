<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: Copyright 2026  Heinz Wiesinger, Amsterdam, The Netherlands
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Wardrobe\Access;

/**
 * A grant that applies to a viewer: made to them or to a group they are
 * in.
 */
final class AppliedGrant {
	public function __construct(
		public readonly int $id,
		public readonly string $uuid,
		public readonly int $wardrobeId,
		public readonly Scope $scope,
		public readonly ?string $scopeRef,
		public readonly Permission $permission,
		/** What this viewer chose for the grant. */
		public readonly bool $merged,
	) {
	}
}

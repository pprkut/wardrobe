<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: Copyright 2026  Heinz Wiesinger, Amsterdam, The Netherlands
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Wardrobe\Prettifier;

/**
 * Why a provider made no image. The kind is what the user is told; the
 * message is for the log and says nothing a provider answered, because
 * that could repeat what was sent.
 */
class ProviderException extends \Exception {
	/** The provider would not make an image of this. */
	public const REFUSED = 'provider_refused';
	/** The key is not accepted. */
	public const REJECTED_KEY = 'provider_rejected_key';
	/** The provider's own limits. */
	public const BUSY = 'provider_busy';
	/** Anything else. */
	public const FAILED = 'provider_failed';

	public function __construct(
		public readonly string $kind,
		string $detail = '',
	) {
		parent::__construct($kind . ($detail === '' ? '' : ': ' . $detail));
	}
}

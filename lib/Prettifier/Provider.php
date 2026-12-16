<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: Copyright 2026  Heinz Wiesinger, Amsterdam, The Netherlands
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Wardrobe\Prettifier;

/**
 * A service that makes a pretty image from a cut-out (docs/spec.md §7).
 * It is given the cut-out and the instruction, and nothing else about
 * the item, its owner or the server.
 *
 * Another provider is a class that implements this and a line in
 * Providers.
 */
interface Provider {
	/** What the administrator's setting names it by. */
	public function id(): string;

	/** What the administrator reads. */
	public function name(): string;

	/** The model that is asked for if the administrator names none. */
	public function defaultModel(): string;

	/** Whether it can do nothing without a key. */
	public function needsKey(): bool;

	/**
	 * @param string $key the administrator's key; must not end up in a
	 *                    message, a log or the address of a request
	 * @param string $cutout a PNG without metadata
	 * @return string the bytes of an image
	 * @throws ProviderException when there is no image, with the kind of reason
	 */
	public function prettify(string $key, string $model, string $cutout, string $instruction): string;
}

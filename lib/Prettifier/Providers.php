<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: Copyright 2026  Heinz Wiesinger, Amsterdam, The Netherlands
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Wardrobe\Prettifier;

use OCP\IConfig;

/**
 * The providers this server has. A new one is a class and a line here.
 */
class Providers {
	/** @var list<Provider> */
	private readonly array $all;

	public function __construct(
		GeminiProvider $gemini,
		FakeProvider $fake,
		IConfig $config,
	) {
		$all = [$gemini];
		if ($config->getSystemValueBool('wardrobe.prettifier_fake', false)) {
			$all[] = $fake;
		}
		$this->all = $all;
	}

	/** @return list<Provider> */
	public function all(): array {
		return $this->all;
	}

	public function get(?string $id): ?Provider {
		foreach ($this->all as $provider) {
			if ($provider->id() === $id) {
				return $provider;
			}
		}
		return null;
	}
}

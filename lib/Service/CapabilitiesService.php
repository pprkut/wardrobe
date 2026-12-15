<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: Copyright 2026  Heinz Wiesinger, Amsterdam, The Netherlands
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Wardrobe\Service;

use OCA\Wardrobe\AppInfo\Application;
use OCP\App\IAppManager;

class CapabilitiesService {
	public function __construct(
		private readonly IAppManager $appManager,
	) {
	}

	/**
	 * @return array{api_version: string, app_version: string, prettifier: array{available: bool}, grant_scopes: list<string>}
	 */
	public function get(): array {
		return [
			'api_version' => Application::API_VERSION,
			'app_version' => $this->appManager->getAppVersion(Application::APP_ID),
			'prettifier' => ['available' => false],
			'grant_scopes' => ['wardrobe'],
		];
	}
}

<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: Copyright 2026  Heinz Wiesinger, Amsterdam, The Netherlands
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Wardrobe\Service;

use OCA\Wardrobe\Access\Viewer;
use OCA\Wardrobe\AppInfo\Application;
use OCP\App\IAppManager;

class CapabilitiesService {
	public function __construct(
		private readonly IAppManager $appManager,
		private readonly PrettyService $pretty,
	) {
	}

	/**
	 * @return array{api_version: string, app_version: string, prettifier: array{available: bool, attempts_left: int}, grant_scopes: list<string>}
	 */
	public function get(Viewer $viewer): array {
		$pretty = $this->pretty->status($viewer);
		return [
			'api_version' => Application::API_VERSION,
			'app_version' => $this->appManager->getAppVersion(Application::APP_ID),
			'prettifier' => ['available' => $pretty['available'], 'attempts_left' => $pretty['left']],
			'grant_scopes' => ['wardrobe'],
		];
	}
}

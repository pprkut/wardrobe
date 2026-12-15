<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: Copyright 2026  Heinz Wiesinger, Amsterdam, The Netherlands
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Wardrobe\Controller;

use OCA\Wardrobe\Access\AccessService;
use OCA\Wardrobe\Http\ApiResponse;
use OCA\Wardrobe\Service\ChangeFeed;
use OCP\AppFramework\Http\Attribute\FrontpageRoute;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\Response;
use OCP\IRequest;

class ChangeController extends ApiController {
	public function __construct(
		IRequest $request,
		private readonly AccessService $access,
		private readonly ChangeFeed $feed,
	) {
		parent::__construct($request);
	}

	#[NoAdminRequired]
	#[FrontpageRoute(verb: 'GET', url: '/api/v1/changes')]
	public function list(): Response {
		return ApiResponse::json($this->feed->read(
			$this->access->viewer(),
			$this->request->getParam('since'),
			$this->request->getParam('limit'),
		));
	}
}

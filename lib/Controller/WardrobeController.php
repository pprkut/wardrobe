<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: Copyright 2026  Heinz Wiesinger, Amsterdam, The Netherlands
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Wardrobe\Controller;

use OCA\Wardrobe\Access\AccessService;
use OCA\Wardrobe\Http\ApiResponse;
use OCA\Wardrobe\Service\WardrobeService;
use OCP\AppFramework\Http\Attribute\FrontpageRoute;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\Response;
use OCP\IRequest;

class WardrobeController extends ApiController {
	public function __construct(
		IRequest $request,
		private readonly AccessService $access,
		private readonly WardrobeService $wardrobes,
	) {
		parent::__construct($request);
	}

	#[NoAdminRequired]
	#[FrontpageRoute(verb: 'GET', url: '/api/v1/wardrobe')]
	public function own(): Response {
		return $this->entity($this->wardrobes->own($this->access->viewer()));
	}

	#[NoAdminRequired]
	#[FrontpageRoute(verb: 'DELETE', url: '/api/v1/wardrobe')]
	public function deleteOwn(): Response {
		$this->wardrobes->deleteOwn($this->access->viewer());
		return ApiResponse::empty();
	}

	#[NoAdminRequired]
	#[FrontpageRoute(verb: 'GET', url: '/api/v1/wardrobes')]
	public function list(): Response {
		return ApiResponse::json($this->wardrobes->list(
			$this->access->viewer(),
			$this->request->getParam('limit'),
			$this->request->getParam('cursor'),
		));
	}

	#[NoAdminRequired]
	#[FrontpageRoute(verb: 'GET', url: '/api/v1/wardrobes/{id}')]
	public function get(string $id): Response {
		return $this->entity($this->wardrobes->get($this->access->viewer(), $id));
	}
}

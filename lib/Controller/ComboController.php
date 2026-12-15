<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: Copyright 2026  Heinz Wiesinger, Amsterdam, The Netherlands
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Wardrobe\Controller;

use OCA\Wardrobe\Access\AccessService;
use OCA\Wardrobe\Http\ApiResponse;
use OCA\Wardrobe\Service\ComboService;
use OCA\Wardrobe\Service\EntityService;
use OCP\AppFramework\Http\Attribute\FrontpageRoute;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\Response;
use OCP\IRequest;

class ComboController extends EntityController {
	public function __construct(
		IRequest $request,
		AccessService $access,
		private readonly ComboService $service,
	) {
		parent::__construct($request, $access);
	}

	#[\Override]
	protected function service(): EntityService {
		return $this->service;
	}

	#[NoAdminRequired]
	#[FrontpageRoute(verb: 'GET', url: '/api/v1/combos')]
	public function list(): Response {
		return $this->listEntities();
	}

	#[NoAdminRequired]
	#[FrontpageRoute(verb: 'GET', url: '/api/v1/combos/{id}')]
	public function get(string $id): Response {
		return $this->getEntity($id);
	}

	#[NoAdminRequired]
	#[FrontpageRoute(verb: 'PUT', url: '/api/v1/combos/{id}')]
	public function put(string $id): Response {
		return $this->putEntity($id);
	}

	#[NoAdminRequired]
	#[FrontpageRoute(verb: 'DELETE', url: '/api/v1/combos/{id}')]
	public function delete(string $id): Response {
		return $this->deleteEntity($id);
	}

	#[NoAdminRequired]
	#[FrontpageRoute(verb: 'GET', url: '/api/v1/combos/{id}/items')]
	public function items(string $id): Response {
		return ApiResponse::json($this->service->flatten($this->access->viewer(), $id, $this->request->getParam('wardrobe')));
	}
}

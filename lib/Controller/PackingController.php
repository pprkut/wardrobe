<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: Copyright 2026  Heinz Wiesinger, Amsterdam, The Netherlands
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Wardrobe\Controller;

use OCA\Wardrobe\Access\AccessService;
use OCA\Wardrobe\Service\EntityService;
use OCA\Wardrobe\Service\PackingService;
use OCP\AppFramework\Http\Attribute\FrontpageRoute;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\Response;
use OCP\IRequest;

class PackingController extends EntityController {
	public function __construct(
		IRequest $request,
		AccessService $access,
		private readonly PackingService $service,
	) {
		parent::__construct($request, $access);
	}

	#[\Override]
	protected function service(): EntityService {
		return $this->service;
	}

	#[NoAdminRequired]
	#[FrontpageRoute(verb: 'GET', url: '/api/v1/packing-lists')]
	public function list(): Response {
		return $this->listEntities();
	}

	#[NoAdminRequired]
	#[FrontpageRoute(verb: 'GET', url: '/api/v1/packing-lists/{id}')]
	public function get(string $id): Response {
		return $this->getEntity($id);
	}

	#[NoAdminRequired]
	#[FrontpageRoute(verb: 'PUT', url: '/api/v1/packing-lists/{id}')]
	public function put(string $id): Response {
		return $this->putEntity($id);
	}

	#[NoAdminRequired]
	#[FrontpageRoute(verb: 'DELETE', url: '/api/v1/packing-lists/{id}')]
	public function delete(string $id): Response {
		return $this->deleteEntity($id);
	}
}

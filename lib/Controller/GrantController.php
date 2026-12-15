<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: Copyright 2026  Heinz Wiesinger, Amsterdam, The Netherlands
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Wardrobe\Controller;

use OCA\Wardrobe\Access\AccessService;
use OCA\Wardrobe\Http\ApiResponse;
use OCA\Wardrobe\Http\Preconditions;
use OCA\Wardrobe\Service\GrantService;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\FrontpageRoute;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\Response;
use OCP\IRequest;

class GrantController extends ApiController {
	public function __construct(
		IRequest $request,
		private readonly AccessService $access,
		private readonly GrantService $grants,
	) {
		parent::__construct($request);
	}

	#[NoAdminRequired]
	#[FrontpageRoute(verb: 'GET', url: '/api/v1/grants')]
	public function list(): Response {
		return ApiResponse::json($this->grants->listMade(
			$this->access->viewer(),
			$this->request->getParam('limit'),
			$this->request->getParam('cursor'),
		));
	}

	#[NoAdminRequired]
	#[FrontpageRoute(verb: 'GET', url: '/api/v1/grants/{id}')]
	public function get(string $id): Response {
		return $this->entity($this->grants->getMade($this->access->viewer(), $id));
	}

	#[NoAdminRequired]
	#[FrontpageRoute(verb: 'PUT', url: '/api/v1/grants/{id}')]
	public function put(string $id): Response {
		[$grant, $created] = $this->grants->put($this->access->viewer(), $id, $this->body(), Preconditions::of($this->request));
		return $this->entity($grant, $created ? Http::STATUS_CREATED : Http::STATUS_OK);
	}

	#[NoAdminRequired]
	#[FrontpageRoute(verb: 'DELETE', url: '/api/v1/grants/{id}')]
	public function delete(string $id): Response {
		$this->grants->delete($this->access->viewer(), $id, Preconditions::of($this->request));
		return ApiResponse::empty();
	}

	#[NoAdminRequired]
	#[FrontpageRoute(verb: 'GET', url: '/api/v1/received-grants')]
	public function listReceived(): Response {
		return ApiResponse::json($this->grants->listReceived(
			$this->access->viewer(),
			$this->request->getParam('limit'),
			$this->request->getParam('cursor'),
		));
	}

	#[NoAdminRequired]
	#[FrontpageRoute(verb: 'GET', url: '/api/v1/received-grants/{wardrobe}/{id}')]
	public function getReceived(string $wardrobe, string $id): Response {
		return ApiResponse::json($this->grants->getReceived($this->access->viewer(), $wardrobe, $id));
	}

	#[NoAdminRequired]
	#[FrontpageRoute(verb: 'PATCH', url: '/api/v1/received-grants/{wardrobe}/{id}')]
	public function patchReceived(string $wardrobe, string $id): Response {
		return ApiResponse::json($this->grants->patchReceived($this->access->viewer(), $wardrobe, $id, $this->body()));
	}
}

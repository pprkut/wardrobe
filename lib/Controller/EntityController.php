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
use OCA\Wardrobe\Service\EntityService;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Response;
use OCP\IRequest;

/**
 * The four requests every simple entity has. The controllers of the
 * entities only name their routes.
 */
abstract class EntityController extends ApiController {
	public function __construct(
		IRequest $request,
		protected readonly AccessService $access,
	) {
		parent::__construct($request);
	}

	abstract protected function service(): EntityService;

	protected function listEntities(): Response {
		/** @var array<string, mixed> $query */
		$query = $this->request->getParams();
		return ApiResponse::json($this->service()->list($this->access->viewer(), $query));
	}

	protected function getEntity(string $id): Response {
		return $this->entity($this->service()->get($this->access->viewer(), $id, $this->request->getParam('wardrobe')));
	}

	protected function putEntity(string $id): Response {
		[$entity, $created] = $this->service()->put($this->access->viewer(), $id, $this->body(), Preconditions::of($this->request));
		return $this->entity($entity, $created ? Http::STATUS_CREATED : Http::STATUS_OK);
	}

	protected function deleteEntity(string $id): Response {
		$this->service()->delete($this->access->viewer(), $id, $this->request->getParam('wardrobe'), Preconditions::of($this->request));
		return ApiResponse::empty();
	}
}

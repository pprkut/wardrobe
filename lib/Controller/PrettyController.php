<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: Copyright 2026  Heinz Wiesinger, Amsterdam, The Netherlands
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Wardrobe\Controller;

use OCA\Wardrobe\Access\AccessService;
use OCA\Wardrobe\Http\ApiException;
use OCA\Wardrobe\Http\ApiResponse;
use OCA\Wardrobe\Prettifier\AfterResponse;
use OCA\Wardrobe\Prettifier\PrettifierConfig;
use OCA\Wardrobe\Prettifier\Providers;
use OCA\Wardrobe\Service\PrettyService;
use OCA\Wardrobe\Util\Input;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\FrontpageRoute;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\Attribute\NoCSRFRequired;
use OCP\AppFramework\Http\DataDisplayResponse;
use OCP\AppFramework\Http\Response;
use OCP\IGroupManager;
use OCP\IRequest;

/**
 * The prettifier: its state for a user, the attempts, and what an
 * administrator sets.
 */
class PrettyController extends ApiController {
	public function __construct(
		IRequest $request,
		private readonly AccessService $access,
		private readonly PrettyService $service,
		private readonly PrettifierConfig $config,
		private readonly Providers $providers,
		private readonly AfterResponse $afterResponse,
		private readonly IGroupManager $groups,
	) {
		parent::__construct($request);
	}

	#[NoAdminRequired]
	#[FrontpageRoute(verb: 'GET', url: '/api/v1/prettifier')]
	public function status(): Response {
		return ApiResponse::json($this->service->status($this->access->viewer()));
	}

	#[NoAdminRequired]
	#[FrontpageRoute(verb: 'GET', url: '/api/v1/pretty-attempts')]
	public function list(): Response {
		return ApiResponse::json($this->service->list(
			$this->access->viewer(),
			$this->request->getParam('photo'),
			$this->request->getParam('wardrobe'),
		));
	}

	#[NoAdminRequired]
	#[FrontpageRoute(verb: 'GET', url: '/api/v1/pretty-attempts/{id}')]
	public function get(string $id): Response {
		return ApiResponse::json($this->service->get($this->access->viewer(), $id));
	}

	#[NoAdminRequired]
	#[FrontpageRoute(verb: 'PUT', url: '/api/v1/pretty-attempts/{id}')]
	public function put(string $id): Response {
		$viewer = $this->access->viewer();
		[$attempt, $created] = $this->service->request($viewer, $id, $this->body());
		if ($created) {
			// At once where the server can answer first; else the
			// background job takes it.
			$attemptId = $this->service->idOf($viewer, $id);
			$this->afterResponse->run(fn () => $this->service->work($attemptId));
		}
		return ApiResponse::json($attempt, $created ? Http::STATUS_CREATED : Http::STATUS_OK);
	}

	#[NoAdminRequired]
	#[FrontpageRoute(verb: 'DELETE', url: '/api/v1/pretty-attempts/{id}')]
	public function delete(string $id): Response {
		$this->service->discard($this->access->viewer(), $id);
		return ApiResponse::empty();
	}

	#[NoAdminRequired]
	#[FrontpageRoute(verb: 'POST', url: '/api/v1/pretty-attempts/{id}/accept')]
	public function accept(string $id): Response {
		return $this->entity($this->service->accept($this->access->viewer(), $id));
	}

	/**
	 * Without the request token, as the files of a photo: an image
	 * element can't send one.
	 */
	#[NoAdminRequired]
	#[NoCSRFRequired]
	#[FrontpageRoute(verb: 'GET', url: '/api/v1/pretty-attempts/{id}/image')]
	public function image(string $id): Response {
		$image = $this->service->image($this->access->viewer(), $id, $this->request->getParam('size'));
		$response = new DataDisplayResponse($image['data'], Http::STATUS_OK, ['Content-Type' => $image['mime']]);
		$response->addHeader('ETag', '"' . $image['etag'] . '"');
		// The image of an attempt never changes.
		$response->addHeader('Cache-Control', 'private, max-age=86400');
		return $response;
	}

	#[NoAdminRequired]
	#[FrontpageRoute(verb: 'GET', url: '/api/v1/admin/prettifier')]
	public function settings(): Response {
		$this->needAdmin();
		return ApiResponse::json($this->config->describe());
	}

	#[NoAdminRequired]
	#[FrontpageRoute(verb: 'PUT', url: '/api/v1/admin/prettifier')]
	public function putSettings(): Response {
		$this->needAdmin();
		$body = $this->body();
		$input = new Input($body);
		$provider = $input->string('provider', false, 50);
		if ($provider !== null && $this->providers->get($provider) === null) {
			$input->error('provider', 'There is no such provider.');
		}
		$model = $input->string('model', false, 100);
		if ($model !== null && preg_match('/^[A-Za-z0-9._:\/-]+$/', $model) !== 1) {
			$input->error('model', 'Must be the name of a model.');
		}
		$key = $body['key'] ?? null;
		if ($key !== null && (!is_string($key) || strlen($key) > 500 || preg_match('/[\x00-\x20\x7F]/', $key) === 1)) {
			$input->error('key', 'Must be a key of at most 500 characters without spaces.');
		}
		$limit = $input->int('monthly_limit', 0, PrettifierConfig::MAX_LIMIT);
		$input->check();

		// Null is a value here: it switches off, or means the default.
		if (array_key_exists('provider', $body)) {
			$this->config->setProvider($provider);
		}
		if (array_key_exists('model', $body)) {
			$this->config->setModel($model);
		}
		if (is_string($key)) {
			$this->config->setKey($key);
		}
		if ($limit !== null) {
			$this->config->setMonthlyLimit($limit);
		}
		return ApiResponse::json($this->config->describe());
	}

	/**
	 * Asked here, and not left to the server's own check, so that the
	 * answer is the API's.
	 */
	private function needAdmin(): void {
		if (!$this->groups->isAdmin($this->access->viewer()->userId)) {
			throw new ApiException(Http::STATUS_FORBIDDEN, 'forbidden', 'Only an administrator may do this.');
		}
	}
}

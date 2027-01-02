<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: Copyright 2026  Heinz Wiesinger, Amsterdam, The Netherlands
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Wardrobe\Controller;

use OCA\Wardrobe\Access\AccessService;
use OCA\Wardrobe\Http\ApiException;
use OCA\Wardrobe\Photo\Images;
use OCA\Wardrobe\Service\EntityService;
use OCA\Wardrobe\Service\PhotoService;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\FrontpageRoute;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\Attribute\NoCSRFRequired;
use OCP\AppFramework\Http\DataDisplayResponse;
use OCP\AppFramework\Http\Response;
use OCP\IRequest;

class PhotoController extends EntityController {
	public function __construct(
		IRequest $request,
		AccessService $access,
		private readonly PhotoService $service,
	) {
		parent::__construct($request, $access);
	}

	#[\Override]
	protected function service(): EntityService {
		return $this->service;
	}

	#[NoAdminRequired]
	#[FrontpageRoute(verb: 'GET', url: '/api/v1/photos')]
	public function list(): Response {
		return $this->listEntities();
	}

	#[NoAdminRequired]
	#[FrontpageRoute(verb: 'GET', url: '/api/v1/photos/{id}')]
	public function get(string $id): Response {
		return $this->getEntity($id);
	}

	#[NoAdminRequired]
	#[FrontpageRoute(verb: 'PUT', url: '/api/v1/photos/{id}')]
	public function put(string $id): Response {
		return $this->putEntity($id);
	}

	#[NoAdminRequired]
	#[FrontpageRoute(verb: 'DELETE', url: '/api/v1/photos/{id}')]
	public function delete(string $id): Response {
		return $this->deleteEntity($id);
	}

	#[NoAdminRequired]
	#[FrontpageRoute(verb: 'PUT', url: '/api/v1/photos/{id}/original')]
	public function putOriginal(string $id): Response {
		return $this->entity($this->service->putOriginal($this->access->viewer(), $id, $this->request->getParam('wardrobe'), $this->upload()));
	}

	#[NoAdminRequired]
	#[FrontpageRoute(verb: 'PUT', url: '/api/v1/photos/{id}/mask')]
	public function putMask(string $id): Response {
		return $this->entity($this->service->putMask($this->access->viewer(), $id, $this->request->getParam('wardrobe'), $this->upload()));
	}

	#[NoAdminRequired]
	#[FrontpageRoute(verb: 'DELETE', url: '/api/v1/photos/{id}/mask')]
	public function deleteMask(string $id): Response {
		return $this->entity($this->service->deleteMask($this->access->viewer(), $id, $this->request->getParam('wardrobe')));
	}

	#[NoAdminRequired]
	#[FrontpageRoute(verb: 'PUT', url: '/api/v1/photos/{id}/white')]
	public function putWhite(string $id): Response {
		$white = $this->body()['white'] ?? throw ApiException::validation(['white' => 'Must be a colour like #c8a478.']);
		return $this->entity($this->service->setWhite($this->access->viewer(), $id, $this->request->getParam('wardrobe'), $white));
	}

	#[NoAdminRequired]
	#[FrontpageRoute(verb: 'DELETE', url: '/api/v1/photos/{id}/white')]
	public function deleteWhite(string $id): Response {
		return $this->entity($this->service->setWhite($this->access->viewer(), $id, $this->request->getParam('wardrobe'), null));
	}

	#[NoAdminRequired]
	#[FrontpageRoute(verb: 'DELETE', url: '/api/v1/photos/{id}/pretty')]
	public function deletePretty(string $id): Response {
		return $this->entity($this->service->removePretty($this->access->viewer(), $id, $this->request->getParam('wardrobe')));
	}

	#[NoAdminRequired]
	#[FrontpageRoute(verb: 'DELETE', url: '/api/v1/photos/{id}/pretty/stale')]
	public function keepPretty(string $id): Response {
		return $this->entity($this->service->keepPretty($this->access->viewer(), $id, $this->request->getParam('wardrobe')));
	}

	/**
	 * A file of a photo, or with `size` a thumbnail of it.
	 *
	 * Without the request token: an image element of the web UI can't
	 * send one. The request changes nothing, and what it answers can't be
	 * read from another site.
	 */
	#[NoAdminRequired]
	#[NoCSRFRequired]
	#[FrontpageRoute(verb: 'GET', url: '/api/v1/photos/{id}/{file}', requirements: ['file' => 'original|mask|cutout|pretty|displayed'])]
	public function file(string $id, string $file): Response {
		$image = $this->service->file($this->access->viewer(), $id, $this->request->getParam('wardrobe'), $file, $this->request->getParam('size'));
		$etag = '"' . $image['etag'] . '"';
		// With the version in the address the answer never changes;
		// without it, it is asked for again each time.
		$cache = $this->request->getParam('v') !== null ? 'private, max-age=31536000, immutable' : 'private, no-cache';
		if (trim($this->request->getHeader('If-None-Match')) === $etag) {
			$response = new DataDisplayResponse('', Http::STATUS_NOT_MODIFIED);
		} else {
			$response = new DataDisplayResponse($image['data'], Http::STATUS_OK, ['Content-Type' => $image['mime']]);
		}
		$response->addHeader('ETag', $etag);
		$response->addHeader('Cache-Control', $cache);
		return $response;
	}

	/**
	 * The body of an upload.
	 */
	private function upload(): string {
		$length = $this->request->getHeader('Content-Length');
		if ($length !== '' && (int)$length > Images::MAX_BYTES) {
			throw new ApiException(Http::STATUS_REQUEST_ENTITY_TOO_LARGE, 'image_too_large', 'The image is larger than 32 MB.');
		}
		$data = file_get_contents('php://input', false, null, 0, Images::MAX_BYTES + 1);
		return $data === false ? '' : $data;
	}
}

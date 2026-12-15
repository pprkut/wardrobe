<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: Copyright 2026  Heinz Wiesinger, Amsterdam, The Netherlands
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Wardrobe\Controller;

use OCA\Wardrobe\AppInfo\Application;
use OCA\Wardrobe\Http\ApiException;
use OCA\Wardrobe\Http\ApiResponse;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Response;
use OCP\IRequest;

/**
 * The base of every controller under /api/v1. Controllers stay thin: they
 * read the request, ask a service, and return what it gave. Errors are
 * thrown as ApiException and shaped by ApiMiddleware.
 */
abstract class ApiController extends Controller {
	public function __construct(IRequest $request) {
		parent::__construct(Application::APP_ID, $request);
	}

	/**
	 * The JSON object in the request's body.
	 *
	 * @return array<string, mixed>
	 */
	protected function body(): array {
		$raw = file_get_contents('php://input');
		if ($raw === false || trim($raw) === '') {
			return [];
		}
		try {
			$data = json_decode($raw, true, 64, JSON_THROW_ON_ERROR);
		} catch (\JsonException) {
			throw ApiException::badRequest('The body is not valid JSON.');
		}
		if (!is_array($data) || ($data !== [] && array_is_list($data))) {
			throw ApiException::badRequest('The body must be a JSON object.');
		}
		/** @var array<string, mixed> $data */
		return $data;
	}

	/**
	 * An entity with its etag as a header.
	 *
	 * @param array<string, mixed> $entity
	 */
	protected function entity(array $entity, int $status = Http::STATUS_OK): Response {
		$headers = [];
		if (is_string($entity['etag'] ?? null)) {
			$headers['ETag'] = '"' . $entity['etag'] . '"';
		}
		return ApiResponse::json($entity, $status, $headers);
	}
}

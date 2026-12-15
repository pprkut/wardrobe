<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: Copyright 2026  Heinz Wiesinger, Amsterdam, The Netherlands
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Wardrobe\Http;

use OCP\AppFramework\Http;
use OCP\AppFramework\Http\JSONResponse;
use OCP\AppFramework\Http\Response;

/**
 * Makes the responses of the API, so that their headers are set in one
 * place.
 */
final class ApiResponse {
	/**
	 * @param array<string, string> $headers
	 * @param array<array-key, mixed>|\stdClass $data
	 * @return JSONResponse<Http::STATUS_*, array<array-key, mixed>|\stdClass, array<string, mixed>>
	 */
	public static function json(array|\stdClass $data, int $status = Http::STATUS_OK, array $headers = []): JSONResponse {
		/** @var Http::STATUS_* $status */
		$response = new JSONResponse($data, $status);
		foreach ($headers as $name => $value) {
			$response->addHeader($name, $value);
		}
		return $response;
	}

	/**
	 * @return Response<Http::STATUS_*, array<string, mixed>>
	 */
	public static function empty(int $status = Http::STATUS_NO_CONTENT): Response {
		/** @var Http::STATUS_* $status */
		return new Response($status);
	}
}

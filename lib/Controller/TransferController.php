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
use OCA\Wardrobe\Service\ExportService;
use OCA\Wardrobe\Service\ImportService;
use OCP\AppFramework\Http\Attribute\FrontpageRoute;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\Response;
use OCP\AppFramework\Http\StreamResponse;
use OCP\IRequest;
use OCP\ITempManager;

/**
 * Export and import of the user's own wardrobe (docs/spec.md §11).
 */
class TransferController extends ApiController {
	public function __construct(
		IRequest $request,
		private readonly AccessService $access,
		private readonly ExportService $export,
		private readonly ImportService $import,
		private readonly ITempManager $temp,
	) {
		parent::__construct($request);
	}

	#[NoAdminRequired]
	#[FrontpageRoute(verb: 'GET', url: '/api/v1/export')]
	public function export(): Response {
		$path = $this->file();
		$this->export->write($this->access->viewer(), $path);
		$response = new StreamResponse($path);
		$response->addHeader('Content-Type', 'application/zip');
		$response->addHeader('Content-Disposition', 'attachment; filename="wardrobe-' . gmdate('Y-m-d') . '.zip"');
		$response->addHeader('Content-Length', (string)filesize($path));
		$response->addHeader('Cache-Control', 'private, no-store');
		return $response;
	}

	#[NoAdminRequired]
	#[FrontpageRoute(verb: 'POST', url: '/api/v1/import')]
	public function import(): Response {
		$path = $this->file();
		$in = fopen('php://input', 'rb');
		$out = fopen($path, 'wb');
		if ($in === false || $out === false) {
			throw new \RuntimeException('The upload could not be read.');
		}
		stream_copy_to_stream($in, $out);
		fclose($in);
		fclose($out);
		if (filesize($path) === 0) {
			throw ApiException::badRequest('The body must be an archive of a wardrobe.');
		}
		return ApiResponse::json($this->import->read($this->access->viewer(), $path, $this->request->getParam('mode')));
	}

	/**
	 * A file that is gone when the request is over.
	 */
	private function file(): string {
		$path = $this->temp->getTemporaryFile('.zip');
		if ($path === false) {
			throw new \RuntimeException('No temporary file could be made.');
		}
		return $path;
	}
}

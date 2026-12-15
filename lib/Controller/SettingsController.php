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
use OCA\Wardrobe\Photo\PhotoFiles;
use OCP\AppFramework\Http\Attribute\FrontpageRoute;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\Response;
use OCP\IRequest;

/**
 * What a user chooses for their own wardrobe.
 */
class SettingsController extends ApiController {
	public function __construct(
		IRequest $request,
		private readonly AccessService $access,
		private readonly PhotoFiles $files,
	) {
		parent::__construct($request);
	}

	#[NoAdminRequired]
	#[FrontpageRoute(verb: 'GET', url: '/api/v1/settings')]
	public function get(): Response {
		return ApiResponse::json(['photo_folder' => $this->files->folderOf($this->access->viewer()->userId)]);
	}

	#[NoAdminRequired]
	#[FrontpageRoute(verb: 'PUT', url: '/api/v1/settings')]
	public function put(): Response {
		$viewer = $this->access->viewer();
		$folder = $this->body()['photo_folder'] ?? PhotoFiles::DEFAULT_FOLDER;
		$folder = is_string($folder) ? trim($folder, '/') : '';
		if (!PhotoFiles::isFolderName($folder)) {
			throw ApiException::validation(['photo_folder' => 'Must be a folder in your files, like Wardrobe or Photos/Wardrobe.']);
		}
		$this->files->setFolderOf($viewer->userId, $folder);
		return $this->get();
	}
}

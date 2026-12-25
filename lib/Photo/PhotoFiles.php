<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: Copyright 2026  Heinz Wiesinger, Amsterdam, The Netherlands
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Wardrobe\Photo;

use OCA\Wardrobe\AppInfo\Application;
use OCA\Wardrobe\Http\ApiException;
use OCP\AppFramework\Http;
use OCP\Files\AppData\IAppDataFactory;
use OCP\Files\File;
use OCP\Files\Folder;
use OCP\Files\IRootFolder;
use OCP\Files\NotFoundException;
use OCP\Files\NotPermittedException;
use OCP\Files\SimpleFS\ISimpleFolder;
use OCP\IConfig;

/**
 * Where the files of the photos are (docs/spec.md §6): originals, masks
 * and cut-outs in the files of the wardrobe's owner, referred to by file
 * id; thumbnails in the app's own data, where they can be made again.
 *
 * Nothing here decides who may read a file: the callers come through the
 * access check, and this class is the only way from the app to the
 * owner's storage.
 */
class PhotoFiles {
	public const DEFAULT_FOLDER = 'Wardrobe';

	public function __construct(
		private readonly IRootFolder $rootFolder,
		private readonly IConfig $config,
		private readonly IAppDataFactory $appData,
	) {
	}

	/**
	 * The folder a user chose for the photos of their wardrobe.
	 */
	public function folderOf(string $owner): string {
		$folder = $this->config->getUserValue($owner, Application::APP_ID, 'photo_folder', self::DEFAULT_FOLDER);
		return self::isFolderName($folder) ? $folder : self::DEFAULT_FOLDER;
	}

	public function setFolderOf(string $owner, string $folder): void {
		$this->config->setUserValue($owner, Application::APP_ID, 'photo_folder', $folder);
	}

	/**
	 * Whether a path can be the folder of the photos: relative, and
	 * without parts that lead out of the user's files.
	 */
	public static function isFolderName(string $path): bool {
		if ($path === '' || strlen($path) > 255 || str_contains($path, '\\') || str_contains($path, "\0")) {
			return false;
		}
		foreach (explode('/', $path) as $part) {
			if ($part === '' || $part === '.' || $part === '..' || trim($part) !== $part) {
				return false;
			}
		}
		return true;
	}

	/**
	 * Writes a new file of a photo and returns its file id.
	 */
	public function write(string $owner, string $itemUuid, string $name, string $data): int {
		try {
			$folder = $this->rootFolder->getUserFolder($owner);
			foreach ([...explode('/', $this->folderOf($owner)), $itemUuid] as $part) {
				$next = $folder->nodeExists($part) ? $folder->get($part) : $folder->newFolder($part);
				if (!$next instanceof Folder) {
					throw new NotPermittedException();
				}
				$folder = $next;
			}
			$file = $folder->nodeExists($name) ? $folder->get($name) : $folder->newFile($name);
			if (!$file instanceof File) {
				throw new NotPermittedException();
			}
			$file->putContent($data);
			return (int)$file->getId();
		} catch (NotPermittedException|NotFoundException|\OCP\Files\NotEnoughSpaceException|\OCP\Files\InvalidPathException $e) {
			throw new ApiException(Http::STATUS_INSUFFICIENT_STORAGE, 'storage_failed', 'The file could not be stored in the owner\'s files.');
		}
	}

	/**
	 * The content of a file, or null if it is no longer there.
	 */
	public function read(string $owner, mixed $fileId): ?string {
		$file = $this->node($owner, $fileId);
		if ($file === null) {
			return null;
		}
		try {
			$content = $file->getContent();
		} catch (\Throwable) {
			return null;
		}
		return is_string($content) ? $content : null;
	}

	public function exists(string $owner, mixed $fileId): bool {
		return $this->node($owner, $fileId) !== null;
	}

	/**
	 * Deletes files the app wrote. The owner finds them in the bin.
	 *
	 * @param list<mixed> $fileIds
	 */
	public function delete(string $owner, array $fileIds): void {
		foreach ($fileIds as $fileId) {
			try {
				$this->node($owner, $fileId)?->delete();
			} catch (\Throwable) {
				// A file that can't be deleted stays an ordinary file of
				// the owner; the photo is gone either way.
			}
		}
	}

	/**
	 * Copies a file of a photo into the files of another owner, under
	 * the name it has, and returns the id of the copy; null if the file
	 * is no longer there. A file that is there and can't be read is an
	 * error: the original is deleted after it was copied.
	 */
	public function copy(string $from, string $to, string $itemUuid, mixed $fileId): ?int {
		$file = $this->node($from, $fileId);
		if ($file === null) {
			return null;
		}
		$content = $this->read($from, $fileId);
		if ($content === null) {
			throw new ApiException(Http::STATUS_INSUFFICIENT_STORAGE, 'storage_failed', 'A file of a photo could not be read.');
		}
		return $this->write($to, $itemUuid, $file->getName(), $content);
	}

	private function node(string $owner, mixed $fileId): ?File {
		if ($fileId === null) {
			return null;
		}
		try {
			// In the owner's files only: a file in the bin, or one shared
			// to the owner from elsewhere and since unshared, is not there.
			$node = $this->rootFolder->getUserFolder($owner)->getFirstNodeById((int)$fileId);
		} catch (\Throwable) {
			return null;
		}
		return $node instanceof File ? $node : null;
	}

	/**
	 * A thumbnail that was made before, or null.
	 *
	 * @return array{data: string, mime: string}|null
	 */
	public function thumbnail(int $photoId, string $name): ?array {
		try {
			$file = $this->thumbnails($photoId)->getFile($name);
			return ['data' => $file->getContent(), 'mime' => str_ends_with($file->getName(), '.webp') ? 'image/webp' : 'image/png'];
		} catch (\Throwable) {
			return null;
		}
	}

	/**
	 * @param array{data: string, mime: string} $thumbnail
	 */
	public function keepThumbnail(int $photoId, string $name, array $thumbnail): void {
		try {
			$this->thumbnails($photoId)->newFile($name, $thumbnail['data']);
		} catch (\Throwable) {
			// It is made again when it is asked for.
		}
	}

	public function forgetThumbnails(int $photoId): void {
		try {
			$this->appData->get(Application::APP_ID)->getFolder('photo-' . $photoId)->delete();
		} catch (\Throwable) {
		}
	}

	private function thumbnails(int $photoId): ISimpleFolder {
		$appData = $this->appData->get(Application::APP_ID);
		try {
			return $appData->getFolder('photo-' . $photoId);
		} catch (NotFoundException) {
			return $appData->newFolder('photo-' . $photoId);
		}
	}
}

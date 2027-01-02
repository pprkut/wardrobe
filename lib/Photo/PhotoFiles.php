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
use OCP\Files\GenericFileException;
use OCP\Files\IRootFolder;
use OCP\Files\Node;
use OCP\Files\NotFoundException;
use OCP\Files\NotPermittedException;
use OCP\Files\SimpleFS\ISimpleFolder;
use OCP\Files\Storage\IStorage;
use OCP\IConfig;
use OCP\Lock\LockedException;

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

	/** Whether nothing that was there before is touched: see keeping(). */
	private bool $keeps = false;
	/** How long deleting waits for files that are in use, in milliseconds. */
	private const PATIENCE = 500;
	/** @var list<File> what is deleted when the work is done */
	private array $old = [];
	/** @var list<array{file: File, name: string}> what is written under another name until then */
	private array $renamed = [];
	/** @var list<array{storage: IStorage, path: string, folder: bool}> what is taken away if the work fails */
	private array $made = [];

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
				$there = $folder->nodeExists($part);
				$next = $there ? $folder->get($part) : $folder->newFolder($part);
				if (!$there) {
					$this->made($next, true);
				}
				if (!$next instanceof Folder) {
					throw new NotPermittedException();
				}
				$folder = $next;
			}
			$file = $folder->nodeExists($name) ? $folder->get($name) : null;
			if ($file instanceof File && $this->keeps) {
				$this->old[] = $file;
				$file = $this->newFile($folder, bin2hex(random_bytes(4)) . '-' . $name, $data);
				$this->renamed[] = ['file' => $file, 'name' => $name];
			} elseif ($file === null) {
				$file = $this->newFile($folder, $name, $data);
			} elseif ($file instanceof File) {
				$file->putContent($data);
			} else {
				throw new NotPermittedException();
			}
			return (int)$file->getId();
		} catch (NotPermittedException|NotFoundException|GenericFileException|\OCP\Files\NotEnoughSpaceException|\OCP\Files\InvalidPathException $e) {
			throw new ApiException(Http::STATUS_INSUFFICIENT_STORAGE, 'storage_failed', 'The file could not be stored in the owner\'s files.');
		}
	}

	/**
	 * Makes a file with its content in one step: an empty one is made by
	 * touching it, where the server hides that something is locked.
	 */
	private function newFile(Folder $folder, string $name, string $data): File {
		try {
			$file = $folder->newFile($name, $data);
		} catch (\Throwable $e) {
			if ($this->keeps && !$e instanceof LockedException) {
				// A part of it may be there, as on a full disk. Not if it
				// was locked: what is there then is someone else's.
				$this->made[] = ['storage' => $folder->getStorage(), 'path' => ltrim($folder->getInternalPath() . '/' . $name, '/'), 'folder' => false];
			}
			throw $e;
		}
		$this->made($file, false);
		return $file;
	}

	private function made(Node $node, bool $folder): void {
		if ($this->keeps) {
			$this->made[] = ['storage' => $node->getStorage(), 'path' => $node->getInternalPath(), 'folder' => $folder];
		}
	}

	/**
	 * The content of a file, or null if it is no longer there.
	 *
	 * @throws LockedException if it is there, but in use at the moment
	 */
	public function read(string $owner, mixed $fileId): ?string {
		$file = $this->node($owner, $fileId);
		if ($file === null) {
			return null;
		}
		try {
			$content = $file->getContent();
		} catch (\Throwable $e) {
			if ($e instanceof LockedException) {
				throw $e;
			}
			return null;
		}
		return is_string($content) ? $content : null;
	}

	/**
	 * The content of a file, or null if it is no longer there. A file that
	 * is there and can't be read is an error.
	 *
	 * @throws LockedException if it is there, but in use at the moment
	 */
	public function mustRead(string $owner, mixed $fileId): ?string {
		$content = $this->read($owner, $fileId);
		if ($content === null && $this->exists($owner, $fileId)) {
			throw new ApiException(Http::STATUS_INSUFFICIENT_STORAGE, 'storage_failed', 'A file of a photo could not be read.');
		}
		return $content;
	}

	public function exists(string $owner, mixed $fileId): bool {
		return $this->node($owner, $fileId) !== null;
	}

	/**
	 * Does work that replaces files and may still fail: until it is done,
	 * no file that was there before is touched. What is written in place
	 * of one gets another name for so long.
	 *
	 * The work may be a transaction of the database. As the server's index
	 * of the files is in it, a file moved or overwritten meanwhile could
	 * not be put back: after a rollback the index knows nothing of it.
	 *
	 * @template T
	 * @param callable(): T $work
	 * @return T
	 */
	public function keeping(callable $work): mixed {
		[$this->keeps, $this->old, $this->renamed, $this->made] = [true, [], [], []];
		try {
			$result = $work();
		} catch (\Throwable $e) {
			$this->undo();
			throw $e;
		}
		$this->settle();
		return $result;
	}

	/**
	 * The work of keeping() is done: what it replaced goes, and what it
	 * wrote gets its name.
	 */
	private function settle(): void {
		$this->keeps = false;
		foreach ($this->old as $file) {
			try {
				$file->delete();
			} catch (\Throwable) {
				// It stays an ordinary file of the owner, as in delete().
			}
		}
		foreach ($this->renamed as ['file' => $file, 'name' => $name]) {
			try {
				$folder = $file->getParent();
				if (!$folder->nodeExists($name)) {
					$file->move($folder->getPath() . '/' . $name);
				}
			} catch (\Throwable) {
				// A photo knows its files by id, whatever their names.
			}
		}
	}

	/**
	 * The work of keeping() failed: what it wrote is taken away.
	 */
	private function undo(): void {
		$this->keeps = false;
		foreach (array_reverse($this->made) as $made) {
			self::takeAway($made['storage'], $made['path'], $made['folder']);
		}
	}

	/**
	 * Removes what was written during work that failed, on the storage
	 * itself: the index may know nothing of it any more.
	 */
	private static function takeAway(IStorage $storage, string $path, bool $folder): void {
		try {
			if (!$folder) {
				$storage->unlink($path);
				return;
			}
			$entries = $storage->opendir($path);
			if ($entries === false) {
				return;
			}
			while (($entry = readdir($entries)) !== false) {
				if ($entry !== '.' && $entry !== '..') {
					closedir($entries);
					return;
				}
			}
			closedir($entries);
			$storage->rmdir($path);
		} catch (\Throwable) {
			// What is left over is only a file.
		}
	}

	/**
	 * Deletes files the app wrote. The owner finds them in the bin. One
	 * that is in use, as by someone who looks at it, is waited for a
	 * moment: nobody would come back for it.
	 *
	 * @param list<mixed> $fileIds
	 */
	public function delete(string $owner, array $fileIds): void {
		$until = hrtime(true) + self::PATIENCE * 1_000_000;
		foreach (array_unique(array_map(intval(...), array_filter($fileIds, static fn (mixed $id): bool => $id !== null))) as $fileId) {
			try {
				$file = $this->node($owner, $fileId);
				if ($file !== null && $this->keeps) {
					$this->old[] = $file;
					continue;
				}
				while ($file !== null) {
					try {
						$file->delete();
						break;
					} catch (\Throwable $e) {
						if (!$e instanceof LockedException || hrtime(true) >= $until) {
							throw $e;
						}
						usleep(20_000);
						$file = $this->node($owner, $fileId);
					}
				}
			} catch (\Throwable) {
				// A file that can't be deleted stays an ordinary file of
				// the owner; the photo is gone either way.
			}
		}
	}

	/**
	 * Deletes all files the app wrote for a photo, also those its row no
	 * longer names: a cut-out is forgotten when it is out of date, and its
	 * file stays until the next one replaces it.
	 *
	 * @param array<string, mixed> $photo
	 */
	public function deletePhoto(string $owner, string $itemUuid, array $photo): void {
		$left = $this->named($owner, $itemUuid, $photo, '(?:[0-9a-f]{8}\.)?mask|cutout');
		$this->delete($owner, [$photo['original_file'], $photo['mask_file'], $photo['cutout_file'], $photo['pretty_file'], ...$left]);
	}

	/**
	 * Deletes the cut-out of a photo, also one its row no longer names.
	 *
	 * @param array<string, mixed> $photo
	 */
	public function deleteCutout(string $owner, string $itemUuid, array $photo): void {
		$this->delete($owner, [$photo['cutout_file'], ...$this->named($owner, $itemUuid, $photo, 'cutout')]);
	}

	/**
	 * The ids of the files of a photo that have the names the app gives
	 * them, in the folder of its item. The owner may have chosen another
	 * folder for new photos since, so it is also looked for where the
	 * files are that the photo knows.
	 *
	 * @param array<string, mixed> $photo
	 * @param string $what a pattern for what is between the photo's id and the ending
	 * @return list<int>
	 */
	private function named(string $owner, string $itemUuid, array $photo, string $what): array {
		if ($itemUuid === '') {
			return [];
		}
		$folders = [];
		foreach (['original_file', 'mask_file', 'cutout_file', 'pretty_file'] as $column) {
			try {
				$folder = $this->node($owner, $photo[$column])?->getParent();
				if ($folder instanceof Folder && $folder->getName() === $itemUuid) {
					$folders[$folder->getPath()] = $folder;
				}
			} catch (\Throwable) {
			}
		}
		try {
			$folder = $this->rootFolder->getUserFolder($owner)->get($this->folderOf($owner) . '/' . $itemUuid);
			if ($folder instanceof Folder) {
				$folders[$folder->getPath()] = $folder;
			}
		} catch (\Throwable) {
			// Nothing was written there.
		}
		$ids = [];
		foreach ($folders as $folder) {
			try {
				foreach ($folder->getDirectoryListing() as $node) {
					if ($node instanceof File && preg_match('/^' . preg_quote((string)$photo['uuid'], '/') . '\.(?:' . $what . ')\.png$/D', $node->getName()) === 1) {
						$ids[] = (int)$node->getId();
					}
				}
			} catch (\Throwable) {
				// As in delete(): what can't be found stays the owner's file.
			}
		}
		return $ids;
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
		$content = $this->mustRead($from, $fileId);
		if ($content === null) {
			return null;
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

	/**
	 * The image of an attempt of the prettifier, kept in the app's own
	 * data until the attempt is accepted or discarded.
	 */
	public function attemptImage(int $attemptId): ?string {
		try {
			return $this->attempts()->getFile($attemptId . '.png')->getContent();
		} catch (\Throwable) {
			return null;
		}
	}

	public function keepAttemptImage(int $attemptId, string $data): void {
		$this->attempts()->newFile($attemptId . '.png', $data);
	}

	public function forgetAttemptImage(int $attemptId): void {
		try {
			$this->attempts()->getFile($attemptId . '.png')->delete();
		} catch (\Throwable) {
		}
	}

	/**
	 * The ids of the attempts an image is kept of.
	 *
	 * @return list<int>
	 */
	public function attemptImages(): array {
		$ids = [];
		try {
			foreach ($this->attempts()->getDirectoryListing() as $file) {
				$ids[] = (int)$file->getName();
			}
		} catch (\Throwable) {
		}
		return $ids;
	}

	private function attempts(): ISimpleFolder {
		$appData = $this->appData->get(Application::APP_ID);
		try {
			return $appData->getFolder('pretty');
		} catch (NotFoundException) {
			return $appData->newFolder('pretty');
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

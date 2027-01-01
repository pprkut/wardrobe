<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: Copyright 2026  Heinz Wiesinger, Amsterdam, The Netherlands
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Wardrobe\Tests\Unit\Photo;

use OCA\Wardrobe\Http\ApiException;
use OCA\Wardrobe\Photo\PhotoFiles;
use OCP\Files\AppData\IAppDataFactory;
use OCP\Files\File;
use OCP\Files\Folder;
use OCP\Files\IRootFolder;
use OCP\IConfig;
use OCP\Lock\LockedException;
use PHPUnit\Framework\TestCase;

final class PhotoFilesTest extends TestCase {
	private function files(?File $file): PhotoFiles {
		$folder = $this->createStub(Folder::class);
		$folder->method('getFirstNodeById')->willReturn($file);
		$root = $this->createStub(IRootFolder::class);
		$root->method('getUserFolder')->willReturn($folder);
		return new PhotoFiles($root, $this->createStub(IConfig::class), $this->createStub(IAppDataFactory::class));
	}

	public function testAFileThatIsGoneIsNotCopied(): void {
		self::assertNull($this->files(null)->copy('alice', 'bob', 'item', 1));
	}

	public function testAFileThatCanNotBeReadIsAnErrorAndNotTakenForGone(): void {
		// The original is deleted once it was copied: it would be lost.
		$file = $this->createStub(File::class);
		$file->method('getContent')->willThrowException(new \RuntimeException('a file'));
		try {
			$this->files($file)->copy('alice', 'bob', 'item', 1);
			self::fail('The file was copied.');
		} catch (ApiException $e) {
			self::assertSame([507, 'storage_failed'], [$e->getStatus(), $e->getErrorCode()]);
		}
	}

	public function testAFileThatIsLockedIsSaidToBe(): void {
		$file = $this->createStub(File::class);
		$file->method('getContent')->willThrowException(new LockedException('a file'));
		$this->expectException(LockedException::class);
		$this->files($file)->read('alice', 1);
	}
}

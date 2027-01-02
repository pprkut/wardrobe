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
use OCP\Files\GenericFileException;
use OCP\Files\IRootFolder;
use OCP\Files\Node;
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

	public function testAFileThatCanNotBeReplacedIsAnErrorOfTheStorage(): void {
		// What the server throws when the quota is used up.
		$file = $this->createStub(File::class);
		$file->method('putContent')->willThrowException(new GenericFileException('file_put_contents failed'));
		$folder = $this->createStub(Folder::class);
		$folder->method('nodeExists')->willReturn(true);
		$folder->method('get')->willReturnCallback(static fn (string $name): Node => $name === 'photo.png' ? $file : $folder);
		$root = $this->createStub(IRootFolder::class);
		$root->method('getUserFolder')->willReturn($folder);
		$config = $this->createStub(IConfig::class);
		$config->method('getUserValue')->willReturn('Wardrobe');
		try {
			(new PhotoFiles($root, $config, $this->createStub(IAppDataFactory::class)))->write('alice', 'item', 'photo.png', 'data');
			self::fail('The file was written.');
		} catch (ApiException $e) {
			self::assertSame([507, 'storage_failed'], [$e->getStatus(), $e->getErrorCode()]);
		}
	}

	public function testAFileThatIsInUseForAMomentIsDeletedAllTheSame(): void {
		$file = $this->createMock(File::class);
		$tries = 0;
		$file->expects(self::exactly(3))->method('delete')->willReturnCallback(static function () use (&$tries): void {
			if (++$tries < 3) {
				throw new LockedException('a file');
			}
		});
		$this->files($file)->delete('alice', [1, null, 1]);
	}

	public function testAFileThatStaysInUseIsGivenUp(): void {
		$file = $this->createMock(File::class);
		$file->expects(self::atLeast(2))->method('delete')->willThrowException(new LockedException('a file'));
		$this->files($file)->delete('alice', [1]);
	}
}

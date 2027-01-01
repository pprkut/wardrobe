<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: Copyright 2026  Heinz Wiesinger, Amsterdam, The Netherlands
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Wardrobe\Tests\Unit\Http;

use OCA\Wardrobe\Controller\ApiController;
use OCA\Wardrobe\Http\ApiException;
use OCA\Wardrobe\Http\ApiMiddleware;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http\JSONResponse;
use OCP\AppFramework\Http\Response;
use OCP\IRequest;
use OCP\Lock\LockedException;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;

final class ApiMiddlewareTest extends TestCase {
	private function apiController(): ApiController {
		return new class($this->createStub(IRequest::class)) extends ApiController {
		};
	}

	public function testAnApiExceptionBecomesItsErrorBody(): void {
		$middleware = new ApiMiddleware(new NullLogger());

		$response = $middleware->afterException($this->apiController(), 'get', ApiException::validation(['name' => 'Too long.']));

		self::assertInstanceOf(JSONResponse::class, $response);
		self::assertSame(422, $response->getStatus());
		self::assertSame(
			['code' => 'validation_failed', 'message' => 'The request is not valid.', 'fields' => ['name' => 'Too long.']],
			$response->getData(),
		);
	}

	public function testAnUnexpectedExceptionIsLoggedAndItsMessageWithheld(): void {
		$logged = null;
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects(self::once())->method('error')->willReturnCallback(
			function (string $message, array $context) use (&$logged): void {
				$logged = [$message, $context];
			},
		);
		$middleware = new ApiMiddleware($logger);
		$cause = new \LogicException('the notes of an item', 23);

		$response = $middleware->afterException($this->apiController(), 'get', new \RuntimeException('the name of an item', 0, $cause));

		// The log says what happened and where, not what an item says.
		self::assertIsArray($logged);
		self::assertStringContainsString('RuntimeException (code 0) at ' . __FILE__, $logged[0]);
		self::assertStringContainsString('caused by LogicException (code 23) at ' . __FILE__, $logged[0]);
		self::assertStringContainsString(__FUNCTION__, $logged[1]['trace']);
		self::assertArrayNotHasKey('exception', $logged[1]);
		self::assertStringNotContainsString('of an item', print_r($logged, true));

		self::assertInstanceOf(JSONResponse::class, $response);
		self::assertSame(500, $response->getStatus());
		self::assertSame(['code' => 'internal_error', 'message' => 'An unexpected error happened.'], $response->getData());
	}

	public function testALockedFileIsSaidToBeInUseWithoutItsPath(): void {
		$logged = [];
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects(self::never())->method('error');
		$logger->expects(self::once())->method('warning')->willReturnCallback(
			function (string $message, array $context) use (&$logged): void {
				$logged = [$message, $context];
			},
		);

		$response = (new ApiMiddleware($logger))->afterException($this->apiController(), 'import', new LockedException('files/a-private-name'));

		self::assertInstanceOf(JSONResponse::class, $response);
		self::assertSame(423, $response->getStatus());
		self::assertSame(['code' => 'files_locked', 'message' => 'The files are in use at the moment. Try again.'], $response->getData());
		self::assertStringNotContainsString('private', print_r($logged, true));
	}

	public function testOtherControllersAreLeftAlone(): void {
		$middleware = new ApiMiddleware(new NullLogger());
		$controller = new class('wardrobe', $this->createStub(IRequest::class)) extends Controller {
		};
		$exception = new \RuntimeException('not ours');

		$this->expectExceptionObject($exception);
		$middleware->afterException($controller, 'index', $exception);
	}

	public function testAnErrorOfTheServerGetsACode(): void {
		$middleware = new ApiMiddleware(new NullLogger());
		$fromServer = new JSONResponse(['message' => 'Current user is not logged in'], 401);

		$response = $middleware->afterController($this->apiController(), 'get', $fromServer);

		self::assertInstanceOf(JSONResponse::class, $response);
		self::assertSame(401, $response->getStatus());
		self::assertSame(['code' => 'unauthorised', 'message' => 'Current user is not logged in'], $response->getData());
	}

	public function testAnErrorThatIsNotJsonBecomesJson(): void {
		$middleware = new ApiMiddleware(new NullLogger());
		$fromServer = new Response(403);

		$response = $middleware->afterController($this->apiController(), 'get', $fromServer);

		self::assertInstanceOf(JSONResponse::class, $response);
		self::assertSame(['code' => 'forbidden', 'message' => 'The request failed.'], $response->getData());
	}

	public function testASuccessIsNotTouched(): void {
		$middleware = new ApiMiddleware(new NullLogger());
		$ok = new JSONResponse(['api_version' => '1.0.0']);

		self::assertSame($ok, $middleware->afterController($this->apiController(), 'get', $ok));
	}
}

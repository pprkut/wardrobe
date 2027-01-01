<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: Copyright 2026  Heinz Wiesinger, Amsterdam, The Netherlands
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Wardrobe\Http;

use OCA\Wardrobe\Controller\ApiController;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\JSONResponse;
use OCP\AppFramework\Http\Response;
use OCP\AppFramework\Middleware;
use OCP\Lock\LockedException;
use Psr\Log\LoggerInterface;

/**
 * Gives every error of the API the shape the contract promises: JSON with
 * a stable code and a message.
 *
 * @phpstan-type AnyResponse Response<Http::STATUS_*, array<string, mixed>>
 */
class ApiMiddleware extends Middleware {
	private const CODES = [
		Http::STATUS_BAD_REQUEST => 'bad_request',
		Http::STATUS_UNAUTHORIZED => 'unauthorised',
		Http::STATUS_FORBIDDEN => 'forbidden',
		Http::STATUS_NOT_FOUND => 'not_found',
		Http::STATUS_METHOD_NOT_ALLOWED => 'method_not_allowed',
		Http::STATUS_PRECONDITION_FAILED => 'precondition_failed',
		Http::STATUS_TOO_MANY_REQUESTS => 'too_many_requests',
	];

	public function __construct(
		private readonly LoggerInterface $logger,
	) {
	}

	/** @return AnyResponse */
	#[\Override]
	public function afterException(Controller $controller, string $methodName, \Exception $exception): Response {
		if (!$controller instanceof ApiController) {
			throw $exception;
		}
		if ($exception instanceof ApiException) {
			return ApiResponse::json($exception->toBody(), $exception->getStatus());
		}
		if ($exception instanceof LockedException) {
			// Someone else is at the same files, and is done soon. Its
			// message has the path of the file.
			$this->logger->warning('Wardrobe: files were locked in ' . $methodName . ': ' . self::describe($exception), ['app' => 'wardrobe']);
			return ApiResponse::json(
				['code' => 'files_locked', 'message' => 'The files are in use at the moment. Try again.'],
				Http::STATUS_LOCKED,
			);
		}
		// The exception's own message may quote data (a database error quotes
		// the values), and so may the arguments in its trace. Neither goes to
		// the log, so the exception itself is not handed to the logger.
		$this->logger->error('Wardrobe: unexpected error in ' . $methodName . ': ' . self::describe($exception), [
			'app' => 'wardrobe',
			'trace' => self::trace($exception),
		]);
		return ApiResponse::json(
			['code' => 'internal_error', 'message' => 'An unexpected error happened.'],
			Http::STATUS_INTERNAL_SERVER_ERROR,
		);
	}

	/** The kind and the place of an exception and of those that caused it. */
	private static function describe(\Throwable $exception): string {
		$parts = [];
		for ($e = $exception; $e !== null; $e = $e->getPrevious()) {
			$parts[] = get_class($e) . ' (code ' . $e->getCode() . ') at ' . $e->getFile() . ':' . $e->getLine();
		}
		return implode(', caused by ', $parts);
	}

	/** The calls that led to an exception, without their arguments. */
	private static function trace(\Throwable $exception): string {
		$calls = [];
		foreach ($exception->getTrace() as $frame) {
			$calls[] = ($frame['class'] ?? '') . ($frame['type'] ?? '') . $frame['function']
				. ' at ' . ($frame['file'] ?? '?') . ':' . ($frame['line'] ?? '?');
		}
		return implode("\n", $calls);
	}

	/**
	 * @param AnyResponse $response
	 * @return AnyResponse
	 */
	#[\Override]
	public function afterController(Controller $controller, string $methodName, Response $response): Response {
		if (!$controller instanceof ApiController || $response->getStatus() < 400) {
			return $response;
		}
		// Errors made by the server's own middleware (not logged in, CSRF
		// check failed) come without a code.
		if ($response instanceof JSONResponse) {
			$data = $response->getData();
			if (is_array($data) && isset($data['code'], $data['message'])) {
				return $response;
			}
			$message = is_array($data) && is_string($data['message'] ?? null) ? $data['message'] : 'The request failed.';
		} else {
			$message = 'The request failed.';
		}
		$status = $response->getStatus();
		return ApiResponse::json(['code' => self::CODES[$status] ?? 'error', 'message' => $message], $status);
	}
}

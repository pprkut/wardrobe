<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: Copyright 2026  Heinz Wiesinger, Amsterdam, The Netherlands
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Wardrobe\Tests\Contract;

use OCA\Wardrobe\Tests\Support\Contract;
use PHPUnit\Framework\TestCase;

/**
 * api/openapi.yaml itself: what must hold without a server.
 */
final class ContractTest extends TestCase {
	public function testOperationIdsAreUnique(): void {
		$seen = [];
		foreach (Contract::get()->operations() as [$method, $path, $operation]) {
			self::assertArrayHasKey('operationId', $operation, "$method $path has no operationId");
			$id = $operation['operationId'];
			self::assertIsString($id);
			self::assertArrayNotHasKey($id, $seen, "operationId $id is used twice");
			$seen[$id] = true;
		}
		self::assertNotEmpty($seen);
	}

	public function testEveryReferenceResolves(): void {
		$contract = Contract::get();
		$count = 0;
		$walk = function (mixed $node) use (&$walk, $contract, &$count): void {
			if (!is_array($node)) {
				return;
			}
			foreach ($node as $key => $value) {
				if ($key === '$ref') {
					self::assertIsString($value);
					self::assertStringStartsWith('#/', $value, 'Only references within the file are used');
					$contract->resolve(explode('/', substr($value, 2)));
					$count++;
				} elseif ($key !== 'example' && $key !== 'examples') {
					$walk($value);
				}
			}
		};
		$walk($contract->document());
		self::assertGreaterThan(0, $count);
	}

	public function testEveryOperationAnswersUnauthorised(): void {
		foreach (Contract::get()->operations() as [$method, $path, $operation]) {
			self::assertArrayHasKey('401', $operation['responses'], "$method $path doesn't say what an unauthenticated client gets");
		}
	}

	public function testExamplesFitTheirSchemas(): void {
		$contract = Contract::get();
		$count = 0;
		foreach ($contract->operations() as [$method, $path, $operation]) {
			$bodies = [];
			if (isset($operation['requestBody']['content'])) {
				$bodies['requestBody'] = [['paths', $path, $method, 'requestBody'], $operation['requestBody']['content']];
			}
			foreach ($operation['responses'] as $status => $response) {
				$pointer = ['paths', $path, $method, 'responses', (string)$status];
				if (isset($response['$ref'])) {
					$pointer = explode('/', substr($response['$ref'], 2));
					$response = $contract->resolve($pointer);
				}
				if (isset($response['content'])) {
					$bodies["response $status"] = [$pointer, $response['content']];
				}
			}
			foreach ($bodies as $what => [$pointer, $content]) {
				foreach ($content as $type => $media) {
					$examples = [];
					if (array_key_exists('example', $media)) {
						$examples['example'] = $media['example'];
					}
					foreach ($media['examples'] ?? [] as $name => $example) {
						$examples[(string)$name] = $example['value'];
					}
					foreach ($examples as $name => $example) {
						$error = $contract->validate(
							Contract::exampleToObjects($example),
							[...$pointer, 'content', (string)$type, 'schema'],
						);
						self::assertNull($error, "$method $path, $what, $name: $error");
						$count++;
					}
				}
			}
		}
		self::assertGreaterThan(0, $count);
	}

	public function testTheCheckRefusesWhatTheContractDoesNotDescribe(): void {
		$contract = Contract::get();
		$good = (object)[
			'api_version' => '1.0.0',
			'app_version' => '0.1.0',
			'prettifier' => (object)['available' => false],
			'grant_scopes' => ['wardrobe'],
		];
		self::assertNull($contract->checkResponse('GET', '/capabilities', 200, 'application/json', $good, true));

		$extra = clone $good;
		$extra->surprise = true;
		self::assertNotNull($contract->checkResponse('GET', '/capabilities', 200, 'application/json', $extra, true));

		$missing = clone $good;
		unset($missing->api_version);
		self::assertNotNull($contract->checkResponse('GET', '/capabilities', 200, 'application/json', $missing, true));

		self::assertNotNull($contract->checkResponse('GET', '/capabilities', 418, 'application/json', $good, true));
		self::assertNotNull($contract->checkResponse('GET', '/no-such-path', 200, 'application/json', $good, true));
		self::assertNotNull($contract->checkResponse('GET', '/capabilities', 200, 'text/html', '<html>', true));
	}
}

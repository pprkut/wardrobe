<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: Copyright 2026  Heinz Wiesinger, Amsterdam, The Netherlands
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Wardrobe\Tests\Unit\Prettifier;

use OCA\Wardrobe\Prettifier\GeminiProvider;
use OCA\Wardrobe\Prettifier\ProviderException;
use OCP\Http\Client\IClient;
use OCP\Http\Client\IClientService;
use OCP\Http\Client\IResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * The real provider, with a client that answers what a test says: what
 * is sent, and how each answer is understood. Nothing here reaches
 * Google, and the key is invented.
 */
final class GeminiProviderTest extends TestCase {
	private const KEY = 'invented-key-0123456789';

	/** @var list<array{string, array<string, mixed>}> the requests that were made */
	private array $requests = [];

	/**
	 * A provider whose client answers with a status and a body, or
	 * throws what the real client throws for a status that says no.
	 */
	private function provider(int $status, string $body, bool $thrown = false): GeminiProvider {
		$response = $this->createStub(IResponse::class);
		$response->method('getStatusCode')->willReturn($status);
		$response->method('getBody')->willReturn($body);
		$client = $this->createStub(IClient::class);
		$client->method('post')->willReturnCallback(function (string $uri, array $options) use ($response, $thrown, $body): IResponse {
			$this->requests[] = [$uri, $options];
			if ($thrown) {
				// As a library does: with the request in the message.
				throw new \RuntimeException('Client error for ' . $uri . ' with ' . json_encode($options) . ': ' . $body);
			}
			return $response;
		});
		$client->method('getResponseFromThrowable')->willReturn($response);
		$clients = $this->createStub(IClientService::class);
		$clients->method('newClient')->willReturn($client);
		return new GeminiProvider($clients);
	}

	/**
	 * @param array<string, mixed> $answer
	 */
	private static function json(array $answer): string {
		return json_encode($answer, JSON_THROW_ON_ERROR);
	}

	public function testItSendsTheCutOutAndTheInstructionAndNothingElse(): void {
		$image = "\x89PNG pretend";
		$provider = $this->provider(200, self::json(['candidates' => [[
			'content' => ['parts' => [['text' => 'Here it is.'], ['inlineData' => ['mimeType' => 'image/png', 'data' => base64_encode($image)]]]],
			'finishReason' => 'STOP',
		]]]));

		self::assertSame($image, $provider->prettify(self::KEY, 'some-model-2', 'the cut-out', 'Make it pretty.'));

		self::assertCount(1, $this->requests);
		[$uri, $options] = $this->requests[0];
		self::assertSame('https://generativelanguage.googleapis.com/v1beta/models/some-model-2:generateContent', $uri);
		// The key is in a header, not in the address.
		self::assertStringNotContainsString(self::KEY, $uri);
		self::assertSame(self::KEY, $options['headers']['x-goog-api-key']);
		self::assertSame([
			'contents' => [[
				'role' => 'user',
				'parts' => [
					['inlineData' => ['mimeType' => 'image/png', 'data' => base64_encode('the cut-out')]],
					['text' => 'Make it pretty.'],
				],
			]],
			'generationConfig' => ['responseModalities' => ['IMAGE']],
		], json_decode($options['body'], true));
		self::assertStringNotContainsString(self::KEY, $options['body']);
		self::assertSame(['headers', 'body', 'timeout'], array_keys($options));
	}

	/**
	 * @return iterable<string, array{int, string, string}>
	 */
	public static function answers(): iterable {
		yield 'a key that is not accepted' => [403, '{"error":{"status":"PERMISSION_DENIED"}}', ProviderException::REJECTED_KEY];
		yield 'no key' => [401, '{}', ProviderException::REJECTED_KEY];
		yield 'the quota' => [429, '{"error":{"status":"RESOURCE_EXHAUSTED"}}', ProviderException::BUSY];
		yield 'a request it does not understand' => [400, '{"error":{"status":"INVALID_ARGUMENT"}}', ProviderException::FAILED];
		yield 'a model it does not have' => [404, '{}', ProviderException::FAILED];
		yield 'its own trouble' => [503, 'Service Unavailable', ProviderException::FAILED];
		yield 'not JSON' => [200, '<html>', ProviderException::FAILED];
		yield 'nothing' => [200, '{}', ProviderException::FAILED];
		yield 'a blocked prompt' => [200, self::json(['promptFeedback' => ['blockReason' => 'SAFETY']]), ProviderException::REFUSED];
		yield 'an image it will not make' => [200, self::json(['candidates' => [['finishReason' => 'IMAGE_SAFETY']]]), ProviderException::REFUSED];
		yield 'words instead of an image' => [200, self::json(['candidates' => [['content' => ['parts' => [['text' => 'I can not.']]], 'finishReason' => 'NO_IMAGE']]]), ProviderException::REFUSED];
		yield 'cut short' => [200, self::json(['candidates' => [['content' => ['parts' => []], 'finishReason' => 'MAX_TOKENS']]]), ProviderException::FAILED];
		yield 'an image that is none' => [200, self::json(['candidates' => [['content' => ['parts' => [['inlineData' => ['data' => '***']]]], 'finishReason' => 'STOP']]]), ProviderException::FAILED];
	}

	#[DataProvider('answers')]
	public function testEveryAnswerWithoutAnImageHasItsKind(int $status, string $body, string $kind): void {
		foreach ([false, true] as $thrown) {
			if ($thrown && $status < 400) {
				continue;
			}
			try {
				$this->provider($status, $body, $thrown)->prettify(self::KEY, 'some-model-2', 'the cut-out', 'A hint nobody else should read.');
				self::fail('No exception.');
			} catch (ProviderException $e) {
				self::assertSame($kind, $e->kind);
				// What is thrown on is what may be logged.
				self::assertStringNotContainsString(self::KEY, $e->getMessage());
				self::assertStringNotContainsString('hint', $e->getMessage());
				self::assertStringNotContainsString(base64_encode('the cut-out'), $e->getMessage());
				self::assertNull($e->getPrevious());
			}
		}
	}

	public function testNoAnswerAtAllIsAFailure(): void {
		$client = $this->createStub(IClient::class);
		$client->method('post')->willThrowException(new \RuntimeException('Could not resolve host, key ' . self::KEY));
		$client->method('getResponseFromThrowable')->willReturnCallback(static fn (\Throwable $e) => throw $e);
		$clients = $this->createStub(IClientService::class);
		$clients->method('newClient')->willReturn($client);

		try {
			(new GeminiProvider($clients))->prettify(self::KEY, 'some-model-2', 'the cut-out', 'Make it pretty.');
			self::fail('No exception.');
		} catch (ProviderException $e) {
			self::assertSame(ProviderException::FAILED, $e->kind);
			self::assertStringNotContainsString(self::KEY, $e->getMessage());
			self::assertNull($e->getPrevious());
		}
	}

	public function testANameThatIsNoModelAsksNobody(): void {
		$provider = $this->provider(200, '{}');
		foreach (['', '../other', 'a b', 'model?key=1', 'a/b'] as $model) {
			try {
				$provider->prettify(self::KEY, $model, 'the cut-out', 'Make it pretty.');
				self::fail('No exception.');
			} catch (ProviderException $e) {
				self::assertSame(ProviderException::FAILED, $e->kind);
			}
		}
		self::assertSame([], $this->requests);
	}
}

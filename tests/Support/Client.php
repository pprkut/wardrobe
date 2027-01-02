<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: Copyright 2026  Heinz Wiesinger, Amsterdam, The Netherlands
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Wardrobe\Tests\Support;

use PHPUnit\Framework\Assert;

/**
 * An HTTP client for the API of the server under test, as one user. Every
 * response is checked against api/openapi.yaml, and so is the body of
 * every request the server accepted.
 */
final class Client {
	public const API = '/index.php/apps/wardrobe/api/v1';

	/**
	 * @param ?string $user null for a client without credentials
	 */
	public function __construct(
		private readonly string $baseUrl,
		private readonly ?string $user = null,
		private readonly ?string $appPassword = null,
	) {
	}

	public function user(): ?string {
		return $this->user;
	}

	/**
	 * A request each time it is called: the same call can answer
	 * differently.
	 *
	 * @param array<string, mixed> $query
	 * @param array<string, string> $headers
	 * @phpstan-impure
	 */
	public function get(string $path, array $query = [], array $headers = []): Response {
		return $this->request('GET', $path, $query, null, $headers);
	}

	/**
	 * @param array<string, mixed>|\stdClass $body
	 * @param array<string, string> $headers
	 */
	public function put(string $path, array|\stdClass $body = [], array $headers = []): Response {
		return $this->request('PUT', $path, [], $body, $headers);
	}

	/**
	 * @param array<string, mixed>|\stdClass|null $body null for a request without a body
	 * @param array<string, string> $headers
	 */
	public function post(string $path, array|\stdClass|null $body = [], array $headers = []): Response {
		return $this->request('POST', $path, [], $body, $headers);
	}

	/**
	 * @param array<string, mixed>|\stdClass $body
	 * @param array<string, string> $headers
	 */
	public function patch(string $path, array|\stdClass $body = [], array $headers = []): Response {
		return $this->request('PATCH', $path, [], $body, $headers);
	}

	/** @param array<string, string> $headers */
	public function delete(string $path, array $headers = []): Response {
		return $this->request('DELETE', $path, [], null, $headers);
	}

	/**
	 * A page of the app as a browser asks for it. Not part of the contract.
	 */
	public function page(string $path): Response {
		$curl = curl_init($this->baseUrl . '/index.php/apps/wardrobe' . $path);
		Assert::assertNotFalse($curl);
		curl_setopt_array($curl, [
			CURLOPT_RETURNTRANSFER => true,
			CURLOPT_HTTPHEADER => ['Accept: text/html'],
			CURLOPT_PROXY => '',
			CURLOPT_TIMEOUT => 60,
		]);
		if ($this->user !== null) {
			curl_setopt($curl, CURLOPT_USERPWD, $this->user . ':' . $this->appPassword);
		}
		$raw = curl_exec($curl);
		Assert::assertIsString($raw);
		return new Response(curl_getinfo($curl, CURLINFO_RESPONSE_CODE), [], $raw);
	}

	/**
	 * A request to the user's files as a WebDAV client makes it: what a
	 * user does to the files outside the app. Not part of the contract.
	 *
	 * @param non-empty-string $method
	 * @param array<string, string> $headers
	 */
	public function dav(string $method, string $path, array $headers = []): Response {
		$root = $this->baseUrl . '/remote.php/dav/files/' . $this->user . '/';
		$curl = curl_init($root . ltrim($path, '/'));
		Assert::assertNotFalse($curl);
		$lines = [];
		foreach ($headers as $name => $value) {
			// A destination is given like a path, and sent as an address.
			$lines[] = $name . ': ' . ($name === 'Destination' ? $root . ltrim($value, '/') : $value);
		}
		curl_setopt_array($curl, [
			CURLOPT_RETURNTRANSFER => true,
			CURLOPT_HTTPHEADER => $lines,
			CURLOPT_CUSTOMREQUEST => $method,
			CURLOPT_PROXY => '',
			CURLOPT_TIMEOUT => 60,
			CURLOPT_USERPWD => $this->user . ':' . $this->appPassword,
		]);
		$raw = curl_exec($curl);
		Assert::assertIsString($raw);
		return new Response(curl_getinfo($curl, CURLINFO_RESPONSE_CODE), [], $raw);
	}

	/**
	 * A request with a body that isn't JSON, for uploads.
	 *
	 * @param array<string, string> $headers
	 */
	public function upload(string $method, string $path, string $content, string $contentType, array $headers = []): Response {
		return $this->send($method, $path, [], $content, ['Content-Type' => $contentType] + $headers, false);
	}

	/**
	 * @param array<string, mixed> $query
	 * @param array<string, mixed>|\stdClass|null $body
	 * @param array<string, string> $headers
	 */
	public function request(string $method, string $path, array $query = [], array|\stdClass|null $body = null, array $headers = []): Response {
		$content = null;
		if (is_array($body)) {
			// PHP reads an empty JSON object as an empty array; an entity
			// that is sent back as it was read gets its objects back.
			foreach (['attributes', 'orphaned'] as $member) {
				if (($body[$member] ?? null) === []) {
					$body[$member] = new \stdClass();
				}
			}
		}
		if ($body !== null) {
			$content = json_encode($body === [] ? new \stdClass() : $body, JSON_THROW_ON_ERROR);
			$headers = ['Content-Type' => 'application/json'] + $headers;
		}
		return $this->send($method, $path, $query, $content, $headers, $body !== null);
	}

	/**
	 * Sends several requests at the same time, to see what they do to each
	 * other.
	 *
	 * @param list<array{non-empty-string, string, string, string}> $requests method, path, body and its type
	 * @param list<int> $after how many milliseconds later than the first ones each is sent
	 * @return list<int> the status of each answer
	 */
	public function together(array $requests, array $after = []): array {
		$all = curl_multi_init();
		$handles = [];
		foreach ($requests as [$method, $path, $content, $type]) {
			$curl = curl_init($this->baseUrl . self::API . $path);
			Assert::assertNotFalse($curl);
			curl_setopt_array($curl, [
				CURLOPT_RETURNTRANSFER => true,
				CURLOPT_HTTPHEADER => ['OCS-APIRequest: true', 'Content-Type: ' . $type],
				CURLOPT_TIMEOUT => 60,
				CURLOPT_PROXY => '',
				CURLOPT_CUSTOMREQUEST => $method,
				CURLOPT_USERPWD => $this->user . ':' . $this->appPassword,
				CURLOPT_POSTFIELDS => $content,
			]);
			$handles[] = $curl;
		}
		$start = hrtime(true);
		$waiting = $handles;
		do {
			foreach ($waiting as $at => $curl) {
				if (hrtime(true) - $start >= ($after[$at] ?? 0) * 1_000_000) {
					curl_multi_add_handle($all, $curl);
					unset($waiting[$at]);
				}
			}
			curl_multi_exec($all, $running);
			curl_multi_select($all, $waiting === [] ? 0.1 : 0.001);
		} while ($running > 0 || $waiting !== []);
		return array_map(static fn (\CurlHandle $curl): int => curl_getinfo($curl, CURLINFO_RESPONSE_CODE), $handles);
	}

	/**
	 * @param array<string, mixed> $query
	 * @param array<string, string> $headers
	 */
	private function send(string $method, string $path, array $query, ?string $content, array $headers, bool $jsonBody): Response {
		$url = $this->baseUrl . self::API . $path;
		if ($query !== []) {
			$url .= '?' . http_build_query($query);
		}
		// What a client other than the web UI sends instead of the
		// session's request token.
		$headers += ['OCS-APIRequest' => 'true', 'Accept' => 'application/json'];
		$lines = [];
		foreach ($headers as $name => $value) {
			// An empty value leaves the header out.
			$lines[] = $value === '' ? $name . ':' : $name . ': ' . $value;
		}

		$curl = curl_init($url);
		Assert::assertNotFalse($curl);
		$responseHeaders = [];
		curl_setopt_array($curl, [
			CURLOPT_RETURNTRANSFER => true,
			CURLOPT_HTTPHEADER => $lines,
			CURLOPT_TIMEOUT => 60,
			CURLOPT_PROXY => '',
			CURLOPT_HEADERFUNCTION => static function ($curl, string $line) use (&$responseHeaders): int {
				$parts = explode(':', $line, 2);
				if (count($parts) === 2) {
					$responseHeaders[strtolower(trim($parts[0]))] = trim($parts[1]);
				}
				return strlen($line);
			},
		]);
		if ($method !== '') {
			curl_setopt($curl, CURLOPT_CUSTOMREQUEST, $method);
		}
		if ($method === 'HEAD') {
			curl_setopt($curl, CURLOPT_NOBODY, true);
		}
		if ($this->user !== null) {
			curl_setopt($curl, CURLOPT_USERPWD, $this->user . ':' . $this->appPassword);
		}
		if ($content !== null) {
			curl_setopt($curl, CURLOPT_POSTFIELDS, $content);
		}
		$raw = curl_exec($curl);
		Assert::assertIsString($raw, "$method $url: " . curl_error($curl));
		$status = curl_getinfo($curl, CURLINFO_RESPONSE_CODE);
		$response = new Response($status, $responseHeaders, $raw);

		$contract = Contract::get();
		$decoded = null;
		if ($response->isJson() && $raw !== '') {
			$decoded = $response->decoded();
		}
		$error = $contract->checkResponse($method, explode('?', $path)[0], $status, $response->contentType(), $decoded, $raw !== '');
		Assert::assertNull($error, "The response doesn't fit the contract.\n$error\n" . substr($raw, 0, 2000));
		if ($jsonBody && $status >= 200 && $status < 300 && $content !== null) {
			$error = $contract->checkRequest($method, explode('?', $path)[0], json_decode($content, false, 512, JSON_THROW_ON_ERROR));
			Assert::assertNull($error, "The server accepted a request that doesn't fit the contract.\n$error\n" . substr($content, 0, 2000));
		}
		return $response;
	}
}

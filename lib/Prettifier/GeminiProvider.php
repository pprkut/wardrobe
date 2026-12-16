<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: Copyright 2026  Heinz Wiesinger, Amsterdam, The Netherlands
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Wardrobe\Prettifier;

use OCP\Http\Client\IClientService;

/**
 * Google's Gemini API, method `models.generateContent`.
 *
 * Written from the API's own description of itself, read on 2026-12-15:
 * https://generativelanguage.googleapis.com/$discovery/rest?version=v1beta
 * (revision 20261214). From there: the path, a request of `contents`
 * with `parts` that are `text` or `inlineData` (`mimeType`, `data` in
 * base64), `generationConfig.responseModalities`, and an answer of
 * `candidates[].content.parts[].inlineData`, `candidates[].finishReason`
 * and `promptFeedback.blockReason`. The key goes into the header
 * `x-goog-api-key`, as Google's own client libraries send it
 * (googleapis/python-genai, `_api_client.py`), not into the address,
 * where a log could keep it.
 *
 * Not tried with a real key: see "Needs the maintainer" in
 * docs/progress.md.
 */
class GeminiProvider implements Provider {
	public const ID = 'gemini';
	private const BASE = 'https://generativelanguage.googleapis.com/v1beta/models/';
	/** Longer than an image takes; shorter than a request may live. */
	private const TIMEOUT = 110;
	/** Why a prompt or an image is turned down, as opposed to something going wrong. */
	private const REFUSALS = ['SAFETY', 'RECITATION', 'BLOCKLIST', 'PROHIBITED_CONTENT', 'SPII', 'IMAGE_SAFETY', 'IMAGE_PROHIBITED_CONTENT', 'IMAGE_RECITATION', 'NO_IMAGE', 'IMAGE_OTHER', 'OTHER', 'LANGUAGE'];

	public function __construct(
		private readonly IClientService $clients,
	) {
	}

	#[\Override]
	public function id(): string {
		return self::ID;
	}

	#[\Override]
	public function name(): string {
		return 'Google Gemini API';
	}

	/**
	 * The image model that Google's examples name as the current one
	 * (google-gemini/cookbook, read on 2026-12-15).
	 */
	#[\Override]
	public function defaultModel(): string {
		return 'gemini-nano-banana-3';
	}

	#[\Override]
	public function needsKey(): bool {
		return true;
	}

	#[\Override]
	public function prettify(string $key, string $model, string $cutout, string $instruction): string {
		if (preg_match('/^[A-Za-z0-9][A-Za-z0-9._-]{0,99}$/', $model) !== 1) {
			throw new ProviderException(ProviderException::FAILED, 'the name of the model is not one');
		}
		$body = [
			'contents' => [[
				'role' => 'user',
				'parts' => [
					['inlineData' => ['mimeType' => 'image/png', 'data' => base64_encode($cutout)]],
					['text' => $instruction],
				],
			]],
			'generationConfig' => ['responseModalities' => ['IMAGE']],
		];
		$client = $this->clients->newClient();
		try {
			$response = $client->post(self::BASE . $model . ':generateContent', [
				'headers' => ['x-goog-api-key' => $key, 'Content-Type' => 'application/json'],
				'body' => json_encode($body, JSON_THROW_ON_ERROR),
				'timeout' => self::TIMEOUT,
			]);
		} catch (\Throwable $e) {
			// An answer that says no comes as an exception. Its status
			// is read; its message, which may quote the request, is not.
			try {
				$response = $client->getResponseFromThrowable($e);
			} catch (\Throwable) {
				throw new ProviderException(ProviderException::FAILED, 'no answer (' . $e::class . ')');
			}
		}
		$status = $response->getStatusCode();
		$content = $response->getBody();
		if ($status === 401 || $status === 403) {
			throw new ProviderException(ProviderException::REJECTED_KEY, 'status ' . $status);
		}
		if ($status === 429) {
			throw new ProviderException(ProviderException::BUSY, 'status 429');
		}
		if ($status < 200 || $status >= 300) {
			throw new ProviderException(ProviderException::FAILED, 'status ' . $status);
		}
		$answer = is_string($content) ? json_decode($content, true) : null;
		if (!is_array($answer)) {
			throw new ProviderException(ProviderException::FAILED, 'the answer is not JSON');
		}
		$blocked = $answer['promptFeedback']['blockReason'] ?? null;
		if (is_string($blocked) && $blocked !== 'BLOCK_REASON_UNSPECIFIED') {
			throw new ProviderException(ProviderException::REFUSED, 'blocked');
		}
		$reason = null;
		foreach (is_array($answer['candidates'] ?? null) ? $answer['candidates'] : [] as $candidate) {
			$reason ??= is_string($candidate['finishReason'] ?? null) ? $candidate['finishReason'] : null;
			$parts = $candidate['content']['parts'] ?? null;
			foreach (is_array($parts) ? $parts : [] as $part) {
				$data = $part['inlineData']['data'] ?? null;
				$decoded = is_string($data) ? base64_decode($data, true) : false;
				if (is_string($decoded) && $decoded !== '') {
					return $decoded;
				}
			}
		}
		if ($reason !== null && in_array($reason, self::REFUSALS, true)) {
			throw new ProviderException(ProviderException::REFUSED, 'finished without an image');
		}
		throw new ProviderException(ProviderException::FAILED, 'the answer has no image');
	}
}

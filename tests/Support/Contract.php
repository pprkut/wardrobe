<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: Copyright 2026  Heinz Wiesinger, Amsterdam, The Netherlands
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Wardrobe\Tests\Support;

use Opis\JsonSchema\Errors\ErrorFormatter;
use Opis\JsonSchema\Validator;
use Symfony\Component\Yaml\Yaml;

/**
 * The contract check: validates requests and responses against
 * api/openapi.yaml. Every API test goes through it (tests/Support/Client).
 *
 * The check is stricter than the contract. Clients must ignore fields they
 * don't know, but the server must not send a field the contract doesn't
 * describe, so an object schema with properties is closed here.
 */
final class Contract {
	private const BASE = 'https://wardrobe.invalid/openapi.json';
	private const METHODS = ['get', 'put', 'post', 'patch', 'delete', 'head', 'options'];

	private static ?self $instance = null;

	private readonly Validator $validator;
	/** @var array<string, mixed> */
	private readonly array $document;

	public function __construct(?string $file = null) {
		$file ??= dirname(__DIR__, 2) . '/api/openapi.yaml';
		/** @var array<string, mixed> $document */
		$document = Yaml::parseFile($file);
		$this->document = $document;
		$this->validator = new Validator();
		$this->validator->setMaxErrors(5);
		$this->validator->resolver()?->registerRaw(
			self::toObjects(self::close($document)),
			self::BASE,
		);
	}

	public static function get(): self {
		return self::$instance ??= new self();
	}

	/** @return array<string, mixed> */
	public function document(): array {
		return $this->document;
	}

	/**
	 * Every operation of the contract, as [method, path template, operation].
	 *
	 * @return list<array{string, string, array<string, mixed>}>
	 */
	public function operations(): array {
		$operations = [];
		foreach ($this->document['paths'] ?? [] as $template => $item) {
			foreach (self::METHODS as $method) {
				if (isset($item[$method])) {
					$operations[] = [$method, (string)$template, $item[$method]];
				}
			}
		}
		return $operations;
	}

	/**
	 * The path template of the contract that a request's path matches.
	 */
	public function findPath(string $method, string $path): ?string {
		$method = strtolower($method);
		$best = null;
		foreach ($this->document['paths'] ?? [] as $template => $item) {
			if (!isset($item[$method])) {
				continue;
			}
			$pattern = '#^' . implode('[^/]+', array_map(
				static fn (string $part): string => preg_quote($part, '#'),
				preg_split('/\{[^}]+\}/', (string)$template) ?: [],
			)) . '$#';
			if (preg_match($pattern, $path) !== 1) {
				continue;
			}
			// A literal path wins over a template: /items/search over /items/{id}.
			if ($best === null || substr_count((string)$template, '{') < substr_count($best, '{')) {
				$best = (string)$template;
			}
		}
		return $best;
	}

	/**
	 * What is wrong with a response, or null if it fits the contract.
	 *
	 * @param string $path the path below the API's root, without the query
	 * @param mixed $body the decoded JSON, objects as stdClass; ignored unless JSON
	 */
	public function checkResponse(string $method, string $path, int $status, string $contentType, mixed $body, bool $hasBody): ?string {
		$method = strtolower($method);
		$template = $this->findPath($method, $path);
		if ($template === null) {
			return "$method $path is not in the contract";
		}
		$responses = $this->document['paths'][$template][$method]['responses'] ?? [];
		$key = isset($responses[(string)$status]) ? (string)$status : (isset($responses['default']) ? 'default' : null);
		if ($key === null) {
			return "$method $template: status $status is not in the contract";
		}
		$pointer = ['paths', $template, $method, 'responses', $key];
		$response = $responses[$key];
		if (isset($response['$ref'])) {
			$pointer = explode('/', substr((string)$response['$ref'], 2));
			$response = $this->resolve($pointer);
		}
		$content = $response['content'] ?? [];
		if ($content === []) {
			return $hasBody ? "$method $template $status: the contract has no body here, the response has one" : null;
		}
		$type = strtolower(trim(explode(';', $contentType)[0]));
		$media = $content[$type] ?? null;
		if ($media === null) {
			foreach ($content as $range => $candidate) {
				if (str_ends_with((string)$range, '/*') && str_starts_with($type, substr((string)$range, 0, -1))) {
					$media = $candidate;
					$type = (string)$range;
				}
			}
		}
		if ($media === null) {
			return "$method $template $status: content type '$type' is not in the contract";
		}
		if (!isset($media['schema']) || !str_contains($type, 'json')) {
			return null;
		}
		$error = $this->validate($body, [...$pointer, 'content', $type, 'schema']);
		return $error === null ? null : "$method $template $status: $error";
	}

	/**
	 * What is wrong with a request's JSON body, or null if it fits.
	 */
	public function checkRequest(string $method, string $path, mixed $body): ?string {
		$method = strtolower($method);
		$template = $this->findPath($method, $path);
		if ($template === null) {
			return "$method $path is not in the contract";
		}
		$pointer = ['paths', $template, $method, 'requestBody'];
		$request = $this->document['paths'][$template][$method]['requestBody'] ?? null;
		if ($request === null) {
			return "$method $template: the contract has no request body";
		}
		if (isset($request['$ref'])) {
			$pointer = explode('/', substr((string)$request['$ref'], 2));
			$request = $this->resolve($pointer);
		}
		if (!isset($request['content']['application/json']['schema'])) {
			return "$method $template: the contract has no JSON request body";
		}
		$error = $this->validate($body, [...$pointer, 'content', 'application/json', 'schema']);
		return $error === null ? null : "$method $template request: $error";
	}

	/**
	 * Validates data against the schema at a place in the document.
	 *
	 * @param list<string> $pointer the members that lead to the schema
	 */
	public function validate(mixed $data, array $pointer): ?string {
		$fragment = implode('/', array_map(
			static fn (string $part): string => rawurlencode(str_replace(['~', '/'], ['~0', '~1'], $part)),
			$pointer,
		));
		$result = $this->validator->validate($data, self::BASE . '#/' . $fragment);
		$error = $result->error();
		if ($error === null) {
			return null;
		}
		$lines = [];
		foreach ((new ErrorFormatter())->format($error, true) as $where => $messages) {
			$lines[] = $where . ': ' . implode('; ', (array)$messages);
		}
		return implode("\n", $lines);
	}

	/**
	 * @param list<string> $pointer
	 * @return array<string, mixed>
	 */
	public function resolve(array $pointer): array {
		$node = $this->document;
		foreach ($pointer as $part) {
			$part = str_replace(['~1', '~0'], ['/', '~'], $part);
			if (!is_array($node) || !array_key_exists($part, $node)) {
				throw new \RuntimeException('The contract has no ' . implode('/', $pointer));
			}
			$node = $node[$part];
		}
		/** @var array<string, mixed> $node */
		return $node;
	}

	/**
	 * Closes every object schema that names its properties and doesn't say
	 * what else it allows.
	 */
	private static function close(mixed $node): mixed {
		if (!is_array($node)) {
			return $node;
		}
		foreach ($node as $key => $value) {
			// Examples are data, not schemas.
			if ($key !== 'example' && $key !== 'examples') {
				$node[$key] = self::close($value);
			}
		}
		if (isset($node['properties']) && is_array($node['properties'])
			&& ($node['type'] ?? null) === 'object'
			&& !array_key_exists('additionalProperties', $node)) {
			$node['additionalProperties'] = false;
		}
		return $node;
	}

	/**
	 * Arrays from the YAML parser to what a JSON decoder would give: an
	 * empty map can't be told from an empty list there, so the keys that
	 * hold maps are named.
	 */
	private static function toObjects(mixed $node, string $key = ''): mixed {
		if (!is_array($node)) {
			return $node;
		}
		$isMap = $node === []
			? in_array($key, ['properties', 'schema', 'items', 'additionalProperties', 'example', 'paths', 'components'], true)
			: !array_is_list($node);
		$inExample = $key === 'example';
		$converted = [];
		foreach ($node as $childKey => $value) {
			$converted[$childKey] = $inExample ? self::exampleToObjects($value) : self::toObjects($value, (string)$childKey);
		}
		return $isMap ? (object)$converted : $converted;
	}

	/**
	 * An example of the contract as decoded JSON. An empty YAML collection
	 * is read as a list ({} can't be told from [] after parsing).
	 */
	public static function exampleToObjects(mixed $node): mixed {
		if (!is_array($node)) {
			return $node;
		}
		$converted = array_map(self::exampleToObjects(...), $node);
		return $node !== [] && !array_is_list($node) ? (object)$converted : $converted;
	}
}

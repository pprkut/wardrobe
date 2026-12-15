<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: Copyright 2026  Heinz Wiesinger, Amsterdam, The Netherlands
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

/**
 * Checks the licences of what Wardrobe ships against the list in
 * AGENTS.md: Composer's packages without the development tools, and
 * npm's packages without devDependencies (what Vite bundles into js/).
 * The tools of the build and the tests are run, not distributed, and are
 * not checked. Reads the lock files only. Run through `just licences`.
 */

const ACCEPTED = [
	'MIT', 'Apache-2.0', 'BSD-2-Clause', 'BSD-3-Clause', 'ISC', 'Zlib',
	'BSL-1.0', 'Unicode-3.0', 'CC0-1.0', 'MPL-2.0',
	'LGPL-2.1-or-later', 'LGPL-3.0', 'LGPL-3.0-only', 'LGPL-3.0-or-later',
	'GPL-3.0', 'GPL-3.0-only', 'GPL-3.0-or-later',
	'AGPL-3.0', 'AGPL-3.0-only', 'AGPL-3.0-or-later',
];

/**
 * Exceptions, decided one package at a time: name => [licence, reason].
 * An exception that no longer applies is an error, so the list stays true.
 */
const BLUE_OAK = 'The Blue Oak Model License 1.0.0 is permissive (OSI-approved, no conditions beyond keeping the notice), and Nextcloud\'s own component library, itself AGPL, ships the package: ';

const EXCEPTIONS = [
	'sax' => ['BlueOak-1.0.0', BLUE_OAK . 'through @nextcloud/sharing and is-svg.'],
	'minimatch' => ['BlueOak-1.0.0', BLUE_OAK . 'through @nextcloud/files and webdav.'],
	'@isaacs/nonrecursive-glob-match' => ['BlueOak-1.0.0', BLUE_OAK . 'through @nextcloud/files, webdav and minimatch.'],
];

/**
 * Whether an SPDX expression is acceptable: every part of an AND, one
 * part of an OR.
 */
function acceptable(string $expression): bool {
	$expression = trim($expression);
	while (str_starts_with($expression, '(') && str_ends_with($expression, ')')) {
		$expression = trim(substr($expression, 1, -1));
	}
	if (str_contains($expression, '(')) {
		// Nested expressions are decided by hand, as exceptions.
		return false;
	}
	if (str_contains($expression, ' OR ')) {
		foreach (explode(' OR ', $expression) as $part) {
			if (acceptable($part)) {
				return true;
			}
		}
		return false;
	}
	if (str_contains($expression, ' AND ')) {
		foreach (explode(' AND ', $expression) as $part) {
			if (!acceptable($part)) {
				return false;
			}
		}
		return true;
	}
	return in_array($expression, ACCEPTED, true);
}

/**
 * @return array<string, string> package => licence expression
 */
function composerPackages(string $root): array {
	$file = $root . '/composer.lock';
	if (!is_file($file)) {
		return [];
	}
	/** @var array{packages?: list<array{name: string, license?: list<string>}>} $lock */
	$lock = json_decode((string)file_get_contents($file), true, 512, JSON_THROW_ON_ERROR);
	$packages = [];
	foreach ($lock['packages'] ?? [] as $package) {
		// Composer lists alternatives: any of them may be chosen.
		$packages[$package['name']] = implode(' OR ', $package['license'] ?? []);
	}
	return $packages;
}

/**
 * @return array<string, string> package@version => licence expression
 */
function npmPackages(string $root): array {
	$file = $root . '/package-lock.json';
	if (!is_file($file)) {
		return [];
	}
	/** @var array{packages?: array<string, array{version?: string, license?: string, dev?: bool, devOptional?: bool, link?: bool}>} $lock */
	$lock = json_decode((string)file_get_contents($file), true, 512, JSON_THROW_ON_ERROR);
	$packages = [];
	foreach ($lock['packages'] ?? [] as $path => $package) {
		if ($path === '' || ($package['dev'] ?? false) || ($package['devOptional'] ?? false) || ($package['link'] ?? false)) {
			continue;
		}
		$position = strrpos($path, 'node_modules/');
		$name = $position === false ? $path : substr($path, $position + strlen('node_modules/'));
		$packages[$name . '@' . ($package['version'] ?? '?')] = $package['license'] ?? '';
	}
	return $packages;
}

$root = dirname(__DIR__);
$failures = [];
$used = [];
$count = 0;
foreach (['Composer' => composerPackages($root), 'npm' => npmPackages($root)] as $manager => $packages) {
	foreach ($packages as $package => $licence) {
		$count++;
		$name = $manager === 'npm' ? (string)substr($package, 0, (int)strrpos($package, '@')) : $package;
		if (isset(EXCEPTIONS[$name])) {
			$used[$name] = true;
			if (EXCEPTIONS[$name][0] !== $licence) {
				$failures[] = "$manager: $package is an exception for '" . EXCEPTIONS[$name][0] . "' but now says '$licence'";
			}
			continue;
		}
		if (!acceptable($licence)) {
			$failures[] = "$manager: $package has the licence '" . ($licence === '' ? 'unknown' : $licence) . "'";
		}
	}
}
foreach (array_keys(EXCEPTIONS) as $name) {
	if (!isset($used[$name])) {
		$failures[] = "The exception for $name is not needed any more; remove it";
	}
}

if ($failures !== []) {
	fwrite(STDERR, implode("\n", $failures) . "\n");
	fwrite(STDERR, "licences: not acceptable; see AGENTS.md and scripts/check-licences.php\n");
	exit(1);
}
echo "licences: $count shipped packages, all acceptable\n";

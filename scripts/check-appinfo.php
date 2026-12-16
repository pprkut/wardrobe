<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: Copyright 2026  Heinz Wiesinger, Amsterdam, The Netherlands
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

/**
 * What the app store reads, checked as far as that can be done here:
 * appinfo/info.xml against the schema the Nextcloud server ships
 * (resources/app-info.xsd, the app store's), the version in the three
 * places that name it, the changelog entry of the version, and the
 * screenshots. Run through `just appinfo`, and by `just release`.
 */

$root = dirname(__DIR__);
$server = getenv('NEXTCLOUD_DIR') ?: (getenv('HOME') . '/nextcloud-server');
$schema = $server . '/resources/app-info.xsd';
$problems = [];

libxml_use_internal_errors(true);
$document = new DOMDocument();
if (!$document->load($root . '/appinfo/info.xml')) {
	fwrite(STDERR, "appinfo: appinfo/info.xml is not well-formed XML\n");
	exit(1);
}
if (is_file($schema)) {
	if (!$document->schemaValidate($schema)) {
		foreach (libxml_get_errors() as $error) {
			$problems[] = 'info.xml line ' . $error->line . ': ' . trim($error->message);
		}
	}
} elseif (getenv('WARDROBE_STRICT') === '1') {
	$problems[] = "no schema at $schema; run `just setup` first";
} else {
	fwrite(STDERR, "appinfo: no schema at $schema, info.xml is not validated\n");
}

$info = simplexml_import_dom($document);
if (!$info instanceof SimpleXMLElement) {
	fwrite(STDERR, "appinfo: appinfo/info.xml could not be read\n");
	exit(1);
}
$version = (string)$info->version;
$package = json_decode((string)file_get_contents($root . '/package.json'), true);
if (($package['version'] ?? null) !== $version) {
	$problems[] = "package.json says version {$package['version']}, info.xml says $version";
}
$changelog = (string)file_get_contents($root . '/CHANGELOG.md');
if (preg_match('/^## \[?' . preg_quote($version, '/') . '\]?( |$)/m', $changelog) !== 1) {
	$problems[] = "CHANGELOG.md has no entry for $version";
}

// The app store shows a name, a summary and a description per language.
foreach (['name', 'summary', 'description'] as $element) {
	$languages = [];
	foreach ($info->{$element} as $text) {
		$languages[] = (string)($text['lang'] ?? 'en');
		if (trim((string)$text) === '') {
			$problems[] = "info.xml has an empty $element";
		}
	}
	foreach (glob($root . '/l10n/*.json') ?: [] as $translation) {
		$language = basename($translation, '.json');
		if (!in_array($language, $languages, true)) {
			$problems[] = "info.xml has no $element in the language $language, which the app is translated into";
		}
	}
}

// Screenshots are loaded by the app store from where the repository
// serves its files; the files themselves must be here.
$raw = 'https://raw.githubusercontent.com/pprkut/wardrobe/master/';
$screenshots = 0;
foreach ($info->screenshot as $screenshot) {
	$screenshots++;
	$url = trim((string)$screenshot);
	if (!str_starts_with($url, $raw)) {
		$problems[] = "the screenshot $url is not a file of this repository";
		continue;
	}
	$path = substr($url, strlen($raw));
	$size = @getimagesize($root . '/' . $path);
	if ($size === false || $size['mime'] !== 'image/png') {
		$problems[] = "the screenshot $path is not a PNG in the repository";
	}
}
if ($screenshots === 0) {
	$problems[] = 'info.xml names no screenshot';
}

if ($problems !== []) {
	fwrite(STDERR, "appinfo:\n  " . implode("\n  ", $problems) . "\n");
	exit(1);
}
echo "appinfo: info.xml is valid, version $version, $screenshots screenshots\n";

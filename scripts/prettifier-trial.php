<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: Copyright 2026  Heinz Wiesinger, Amsterdam, The Netherlands
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

/**
 * Tries the prettifier as it is set up on the installed server: sends
 * one picture to the provider the administrator chose, with the stored
 * key and the instruction every request has, and writes what comes back
 * to a file. No attempt is recorded and nothing counts against a limit.
 *
 * This calls the real provider, so it costs what an attempt costs. It
 * is for a person to run, through `just prettifier-trial`; no test and
 * no check runs it. The key is neither asked for nor printed: it is set
 * in the app, under "Pretty images (administration)".
 *
 *   php scripts/prettifier-trial.php <picture> <result.png> [hint]
 */

use OCA\Wardrobe\Photo\Images;
use OCA\Wardrobe\Prettifier\PrettifierConfig;
use OCA\Wardrobe\Prettifier\ProviderException;
use OCA\Wardrobe\Service\PrettyService;
use OCP\App\IAppManager;
use OCP\Server;

if (PHP_SAPI !== 'cli') {
	exit(1);
}
[, $picture, $result, $hint] = ($_SERVER['argv'] ?? []) + [null, null, null, null];
if (!is_string($picture) || !is_string($result)) {
	fwrite(STDERR, "usage: prettifier-trial.php <picture> <result.png> [hint]\n");
	exit(2);
}
$sent = @file_get_contents($picture);
if ($sent === false) {
	fwrite(STDERR, "prettifier-trial: can't read $picture\n");
	exit(2);
}

$serverDir = getenv('NEXTCLOUD_DIR') ?: getenv('HOME') . '/nextcloud-server';
require_once $serverDir . '/lib/base.php';
Server::get(IAppManager::class)->loadApp('wardrobe');

$config = Server::get(PrettifierConfig::class);
$provider = $config->provider();
if ($provider === null || !$config->available()) {
	fwrite(STDERR, "prettifier-trial: the prettifier is not set up. Choose a service and enter its key in the app first.\n");
	exit(1);
}
$model = $config->model() ?? $provider->defaultModel();
echo 'Service: ' . $provider->id() . ', model: ' . $model . "\n";

try {
	// As for an attempt: the pixels only, as a PNG.
	$sent = Images::clean($sent);
	$started = microtime(true);
	$answer = $provider->prettify($config->key(), $model, $sent, PrettyService::instruction(is_string($hint) && $hint !== '' ? $hint : null));
	$seconds = microtime(true) - $started;
	$image = Images::clean($answer);
} catch (ProviderException $e) {
	// The kind, and what the provider class says about it: a status,
	// never what was sent or answered.
	fwrite(STDERR, 'prettifier-trial: no image: ' . $e->getMessage() . "\n");
	exit(1);
} catch (\Throwable $e) {
	fwrite(STDERR, 'prettifier-trial: failed with ' . $e::class . "\n");
	exit(1);
}
file_put_contents($result, $image);
$size = getimagesizefromstring($image);
printf(
	"An image of %d × %d pixels after %.1f seconds, written to %s.\n",
	is_array($size) ? $size[0] : 0,
	is_array($size) ? $size[1] : 0,
	$seconds,
	$result,
);

<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: Copyright 2026  Heinz Wiesinger, Amsterdam, The Netherlands
// SPDX-License-Identifier: CC0-1.0

require_once __DIR__ . '/vendor/autoload.php';

use Nextcloud\CodingStandard\Config;

$config = new Config();
$config
	->setParallelConfig(PhpCsFixer\Runner\Parallel\ParallelConfigFactory::detect())
	->getFinder()
	->in([__DIR__ . '/appinfo', __DIR__ . '/lib', __DIR__ . '/templates', __DIR__ . '/tests', __DIR__ . '/scripts']);

return $config;

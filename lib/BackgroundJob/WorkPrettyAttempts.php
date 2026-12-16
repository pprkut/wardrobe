<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: Copyright 2026  Heinz Wiesinger, Amsterdam, The Netherlands
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Wardrobe\BackgroundJob;

use OCA\Wardrobe\Service\PrettyService;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\BackgroundJob\IJob;
use OCP\BackgroundJob\TimedJob;

/**
 * Picks up the attempts of the prettifier that were not worked on with
 * their request, or whose work died, and tidies up after the others
 * (docs/spec.md §7). It runs whenever the background jobs do.
 */
class WorkPrettyAttempts extends TimedJob {
	/** A provider can take a minute; a run shouldn't take the hour. */
	private const MOST = 5;

	public function __construct(
		ITimeFactory $time,
		private readonly PrettyService $pretty,
	) {
		parent::__construct($time);
		$this->setInterval(60);
		$this->setTimeSensitivity(IJob::TIME_SENSITIVE);
	}

	#[\Override]
	protected function run(mixed $argument): void {
		$this->pretty->workPending(self::MOST);
		$this->pretty->sweep();
	}
}

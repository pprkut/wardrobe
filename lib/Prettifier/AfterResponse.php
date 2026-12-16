<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: Copyright 2026  Heinz Wiesinger, Amsterdam, The Netherlands
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Wardrobe\Prettifier;

/**
 * Work that goes on after the answer was sent, so that a user doesn't
 * wait for the next run of the background jobs (docs/spec.md §7). Only
 * where the server can send the answer and go on: under PHP-FPM.
 * Elsewhere nothing is done here, and the background job does it.
 */
class AfterResponse {
	/**
	 * @param callable(): void $work
	 * @return bool whether the work will be done by this process
	 */
	public function run(callable $work): bool {
		if (!function_exists('fastcgi_finish_request')) {
			return false;
		}
		register_shutdown_function(static function () use ($work): void {
			fastcgi_finish_request();
			ignore_user_abort(true);
			set_time_limit(180);
			try {
				$work();
			} catch (\Throwable) {
				// The background job takes it up again.
			}
		});
		return true;
	}
}

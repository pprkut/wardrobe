<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: Copyright 2026  Heinz Wiesinger, Amsterdam, The Netherlands
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Wardrobe\Tests\Support;

use PHPUnit\Framework\Assert;

/**
 * The prettifier in the API tests: set up through the administrator's
 * API, with the fake provider, and worked on by the background job, run
 * through occ. No test calls a real provider or has a real key.
 */
final class Prettifier {
	/** The administrator of the tests. */
	public const ADMIN = 'ada';

	private const JOB = 'OCA\\Wardrobe\\BackgroundJob\\WorkPrettyAttempts';

	private static bool $prepared = false;
	private static ?string $job = null;

	public static function admin(): Client {
		$server = Server::get();
		if (!self::$prepared) {
			// The fake is offered only where the server's configuration
			// says so.
			$server->occ(['config:system:set', 'wardrobe.prettifier_fake', '--value=true', '--type=boolean']);
			$server->addToGroup(self::ADMIN, 'admin');
			self::$prepared = true;
		}
		return $server->as(self::ADMIN);
	}

	/**
	 * Sets the prettifier up with the fake, or as the settings say.
	 *
	 * @param array<string, mixed> $settings
	 * @return array<string, mixed> the settings as the server answers them
	 */
	public static function setUp(array $settings = []): array {
		$response = self::admin()->put('/admin/prettifier', $settings + ['provider' => 'fake', 'model' => null, 'key' => '', 'monthly_limit' => 20]);
		Assert::assertSame(200, $response->status, $response->body);
		return $response->json();
	}

	public static function switchOff(): void {
		self::setUp(['provider' => null]);
	}

	/**
	 * Runs the background job that works on what is pending.
	 */
	public static function work(): void {
		$server = Server::get();
		if (self::$job === null) {
			$jobs = json_decode($server->occ(['background-job:list', '--class', self::JOB, '--output=json']), true);
			Assert::assertIsArray($jobs);
			Assert::assertCount(1, $jobs, 'The job is not registered.');
			self::$job = (string)$jobs[0]['id'];
		}
		$output = $server->occ(['background-job:execute', self::$job, '--force-execute']);
		Assert::assertStringContainsString('Job executed', $output);
	}

	/**
	 * Everything the server has logged.
	 */
	public static function log(): string {
		return (string)file_get_contents(Server::get()->serverDir() . '/data/nextcloud.log');
	}
}

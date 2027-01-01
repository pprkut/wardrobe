<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: Copyright 2026  Heinz Wiesinger, Amsterdam, The Netherlands
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Wardrobe\Tests\Support;

/**
 * The installed Nextcloud server the API tests run against: its users and
 * groups, made through occ, and clients for them.
 *
 * The users are invented and exist for the tests only.
 */
final class Server {
	/** The users of the tests. More are made on demand. */
	public const USERS = ['alice', 'bob', 'carol', 'dave', 'erin', 'frank'];

	private static ?self $instance = null;

	/** @var array<string, string> user => app password */
	private array $passwords = [];
	/** @var array<string, true> the users who made a request since the last reset */
	private array $active = [];
	private readonly string $cacheFile;

	private function __construct(
		private readonly string $baseUrl,
		private readonly string $serverDir,
	) {
		$this->cacheFile = dirname(__DIR__, 2) . '/.phpunit.cache/api-users.json';
		if (is_file($this->cacheFile)) {
			$cached = json_decode((string)file_get_contents($this->cacheFile), true);
			if (is_array($cached) && ($cached['instance'] ?? null) === $this->instanceId()) {
				$this->passwords = $cached['passwords'];
			}
		}
	}

	public static function get(): self {
		if (self::$instance === null) {
			$url = getenv('WARDROBE_TEST_URL');
			$dir = getenv('NEXTCLOUD_DIR');
			if ($url === false || $url === '' || $dir === false || $dir === '') {
				throw new \RuntimeException('The API tests are run by `just api-test`, which starts the server and sets WARDROBE_TEST_URL and NEXTCLOUD_DIR.');
			}
			self::$instance = new self(rtrim($url, '/'), rtrim($dir, '/'));
		}
		return self::$instance;
	}

	public function baseUrl(): string {
		return $this->baseUrl;
	}

	public function serverDir(): string {
		return $this->serverDir;
	}

	/**
	 * A client for a user, who is made if they don't exist yet.
	 */
	public function as(string $user): Client {
		if (!isset($this->passwords[$user])) {
			$this->ensureUser($user);
			$output = $this->occ(['user:auth-tokens:add', '--name', 'wardrobe-tests', $user]);
			$lines = array_values(array_filter(array_map('trim', explode("\n", $output))));
			$this->passwords[$user] = (string)end($lines);
			$this->remember();
		}
		$this->active[$user] = true;
		return new Client($this->baseUrl, $user, $this->passwords[$user]);
	}

	/**
	 * The users who made a request since this was last asked, and so may
	 * have left something on the server.
	 *
	 * @return list<string>
	 */
	public function takeActiveUsers(): array {
		$users = array_map(strval(...), array_keys($this->active));
		$this->active = [];
		return $users;
	}

	public function anonymous(): Client {
		return new Client($this->baseUrl);
	}

	public function ensureUser(string $user): void {
		$result = $this->tryOcc(['user:info', $user]);
		if ($result[0] !== 0) {
			// The password is never used: the tests log in with app passwords.
			$this->occ(['user:add', '--password-from-env', $user], ['OC_PASS' => bin2hex(random_bytes(24))]);
		}
	}

	public function deleteUser(string $user): void {
		$this->occ(['user:delete', $user]);
		unset($this->passwords[$user], $this->active[$user]);
		$this->remember();
	}

	private function remember(): void {
		@mkdir(dirname($this->cacheFile), 0o777, true);
		file_put_contents($this->cacheFile, json_encode([
			'instance' => $this->instanceId(),
			'passwords' => $this->passwords,
		], JSON_THROW_ON_ERROR));
	}

	public function ensureGroup(string $group): void {
		$this->tryOcc(['group:add', $group]);
	}

	public function deleteGroup(string $group): void {
		$this->tryOcc(['group:delete', $group]);
	}

	public function addToGroup(string $user, string $group): void {
		$this->ensureUser($user);
		$this->ensureGroup($group);
		$this->occ(['group:adduser', $group, $user]);
	}

	public function removeFromGroup(string $user, string $group): void {
		$this->occ(['group:removeuser', $group, $user]);
	}

	/**
	 * @param list<string> $arguments
	 * @param array<string, string> $env
	 */
	public function occ(array $arguments, array $env = []): string {
		[$status, $output] = $this->tryOcc($arguments, $env);
		if ($status !== 0) {
			throw new \RuntimeException('occ ' . implode(' ', $arguments) . " failed:\n" . $output);
		}
		return $output;
	}

	/**
	 * @param list<string> $arguments
	 * @param array<string, string> $env
	 * @return array{int, string}
	 */
	public function tryOcc(array $arguments, array $env = []): array {
		$command = [PHP_BINARY, $this->serverDir . '/occ', '--no-interaction', '--no-ansi', ...$arguments];
		$process = proc_open($command, [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, $this->serverDir, $env + getenv());
		if (!is_resource($process)) {
			throw new \RuntimeException('occ could not be started');
		}
		$output = stream_get_contents($pipes[1]) . stream_get_contents($pipes[2]);
		return [proc_close($process), $output];
	}

	/**
	 * Does something while another process has a file or a folder of a
	 * user locked, as one that is writing there.
	 *
	 * @param callable(): void $work
	 */
	public function whileLocked(string $user, string $path, callable $work): void {
		$code = <<<'PHP'
			require $argv[1] . '/lib/base.php';
			$node = \OCP\Server::get(\OCP\Files\IRootFolder::class)->getUserFolder($argv[2])->get($argv[3]);
			$node->lock(\OCP\Lock\ILockingProvider::LOCK_EXCLUSIVE);
			echo "locked\n";
			fgets(STDIN);
			$node->unlock(\OCP\Lock\ILockingProvider::LOCK_EXCLUSIVE);
			PHP;
		$command = [PHP_BINARY, '-r', $code, '--', $this->serverDir, $user, $path];
		$process = proc_open($command, [['pipe', 'r'], ['pipe', 'w'], ['file', '/dev/null', 'w']], $pipes, $this->serverDir);
		if (!is_resource($process)) {
			throw new \RuntimeException('The process that locks a file could not be started');
		}
		try {
			$said = fgets($pipes[1]);
			if ($said !== "locked\n") {
				throw new \RuntimeException('The file could not be locked: ' . $said);
			}
			$work();
		} finally {
			fclose($pipes[0]);
			fclose($pipes[1]);
			proc_close($process);
		}
	}

	private function instanceId(): string {
		$config = @file_get_contents($this->serverDir . '/config/config.php');
		return $this->baseUrl . '#' . sha1((string)$config);
	}
}

<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: Copyright 2026  Heinz Wiesinger, Amsterdam, The Netherlands
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Wardrobe\Prettifier;

use OCA\Wardrobe\AppInfo\Application;
use OCP\IAppConfig;

/**
 * What the administrator chose for the prettifier. The key is stored as
 * a sensitive value, which the server encrypts and leaves out of what it
 * lists; only key() gives it, to the one place that calls a provider.
 */
class PrettifierConfig {
	public const DEFAULT_LIMIT = 20;
	public const MAX_LIMIT = 100_000;

	public function __construct(
		private readonly IAppConfig $config,
		private readonly Providers $providers,
	) {
	}

	public function provider(): ?Provider {
		return $this->providers->get($this->config->getValueString(Application::APP_ID, 'prettifier_provider', ''));
	}

	public function setProvider(?string $id): void {
		$this->config->setValueString(Application::APP_ID, 'prettifier_provider', $id ?? '');
	}

	/** The model the administrator named, or null for the provider's own. */
	public function model(): ?string {
		$model = $this->config->getValueString(Application::APP_ID, 'prettifier_model', '');
		return $model === '' ? null : $model;
	}

	public function setModel(?string $model): void {
		$this->config->setValueString(Application::APP_ID, 'prettifier_model', $model ?? '');
	}

	public function monthlyLimit(): int {
		return max(0, min(self::MAX_LIMIT, $this->config->getValueInt(Application::APP_ID, 'prettifier_monthly_limit', self::DEFAULT_LIMIT)));
	}

	public function setMonthlyLimit(int $limit): void {
		$this->config->setValueInt(Application::APP_ID, 'prettifier_monthly_limit', $limit);
	}

	public function hasKey(): bool {
		return $this->key() !== '';
	}

	public function key(): string {
		return $this->config->getValueString(Application::APP_ID, 'prettifier_key', '');
	}

	public function setKey(string $key): void {
		if ($key === '') {
			$this->config->deleteKey(Application::APP_ID, 'prettifier_key');
			return;
		}
		$this->config->setValueString(Application::APP_ID, 'prettifier_key', $key, sensitive: true);
	}

	/**
	 * Whether a request can be made: a provider, its key if it needs
	 * one, and a limit that allows anything.
	 */
	public function available(): bool {
		$provider = $this->provider();
		return $provider !== null && (!$provider->needsKey() || $this->hasKey()) && $this->monthlyLimit() > 0;
	}

	/**
	 * What an administrator is shown. Never the key.
	 *
	 * @return array<string, mixed>
	 */
	public function describe(): array {
		return [
			'provider' => $this->provider()?->id(),
			'providers' => array_map(static fn (Provider $provider): array => [
				'id' => $provider->id(),
				'name' => $provider->name(),
				'default_model' => $provider->defaultModel(),
				'needs_key' => $provider->needsKey(),
			], $this->providers->all()),
			'model' => $this->model(),
			'has_key' => $this->hasKey(),
			'monthly_limit' => $this->monthlyLimit(),
			'available' => $this->available(),
		];
	}
}

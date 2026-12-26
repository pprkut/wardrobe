<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: Copyright 2026  Heinz Wiesinger, Amsterdam, The Netherlands
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Wardrobe\AppInfo;

use OCA\Wardrobe\Http\ApiMiddleware;
use OCA\Wardrobe\Listener\PrincipalDeletedListener;
use OCA\Wardrobe\Listener\UserLeftGroupListener;
use OCP\AppFramework\App;
use OCP\AppFramework\Bootstrap\IBootContext;
use OCP\AppFramework\Bootstrap\IBootstrap;
use OCP\AppFramework\Bootstrap\IRegistrationContext;
use OCP\Group\Events\GroupDeletedEvent;
use OCP\Group\Events\UserRemovedEvent;
use OCP\User\Events\UserDeletedEvent;

class Application extends App implements IBootstrap {
	public const APP_ID = 'wardrobe';

	/** The version of api/openapi.yaml this code implements. */
	public const API_VERSION = '1.0.0';

	public function __construct() {
		parent::__construct(self::APP_ID);
	}

	#[\Override]
	public function register(IRegistrationContext $context): void {
		$context->registerMiddleware(ApiMiddleware::class);
		$context->registerEventListener(UserDeletedEvent::class, PrincipalDeletedListener::class);
		$context->registerEventListener(GroupDeletedEvent::class, PrincipalDeletedListener::class);
		$context->registerEventListener(UserRemovedEvent::class, UserLeftGroupListener::class);
	}

	#[\Override]
	public function boot(IBootContext $context): void {
	}
}

<?php

declare(strict_types=1);

// The app stands in the `apps` folder of an installed Nextcloud, or NEXTCLOUD_ROOT says where that is.
$root = getenv('NEXTCLOUD_ROOT') ?: dirname(__DIR__, 3);
require_once $root . '/lib/base.php';
\OCP\Server::get(\OCP\App\IAppManager::class)->loadApp('mihrab');

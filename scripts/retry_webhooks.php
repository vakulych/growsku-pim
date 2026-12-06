<?php
declare(strict_types=1);

$root = dirname(__DIR__);
$config = require $root . '/config.php';
require $root . '/src/helpers.php';
require $root . '/src/DB.php';
require $root . '/src/Installer.php';
require $root . '/src/WebhookService.php';

\App\DB::init($config['db']);
if (!empty($config['auto_install'])) \App\Installer::run($config);

$processed = \App\WebhookService::retryPending(100);
echo "Webhook delivery attempts: {$processed}\n";

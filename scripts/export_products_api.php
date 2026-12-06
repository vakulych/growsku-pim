<?php
declare(strict_types=1);

/**
 * Pushes products to the API destinations.
 *
 *   php scripts/export_products_api.php                      every active destination (cron)
 *   php scripts/export_products_api.php --destination=3      one destination (also used by the "Send now" button)
 *   options: --trigger=cron|manual   --budget=240 (seconds)
 *
 * A destination that is already being processed (cron overlap, button) is skipped, not duplicated.
 */
$root = dirname(__DIR__);
$config = require $root . '/config.php';
require $root . '/src/helpers.php';
require $root . '/src/DB.php';
require $root . '/src/Installer.php';
require $root . '/src/ApiExportService.php';
require $root . '/src/MarketplaceConnectorService.php';
require $root . '/src/WebhookService.php';

\App\MarketplaceConnectorService::configure((string)($config['app_secret'] ?? ''));

\App\DB::init($config['db']);
if (!empty($config['auto_install'])) \App\Installer::run($config);

\App\WebhookService::retryPending(100);

$opts = [];
foreach (array_slice($argv, 1) as $a) {
    if (preg_match('/^--([a-z\-]+)=(.*)$/', $a, $m)) $opts[$m[1]] = $m[2];
}
$trigger = in_array($opts['trigger'] ?? 'cron', ['cron', 'manual'], true) ? ($opts['trigger'] ?? 'cron') : 'cron';
$budget = max(10, min(3600, (int)($opts['budget'] ?? 240)));

if (!empty($opts['destination'])) {
    $destinations = \App\DB::fetchAll('SELECT * FROM api_destinations WHERE id = :i', ['i' => (int)$opts['destination']]);
} else {
    $destinations = \App\DB::fetchAll('SELECT * FROM api_destinations WHERE is_active = 1 ORDER BY id');
}

$exit = 0;
foreach ($destinations as $d) {
    try {
        $s = \App\ApiExportService::runDestination($d, ['trigger' => $trigger, 'time_budget' => $budget]);
        echo sprintf("destination #%d (%s): %s sent=%d unchanged=%d removed=%d errors=%d remaining=%d%s\n",
            $d['id'], $d['name'], $s['status'], $s['sent'], $s['skipped'], $s['removed'], $s['errors'], $s['remaining'], $s['message'] ? ' - ' . $s['message'] : '');
        if (in_array($s['status'], ['error', 'aborted'], true)) $exit = 1;
    } catch (\Throwable $e) {
        fwrite(STDERR, "destination #{$d['id']}: " . $e->getMessage() . "\n");
        $exit = 1;
    }
}
exit($exit);

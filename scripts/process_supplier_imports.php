<?php
declare(strict_types=1);

$root = dirname(__DIR__);
$config = require $root . '/config.php';
require $root . '/src/helpers.php';
require $root . '/src/DB.php';
require $root . '/src/DecimalValue.php';
require $root . '/src/Installer.php';
require $root . '/src/XmlImporter.php';
require $root . '/src/SupplierFeedDownloader.php';
require $root . '/src/SupplierImportReview.php';
require $root . '/src/SupplierFeedImporter.php';
require $root . '/src/SupplierImportQueue.php';
require $root . '/src/Exporter.php';
require $root . '/src/ExportFeedService.php';
require $root . '/src/AuditLogger.php';
require $root . '/src/PricingService.php';
require $root . '/src/WebhookService.php';

\App\DB::init($config['db']);
if (!empty($config['auto_install'])) \App\Installer::run($config);

\App\SupplierImportQueue::work($config);

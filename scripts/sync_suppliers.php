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
require $root . '/src/Exporter.php';
require $root . '/src/ExportFeedService.php';
require $root . '/src/AuditLogger.php';
require $root . '/src/PricingService.php';
require $root . '/src/WebhookService.php';

\App\DB::init($config['db']);
if (!empty($config['auto_install'])) \App\Installer::run($config);

\App\WebhookService::retryPending(100);

$lockPath = rtrim($config['storage']['uploads'], '/') . '/supplier-sync.lock';
if (!is_dir(dirname($lockPath))) @mkdir(dirname($lockPath), 0775, true);
$syncLock = @fopen($lockPath, 'c');
if (!$syncLock || !flock($syncLock, LOCK_EX | LOCK_NB)) {
    fwrite(STDERR, "Supplier sync is already running\n");
    exit(0);
}
$due = \App\DB::fetchAll(
    "SELECT * FROM suppliers
      WHERE source_url IS NOT NULL
        AND source_url <> ''
        AND sync_interval_hours IS NOT NULL
        AND sync_interval_hours > 0
        AND (next_sync_at IS NULL OR next_sync_at <= NOW())
        AND NOT EXISTS (SELECT 1 FROM sync_logs l WHERE l.supplier_id=suppliers.id AND l.status='review')
      ORDER BY next_sync_at ASC
      LIMIT 20"
);

$storeDir = $config['storage']['uploads'];
if (!is_dir($storeDir)) @mkdir($storeDir, 0775, true);
$feedService = new \App\ExportFeedService($config);

foreach ($due as $s) {
    $logId = null;
    $preview = null;
    $path = null;
    try {
        $logId = (int)\App\DB::insert('sync_logs', ['supplier_id' => (int)$s['id'], 'status' => 'running']);
        $origName = basename(parse_url((string)$s['source_url'], PHP_URL_PATH) ?: 'supplier.xml') ?: 'supplier.xml';
        $stored = date('Ymd_His') . '_' . bin2hex(random_bytes(4)) . '_' . preg_replace('/[^A-Za-z0-9._-]+/', '_', $origName);
        $path = $storeDir . '/' . $stored;
        \App\SupplierFeedDownloader::download((string)$s['source_url'], $path, (int)($config['upload_max_bytes'] ?? 0));

        $importer = new \App\SupplierFeedImporter();
        $fieldMapping=json_decode((string)($s['field_mapping']??''),true);
        $importer->parseFile($path,is_array($fieldMapping)?$fieldMapping:[]);
        $review = \App\SupplierImportReview::analyze((int)$s['id'], $importer->result);
        if ($review['requires_review']) {
            $preview = \App\SupplierImportReview::save($storeDir, $importer->result);
            \App\DB::update('sync_logs', [
                'status'=>'review', 'message'=>'Import needs review', 'preview_filename'=>$preview,
                'preview_source_filename'=>$stored, 'preview_source_name'=>$origName,
                'preview_summary'=>json_encode($review, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE),
                'finished_at'=>date('Y-m-d H:i:s'),
            ], 'id=:id', ['id'=>$logId]);
            echo "supplier #{$s['id']}: waiting for import review ({$review['incoming_products']} products)\n";
            continue;
        }
        $stats = $importer->persist((int)$s['id']);

        if (!empty($s['stored_filename'])) {
            $old = $storeDir . '/' . $s['stored_filename'];
            if (is_file($old)) @unlink($old);
        }
        $interval = (int)$s['sync_interval_hours'];
        \App\DB::update('suppliers', [
            'source_filename' => $origName,
            'stored_filename' => $stored,
            'last_sync_at'    => date('Y-m-d H:i:s'),
            'next_sync_at'    => date('Y-m-d H:i:s', time() + $interval * 3600),
            'imported_at'     => date('Y-m-d H:i:s'),
        ], 'id = :id', ['id' => (int)$s['id']]);
        $feeds = $feedService->rebuildSupplierFeeds((int)$s['id']);
        \App\DB::update('sync_logs', ['status'=>'success', 'products_count'=>(int)$stats['products'], 'categories_count'=>(int)$stats['categories'], 'message'=>'feeds=' . $feeds, 'finished_at'=>date('Y-m-d H:i:s')], 'id=:id', ['id'=>$logId]);
        \App\WebhookService::dispatch('supplier.synced', ['supplier_id'=>(int)$s['id'], 'stats'=>$stats]);
        echo "supplier #{$s['id']}: {$stats['products']} products, {$feeds} feeds\n";
    } catch (\Throwable $e) {
        if ($logId) \App\DB::update('sync_logs', ['status'=>'error', 'message'=>mb_substr($e->getMessage(),0,5000), 'finished_at'=>date('Y-m-d H:i:s')], 'id=:id', ['id'=>$logId]);
        $failedInterval=(int)($s['sync_interval_hours']??0);
        if($failedInterval>0) \App\DB::update('suppliers',['next_sync_at'=>date('Y-m-d H:i:s',time()+$failedInterval*3600)],'id=:id',['id'=>(int)$s['id']]);
        if (isset($path) && is_file($path) && empty($preview)) @unlink($path);
        fwrite(STDERR, "supplier #{$s['id']}: " . $e->getMessage() . "\n");
    }
}

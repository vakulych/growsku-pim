<?php
declare(strict_types=1);

$root = dirname(__DIR__);
$config = require $root . '/config.php';
require $root . '/src/helpers.php';
require $root . '/src/DB.php';
require $root . '/src/Installer.php';
require $root . '/src/WebhookService.php';
require $root . '/src/SupplierImportQueue.php';

\App\DB::init($config['db']);
if (!empty($config['auto_install'])) \App\Installer::run($config);
\App\WebhookService::retryPending(100);

$lockPath = rtrim($config['storage']['uploads'], '/') . '/supplier-sync-scheduler.lock';
if (!is_dir(dirname($lockPath))) @mkdir(dirname($lockPath), 0775, true);
$schedulerLock = @fopen($lockPath, 'c');
if (!$schedulerLock || !flock($schedulerLock, LOCK_EX | LOCK_NB)) {
    fwrite(STDERR, "Supplier scheduler is already running\n");
    exit(0);
}

$due = \App\DB::fetchAll(
    "SELECT s.* FROM suppliers s
      WHERE s.source_url IS NOT NULL AND s.source_url <> ''
        AND s.sync_interval_hours IS NOT NULL AND s.sync_interval_hours > 0
        AND (s.next_sync_at IS NULL OR s.next_sync_at <= NOW())
        AND NOT EXISTS (SELECT 1 FROM sync_logs l WHERE l.supplier_id=s.id AND l.status='review')
        AND NOT EXISTS (SELECT 1 FROM supplier_import_jobs j WHERE j.supplier_id=s.id AND j.status IN ('queued','running'))
      ORDER BY s.next_sync_at ASC LIMIT 20"
);

$queued = 0;
$lastJobId = 0;
foreach ($due as $supplier) {
    try {
        $logId = (int)\App\DB::insert('sync_logs', ['supplier_id'=>(int)$supplier['id'],'status'=>'running','message'=>'Queued for scheduled sync']);
        $lastJobId = \App\SupplierImportQueue::enqueue((int)$supplier['id'], $logId, 'sync', [], $config, false);
        $queued++;
    } catch (\Throwable $e) {
        if (!empty($logId)) \App\DB::update('sync_logs', ['status'=>'error','message'=>mb_substr($e->getMessage(),0,5000),'finished_at'=>date('Y-m-d H:i:s')], 'id=:id', ['id'=>$logId]);
        fwrite(STDERR, 'supplier #' . (int)$supplier['id'] . ': ' . $e->getMessage() . "\n");
    }
}
if ($lastJobId > 0) \App\SupplierImportQueue::kick($lastJobId);
else \App\SupplierImportQueue::kickPending();
echo "Queued {$queued} supplier sync jobs\n";

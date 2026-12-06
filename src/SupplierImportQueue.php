<?php
declare(strict_types=1);

namespace App;

use PDO;

/** Durable queue for supplier imports; one worker drains the queue outside HTTP requests. */
final class SupplierImportQueue
{
    private static ?PDO $progressPdo = null;

    public static function enqueue(int $supplierId, int $syncLogId, string $kind, array $payload, array $config, bool $kickWorker = true): int
    {
        if (!in_array($kind, ['import', 'sync', 'approve'], true)) throw new \InvalidArgumentException('Invalid supplier job type');
        if (!function_exists('exec')) throw new \RuntimeException('Background worker is unavailable on this server');
        $id = (int)DB::insert('supplier_import_jobs', [
            'supplier_id' => $supplierId,
            'sync_log_id' => $syncLogId,
            'kind' => $kind,
            'payload' => json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE),
            'status' => 'queued',
            'stage' => 'queued',
            'message' => 'Очікує на обробку',
        ]);
        if ($kickWorker) self::kick($id);
        return $id;
    }

    /** Spawn a detached CLI worker so slow feeds never hold an Apache request open. */
    public static function kick(int $jobId): void
    {
        if ($jobId < 1 || !function_exists('exec')) return;
        $root = dirname(__DIR__);
        $script = $root . '/scripts/process_supplier_imports.php';
        if (!is_file($script)) return;
        $command = escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg($script) . ' ' . $jobId . ' < /dev/null > /dev/null 2>&1 &';
        @exec($command);
    }

    public static function kickPending(): void
    {
        $pending = DB::fetch("SELECT id FROM supplier_import_jobs WHERE status='queued' OR (status='running' AND (heartbeat_at IS NULL OR heartbeat_at < DATE_SUB(NOW(), INTERVAL 15 MINUTE))) ORDER BY id ASC LIMIT 1");
        if ($pending) self::kick((int)$pending['id']);
    }

    /** Drain queued work while holding a process lock; new jobs are picked up before exit. */
    public static function work(array $config): void
    {
        $directory = rtrim((string)($config['storage']['uploads'] ?? sys_get_temp_dir()), '/');
        if (!is_dir($directory)) @mkdir($directory, 0775, true);
        $lock = @fopen($directory . '/supplier-import-worker.lock', 'c');
        if (!$lock || !flock($lock, LOCK_EX)) return;

        try {
            // Recover work left behind by a host/container restart.
            DB::q("UPDATE supplier_import_jobs SET status='queued',stage='queued',message='Повторно поставлено після перезапуску',heartbeat_at=NULL WHERE status='running' AND (heartbeat_at IS NULL OR heartbeat_at < DATE_SUB(NOW(), INTERVAL 15 MINUTE))");
            while ($job = DB::fetch("SELECT * FROM supplier_import_jobs WHERE status='queued' ORDER BY id ASC LIMIT 1")) {
                $claimed = DB::q("UPDATE supplier_import_jobs SET status='running',stage='starting',progress=1,message='Обробка розпочалася',started_at=COALESCE(started_at,NOW()),heartbeat_at=NOW() WHERE id=:id AND status='queued'", ['id'=>(int)$job['id']])->rowCount();
                if ($claimed !== 1) continue;
                self::runOne($job, $config);
            }
        } finally {
            flock($lock, LOCK_UN);
            fclose($lock);
        }
    }

    public static function jobs(int $limit = 20): array
    {
        $limit = min(50, max(1, $limit));
        return DB::fetchAll("SELECT j.id,j.supplier_id,j.kind,j.status,j.stage,j.progress,j.message,j.created_at,j.started_at,j.finished_at,s.name AS supplier_name FROM supplier_import_jobs j LEFT JOIN suppliers s ON s.id=j.supplier_id ORDER BY j.id DESC LIMIT $limit");
    }

    /** Progress is written through a second connection so it is visible during the import transaction. */
    public static function progress(int $jobId, array $config, string $stage, int $percent, string $message): void
    {
        try {
            if (!self::$progressPdo) {
                $db = $config['db'];
                $dsn = sprintf('mysql:host=%s;port=%d;dbname=%s;charset=%s', $db['host'], $db['port'], $db['name'], $db['charset'] ?? 'utf8mb4');
                self::$progressPdo = new PDO($dsn, $db['user'], $db['pass'], [PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION, PDO::ATTR_EMULATE_PREPARES=>false]);
            }
            self::$progressPdo->prepare('UPDATE supplier_import_jobs SET stage=?,progress=?,message=?,heartbeat_at=NOW() WHERE id=? AND status=\'running\'')
                ->execute([$stage, min(99, max(1, $percent)), mb_substr($message, 0, 500), $jobId]);
        } catch (\Throwable $e) { }
    }

    private static function runOne(array $job, array $config): void
    {
        $jobId = (int)$job['id'];
        $supplierId = (int)$job['supplier_id'];
        $logId = (int)$job['sync_log_id'];
        $kind = (string)$job['kind'];
        $payload = json_decode((string)$job['payload'], true) ?: [];
        $store = rtrim((string)$config['storage']['uploads'], '/');
        $downloadedPath = null;
        $downloadAdopted = false;
        $oldStoredFilename = '';
        $supplier = [];

        try {
            $supplier = DB::fetch('SELECT * FROM suppliers WHERE id=:id', ['id'=>$supplierId]);
            if (!$supplier) throw new \RuntimeException('Supplier no longer exists');
            $oldStoredFilename = (string)($supplier['stored_filename'] ?? '');
            DB::update('sync_logs', ['status'=>'running','message'=>'Підготовка прайсу','finished_at'=>null], 'id=:id', ['id'=>$logId]);

            if ($kind === 'approve') {
                self::applyReview($jobId, $logId, $supplier, (string)($payload['preview_filename'] ?? ''), $config);
                return;
            }

            if (!is_dir($store) && !mkdir($store, 0775, true) && !is_dir($store)) throw new \RuntimeException('Cannot create import storage');
            if (!empty($supplier['source_url'])) {
                $sourceName = basename(parse_url((string)$supplier['source_url'], PHP_URL_PATH) ?: 'supplier-feed.xml') ?: 'supplier-feed.xml';
                $stored = 'job_' . $jobId . '_' . bin2hex(random_bytes(5)) . '_' . preg_replace('/[^A-Za-z0-9._-]+/', '_', $sourceName);
                $downloadedPath = $store . '/' . $stored;
                self::progress($jobId, $config, 'downloading', 3, 'Завантаження прайсу');
                SupplierFeedDownloader::download((string)$supplier['source_url'], $downloadedPath, (int)($config['upload_max_bytes'] ?? 0));
            } else {
                $stored = (string)($supplier['stored_filename'] ?? '');
                $sourceName = (string)($supplier['source_filename'] ?? 'supplier-feed');
                $downloadedPath = null;
            }
            $file = $downloadedPath ?: ($store . '/' . basename($stored));
            if (!$stored || !is_file($file)) throw new \RuntimeException('Supplier feed file is missing');

            self::progress($jobId, $config, 'parsing', 8, 'Зчитування товарів із прайсу');
            $mapping = json_decode((string)($supplier['field_mapping'] ?? ''), true);
            $importer = new SupplierFeedImporter();
            $importer->parseFile($file, is_array($mapping) ? $mapping : [], static function (int $done, int $total) use ($jobId, $config): void {
                $percent = $total > 0 ? 8 + (int)floor(27 * $done / $total) : min(35, 8 + intdiv($done, 500));
                self::progress($jobId, $config, 'parsing', $percent, 'Зчитано ' . number_format($done) . ' товарів');
            });
            self::progress($jobId, $config, 'checking', 38, 'Перевірка змін і якості даних');
            $review = SupplierImportReview::analyze($supplierId, $importer->result);
            if (!empty($review['requires_review'])) {
                $preview = SupplierImportReview::save($store, $importer->result);
                DB::update('sync_logs', [
                    'status'=>'review','message'=>'Потрібна перевірка імпорту','preview_filename'=>$preview,
                    'preview_source_filename'=>$downloadedPath ? $stored : null,
                    'preview_source_name'=>$downloadedPath ? $sourceName : null,
                    'preview_summary'=>json_encode($review, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE),
                    'finished_at'=>date('Y-m-d H:i:s'),
                ], 'id=:id', ['id'=>$logId]);
                DB::update('supplier_import_jobs', ['status'=>'review','stage'=>'review','progress'=>100,'message'=>'Очікує підтвердження','finished_at'=>date('Y-m-d H:i:s'),'heartbeat_at'=>date('Y-m-d H:i:s')], 'id=:id', ['id'=>$jobId]);
                return;
            }

            self::progress($jobId, $config, 'saving', 42, 'Оновлення товарів, цін і залишків');
            $stats = $importer->persist($supplierId, static function (int $done, int $total) use ($jobId, $config): void {
                $percent = 42 + ($total > 0 ? (int)floor(48 * $done / $total) : 1);
                self::progress($jobId, $config, 'saving', $percent, 'Оброблено ' . number_format($done) . ' із ' . number_format($total) . ' товарів');
            });
            if ($downloadedPath) {
                DB::update('suppliers', ['source_filename'=>$sourceName,'stored_filename'=>$stored], 'id=:id', ['id'=>$supplierId]);
                $downloadAdopted = true;
            }
            self::finishSuccess($jobId, $logId, $supplier, $stats, $config, $kind);
            if ($downloadedPath && $oldStoredFilename !== '' && $oldStoredFilename !== $stored) @unlink($store . '/' . basename($oldStoredFilename));
        } catch (\Throwable $e) {
            if (!$downloadAdopted && $downloadedPath && is_file($downloadedPath)) @unlink($downloadedPath);
            $error = mb_substr($e->getMessage(), 0, 5000);
            DB::update('supplier_import_jobs', ['status'=>'error','stage'=>'error','message'=>mb_substr($error,0,500),'finished_at'=>date('Y-m-d H:i:s'),'heartbeat_at'=>date('Y-m-d H:i:s')], 'id=:id', ['id'=>$jobId]);
            DB::update('sync_logs', ['status'=>'error','message'=>$error,'finished_at'=>date('Y-m-d H:i:s')], 'id=:id', ['id'=>$logId]);
            $interval = (int)($supplier['sync_interval_hours'] ?? 0);
            if ($interval > 0) DB::update('suppliers', ['next_sync_at'=>date('Y-m-d H:i:s', time() + $interval * 3600)], 'id=:id', ['id'=>$supplierId]);
        }
    }

    private static function applyReview(int $jobId, int $logId, array $supplier, string $preview, array $config): void
    {
        $directory = rtrim((string)$config['storage']['uploads'], '/');
        try {
            self::progress($jobId, $config, 'checking', 10, 'Перевірка підтвердженого імпорту');
            $parsed = SupplierImportReview::load($directory, $preview);
            SupplierImportReview::analyze((int)$supplier['id'], $parsed);
            $importer = new XmlImporter();
            $importer->result = $parsed;
            $stats = $importer->persist((int)$supplier['id'], static function (int $done, int $total) use ($jobId, $config): void {
                $percent = 15 + ($total > 0 ? (int)floor(75 * $done / $total) : 1);
                self::progress($jobId, $config, 'saving', $percent, 'Оброблено ' . number_format($done) . ' із ' . number_format($total) . ' товарів');
            });
            $logMeta = DB::fetch('SELECT preview_source_filename,preview_source_name FROM sync_logs WHERE id=:id', ['id'=>$logId]);
            $sourceFile = (string)($logMeta['preview_source_filename'] ?? '');
            if ($sourceFile !== '') DB::update('suppliers', ['source_filename'=>$logMeta['preview_source_name'],'stored_filename'=>$sourceFile], 'id=:id', ['id'=>(int)$supplier['id']]);
            $interval = (int)($supplier['sync_interval_hours'] ?? 0);
            DB::update('suppliers', ['last_sync_at'=>date('Y-m-d H:i:s'),'next_sync_at'=>$interval>0?date('Y-m-d H:i:s',time()+$interval*3600):null,'imported_at'=>date('Y-m-d H:i:s')], 'id=:id', ['id'=>(int)$supplier['id']]);
            self::progress($jobId, $config, 'feeds', 94, 'Refreshing supplier exports');
            $feeds = (new ExportFeedService($config))->rebuildSupplierFeeds((int)$supplier['id']);
            AuditLogger::log('supplier_import_approved','supplier',(int)$supplier['id'],$stats+['review_log_id'=>$logId]);
            WebhookService::dispatch('supplier.synced',['supplier_id'=>(int)$supplier['id'],'stats'=>$stats,'review_approved'=>true]);
            DB::update('sync_logs', ['status'=>'success','products_count'=>(int)$stats['products'],'categories_count'=>(int)$stats['categories'],'message'=>'review approved; feeds='.$feeds,'preview_filename'=>null,'preview_source_filename'=>null,'finished_at'=>date('Y-m-d H:i:s')], 'id=:id', ['id'=>$logId]);
            self::markSuccess($jobId, (int)$stats['products']);
            SupplierImportReview::remove($directory, $preview);
            if ($sourceFile !== '' && !empty($supplier['stored_filename']) && $supplier['stored_filename'] !== $sourceFile) @unlink($directory . '/' . basename((string)$supplier['stored_filename']));
        } catch (\Throwable $e) {
            DB::update('sync_logs', ['status'=>'review','message'=>'Approval failed: '.mb_substr($e->getMessage(),0,4500),'finished_at'=>date('Y-m-d H:i:s')], 'id=:id', ['id'=>$logId]);
            DB::update('supplier_import_jobs', ['status'=>'error','stage'=>'error','message'=>mb_substr($e->getMessage(),0,500),'finished_at'=>date('Y-m-d H:i:s')], 'id=:id', ['id'=>$jobId]);
        }
    }

    private static function finishSuccess(int $jobId, int $logId, array $supplier, array $stats, array $config, string $kind): void
    {
        $interval = (int)($supplier['sync_interval_hours'] ?? 0);
        DB::update('suppliers', ['last_sync_at'=>date('Y-m-d H:i:s'),'next_sync_at'=>$interval>0?date('Y-m-d H:i:s',time()+$interval*3600):null,'imported_at'=>date('Y-m-d H:i:s')], 'id=:id', ['id'=>(int)$supplier['id']]);
        self::progress($jobId, $config, 'feeds', 94, 'Оновлення експортних фідів');
        $feeds = (new ExportFeedService($config))->rebuildSupplierFeeds((int)$supplier['id']);
        DB::update('sync_logs', ['status'=>'success','products_count'=>(int)$stats['products'],'categories_count'=>(int)$stats['categories'],'message'=>'feeds='.$feeds,'finished_at'=>date('Y-m-d H:i:s')], 'id=:id', ['id'=>$logId]);
        AuditLogger::log($kind === 'import' ? 'supplier_import' : 'supplier_reimport','supplier',(int)$supplier['id'],$stats+['feeds'=>$feeds]);
        WebhookService::dispatch('supplier.synced',['supplier_id'=>(int)$supplier['id'],'stats'=>$stats]);
        self::markSuccess($jobId, (int)$stats['products']);
    }

    private static function markSuccess(int $jobId, int $count): void
    {
        DB::update('supplier_import_jobs', ['status'=>'success','stage'=>'done','progress'=>100,'message'=>'Завершено: '.number_format($count).' товарів','finished_at'=>date('Y-m-d H:i:s'),'heartbeat_at'=>date('Y-m-d H:i:s')], 'id=:id', ['id'=>$jobId]);
    }
}

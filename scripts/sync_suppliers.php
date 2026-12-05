<?php
declare(strict_types=1);

$root = dirname(__DIR__);
$config = require $root . '/config.php';
require $root . '/src/helpers.php';
require $root . '/src/DB.php';
require $root . '/src/Installer.php';
require $root . '/src/XmlImporter.php';
require $root . '/src/Exporter.php';
require $root . '/src/ExportFeedService.php';
require $root . '/src/AuditLogger.php';
require $root . '/src/PricingService.php';
require $root . '/src/WebhookService.php';

\App\DB::init($config['db']);
if (!empty($config['auto_install'])) \App\Installer::run($config);

$due = \App\DB::fetchAll(
    "SELECT * FROM suppliers
      WHERE source_url IS NOT NULL
        AND source_url <> ''
        AND sync_interval_hours IS NOT NULL
        AND sync_interval_hours > 0
        AND (next_sync_at IS NULL OR next_sync_at <= NOW())
      ORDER BY next_sync_at ASC
      LIMIT 20"
);

$storeDir = $config['storage']['uploads'];
if (!is_dir($storeDir)) @mkdir($storeDir, 0775, true);
$feedService = new \App\ExportFeedService($config);

foreach ($due as $s) {
    $logId = null;
    try {
        $logId = (int)\App\DB::insert('sync_logs', ['supplier_id' => (int)$s['id'], 'status' => 'running']);
        $origName = basename(parse_url((string)$s['source_url'], PHP_URL_PATH) ?: 'supplier.xml') ?: 'supplier.xml';
        $stored = date('Ymd_His') . '_' . bin2hex(random_bytes(4)) . '_' . preg_replace('/[^A-Za-z0-9._-]+/', '_', $origName);
        $path = $storeDir . '/' . $stored;
        download_xml((string)$s['source_url'], $path, (int)($config['upload_max_bytes'] ?? 0));

        $importer = new \App\XmlImporter();
        $importer->parseFile($path);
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
        fwrite(STDERR, "supplier #{$s['id']}: " . $e->getMessage() . "\n");
    }
}

function download_xml(string $url, string $path, int $maxBytes): void
{
    $parts = parse_url($url);
    if (!in_array(strtolower((string)($parts['scheme'] ?? '')), ['http', 'https'], true)) {
        throw new RuntimeException('Unsupported URL');
    }
    $host = (string)($parts['host'] ?? '');
    $ip = $host ? gethostbyname($host) : '';
    if (!$host || !filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE)) {
        throw new RuntimeException('Blocked URL host');
    }
    $in = @fopen($url, 'rb', false, stream_context_create([
        'http' => ['timeout' => 30, 'follow_location' => 1, 'user_agent' => 'SKAY Catalog Manager'],
        'ssl'  => ['verify_peer' => true, 'verify_peer_name' => true],
    ]));
    if (!$in) throw new RuntimeException('Could not open URL');
    $out = fopen($path, 'wb');
    $read = 0;
    while (!feof($in)) {
        $chunk = fread($in, 1024 * 1024);
        if ($chunk === false) break;
        $read += strlen($chunk);
        if ($maxBytes > 0 && $read > $maxBytes) {
            fclose($in); fclose($out); @unlink($path);
            throw new RuntimeException('File too large');
        }
        fwrite($out, $chunk);
    }
    fclose($in);
    fclose($out);
}

<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Auth;
use App\DB;
use App\ExportFeedService;
use App\XmlImporter;

final class SuppliersController
{
    public function __construct(private array $config) {}

    public function index(): void
    {
        $suppliers = DB::fetchAll('SELECT s.*, u.login AS uploader FROM suppliers s LEFT JOIN users u ON u.id = s.imported_by ORDER BY s.imported_at DESC');
        echo view('suppliers/index', [
            'app_name'  => $this->config['app_name'],
            'suppliers' => $suppliers,
            'user'      => Auth::user(),
            'notice'    => flash('notice'),
            'error'     => flash('error'),
        ]);
    }

    public function upload(): void
    {
        csrf_check();
        $name = trim((string)($_POST['name'] ?? ''));
        if ($name === '') { flash('error', __('Enter supplier name')); redirect('/suppliers'); }
        $sourceUrl = trim((string)($_POST['source_url'] ?? ''));
        $markup = $this->num($_POST['markup_percent'] ?? '0');
        $interval = max(0, (int)($_POST['sync_interval_hours'] ?? 0)) ?: null;

        try {
            [$finalPath, $stored, $origName] = $this->obtainXml($sourceUrl);
            $sid = (int)DB::insert('suppliers', [
                'name'            => mb_substr($name, 0, 160),
                'source_url'      => $sourceUrl !== '' ? mb_substr($sourceUrl, 0, 1000) : null,
                'source_filename' => mb_substr($origName, 0, 255),
                'stored_filename' => mb_substr($stored, 0, 255),
                'markup_percent'  => $markup,
                'sync_interval_hours' => $interval,
                'last_sync_at'    => date('Y-m-d H:i:s'),
                'next_sync_at'    => $interval ? date('Y-m-d H:i:s', time() + $interval * 3600) : null,
                'imported_by'     => Auth::user()['id'] ?? null,
            ]);
            $logId = (int)DB::insert('sync_logs', ['supplier_id' => $sid, 'status' => 'running']);
            $importer = new XmlImporter();
            $importer->parseFile($finalPath);
            $stats = $importer->persist($sid);
            DB::update('sync_logs', ['status' => 'success', 'products_count' => (int)$stats['products'], 'categories_count' => (int)$stats['categories'], 'finished_at' => date('Y-m-d H:i:s')], 'id = :id', ['id' => $logId]);
            \App\AuditLogger::log('supplier_import', 'supplier', $sid, $stats);
            \App\WebhookService::dispatch('supplier.synced', ['supplier_id' => $sid, 'stats' => $stats]);
            flash('notice', __('Imported stats', (int)$stats['categories'], (int)$stats['products']));
        } catch (\Throwable $e) {
            if (isset($logId) && $logId) DB::update('sync_logs', ['status' => 'error', 'message' => mb_substr($e->getMessage(), 0, 5000), 'finished_at' => date('Y-m-d H:i:s')], 'id = :id', ['id' => $logId]);
            if (isset($sid) && $sid) DB::q('DELETE FROM suppliers WHERE id = :i', ['i' => $sid]);
            if (isset($finalPath) && is_file($finalPath)) @unlink($finalPath);
            flash('error', __('Parse error') . $e->getMessage());
        }
        redirect('/suppliers');
    }

    public function delete(array $args): void
    {
        csrf_check();
        $id = (int)$args['id'];
        $sup = DB::fetch('SELECT * FROM suppliers WHERE id = :i', ['i' => $id]);
        if ($sup) {
            $file = ($this->config['storage']['uploads']) . '/' . $sup['stored_filename'];
            if ($sup['stored_filename'] && file_exists($file)) @unlink($file);
            DB::q('DELETE FROM suppliers WHERE id = :i', ['i' => $id]);
            \App\AuditLogger::log('supplier_delete', 'supplier', $id, ['name' => $sup['name']]);
            flash('notice', __('Supplier deleted'));
        }
        redirect('/suppliers');
    }

    public function reparse(array $args): void
    {
        csrf_check();
        $id = (int)$args['id'];
        $sup = DB::fetch('SELECT * FROM suppliers WHERE id = :i', ['i' => $id]);
        if (!$sup) { flash('error', __('Supplier not found')); redirect('/suppliers'); }
        $file = $this->config['storage']['uploads'] . '/' . $sup['stored_filename'];
        if (!empty($sup['source_url'])) {
            try {
                [$file, $stored, $origName] = $this->obtainXml((string)$sup['source_url']);
                if ($sup['stored_filename']) {
                    $old = $this->config['storage']['uploads'] . '/' . $sup['stored_filename'];
                    if (is_file($old)) @unlink($old);
                }
                DB::update('suppliers', [
                    'source_filename' => $origName,
                    'stored_filename' => $stored,
                ], 'id = :id', ['id' => $id]);
            } catch (\Throwable $e) {
                flash('error', __('Download error') . $e->getMessage()); redirect('/suppliers');
            }
        } elseif (!$sup['stored_filename'] || !file_exists($file)) {
            flash('error', __('File not found disk')); redirect('/suppliers');
        }
        try {
            $logId = (int)DB::insert('sync_logs', ['supplier_id' => $id, 'status' => 'running']);
            $importer = new XmlImporter();
            $importer->parseFile($file);
            $stats = $importer->persist($id);
            $this->touchSync($id, (int)($sup['sync_interval_hours'] ?? 0));
            $feeds = (new ExportFeedService($this->config))->rebuildSupplierFeeds($id);
            DB::update('sync_logs', ['status' => 'success', 'products_count' => (int)$stats['products'], 'categories_count' => (int)$stats['categories'], 'message' => 'feeds=' . $feeds, 'finished_at' => date('Y-m-d H:i:s')], 'id = :id', ['id' => $logId]);
            \App\AuditLogger::log('supplier_reimport', 'supplier', $id, $stats + ['feeds' => $feeds]);
            \App\WebhookService::dispatch('supplier.synced', ['supplier_id' => $id, 'stats' => $stats]);
            flash('notice', __('Reimported stats', (int)$stats['categories'], (int)$stats['products']));
        } catch (\Throwable $e) {
            if (isset($logId) && $logId) DB::update('sync_logs', ['status' => 'error', 'message' => mb_substr($e->getMessage(), 0, 5000), 'finished_at' => date('Y-m-d H:i:s')], 'id = :id', ['id' => $logId]);
            flash('error', __('Parse error') . $e->getMessage());
        }
        redirect('/suppliers');
    }

    public function settings(array $args): void
    {
        csrf_check();
        $id = (int)$args['id'];
        $sup = DB::fetch('SELECT * FROM suppliers WHERE id = :i', ['i' => $id]);
        if (!$sup) { flash('error', __('Supplier not found')); redirect('/suppliers'); }
        $interval = max(0, (int)($_POST['sync_interval_hours'] ?? 0)) ?: null;
        DB::update('suppliers', [
            'name'                => mb_substr(trim((string)($_POST['name'] ?? $sup['name'])), 0, 160),
            'source_url'          => trim((string)($_POST['source_url'] ?? '')) ?: null,
            'markup_percent'      => $this->num($_POST['markup_percent'] ?? '0'),
            'sync_interval_hours' => $interval,
            'next_sync_at'        => $interval ? date('Y-m-d H:i:s', time() + $interval * 3600) : null,
        ], 'id = :id', ['id' => $id]);
        \App\AuditLogger::log('supplier_settings', 'supplier', $id);
        flash('notice', __('Supplier settings saved'));
        redirect('/suppliers');
    }

    private function obtainXml(string $sourceUrl): array
    {
        $storeDir = $this->config['storage']['uploads'];
        if (!is_dir($storeDir)) @mkdir($storeDir, 0775, true);
        if ($sourceUrl !== '') {
            $origName = basename(parse_url($sourceUrl, PHP_URL_PATH) ?: 'supplier.xml') ?: 'supplier.xml';
            $stored = date('Ymd_His') . '_' . bin2hex(random_bytes(4)) . '_' . preg_replace('/[^A-Za-z0-9._-]+/', '_', $origName);
            $finalPath = $storeDir . '/' . $stored;
            $this->downloadToFile($sourceUrl, $finalPath);
            return [$finalPath, $stored, $origName];
        }

        if (empty($_FILES['xml']) || $_FILES['xml']['error'] !== UPLOAD_ERR_OK) {
            flash('error', __('File not uploaded') . ' (' . ($_FILES['xml']['error'] ?? '?') . ')'); redirect('/suppliers');
        }
        $tmp = $_FILES['xml']['tmp_name'];
        $origName = $_FILES['xml']['name'];
        if (filesize($tmp) > ($this->config['upload_max_bytes'] ?? 0)) {
            flash('error', __('File too large')); redirect('/suppliers');
        }
        $stored = date('Ymd_His') . '_' . bin2hex(random_bytes(4)) . '_' . preg_replace('/[^A-Za-z0-9._-]+/', '_', $origName);
        $finalPath = $storeDir . '/' . $stored;
        if (!move_uploaded_file($tmp, $finalPath)) {
            flash('error', __('Could not save file')); redirect('/suppliers');
        }
        return [$finalPath, $stored, $origName];
    }

    private function downloadToFile(string $url, string $path): void
    {
        $parts = parse_url($url);
        if (!in_array(strtolower((string)($parts['scheme'] ?? '')), ['http', 'https'], true)) {
            throw new \RuntimeException(__('Unsupported URL'));
        }
        $host = (string)($parts['host'] ?? '');
        $ip = $host ? gethostbyname($host) : '';
        if (!$host || !filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE)) {
            throw new \RuntimeException(__('Blocked URL host'));
        }
        $max = (int)($this->config['upload_max_bytes'] ?? 0);
        $in = @fopen($url, 'rb', false, stream_context_create([
            'http' => ['timeout' => 30, 'follow_location' => 1, 'user_agent' => 'SKAY Catalog Manager'],
            'ssl'  => ['verify_peer' => true, 'verify_peer_name' => true],
        ]));
        if (!$in) throw new \RuntimeException(__('Could not open URL'));
        $out = fopen($path, 'wb');
        $read = 0;
        while (!feof($in)) {
            $chunk = fread($in, 1024 * 1024);
            if ($chunk === false) break;
            $read += strlen($chunk);
            if ($max > 0 && $read > $max) {
                fclose($in); fclose($out); @unlink($path);
                throw new \RuntimeException(__('File too large'));
            }
            fwrite($out, $chunk);
        }
        fclose($in); fclose($out);
    }

    private function touchSync(int $supplierId, int $intervalHours): void
    {
        DB::update('suppliers', [
            'last_sync_at' => date('Y-m-d H:i:s'),
            'next_sync_at' => $intervalHours > 0 ? date('Y-m-d H:i:s', time() + $intervalHours * 3600) : null,
            'imported_at'  => date('Y-m-d H:i:s'),
        ], 'id = :id', ['id' => $supplierId]);
    }

    private function num($value): float
    {
        $s = str_replace(',', '.', trim((string)$value));
        return is_numeric($s) ? (float)$s : 0.0;
    }
}

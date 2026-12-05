<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Auth;
use App\DB;
use App\ExportFeedService;

final class ExportController
{
    public function __construct(private array $config) {}

    public function selection(): void
    {
        csrf_check();
        $ids = $_POST['ids'] ?? [];
        $mode = (string)($_POST['mode'] ?? 'set');
        if (!isset($_SESSION['selection'])) $_SESSION['selection'] = [];
        $cur = $_SESSION['selection'];
        $ids = array_map('intval', (array)$ids);
        switch ($mode) {
            case 'add':    $cur = array_values(array_unique(array_merge($cur, $ids))); break;
            case 'remove': $cur = array_values(array_diff($cur, $ids)); break;
            case 'clear':  $cur = []; break;
            case 'set':
            default:       $cur = array_values(array_unique($ids));
        }
        $_SESSION['selection'] = $cur;
        json_response(['count' => count($cur), 'ids' => $cur]);
    }

    public function form(): void
    {
        $ids = $_SESSION['selection'] ?? [];
        $suppliers = DB::fetchAll('SELECT id, name FROM suppliers ORDER BY name');
        $jobs = DB::fetchAll(
            "SELECT j.*, s.name AS supplier_name,
                    (SELECT COUNT(*) FROM export_job_products ejp WHERE ejp.export_job_id = j.id) AS linked_products
               FROM export_jobs j
               LEFT JOIN suppliers s ON s.id = j.supplier_id
              ORDER BY COALESCE(j.updated_at, j.created_at) DESC
              LIMIT 100"
        );
        $exported = DB::fetch(
            "SELECT COUNT(*) c, MAX(last_exported_at) latest
               FROM products WHERE last_exported_at IS NOT NULL AND is_deleted = 0"
        );
        echo view('export/form', [
            'app_name'  => $this->config['app_name'],
            'user'      => Auth::user(),
            'selection' => $ids,
            'suppliers' => $suppliers,
            'jobs'      => $jobs,
            'exportedStats' => $exported,
            'notice'    => flash('notice'),
            'error'     => flash('error'),
        ]);
    }

    public function build(): void
    {
        csrf_check();
        $format = (string)($_POST['format'] ?? 'xml');
        $source = (string)($_POST['source'] ?? 'selection');
        $sid    = (int)($_POST['supplier'] ?? 0);
        $marketplace = (string)($_POST['marketplace'] ?? 'generic');
        $output = (string)($_POST['output'] ?? 'download');
        $availOnly = !empty($_POST['available_only']);
        $ids = [];
        if ($source === 'selection') {
            $ids = $_SESSION['selection'] ?? [];
        }

        if ($source === 'selection' && !$ids) { flash('error', __('Select at least one product')); redirect('/export'); }
        if ($source !== 'selection' && !($source === 'supplier' && $sid)) {
            flash('error', __('Data source missing')); redirect('/export');
        }

        try {
            $service = new ExportFeedService($this->config);
            $rows = $service->collect($source, $sid, $ids, $availOnly, $marketplace);
            if (!$rows) { flash('error', __('No products to export')); redirect('/export'); }
            $path = $service->buildFile($rows, $format, $marketplace);
        } catch (\Throwable $e) {
            flash('error', __('Export error') . $e->getMessage()); redirect('/export');
        }

        $token = $output === 'link' ? bin2hex(random_bytes(24)) : null;
        $jobId = (int)DB::insert('export_jobs', [
            'user_id'        => Auth::user()['id'] ?? null,
            'format'         => strtolower($format),
            'source'         => $source,
            'supplier_id'    => $source === 'supplier' ? $sid : null,
            'marketplace'    => $marketplace,
            'available_only' => $availOnly ? 1 : 0,
            'filename'       => basename($path),
            'public_token'   => $token,
            'public_enabled' => $output === 'link' ? 1 : 0,
            'products_count' => count($rows),
            'updated_at'     => date('Y-m-d H:i:s'),
        ]);

        if ($source === 'selection' && $ids) {
            foreach (array_values(array_unique(array_map('intval', $ids))) as $pid) {
                DB::insert('export_job_products', ['export_job_id' => $jobId, 'product_id' => $pid]);
            }
        }

        // Помечаем участвовавшие товары как экспортированные
        $productIds = array_map(fn($r) => (int)$r['id'], $rows);
        $this->markExported($productIds);

        \App\AuditLogger::log('build_export', 'export_job', $jobId, ['format' => $format, 'source' => $source, 'products' => count($rows)]);

        if ($output === 'link') {
            $url = base_url('/feed/' . $token);
            flash('notice', __('Feed link created') . ' ' . $url);
            redirect('/export');
        }

        redirect('/export/download/' . rawurlencode(basename($path)));
    }

    public function download(array $args): void
    {
        $name = basename($args['name']);
        $path = $this->config['storage']['exports'] . '/' . $name;
        if (!file_exists($path)) { http_response_code(404); exit(__('File not found')); }

        $mimes = ['xml' => 'application/xml', 'csv' => 'text/csv', 'json' => 'application/json',
                  'xlsx' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'];
        $ext = strtolower(pathinfo($name, PATHINFO_EXTENSION));
        header('Content-Type: ' . ($mimes[$ext] ?? 'application/octet-stream'));
        header('Content-Disposition: attachment; filename="' . $name . '"');
        header('Content-Length: ' . filesize($path));
        readfile($path);
        exit;
    }

    public function refresh(array $args): void
    {
        csrf_check();
        $id = (int)$args['id'];
        $job = DB::fetch('SELECT * FROM export_jobs WHERE id = :i AND public_enabled = 1', ['i' => $id]);
        if (!$job) { flash('error', __('Feed not found')); redirect('/export'); }
        try {
            $service = new ExportFeedService($this->config);
            $path = $service->rebuildJob($job);
            if (!$path) { flash('error', __('No products to export')); redirect('/export'); }
            // помечаем товары
            $rows = $service->collectForJob($job);
            $this->markExported(array_map(fn($r) => (int)$r['id'], $rows));
            \App\AuditLogger::log('refresh_feed', 'export_job', $id);
            flash('notice', __('Feed refreshed'));
        } catch (\Throwable $e) {
            flash('error', __('Export error') . $e->getMessage());
        }
        redirect('/export');
    }

    public function refreshAll(): void
    {
        csrf_check();
        $service = new ExportFeedService($this->config);
        $jobs = DB::fetchAll('SELECT * FROM export_jobs WHERE public_enabled = 1');
        $done = 0;
        foreach ($jobs as $job) {
            try {
                if ($service->rebuildJob($job)) {
                    $done++;
                    $rows = $service->collectForJob($job);
                    $this->markExported(array_map(fn($r) => (int)$r['id'], $rows));
                }
            } catch (\Throwable $e) { /* skip broken */ }
        }
        flash('notice', __('Feed refreshed') . ' · ' . $done);
        redirect('/export');
    }

    public function deleteJob(array $args): void
    {
        csrf_check();
        $id = (int)$args['id'];
        $job = DB::fetch('SELECT * FROM export_jobs WHERE id = :i', ['i' => $id]);
        if ($job) {
            $file = $this->config['storage']['exports'] . '/' . basename((string)$job['filename']);
            if (is_file($file)) @unlink($file);
            DB::q('DELETE FROM export_jobs WHERE id = :i', ['i' => $id]);
            \App\AuditLogger::log('delete_feed', 'export_job', $id);
            flash('notice', __('Delete feed'));
        }
        redirect('/export');
    }

    /** Помечаем товары как экспортированные (bump export_count + last_exported_at). */
    private function markExported(array $ids): void
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', $ids))));
        if (!$ids) return;
        $ph = [];
        $params = [];
        foreach ($ids as $i => $v) { $k = "e$i"; $ph[] = ":$k"; $params[$k] = $v; }
        $params['ts'] = date('Y-m-d H:i:s');
        DB::pdo()->prepare(
            'UPDATE products SET export_count = export_count + 1, last_exported_at = :ts
              WHERE id IN (' . implode(',', $ph) . ')'
        )->execute($params);
    }

    public function feed(array $args): void
    {
        $token = (string)$args['token'];
        if (!preg_match('/^[a-f0-9]{48}$/', $token)) { http_response_code(404); exit(__('File not found')); }
        $job = DB::fetch('SELECT * FROM export_jobs WHERE public_token = :t AND public_enabled = 1', ['t' => $token]);
        if (!$job) { http_response_code(404); exit(__('File not found')); }

        $path = $this->config['storage']['exports'] . '/' . basename($job['filename']);
        if (!file_exists($path)) {
            $service = new ExportFeedService($this->config);
            $service->rebuildJob($job);
        }
        if (!file_exists($path)) { http_response_code(404); exit(__('File not found')); }

        $ext = strtolower(pathinfo($path, PATHINFO_EXTENSION));
        $mimes = ['xml' => 'application/xml; charset=UTF-8', 'csv' => 'text/csv; charset=UTF-8',
                  'json' => 'application/json; charset=UTF-8',
                  'xlsx' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'];
        header('Content-Type: ' . ($mimes[$ext] ?? 'application/octet-stream'));
        header('Content-Length: ' . filesize($path));
        readfile($path);
        exit;
    }
}

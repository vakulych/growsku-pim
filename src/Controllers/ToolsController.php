<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Auth;
use App\BackupService;
use App\DB;
use App\ExcelCatalogService;
use App\ExportFeedService;
use App\Exporter;

final class ToolsController
{
    public function __construct(private array $config) {}

    public function syncLogs(): void
    {
        $logs = DB::fetchAll('SELECT l.*, s.name AS supplier_name FROM sync_logs l LEFT JOIN suppliers s ON s.id = l.supplier_id ORDER BY l.started_at DESC LIMIT 200');
        echo view('tools/sync_logs', $this->vars(['logs' => $logs]));
    }

    public function audit(): void
    {
        Auth::requireAdmin();
        $logs = DB::fetchAll('SELECT * FROM audit_logs ORDER BY created_at DESC LIMIT 300');
        echo view('tools/audit', $this->vars(['logs' => $logs]));
    }

    public function mappings(): void
    {
        $sid = (int)($_GET['supplier'] ?? 0);
        $suppliers = DB::fetchAll('SELECT id, name FROM suppliers ORDER BY name');
        if (!$sid && $suppliers) $sid = (int)$suppliers[0]['id'];
        $cats = $sid ? DB::fetchAll('SELECT c.*, m.target_marketplace, m.target_category_id, m.target_category_name FROM categories c LEFT JOIN category_mappings m ON m.supplier_id=c.supplier_id AND m.source_category_id=c.external_id AND m.target_marketplace=:mp WHERE c.supplier_id=:s ORDER BY c.name', ['s'=>$sid, 'mp'=>(string)($_GET['marketplace'] ?? 'generic')]) : [];
        echo view('tools/mappings', $this->vars(['suppliers'=>$suppliers, 'supplierId'=>$sid, 'marketplace'=>(string)($_GET['marketplace'] ?? 'generic'), 'cats'=>$cats, 'notice'=>flash('notice')]));
    }

    public function saveMappings(): void
    {
        csrf_check(); Auth::requireAdmin();
        $sid = (int)($_POST['supplier_id'] ?? 0); $mp = trim((string)($_POST['marketplace'] ?? 'generic')) ?: 'generic';
        $ids = $_POST['source_category_id'] ?? []; $targetIds = $_POST['target_category_id'] ?? []; $names = $_POST['target_category_name'] ?? [];
        foreach ($ids as $i => $src) {
            $src = trim((string)$src); $tid = trim((string)($targetIds[$i] ?? '')); $name = trim((string)($names[$i] ?? ''));
            if ($src === '' || ($tid === '' && $name === '')) continue;
            $exists = DB::fetch('SELECT id FROM category_mappings WHERE supplier_id=:s AND source_category_id=:c AND target_marketplace=:m', ['s'=>$sid,'c'=>$src,'m'=>$mp]);
            $data = ['target_category_id'=>$tid, 'target_category_name'=>$name ?: $tid, 'updated_at'=>date('Y-m-d H:i:s')];
            if ($exists) DB::update('category_mappings', $data, 'id=:id', ['id'=>(int)$exists['id']]);
            else DB::insert('category_mappings', ['supplier_id'=>$sid,'source_category_id'=>$src,'target_marketplace'=>$mp] + $data);
        }
        \App\AuditLogger::log('category_mapping_save', 'supplier', $sid, ['marketplace'=>$mp]);
        flash('notice', 'Маппинг категорий сохранён');
        redirect('/mappings?supplier=' . $sid . '&marketplace=' . rawurlencode($mp));
    }

    public function duplicates(): void
    {
        $groups = DB::fetchAll("SELECT 'ean13' kind, ean13 val, COUNT(*) c FROM products WHERE is_deleted=0 AND ean13 IS NOT NULL AND ean13<>'' GROUP BY ean13 HAVING c>1 UNION ALL SELECT 'article' kind, article val, COUNT(*) c FROM products WHERE is_deleted=0 AND article IS NOT NULL AND article<>'' GROUP BY article HAVING c>1 ORDER BY c DESC LIMIT 100");
        $items = [];
        if (!empty($_GET['kind']) && !empty($_GET['val'])) {
            $kind = $_GET['kind'] === 'article' ? 'article' : 'ean13';
            $items = DB::fetchAll("SELECT id, supplier_id, external_id, name, article, vendor, ean13, price, available FROM products WHERE is_deleted=0 AND $kind=:v ORDER BY supplier_id,id", ['v'=>(string)$_GET['val']]);
        }
        echo view('tools/duplicates', $this->vars(['groups'=>$groups, 'items'=>$items, 'notice'=>flash('notice')]));
    }

    public function mergeDuplicate(): void
    {
        csrf_check(); Auth::requireAdmin();
        $target = (int)($_POST['target_id'] ?? 0); $source = (int)($_POST['source_id'] ?? 0);
        if (!$target || !$source || $target === $source) { flash('notice','Некорректные товары'); redirect('/duplicates'); }
        DB::tx(function() use ($target,$source) {
            DB::q('UPDATE product_images SET product_id=:t WHERE product_id=:s', ['t'=>$target,'s'=>$source]);
            DB::q('UPDATE product_params SET product_id=:t WHERE product_id=:s', ['t'=>$target,'s'=>$source]);
            DB::q('UPDATE products SET is_deleted=1, merged_into_id=:t WHERE id=:s', ['t'=>$target,'s'=>$source]);
        });
        \App\AuditLogger::log('product_duplicate_merge', 'product', $target, ['source'=>$source]);
        flash('notice','Дубль объединён'); redirect('/duplicates');
    }

    public function excel(): void
    {
        echo view('tools/excel', $this->vars(['notice'=>flash('notice'), 'error'=>flash('error')]));
    }

    public function excelExport(): void
    {
        $supplier = (int)($_GET['supplier'] ?? 0);
        $service = new ExportFeedService($this->config);
        $rows = $supplier ? $service->collect('supplier', $supplier, [], false, 'generic') : DB::fetchAll('SELECT * FROM effective_products WHERE is_deleted=0 ORDER BY id LIMIT 50000');
        $path = Exporter::build('xlsx', $rows, $this->config['storage']['exports']);
        \App\AuditLogger::log('excel_export', 'products', null, ['count'=>count($rows)]);
        $this->downloadFile($path, 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
    }

    public function excelImport(): void
    {
        csrf_check(); Auth::requireAdmin();
        if (empty($_FILES['xlsx']) || $_FILES['xlsx']['error'] !== UPLOAD_ERR_OK) { flash('error','Файл не загружен'); redirect('/excel'); }
        $tmp = $_FILES['xlsx']['tmp_name'];
        try { $stats = (new ExcelCatalogService())->import($tmp); flash('notice', 'Excel импорт: обновлено ' . $stats['updated'] . ', пропущено ' . $stats['skipped']); }
        catch (\Throwable $e) { flash('error', 'Ошибка Excel: ' . $e->getMessage()); }
        redirect('/excel');
    }

    public function backups(): void
    {
        Auth::requireAdmin();
        $svc = new BackupService($this->config);
        echo view('tools/backups', $this->vars(['backups'=>$svc->list(), 'notice'=>flash('notice'), 'error'=>flash('error')]));
    }

    public function createBackup(): void
    {
        csrf_check(); Auth::requireAdmin();
        try { (new BackupService($this->config))->create(); flash('notice','Backup создан'); }
        catch (\Throwable $e) { flash('error','Backup error: ' . $e->getMessage()); }
        redirect('/backups');
    }

    public function downloadBackup(array $args): void
    {
        Auth::requireAdmin();
        $path = (new BackupService($this->config))->path((string)$args['name']);
        if (!is_file($path)) { http_response_code(404); exit('Not found'); }
        $this->downloadFile($path, 'application/zip');
    }

    public function restoreBackup(): void
    {
        csrf_check(); Auth::requireAdmin();
        $name = basename((string)($_POST['name'] ?? ''));
        $path = (new BackupService($this->config))->path($name);
        if (!is_file($path)) { flash('error','Backup не найден'); redirect('/backups'); }
        try {
            $zip = new \ZipArchive(); if ($zip->open($path) !== true) throw new \RuntimeException('Cannot open backup');
            $sql = $zip->getFromName('database.sql'); $zip->close();
            if ($sql === false) throw new \RuntimeException('database.sql not found');
            foreach (array_filter(array_map('trim', explode(';', $sql))) as $stmt) DB::pdo()->exec($stmt);
            \App\AuditLogger::log('restore_backup', 'backup', $name);
            flash('notice','Backup восстановлен');
        } catch (\Throwable $e) { flash('error','Restore error: ' . $e->getMessage()); }
        redirect('/backups');
    }

    public function webhooks(): void
    {
        Auth::requireAdmin();
        $hooks = DB::fetchAll('SELECT * FROM webhooks ORDER BY id DESC');
        $deliveries = DB::fetchAll('SELECT d.*, w.name FROM webhook_deliveries d LEFT JOIN webhooks w ON w.id=d.webhook_id ORDER BY d.created_at DESC LIMIT 50');
        echo view('tools/webhooks', $this->vars(['hooks'=>$hooks, 'deliveries'=>$deliveries, 'notice'=>flash('notice')]));
    }

    public function saveWebhook(): void
    {
        csrf_check(); Auth::requireAdmin();
        $url = trim((string)($_POST['url'] ?? ''));
        if (!preg_match('#^https?://#i', $url)) { flash('notice','URL должен быть http/https'); redirect('/webhooks'); }
        DB::insert('webhooks', [
            'name'=>trim((string)($_POST['name'] ?? 'Webhook')) ?: 'Webhook',
            'url'=>$url,
            'events'=>trim((string)($_POST['events'] ?? 'product.updated,price.changed,stock.changed,supplier.synced')),
            'secret'=>trim((string)($_POST['secret'] ?? '')) ?: null,
            'is_active'=>!empty($_POST['is_active']) ? 1 : 0,
        ]);
        \App\AuditLogger::log('webhook_create', 'webhook'); flash('notice','Webhook сохранён'); redirect('/webhooks');
    }

    public function deleteWebhook(array $args): void
    {
        csrf_check(); Auth::requireAdmin(); $id=(int)$args['id'];
        DB::q('DELETE FROM webhooks WHERE id=:i', ['i'=>$id]);
        \App\AuditLogger::log('webhook_delete', 'webhook', $id); flash('notice','Webhook удалён'); redirect('/webhooks');
    }

    public function drafts(): void
    {
        Auth::requireAdmin();
        $drafts = DB::fetchAll('SELECT d.*, p.name AS product_name, u.login FROM product_drafts d LEFT JOIN products p ON p.id=d.product_id LEFT JOIN users u ON u.id=d.user_id ORDER BY d.created_at DESC LIMIT 200');
        echo view('tools/drafts', $this->vars(['drafts'=>$drafts, 'notice'=>flash('notice')]));
    }

    public function reviewDraft(array $args): void
    {
        csrf_check(); Auth::requireAdmin();
        $id = (int)$args['id']; $decision = (string)($_POST['decision'] ?? 'reject');
        $draft = DB::fetch('SELECT * FROM product_drafts WHERE id=:i AND status="pending"', ['i'=>$id]);
        if (!$draft) { flash('notice','Черновик не найден'); redirect('/drafts'); }
        if ($decision === 'approve') {
            $payload = json_decode((string)$draft['payload'], true) ?: [];
            if ($payload) DB::update('products', $payload, 'id=:id', ['id'=>(int)$draft['product_id']]);
            \App\WebhookService::dispatch('product.updated', ['product_id'=>(int)$draft['product_id'], 'source'=>'draft_approval']);
        }
        DB::update('product_drafts', ['status'=>$decision === 'approve' ? 'approved' : 'rejected', 'reviewed_at'=>date('Y-m-d H:i:s'), 'reviewed_by'=>Auth::user()['id'] ?? null], 'id=:id', ['id'=>$id]);
        \App\AuditLogger::log('product_draft_' . ($decision === 'approve' ? 'approve' : 'reject'), 'product_draft', $id);
        flash('notice','Черновик обработан'); redirect('/drafts');
    }

    public function features(): void
    {
        $q = trim((string)($_GET['q'] ?? ''));
        $params = []; $where = '';
        if ($q !== '') { $where = 'WHERE name LIKE :q1 OR value LIKE :q2'; $params['q1'] = '%' . $q . '%'; $params['q2'] = '%' . $q . '%'; }
        $features = DB::fetchAll("SELECT name, value, COUNT(*) c FROM product_params $where GROUP BY name, value ORDER BY name, c DESC LIMIT 500", $params);
        $products = DB::fetchAll("SELECT p.id,p.name,p.article,COUNT(pp.id) AS param_count FROM products p LEFT JOIN product_params pp ON pp.product_id=p.id WHERE p.is_deleted=0 AND (p.name LIKE :q1 OR p.article LIKE :q2 OR EXISTS (SELECT 1 FROM product_params x WHERE x.product_id=p.id AND (x.name LIKE :q3 OR x.value LIKE :q4))) GROUP BY p.id ORDER BY p.id DESC LIMIT 100", ['q1'=>'%'.$q.'%','q2'=>'%'.$q.'%','q3'=>'%'.$q.'%','q4'=>'%'.$q.'%']);
        echo view('tools/features', $this->vars(['features'=>$features, 'products'=>$products, 'q'=>$q]));
    }

    public function margin(): void
    {
        $rows = DB::fetchAll("SELECT id, name, vendor, price, wholesale_price, quantity, CASE WHEN price IS NULL OR wholesale_price IS NULL OR price=0 THEN NULL ELSE ROUND((price-wholesale_price)/price*100,2) END AS margin_percent FROM effective_products WHERE is_deleted=0 ORDER BY margin_percent IS NULL, margin_percent ASC, name ASC LIMIT 300");
        echo view('tools/margin', $this->vars(['rows'=>$rows]));
    }

    public function processImages(): void
    {
        csrf_check(); Auth::requireAdmin();
        $limit = min(200, max(1, (int)($_POST['limit'] ?? 50)));
        $rows = DB::fetchAll("SELECT id, image FROM products WHERE is_deleted=0 AND image LIKE 'http%' ORDER BY id LIMIT $limit");
        $dir = dirname(__DIR__, 2) . '/public/media/images'; if (!is_dir($dir)) @mkdir($dir, 0775, true);
        $done = 0;
        foreach ($rows as $r) {
            try {
                $url = (string)$r['image']; $ext = pathinfo(parse_url($url, PHP_URL_PATH) ?: '', PATHINFO_EXTENSION) ?: 'jpg';
                $name = 'p' . (int)$r['id'] . '_' . substr(sha1($url),0,10) . '.' . preg_replace('/[^a-z0-9]/i','',$ext);
                $path = $dir . '/' . $name;
                $data = @file_get_contents($url, false, stream_context_create(['http'=>['timeout'=>8, 'user_agent'=>'SKAY Catalog Images'], 'ssl'=>['verify_peer'=>true, 'verify_peer_name'=>true]]));
                if ($data === false || strlen($data) < 100) continue;
                file_put_contents($path, $data);
                $public = base_url('/media/images/' . $name);
                if (function_exists('imagecreatefromstring') && function_exists('imagewebp')) {
                    $img = @imagecreatefromstring($data);
                    if ($img) { $webp = preg_replace('/\.[^.]+$/', '.webp', $path); imagewebp($img, $webp, 82); imagedestroy($img); $public = base_url('/media/images/' . basename($webp)); }
                }
                DB::update('products', ['image'=>$public], 'id=:id', ['id'=>(int)$r['id']]); $done++;
            } catch (\Throwable $e) { }
        }
        \App\AuditLogger::log('images_process', 'products', null, ['processed'=>$done]);
        flash('notice','Обработано изображений: ' . $done); redirect('/excel');
    }

    private function vars(array $extra = []): array
    {
        return $extra + ['app_name'=>$this->config['app_name'], 'user'=>Auth::user()];
    }

    private function downloadFile(string $path, string $mime): void
    {
        header('Content-Type: ' . $mime); header('Content-Disposition: attachment; filename="' . basename($path) . '"'); header('Content-Length: ' . filesize($path)); readfile($path); exit;
    }
}

<?php
declare(strict_types=1);

namespace App\Controllers;

use App\DB;
use App\ExportFeedService;

final class ApiController
{
    public function __construct(private array $config) {}

    public function stats(): void { $this->auth(); json_response([
        'products' => (int)(DB::fetch('SELECT COUNT(*) c FROM effective_products WHERE is_deleted = 0')['c'] ?? 0),
        'suppliers' => (int)(DB::fetch('SELECT COUNT(*) c FROM suppliers')['c'] ?? 0),
        'sync_errors_7d' => (int)(DB::fetch("SELECT COUNT(*) c FROM sync_logs WHERE status='error' AND started_at >= DATE_SUB(NOW(), INTERVAL 7 DAY)")['c'] ?? 0),
    ]); }

    public function suppliers(): void { $this->auth(); json_response(['items' => DB::fetchAll('SELECT id, name, products_count, categories_count, last_sync_at, next_sync_at FROM suppliers ORDER BY name')]); }

    public function products(): void
    {
        $this->auth();
        $page = max(1, (int)($_GET['page'] ?? 1)); $per = min(500, max(1, (int)($_GET['per_page'] ?? 100))); $off = ($page-1)*$per;
        $where = ['p.is_deleted = 0']; $params = [];
        if (!empty($_GET['supplier_id'])) { $where[] = 'p.supplier_id = :s'; $params['s'] = (int)$_GET['supplier_id']; }
        if (!empty($_GET['q'])) { $where[] = '(p.name LIKE :q1 OR p.article LIKE :q2 OR p.ean13 LIKE :q3)'; $like = '%' . $_GET['q'] . '%'; $params['q1'] = $like; $params['q2'] = $like; $params['q3'] = $like; }
        $sqlWhere = 'WHERE ' . implode(' AND ', $where);
        $total = (int)(DB::fetch("SELECT COUNT(*) c FROM effective_products p $sqlWhere", $params)['c'] ?? 0);
        $items = DB::fetchAll("SELECT p.id, p.supplier_id, p.external_id, p.name, p.article, p.supplier_article, p.vendor, p.ean13, p.available, p.active, p.price, p.currency, p.quantity, p.updated_at FROM effective_products p $sqlWhere ORDER BY p.updated_at DESC LIMIT $per OFFSET $off", $params);
        json_response(['items' => $items, 'total' => $total, 'page' => $page, 'per_page' => $per]);
    }

    public function product(array $args): void
    {
        $this->auth();
        $id = (int)$args['id'];
        $p = DB::fetch('SELECT * FROM effective_products WHERE id = :i AND is_deleted = 0', ['i' => $id]);
        if (!$p) json_response(['error' => 'not found'], 404);
        $p['images'] = DB::fetchAll('SELECT url, sort FROM product_images WHERE product_id = :i ORDER BY sort,id', ['i' => $id]);
        $p['params'] = DB::fetchAll('SELECT name, value FROM product_params WHERE product_id = :i ORDER BY sort,id', ['i' => $id]);
        $p['translations'] = DB::fetchAll('SELECT lang, name, short_description, description FROM product_translations WHERE product_id = :i', ['i' => $id]);
        json_response(['product' => $p]);
    }

    public function syncLogs(): void { $this->auth(); json_response(['items' => DB::fetchAll('SELECT * FROM sync_logs ORDER BY started_at DESC LIMIT 100')]); }

    public function feedProducts(): void
    {
        $this->auth();
        $supplier = (int)($_GET['supplier_id'] ?? 0); if (!$supplier) json_response(['error' => 'supplier_id required'], 400);
        $marketplace = (string)($_GET['marketplace'] ?? 'generic');
        $service = new ExportFeedService($this->config);
        json_response(['items' => $service->collect('supplier', $supplier, [], !empty($_GET['available_only']), $marketplace)]);
    }

    private function auth(): void
    {
        $token = '';
        $h = $_SERVER['HTTP_AUTHORIZATION'] ?? '';
        if (preg_match('/Bearer\s+(.+)/i', $h, $m)) $token = trim($m[1]);
        if ($token === '') $token = (string)($_GET['token'] ?? '');
        $row = DB::fetch('SELECT value FROM app_settings WHERE name = :n', ['n' => 'integration_api_token']);
        $expected = (string)($row['value'] ?? '');
        if ($expected === '' || !hash_equals($expected, $token)) json_response(['error' => 'unauthorized'], 401);
    }
}

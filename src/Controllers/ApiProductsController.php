<?php
declare(strict_types=1);

namespace App\Controllers;

use App\ApiAuth;
use App\DB;
use App\EditHistory;
use App\Tenant;

/**
 * API v2 для организаций: создание/обновление товаров по токену.
 *   POST /api/v2/products        — один товар (JSON)
 *   POST /api/v2/products/batch  — пачка до 200 товаров, результат по каждому
 *
 * Идентификация товара: supplier_id + vendor_code (артикул поставщика)
 * или явный ?sku=. Если товара нет — создаётся, если есть — обновляются
 * переданные поля, и вся правка попадает в историю (кто/когда).
 */
final class ApiProductsController
{
    private const BATCH_MAX = 200;

    /** Поля, разрешённые к массовой записи (whitelist). */
    private const FIELDS = [
        'name', 'sku', 'vendor_code', 'vendor', 'brand', 'ean13', 'upc',
        'price', 'price_rrc', 'wholesale_price', 'currency', 'stock', 'min_stock',
        'width', 'height', 'depth', 'weight', 'category_name', 'description',
        'seo_title', 'seo_description', 'seo_keywords', 'slug',
    ];

    public function upsert(): void
    {
        ApiAuth::requireToken('write');
        $body = $this->jsonBody();
        $r = $this->upsertOne($body);
        $this->json($r, $r['status'] === 'created' ? 201 : 200);
    }

    public function batch(): void
    {
        ApiAuth::requireToken('write');
        $body = $this->jsonBody();
        $items = $body['items'] ?? null;
        if (!is_array($items)) {
            $this->json(['ok' => false, 'error' => 'items_array_required'], 422);
        }
        if (count($items) > self::BATCH_MAX) {
            $this->json(['ok' => false, 'error' => 'batch_max_' . self::BATCH_MAX], 422);
        }

        $results = [];
        $created = $updated = $failed = 0;
        foreach (array_values($items) as $i => $item) {
            if (!is_array($item)) {
                $results[] = ['index' => $i, 'status' => 'error', 'errors' => ['item_not_object']];
                $failed++;
                continue;
            }
            $r = $this->upsertOne($item);
            $r['index'] = $i;
            $results[] = $r;
            if ($r['status'] === 'created') $created++;
            elseif ($r['status'] === 'updated') $updated++;
            else $failed++;
        }

        $this->json([
            'ok'      => $failed === 0,
            'summary' => ['created' => $created, 'updated' => $updated, 'failed' => $failed],
            'results' => $results,
        ], $failed ? 207 : 200); // 207 Multi-Status: часть могла упасть
    }

    private function upsertOne(array $item): array
    {
        $errors = [];
        $data = [];
        foreach (self::FIELDS as $f) {
            if (array_key_exists($f, $item)) $data[$f] = $item[$f];
        }

        // идентификация: sku или vendor_code (+ supplier_id)
        $sku      = trim((string)($item['sku'] ?? ''));
        $vendor   = trim((string)($item['vendor_code'] ?? ''));
        $supplier = (int)($item['supplier_id'] ?? 0);

        if ($sku === '' && $vendor === '') {
            return ['status' => 'error', 'errors' => ['sku_or_vendor_code_required']];
        }
        if (($data['name'] ?? '') === '') {
            return ['status' => 'error', 'errors' => ['name_required']];
        }

        $product = null;
        if ($sku !== '') {
            $product = DB::fetch('SELECT * FROM products WHERE sku = :s LIMIT 1', ['s' => $sku]);
        }
        if (!$product && $vendor !== '') {
            $product = DB::fetch(
                'SELECT * FROM products WHERE vendor_code = :v AND supplier_id = :sid LIMIT 1',
                ['v' => $vendor, 'sid' => $supplier]
            );
        }

        try {
            if ($product) {
                $diff = [];
                foreach ($data as $k => $v) {
                    $old = $product[$k] ?? null;
                    if ((string)$old !== (string)$v) $diff[$k] = ['old' => $old, 'new' => $v];
                }
                if ($diff) {
                    DB::update('products', $data, 'id = :id', ['id' => (int)$product['id']]);
                    EditHistory::record((int)$product['id'], $diff);
                }
                return ['status' => 'updated', 'id' => (int)$product['id']];
            }

            $data['sku']         = $sku !== '' ? $sku : ('V-' . $vendor);
            $data['vendor_code'] = $vendor;
            if ($supplier) $data['supplier_id'] = $supplier;
            $id = (int)DB::insert('products', $data);
            EditHistory::record($id, array_fill_keys(array_keys($data), ['old' => null, 'new' => '(created)']));
            return ['status' => 'created', 'id' => $id];
        } catch (\Throwable $e) {
            return ['status' => 'error', 'errors' => ['db_error']];
        }
    }

    private function jsonBody(): array
    {
        $raw = file_get_contents('php://input');
        $d = json_decode((string)$raw, true);
        if (!is_array($d)) ApiAuth::fail(400, 'invalid_json');
        return $d;
    }

    private function json(array $data, int $code = 200): void
    {
        http_response_code($code);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode($data, JSON_UNESCAPED_UNICODE);
    }
}

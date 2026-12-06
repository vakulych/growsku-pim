<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Auth;
use App\DB;

final class CatalogController
{
    public function __construct(private array $config) {}

    public function index(): void
    {
        $suppliers = DB::fetchAll('SELECT id, name, products_count, categories_count FROM suppliers ORDER BY name');
        $active = (int)($_GET['supplier'] ?? ($suppliers[0]['id'] ?? 0));
        echo view('catalog/index', [
            'app_name'  => $this->config['app_name'],
            'user'      => Auth::user(),
            'suppliers' => $suppliers,
            'active'    => $active,
        ]);
    }

    public function apiTree(): void
    {
        $sid = (int)($_GET['supplier'] ?? 0);
        if (!$sid) json_response(['roots' => [], 'total' => 0]);

        $cats = DB::fetchAll('SELECT external_id AS id, parent_external_id AS parentID, name FROM categories WHERE supplier_id = :s', ['s' => $sid]);

        $counts = DB::fetchAll('SELECT category_external_id AS cid, COUNT(*) AS c FROM effective_products WHERE supplier_id = :s AND is_deleted = 0 GROUP BY category_external_id', ['s' => $sid]);
        $cmap = [];
        foreach ($counts as $r) $cmap[$r['cid']] = (int)$r['c'];

        $byId = [];
        foreach ($cats as $c) {
            $byId[$c['id']] = $c + ['children' => [], 'count' => $cmap[$c['id']] ?? 0, 'totalCount' => 0];
        }
        $roots = [];
        foreach ($byId as $id => &$c) {
            $pid = $c['parentID'];
            if ($pid && $pid !== '0' && isset($byId[$pid])) {
                $byId[$pid]['children'][] = &$c;
            } else {
                $roots[] = &$c;
            }
        }
        unset($c);

        $collator = class_exists(\Collator::class) ? new \Collator('uk_UA') : null;
        $sortRec = function (array &$list) use (&$sortRec, $collator) {
            usort($list, function ($a, $b) use ($collator) {
                if ($collator) return $collator->compare($a['name'], $b['name']);
                return strnatcasecmp($a['name'], $b['name']);
            });
            foreach ($list as &$x) $sortRec($x['children']);
        };
        $sortRec($roots);

        $computeTotal = function (array &$c) use (&$computeTotal) {
            $sum = $c['count'];
            foreach ($c['children'] as &$ch) $sum += $computeTotal($ch);
            $c['totalCount'] = $sum;
            return $sum;
        };
        foreach ($roots as &$r) $computeTotal($r);

        json_response(['roots' => $roots, 'total' => count($cats)]);
    }

    public function apiStats(): void
    {
        $sid = (int)($_GET['supplier'] ?? 0);
        if (!$sid) json_response(['categories' => 0, 'products' => 0, 'inStock' => 0, 'vendors' => 0]);
        $s = DB::fetch(
            "SELECT
                (SELECT COUNT(*) FROM categories WHERE supplier_id = :s1) AS categories,
                COUNT(*)                                  AS products,
                SUM(CASE WHEN available = 1 THEN 1 ELSE 0 END) AS in_stock,
                COUNT(DISTINCT vendor)                    AS vendors
             FROM effective_products WHERE supplier_id = :s2 AND is_deleted = 0",
            ['s1' => $sid, 's2' => $sid]
        );
        json_response([
            'categories' => (int)($s['categories'] ?? 0),
            'products'   => (int)($s['products']   ?? 0),
            'inStock'    => (int)($s['in_stock']   ?? 0),
            'vendors'    => (int)($s['vendors']    ?? 0),
        ]);
    }

    public function apiProducts(): void
    {
        $sid   = (int)($_GET['supplier'] ?? 0);
        $cat   = (string)($_GET['category'] ?? '');
        $q     = trim((string)($_GET['q'] ?? ''));
        $sort  = (string)($_GET['sort'] ?? 'name');
        $page  = max(1, (int)($_GET['page'] ?? 1));
        $per   = min(500, max(20, (int)($_GET['per_page'] ?? 60)));
        $offset = ($page - 1) * $per;

        if (!$sid) json_response(['items' => [], 'total' => 0]);

        $catIds = [];
        if ($cat !== '') {
            $all = DB::fetchAll('SELECT external_id, parent_external_id FROM categories WHERE supplier_id = :s', ['s' => $sid]);
            $childrenBy = [];
            foreach ($all as $c) $childrenBy[$c['parent_external_id']][] = $c['external_id'];
            $stack = [$cat]; $catIds = [$cat];
            while ($stack) {
                $x = array_pop($stack);
                foreach ($childrenBy[$x] ?? [] as $ch) { $catIds[] = $ch; $stack[] = $ch; }
            }
        }

        $where = ['p.supplier_id = :s', 'p.is_deleted = 0'];
        $params = ['s' => $sid];
        if ($catIds) {
            $ph = [];
            foreach ($catIds as $i => $v) { $k = "c$i"; $ph[] = ":$k"; $params[$k] = $v; }
            $where[] = 'p.category_external_id IN (' . implode(',', $ph) . ')';
        }
        if ($q !== '') {
            $where[] = '(p.name LIKE :q1 OR p.article LIKE :q2 OR p.vendor LIKE :q3 OR p.ean13 LIKE :q4)';
            $like = '%' . $q . '%';
            $params['q1'] = $like; $params['q2'] = $like; $params['q3'] = $like; $params['q4'] = $like;
        }

        // Быстрые фильтры
        if (!empty($_GET['only_in_stock']))     $where[] = 'p.available = 1';
        if (!empty($_GET['only_edited']))       $where[] = 'p.is_edited = 1';
        if (!empty($_GET['only_exported']))     $where[] = 'p.last_exported_at IS NOT NULL';
        if (!empty($_GET['only_not_exported'])) $where[] = 'p.last_exported_at IS NULL';
        if (!empty($_GET['only_no_image']))     $where[] = "(p.image IS NULL OR p.image = '')";
        if (!empty($_GET['only_no_descr']))     $where[] = "(p.description IS NULL OR p.description = '')";
        if (!empty($_GET['brand'])) {
            $where[] = 'p.vendor = :brand';
            $params['brand'] = (string)$_GET['brand'];
        }

        $whereSql = 'WHERE ' . implode(' AND ', $where);

        switch ($sort) {
            case 'price_asc':  $orderBy = 'p.price IS NULL, p.price ASC, p.name ASC'; break;
            case 'price_desc': $orderBy = 'p.price IS NULL, p.price DESC, p.name ASC'; break;
            case 'vendor':     $orderBy = 'p.vendor ASC, p.name ASC'; break;
            case 'avail':      $orderBy = 'p.available DESC, p.name ASC'; break;
            default:           $orderBy = 'p.name ASC';
        }

        $total = (int)DB::fetch("SELECT COUNT(*) c FROM effective_products p $whereSql", $params)['c'];
        $rows  = DB::fetchAll(
            "SELECT p.id, p.external_id, p.name, p.article, p.vendor, p.available,
                    p.price, p.old_price, p.discount_percent, p.currency, p.image, p.category_external_id, p.is_edited,
                    CASE WHEN p.description IS NULL OR p.description = '' THEN 0 ELSE 1 END AS has_descr,
                    COALESCE(w.status,'draft') AS workflow_status,
                    COALESCE(NULLIF(u.full_name,''),NULLIF(CONCAT_WS(' ',u.first_name,u.last_name),''),u.login,
                      (SELECT al.user_login FROM audit_logs al WHERE al.entity_type='product' AND al.entity_id=CAST(p.id AS CHAR) ORDER BY al.id DESC LIMIT 1)) AS last_editor
             FROM effective_products p
             LEFT JOIN product_workflow w ON w.product_id=p.id
             LEFT JOIN users u ON u.id=w.updated_by
             $whereSql
             ORDER BY $orderBy
             LIMIT $per OFFSET $offset",
            $params
        );

        json_response(['items' => $rows, 'total' => $total, 'page' => $page, 'per_page' => $per]);
    }

    /** Inline-редактирование price / quantity / available / vendor / article */
    public function apiInlineUpdate(): void
    {
        csrf_check();
        $id    = (int)($_POST['id'] ?? 0);
        $field = (string)($_POST['field'] ?? '');
        $value = (string)($_POST['value'] ?? '');
        $allowed = ['price', 'old_price', 'quantity', 'balance', 'available', 'vendor', 'article'];
        if (!$id || !in_array($field, $allowed, true)) json_response(['ok' => false, 'error' => 'bad request'], 400);
        $p = DB::fetch('SELECT * FROM effective_products WHERE id = :i', ['i' => $id]);
        if (!$p) json_response(['ok' => false, 'error' => 'not found'], 404);
        if (!empty($p['preferred_offer_id']) && in_array($field, \App\PreferredOffer::FIELDS, true)) json_response(['ok'=>false,'error'=>__('Preferred supplier')],422);
        if (in_array($field, ['price', 'old_price'], true)) {
            $v = str_replace(',', '.', trim($value));
            $newVal = ($v !== '' && is_numeric($v)) ? (float)$v : null;
        } elseif (in_array($field, ['quantity'], true)) {
            $newVal = is_numeric($value) ? (int)$value : 0;
        } elseif ($field === 'available') {
            $newVal = $value === '1' || $value === 'true' ? 1 : 0;
        } else {
            $newVal = trim($value) === '' ? null : trim($value);
        }
        if (in_array($field, ['price','old_price','quantity','balance','available'], true) && (string)($p[$field] ?? '') !== (string)$newVal) {
            DB::insert('product_history', [
                'product_id' => $id,
                'supplier_id' => (int)$p['supplier_id'],
                'field' => $field,
                'old_value' => isset($p[$field]) ? mb_substr((string)$p[$field], 0, 255) : null,
                'new_value' => $newVal === null ? null : mb_substr((string)$newVal, 0, 255),
                'source' => 'inline',
            ]);
        }
        DB::update('products', [$field => $newVal, 'is_edited' => 1], 'id = :id', ['id' => $id]);
        if ((string)($p[$field] ?? '') !== (string)$newVal) \App\WorkflowService::markChanged($id, (int)Auth::user()['id'], 'inline_'.$field);
        \App\AuditLogger::log('product_inline_update', 'product', $id, ['field'=>$field]);
        \App\WebhookService::dispatch('product.updated', ['product_id'=>$id, 'field'=>$field]);
        \App\CacheService::forgetPrefix('dashboard');
        json_response(['ok' => true, 'value' => $newVal]);
    }

    /** Массовые действия: наценка, стать доступным / скрытым, экспорт-статус */
    public function apiBulk(): void
    {
        csrf_check();
        $action = (string)($_POST['action'] ?? '');
        $ids    = array_values(array_unique(array_map('intval', (array)($_POST['ids'] ?? []))));
        if (!$ids || !$action) json_response(['ok' => false, 'error' => 'no ids or action'], 400);
        if (count($ids) > 500) json_response(['ok'=>false,'error'=>'За одну операцию можно изменить не более 500 товаров.'],422);

        $ph = [];
        $params = [];
        foreach ($ids as $i => $v) { $k = "b$i"; $ph[] = ":$k"; $params[$k] = $v; }
        $inClause = 'id IN (' . implode(',', $ph) . ')';

        switch ($action) {
            case 'markup':
                $pct = (float) str_replace(',', '.', (string)($_POST['value'] ?? '0'));
                if ($pct != 0) {
                    $factor = 1 + $pct / 100;
                    DB::pdo()->prepare(
                        "UPDATE products SET price = ROUND(price * :f, 2), is_edited = 1
                          WHERE $inClause AND price IS NOT NULL"
                    )->execute(['f' => $factor] + $params);
                }
                break;
            case 'available':
                $v = !empty($_POST['value']) ? 1 : 0;
                DB::pdo()->prepare("UPDATE products SET available = :v, is_edited = 1 WHERE $inClause")
                    ->execute(['v' => $v] + $params);
                break;
            case 'active':
                $v = !empty($_POST['value']) ? 1 : 0;
                DB::pdo()->prepare("UPDATE products SET active = :v, is_edited = 1 WHERE $inClause")
                    ->execute(['v' => $v] + $params);
                break;
            case 'clear_export':
                DB::pdo()->prepare("UPDATE products SET last_exported_at = NULL, export_count = 0 WHERE $inClause")
                    ->execute($params);
                break;
            case 'delete':
                DB::pdo()->prepare("UPDATE products SET is_deleted = 1 WHERE $inClause")->execute($params);
                break;
            default:
                json_response(['ok' => false, 'error' => 'unknown action'], 400);
        }
        if (in_array($action, ['markup','available','active'], true)) {
            foreach ($ids as $productId) \App\WorkflowService::markChanged($productId, (int)Auth::user()['id'], 'bulk_'.$action);
        }
        \App\AuditLogger::log('product_bulk', 'products', null, ['action'=>$action, 'count'=>count($ids)]);
        \App\CacheService::forgetPrefix('dashboard');
        json_response(['ok' => true, 'count' => count($ids)]);
    }
}

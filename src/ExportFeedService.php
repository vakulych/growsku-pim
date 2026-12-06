<?php
declare(strict_types=1);

namespace App;

final class ExportFeedService
{
    public function __construct(private array $config) {}

    public function collect(string $source, int $supplierId, array $ids, bool $availableOnly, string $marketplace = 'generic'): array
    {
        $where = ['p.is_deleted = 0'];
        $params = ['mp' => $marketplace];
        if ($source === 'selection') {
            if (!$ids) return [];
            $ph = [];
            foreach (array_values(array_unique(array_map('intval', $ids))) as $i => $v) {
                $k = "i$i";
                $ph[] = ":$k";
                $params[$k] = $v;
            }
            $where[] = 'p.id IN (' . implode(',', $ph) . ')';
        } elseif ($source === 'supplier' && $supplierId > 0) {
            $where[] = 'p.supplier_id = :s';
            $params['s'] = $supplierId;
        } else {
            return [];
        }
        if ($availableOnly) $where[] = 'p.available = 1';

        $rows = DB::fetchAll(
            "SELECT p.id, p.supplier_id, p.external_id, p.name, p.article, p.supplier_article, p.manufacturer,
                    p.vendor, p.ean13, p.upc, p.available, p.active,
                    p.price, p.wholesale_price, p.old_price, p.discount_percent, p.discount_amount,
                    p.discount_from, p.discount_to, p.price_rrc_uah, p.ecotax, p.currency,
                    p.balance, p.quantity, p.min_quantity,
                    p.width, p.height, p.depth, p.weight, p.delivery_addcost,
                    p.url, p.image, p.short_description, p.description, p.tags,
                    p.meta_title, p.meta_keywords, p.meta_description, p.slug,
                    p.condition, p.visibility, p.warehouse, p.store_id,
                    p.category_external_id AS source_category_external_id,
                    COALESCE(NULLIF(cm.target_category_id, ''), p.category_external_id) AS category_external_id,
                    COALESCE(NULLIF(cm.target_category_name, ''), c.name, p.category_external_id) AS category_name,
                    s.markup_percent
             FROM effective_products p
             LEFT JOIN categories c
                    ON c.supplier_id = p.supplier_id
                   AND c.external_id  = p.category_external_id
             LEFT JOIN suppliers s ON s.id = p.supplier_id
             LEFT JOIN category_mappings cm
                    ON cm.supplier_id = p.supplier_id
                   AND cm.source_category_id = p.category_external_id
                   AND cm.target_marketplace = :mp
             WHERE " . implode(' AND ', $where) . "
             ORDER BY p.name",
            $params
        );
        return $this->hydrate($this->applyPrices($rows));
    }

    public function collectForJob(array $job): array
    {
        if (($job['source'] ?? '') === 'selection') {
            $ids = DB::fetchAll(
                'SELECT product_id FROM export_job_products WHERE export_job_id = :j',
                ['j' => (int)$job['id']]
            );
            return $this->collect('selection', 0, array_column($ids, 'product_id'), !empty($job['available_only']), (string)($job['marketplace'] ?? 'generic'));
        }
        return $this->collect('supplier', (int)($job['supplier_id'] ?? 0), [], !empty($job['available_only']), (string)($job['marketplace'] ?? 'generic'));
    }

    public function buildFile(array $products, string $format, string $marketplace, ?string $filename = null): string
    {
        $outDir = $this->config['storage']['exports'];
        if ($filename) {
            $path = $outDir . '/' . basename($filename);
            Exporter::buildToPath($format, $products, $path, $this->meta($marketplace));
            return $path;
        }
        return Exporter::build($format, $products, $outDir, $this->meta($marketplace));
    }

    public function rebuildJob(array $job): ?string
    {
        $products = $this->collectForJob($job);
        $filename = basename((string)$job['filename']);
        if ($filename === '' || $filename === '.' || $filename === '..') throw new \RuntimeException('Invalid export filename');
        $outDir = rtrim((string)$this->config['storage']['exports'], '/');
        $targetPath = $outDir . '/' . $filename;
        $tempName = '.' . $filename . '.' . bin2hex(random_bytes(8)) . '.tmp';
        $tempPath = $outDir . '/' . $tempName;
        try {
            $this->buildFile($products, (string)$job['format'], (string)$job['marketplace'], $tempName);
            clearstatcache(true, $tempPath);
            if (!is_file($tempPath) || (filesize($tempPath) ?: 0) < 1) throw new \RuntimeException('Export generation produced an empty file');
            if (!@rename($tempPath, $targetPath)) throw new \RuntimeException('Could not atomically publish export feed');
        } catch (\Throwable $e) {
            if (is_file($tempPath)) @unlink($tempPath);
            throw $e;
        }
        DB::update('export_jobs', [
            'products_count' => count($products),
            'updated_at'     => date('Y-m-d H:i:s'),
        ], 'id = :id', ['id' => (int)$job['id']]);
        return $targetPath;
    }

    public function rebuildSupplierFeeds(int $supplierId): int
    {
        $jobs = DB::fetchAll(
            "SELECT DISTINCT j.*
               FROM export_jobs j
               LEFT JOIN export_job_products ejp ON ejp.export_job_id = j.id
               LEFT JOIN products p ON p.id = ejp.product_id
              WHERE j.public_enabled = 1
                AND (
                    (j.source = 'supplier' AND j.supplier_id = :s1)
                    OR
                    (j.source = 'selection' AND p.supplier_id = :s2)
                    OR EXISTS (SELECT 1 FROM products linked JOIN products source_offer ON source_offer.id=linked.preferred_offer_id WHERE source_offer.supplier_id=:s3 AND ((j.source='supplier' AND linked.supplier_id=j.supplier_id) OR (j.source='selection' AND linked.id=ejp.product_id)))
                )",
            ['s1' => $supplierId, 's2' => $supplierId, 's3' => $supplierId]
        );
        $done = 0;
        foreach ($jobs as $job) {
            if ($this->rebuildJob($job)) $done++;
        }
        return $done;
    }

    public function rebuildForProduct(int $productId): int
    {
        $product = DB::fetch('SELECT supplier_id FROM products WHERE id=:id AND is_deleted=0', ['id'=>$productId]);
        return $product ? $this->rebuildSupplierFeeds((int)$product['supplier_id']) : 0;
    }

    public static function setting(string $name, string $default = ''): string
    {
        $row = DB::fetch('SELECT value FROM app_settings WHERE name = :n', ['n' => $name]);
        return $row ? (string)$row['value'] : $default;
    }

    private function hydrate(array $rows): array
    {
        if (!$rows) return [];
        $pids = array_column($rows, 'id');
        $ph = [];
        $pm = [];
        foreach ($pids as $i => $v) { $k = "p$i"; $ph[] = ":$k"; $pm[$k] = $v; }
        $imgs = DB::fetchAll('SELECT product_id, url FROM product_images WHERE product_id IN (' . implode(',', $ph) . ') ORDER BY sort, id', $pm);
        $prms = DB::fetchAll('SELECT product_id, name, value FROM product_params WHERE product_id IN (' . implode(',', $ph) . ') ORDER BY sort, id', $pm);
        $trs = DB::fetchAll('SELECT product_id, lang, name, short_description, description FROM product_translations WHERE product_id IN (' . implode(',', $ph) . ')', $pm);
        $imgBy = []; foreach ($imgs as $r) $imgBy[$r['product_id']][] = $r['url'];
        $prmBy = []; foreach ($prms as $r) $prmBy[$r['product_id']][] = ['name' => $r['name'], 'value' => $r['value']];
        $trBy = []; foreach ($trs as $r) $trBy[$r['product_id']][$r['lang']] = ['name'=>$r['name'], 'short_description'=>$r['short_description'], 'description'=>$r['description']];
        foreach ($rows as &$r) {
            $r['images'] = $imgBy[$r['id']] ?? [];
            $r['params'] = $prmBy[$r['id']] ?? [];
            $r['translations'] = $trBy[$r['id']] ?? [];
        }
        unset($r);
        return $rows;
    }

    private function applyPrices(array $rows): array
    {
        $rates = $this->rates();
        foreach ($rows as &$r) {
            $currency = strtoupper(trim((string)($r['currency'] ?? 'UAH'))) ?: 'UAH';
            $rate = $rates[$currency] ?? 1.0;
            $price = $this->toFloat($r['price'] ?? null);
            $old = $this->toFloat($r['old_price'] ?? null);
            $discount = $this->toFloat($r['discount_percent'] ?? null);
            $wholesale = $this->toFloat($r['wholesale_price'] ?? null);

            if ($price !== null) $price = $this->roundMoney($price * $rate);
            if ($old !== null) $old = $this->roundMoney($old * $rate);
            if ($wholesale !== null) $r['wholesale_price'] = $this->roundMoney($wholesale * $rate);

            $r['price'] = $price;
            $r['currency'] = 'UAH';
            $r = PricingService::applyToRow($r);
            $price = $this->toFloat($r['price'] ?? null);
            if ($old !== null) {
                $effectiveMarkup = max(-99.0, (float)($r['_effective_markup_percent'] ?? $r['markup_percent'] ?? 0));
                $old = $this->roundMoney($old * (1 + $effectiveMarkup / 100));
            }
            if (!$old && $price && $discount && $discount > 0 && $discount < 99) {
                $old = $this->roundMoney($price / (1 - $discount / 100));
            }
            $r['old_price'] = ($old && $price && $old > $price) ? $old : null;
            $r['discount_percent'] = $discount;
            unset($r['_effective_markup_percent']);
        }
        unset($r);
        return $rows;
    }

    private function rates(): array
    {
        $rows = DB::fetchAll("SELECT name, value FROM app_settings WHERE name LIKE 'currency_rate_%'");
        $rates = ['UAH' => 1.0];
        foreach ($rows as $row) {
            $code = strtoupper(substr((string)$row['name'], strlen('currency_rate_')));
            $value = (float)str_replace(',', '.', (string)$row['value']);
            if ($code !== '' && $value > 0) $rates[$code] = $value;
        }
        return $rates;
    }

    private function meta(string $marketplace): array
    {
        return [
            'shop'        => $this->config['app_name'],
            'company'     => 'SKAY.UA',
            'marketplace' => $marketplace,
            'force_uah'   => true,
        ];
    }

    private function toFloat($value): ?float
    {
        if ($value === null || $value === '') return null;
        $s = str_replace(',', '.', (string)$value);
        return is_numeric($s) ? (float)$s : null;
    }

    private function roundMoney(float $value): float
    {
        return round($value, 2);
    }
}

<?php
declare(strict_types=1);

namespace App;

final class XmlImporter
{
    public array $result = ['format' => '', 'categories' => [], 'products' => []];

    public function parseFile(string $path): array
    {
        libxml_use_internal_errors(true);

        $xml  = simplexml_load_file($path, \SimpleXMLElement::class, LIBXML_NOCDATA | LIBXML_NONET | LIBXML_BIGLINES);
        if ($xml === false) {
            $errs = libxml_get_errors();
            libxml_clear_errors();
            $msg = $errs ? $errs[0]->message : __('Unknown error');
            throw new \RuntimeException(__('Invalid XML') . trim($msg));
        }

        $doc = dom_import_simplexml($xml)->ownerDocument;
        $xp  = new \DOMXPath($doc);

        $categories = $this->parseCategories($xp);
        $products   = $this->parseProducts($xp);

        if (!$products) {
            $tdb = $this->parseTdb($xp);
            if ($tdb['products']) {
                $categories = $tdb['categories'];
                $products   = $tdb['products'];
                $this->result['format'] = 'TDB';
            }
        }

        if (!$categories && !$products) {
            throw new \RuntimeException(__('No catalog data in XML'));
        }
        if (!$this->result['format']) $this->result['format'] = 'YML/MMA';

        $this->result['categories'] = $categories;
        $this->result['products']   = $products;
        return $this->result;
    }

    private function parseCategories(\DOMXPath $xp): array
    {
        $cats  = [];
        $nodes = $xp->query('//categories/category | //catalog/category');
        if (!$nodes) return $cats;

        foreach ($nodes as $node) {
            $idAttr     = trim((string)$node->getAttribute('id'));
            $parentAttr = trim((string)($node->getAttribute('parentId') ?: $node->getAttribute('parentID')));
            $idTag      = $this->firstChildText($node, 'id');
            $nameTag    = $this->firstChildText($node, 'name');
            $parentTag  = $this->firstChildText($node, 'parentId');

            $id   = $idAttr !== '' ? $idAttr : $idTag;
            $pid  = $parentAttr !== '' ? $parentAttr : ($parentTag !== '' ? $parentTag : '0');
            $name = $nameTag !== '' ? $nameTag : trim((string)$node->textContent);
            if ($id === '') continue;
            $cats[] = ['id' => $id, 'parentID' => $pid ?: '0', 'name' => $name];
        }
        return $cats;
    }

    private function parseProducts(\DOMXPath $xp): array
    {
        $sets = [
            '//offers/offer',
            '//products/item',
            '//items/item',
        ];
        $nodes = null;
        foreach ($sets as $s) {
            $n = $xp->query($s);
            if ($n && $n->length) { $nodes = $n; break; }
        }
        $products = [];
        if (!$nodes) return $products;

        foreach ($nodes as $node) {
            $products[] = $this->buildProduct($node);
        }
        return $products;
    }

    private function buildProduct(\DOMElement $node): array
    {
        $images = [];
        foreach ($node->childNodes as $ch) {
            if ($ch instanceof \DOMElement && $ch->localName === 'picture') {
                $u = trim((string)$ch->textContent);
                if ($u !== '') $images[] = $u;
            }
        }
        if (!$images) {
            foreach ($node->getElementsByTagName('item') as $it) {
                if ($it->parentNode && $it->parentNode->localName === 'images') {
                    $u = trim((string)$it->textContent);
                    if ($u !== '') $images[] = $u;
                }
            }
        }
        $mainImage = $this->firstChildText($node, 'image');
        if ($mainImage !== '' && !in_array($mainImage, $images, true)) {
            array_unshift($images, $mainImage);
        }

        $params = [];
        foreach ($node->childNodes as $ch) {
            if ($ch instanceof \DOMElement && $ch->localName === 'param') {
                $props = $ch->getElementsByTagName('property');
                if ($props->length) {
                    foreach ($props as $p) {
                        $params[] = [
                            'name'  => (string)$p->getAttribute('name'),
                            'value' => trim((string)$p->textContent),
                        ];
                    }
                } else {
                    $nm = (string)$ch->getAttribute('name');
                    if ($nm !== '') {
                        $params[] = ['name' => $nm, 'value' => trim((string)$ch->textContent)];
                    }
                }
            }
        }

        $desc = '';
        foreach (['description', 'short_description'] as $tag) {
            $el = $node->getElementsByTagName($tag);
            if ($el->length) {
                $desc = (string)$el->item(0)->textContent;
                break;
            }
        }

        $availAttr = $node->getAttribute('available');
        $availTag  = $this->firstChildText($node, 'available');
        $stockTxt  = $this->firstChildText($node, 'stock');
        if ($availAttr !== '') {
            $available = strcasecmp($availAttr, 'true') === 0;
        } elseif ($availTag !== '') {
            $available = strcasecmp($availTag, 'true') === 0;
        } elseif ($stockTxt !== '') {
            $t = mb_strtolower(trim($stockTxt), 'UTF-8');
            $available = !($t === '0' || preg_match('/немає|відсутн|видсутн|нет в наличии|нет на складі|нема/u', $t));
        } else {
            $available = false;
        }

        $id       = $node->getAttribute('id') ?: $this->firstChildText($node, 'id');
        $catId    = $this->firstChildText($node, 'categoryId');
        if ($catId === '') $catId = $this->firstChildText($node, 'category');

        $price    = $this->firstChildText($node, 'priceuah');
        if ($price === '') $price = $this->firstChildText($node, 'price');
        if ($price === '') $price = $this->firstChildText($node, 'priceRUSD');
        if ($price === '') $price = $this->firstChildText($node, 'priceRUAH');

        $oldPrice = $this->firstChildText($node, 'oldprice');
        if ($oldPrice === '') $oldPrice = $this->firstChildText($node, 'old_price');
        if ($oldPrice === '') $oldPrice = $this->firstChildText($node, 'price_old');
        if ($oldPrice === '') $oldPrice = $this->firstChildText($node, 'priceRRP');

        $discount = $this->firstChildText($node, 'discount');
        if ($discount === '') $discount = $this->firstChildText($node, 'discount_percent');
        $discount = str_replace(['%', ','], ['', '.'], $discount);

        $article  = $this->firstChildText($node, 'vendorCode');
        if ($article === '') $article = $this->firstChildText($node, 'article');
        if ($article === '') $article = $this->firstChildText($node, 'code');

        $balance  = $this->firstChildText($node, 'quantity_in_stock');
        if ($balance === '') $balance = $this->firstChildText($node, 'stock_quantity');
        if ($balance === '') $balance = $this->firstChildText($node, 'balance');
        if ($balance === '') $balance = $stockTxt;

        $currency = $this->firstChildText($node, 'currencyId');
        if ($currency === '') $currency = $this->firstChildText($node, 'currency');
        if ($currency === '') $currency = 'USD';

        return [
            'id'             => (string)$id,
            'name'           => $this->firstChildText($node, 'name'),
            'available'      => $available,
            'description'    => $desc,
            'categoryId'     => (string)$catId,
            'url'            => $this->firstChildText($node, 'url'),
            'article'        => $article,
            'image'          => $images[0] ?? '',
            'video'          => $this->firstChildText($node, 'video'),
            'balance'        => $balance,
            'price'          => str_replace(',', '.', $price),
            'old_price'      => str_replace(',', '.', $oldPrice),
            'discount'       => $discount,
            'price_rrc_UAH'  => $this->firstChildText($node, 'price_rrc_UAH'),
            'currency'       => $currency,
            'vendor'         => $this->firstChildText($node, 'vendor'),
            'images'         => $images,
            'params'         => $params,
        ];
    }

    private function parseTdb(\DOMXPath $xp): array
    {
        $nodes = $xp->query('//Goods/Good | //Good');
        if (!$nodes || !$nodes->length) return ['categories' => [], 'products' => []];

        $categories = [];
        $products   = [];
        $seen       = [];
        foreach ($nodes as $node) {
            $catName = $this->firstChildText($node, 'Category') ?: 'Без категорії';
            if (!isset($seen[$catName])) {
                $seen[$catName] = true;
                $categories[] = ['id' => $catName, 'parentID' => '0', 'name' => $catName];
            }

            $stockAll = $this->firstChildText($node, 'stock_all');
            $available = $stockAll !== '' ? !preg_match('/^\s*0\s*$/', $stockAll) : false;

            $priceRaw = $this->firstChildText($node, 'price');
            if ($priceRaw === '') $priceRaw = $this->firstChildText($node, 'price_r_uah');

            $products[] = [
                'id'             => $this->firstChildText($node, 'id'),
                'name'           => $this->firstChildText($node, 'name'),
                'available'      => $available,
                'description'    => '',
                'categoryId'     => $catName,
                'url'            => '',
                'article'        => $this->firstChildText($node, 'manufacturerCode'),
                'image'          => '',
                'video'          => '',
                'balance'        => $stockAll,
                'price'          => str_replace(',', '.', $priceRaw),
                'old_price'      => '',
                'discount'       => '',
                'price_rrc_UAH'  => '',
                'currency'       => 'UAH',
                'vendor'         => $this->firstChildText($node, 'manufacturer'),
                'images'         => [],
                'params'         => [],
            ];
        }
        return ['categories' => $categories, 'products' => $products];
    }

    private function firstChildText(\DOMElement $node, string $tag): string
    {
        foreach ($node->childNodes as $ch) {
            if ($ch instanceof \DOMElement && $ch->localName === $tag) {
                return trim((string)$ch->textContent);
            }
        }

        $el = $node->getElementsByTagName($tag);
        return $el->length ? trim((string)$el->item(0)->textContent) : '';
    }

    public function persist(int $supplierId): array
    {
        return DB::tx(function () use ($supplierId) {
            DB::q('DELETE FROM categories WHERE supplier_id = :s', ['s' => $supplierId]);
            DB::q('UPDATE products SET is_deleted = 1, available = 0 WHERE supplier_id = :s', ['s' => $supplierId]);

            foreach ($this->result['categories'] as $c) {
                DB::insert('categories', [
                    'supplier_id'        => $supplierId,
                    'external_id'        => (string)$c['id'],
                    'parent_external_id' => (string)($c['parentID'] ?? '0'),
                    'name'               => mb_substr((string)$c['name'], 0, 255),
                ]);
            }

            foreach ($this->result['products'] as $p) {
                $existing = DB::fetch(
                    'SELECT id, is_edited, params_edited, price, old_price, quantity, balance, available FROM products WHERE supplier_id = :s AND external_id = :e',
                    ['s' => $supplierId, 'e' => (string)$p['id']]
                );

                $base = [
                    'supplier_id'          => $supplierId,
                    'external_id'          => (string)$p['id'],
                    'category_external_id' => (string)($p['categoryId'] ?? ''),
                    'available'            => $p['available'] ? 1 : 0,
                    'price'                => is_numeric($p['price']) ? (float)$p['price'] : null,
                    'old_price'            => is_numeric($p['old_price'] ?? null) ? (float)$p['old_price'] : null,
                    'discount_percent'     => is_numeric($p['discount'] ?? null) ? (float)$p['discount'] : null,
                    'price_rrc_uah'        => is_numeric($p['price_rrc_UAH']) ? (float)$p['price_rrc_UAH'] : null,
                    'currency'             => $p['currency'] !== '' ? mb_substr((string)$p['currency'], 0, 8) : null,
                    'balance'              => $p['balance']  !== '' ? mb_substr((string)$p['balance'],  0, 64) : null,
                    'quantity'             => is_numeric($p['balance']) ? (int)$p['balance'] : ($p['available'] ? 1 : 0),
                    'image'                => $p['image']    !== '' ? mb_substr((string)$p['image'],    0, 1000) : null,
                    'is_deleted'           => 0,
                ];
                $editable = [
                    'name'        => mb_substr((string)$p['name'], 0, 500),
                    'article'     => $p['article'] !== '' ? mb_substr((string)$p['article'], 0, 191) : null,
                    'vendor'      => $p['vendor']  !== '' ? mb_substr((string)$p['vendor'],  0, 191) : null,
                    'url'         => $p['url']      !== '' ? mb_substr((string)$p['url'],      0, 1000) : null,
                    'video'       => $p['video']    !== '' ? mb_substr((string)$p['video'],    0, 1000) : null,
                    'description' => $p['description'] !== '' ? $p['description'] : null,
                ];

                if ($existing) {
                    $pid = (int)$existing['id'];
                    $data = $base;
                    if ((int)$existing['is_edited'] !== 1) $data += $editable;
                    $this->recordHistory($pid, $supplierId, $existing, $data);
                    DB::update('products', $data, 'id = :id', ['id' => $pid]);
                } else {
                    $pid = (int)DB::insert('products', $base + $editable);
                    WebhookService::dispatch('product.created', ['product_id' => $pid, 'supplier_id' => $supplierId]);
                }

                DB::q('DELETE FROM product_images WHERE product_id = :i', ['i' => $pid]);
                $sort = 0;
                foreach ($p['images'] as $u) {
                    DB::insert('product_images', [
                        'product_id' => $pid,
                        'url'        => mb_substr((string)$u, 0, 1000),
                        'sort'       => $sort++,
                    ]);
                }
                if (!$existing || empty($existing['params_edited'])) {
                DB::q('DELETE FROM product_params WHERE product_id = :i', ['i' => $pid]);
                $sort = 0;
                foreach ($p['params'] as $pr) {
                    if (!isset($pr['name']) || $pr['name'] === '') continue;
                    DB::insert('product_params', [
                        'product_id' => $pid,
                        'name'       => mb_substr((string)$pr['name'], 0, 191),
                        'value'      => (string)($pr['value'] ?? ''),
                        'sort'       => $sort++,
                    ]);
                }
                }
            }

            DB::q(
                'UPDATE suppliers SET products_count = :p, categories_count = :c, format = :f WHERE id = :id',
                [
                    'p'  => count($this->result['products']),
                    'c'  => count($this->result['categories']),
                    'f'  => $this->result['format'],
                    'id' => $supplierId,
                ]
            );

            return [
                'products'   => count($this->result['products']),
                'categories' => count($this->result['categories']),
            ];
        });
    }
    private function recordHistory(int $productId, int $supplierId, array $old, array $new): void
    {
        foreach (['price', 'old_price', 'quantity', 'balance', 'available'] as $field) {
            if (!array_key_exists($field, $new)) continue;
            $ov = $old[$field] ?? null;
            $nv = $new[$field] ?? null;
            if ((string)$ov === (string)$nv) continue;
            DB::insert('product_history', [
                'product_id' => $productId,
                'supplier_id' => $supplierId,
                'field' => $field,
                'old_value' => $ov === null ? null : mb_substr((string)$ov, 0, 255),
                'new_value' => $nv === null ? null : mb_substr((string)$nv, 0, 255),
                'source' => 'import',
            ]);
            $event = in_array($field, ['price', 'old_price'], true) ? 'price.changed' : 'stock.changed';
            WebhookService::dispatch($event, ['product_id' => $productId, 'supplier_id' => $supplierId, 'field' => $field, 'old' => $ov, 'new' => $nv]);
        }
    }
}

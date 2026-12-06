<?php
declare(strict_types=1);

namespace App;

final class XmlImporter
{
    public array $result = ['format' => '', 'categories' => [], 'products' => []];

    public function parseFile(string $path, ?callable $progress = null): array
    {
        if (class_exists(\XMLReader::class)) {
            $streamed = $this->parseStreamedFile($path, $progress);
            if ($streamed !== null) {
                $this->result = $streamed;
                return $this->result;
            }
        }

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
        $products   = $this->parseProducts($xp, $progress);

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

    /** Parse common product XML feeds one product node at a time without building a full DOM tree. */
    private function parseStreamedFile(string $path, ?callable $progress): ?array
    {
        libxml_use_internal_errors(true);
        libxml_clear_errors();
        $reader = new \XMLReader();
        if (!$reader->open($path, null, LIBXML_NONET | LIBXML_COMPACT | LIBXML_BIGLINES)) return null;

        $categories = [];
        $products = [];
        $stack = [];
        $done = 0;
        $format = 'YML/MMA';
        try {
            while ($reader->read()) {
                if ($reader->nodeType === \XMLReader::END_ELEMENT) {
                    array_pop($stack);
                    continue;
                }
                if ($reader->nodeType !== \XMLReader::ELEMENT) continue;

                $name = strtolower($reader->localName);
                $parent = strtolower((string)($stack ? end($stack) : ''));
                if ($name === 'category' && in_array($parent, ['categories','catalog'], true)) {
                    $node = $reader->expand();
                    if ($node instanceof \DOMElement) {
                        $id = trim($node->getAttribute('id'));
                        $parentId = trim($node->getAttribute('parentId') ?: $node->getAttribute('parentID'));
                        $nameTag = '';
                        $idTag = '';
                        $parentTag = '';
                        foreach ($node->childNodes as $child) {
                            if (!$child instanceof \DOMElement) continue;
                            if ($child->localName === 'name') $nameTag = trim((string)$child->textContent);
                            elseif ($child->localName === 'id') $idTag = trim((string)$child->textContent);
                            elseif ($child->localName === 'parentId') $parentTag = trim((string)$child->textContent);
                        }
                        $id = $id !== '' ? $id : $idTag;
                        $categoryName = $nameTag !== '' ? $nameTag : trim((string)$node->textContent);
                        if ($id !== '') $categories[] = ['id'=>$id,'parentID'=>$parentId ?: ($parentTag ?: '0'),'name'=>$categoryName];
                    }
                }

                $isOffer = $parent === 'offers' && $name === 'offer';
                $isProduct = in_array($parent, ['products','items'], true) && $name === 'item';
                if ($isOffer || $isProduct) {
                    $node = $reader->expand();
                    if ($node instanceof \DOMElement) {
                        $products[] = $this->buildProduct($node);
                        $done++;
                        if ($progress && $done % 250 === 0) $progress($done, 0);
                    }
                }

                if (!$reader->isEmptyElement) $stack[] = $name;
            }
            $errors = libxml_get_errors();
            if ($errors) {
                $message = trim((string)$errors[0]->message);
                throw new \RuntimeException(__('Invalid XML') . $message);
            }
        } finally {
            $reader->close();
            libxml_clear_errors();
        }
        if (!$products) return null; // uncommon legacy feed: use the complete compatibility parser below
        if ($progress && $done % 250 !== 0) $progress($done, 0);
        return ['format'=>$format,'categories'=>$categories,'products'=>$products];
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

    private function parseProducts(\DOMXPath $xp, ?callable $progress = null): array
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

        $total = $nodes->length;
        $done = 0;
        foreach ($nodes as $node) {
            $products[] = $this->buildProduct($node);
            $done++;
            if ($progress && ($done % 250 === 0 || $done === $total)) $progress($done, $total);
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
        $availabilityValue=$availAttr!==''?$availAttr:$availTag;
        $parsedAvailability=$this->availabilityValue($availabilityValue);
        if ($parsedAvailability !== null) {
            $available = $parsedAvailability;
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
        $discount = str_replace('%', '', $discount);

        $article  = $this->firstChildText($node, 'vendorCode');
        if ($article === '') $article = $this->firstChildText($node, 'article');
        if ($article === '') $article = $this->firstChildText($node, 'code');

        $balance  = $this->firstChildText($node, 'quantity_in_stock');
        if ($balance === '') $balance = $this->firstChildText($node, 'stock_quantity');
        if ($balance === '') $balance = $this->firstChildText($node, 'balance');
        if ($balance === '') $balance = $stockTxt;
        if ($parsedAvailability===null && $balance!=='') {
            if(is_numeric(str_replace(',','.',$balance))) $available=(float)str_replace(',','.',$balance)>0;
            else {
                $stockLabel=mb_strtolower(trim($balance),'UTF-8');
                $available=!preg_match('/нет в наличии|нет на складе|не в наличии|немає|відсутн|out of stock|not in stock|sold out/u',$stockLabel);
            }
        }

        $currency = $this->firstChildText($node, 'currencyId');
        if ($currency === '') $currency = $this->firstChildText($node, 'currency');
        if ($currency === '') $currency = 'USD';
        $normalizedPrice=DecimalValue::normalize($price);
        $normalizedOldPrice=DecimalValue::normalize($oldPrice);
        $normalizedDiscount=DecimalValue::normalize($discount,99999.999);
        $normalizedRrc=DecimalValue::normalize($this->firstChildText($node,'price_rrc_UAH'));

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
            'price'          => $normalizedPrice??'',
            'old_price'      => $normalizedOldPrice??'',
            'discount'       => $normalizedDiscount??'',
            'price_rrc_UAH'  => $normalizedRrc??'',
            'currency'       => $currency,
            'vendor'         => $this->firstChildText($node, 'vendor'),
            '_price_present'=>$normalizedPrice!==null,
            '_old_price_present'=>$normalizedOldPrice!==null,
            '_discount_present'=>$normalizedDiscount!==null,
            '_rrc_present'=>$normalizedRrc!==null,
            '_currency_present'=>$this->firstChildText($node,'currencyId')!==''||$this->firstChildText($node,'currency')!=='',
            '_stock_present'=>$parsedAvailability!==null||$balance!=='',
            '_image_present'=>!empty($images),
            '_description_present'=>trim($desc)!=='',
            '_params_present'=>!empty($params),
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
            $normalizedPrice=DecimalValue::normalize($priceRaw);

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
                'price'          => $normalizedPrice??'',
                'old_price'      => '',
                'discount'       => '',
                'price_rrc_UAH'  => '',
                'currency'       => 'UAH',
                'vendor'         => $this->firstChildText($node, 'manufacturer'),
                '_price_present'=>$normalizedPrice!==null,
                '_old_price_present'=>false,
                '_discount_present'=>false,
                '_rrc_present'=>false,
                '_currency_present'=>true,
                '_stock_present'=>$stockAll!=='',
                '_image_present'=>false,
                '_description_present'=>false,
                '_params_present'=>false,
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

    private function availabilityValue(string $value): ?bool
    {
        $v=mb_strtolower(trim($value),'UTF-8');
        if($v==='') return null;
        if(in_array($v,['1','true','yes','да','так','есть','available','in stock','in_stock'],true)) return true;
        if(in_array($v,['0','false','no','нет','ні','не','unavailable','out of stock','out_of_stock'],true)) return false;
        if(is_numeric(str_replace(',','.',$v))) return (float)str_replace(',','.',$v)>0;
        if(preg_match('/нет в наличии|нет на складе|не в наличии|немає|відсутн|out of stock|not in stock|not available|unavailable|sold out/u',$v)) return false;
        if(preg_match('/в наличии|є в наявності|есть|in stock|available/u',$v)) return true;
        return null;
    }

    public function persist(int $supplierId, ?callable $progress = null): array
    {
        return DB::tx(function () use ($supplierId) {
            $products = $this->result['products'];
            $categories = $this->result['categories'];

            // Index the current supplier catalogue once. The old import path issued one
            // SELECT per incoming product, which made large feeds needlessly slow.
            $existingByExternalId = [];
            foreach (DB::fetchAll(
                'SELECT id, external_id, is_deleted, merged_into_id, is_edited, params_edited, category_external_id, article, vendor, url, video, description, price, old_price, discount_percent, price_rrc_uah, currency, quantity, balance, available, image FROM products WHERE supplier_id = :s',
                ['s' => $supplierId]
            ) as $row) {
                $existingByExternalId[mb_strtolower((string)$row['external_id'], 'UTF-8')] = $row;
            }

            // Record incoming IDs in batches, then archive only products omitted from
            // the new feed instead of marking every product deleted and restoring it.
            DB::q('DROP TEMPORARY TABLE IF EXISTS tmp_supplier_import_ids');
            DB::q('CREATE TEMPORARY TABLE tmp_supplier_import_ids (external_id VARCHAR(191) NOT NULL PRIMARY KEY) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci');
            foreach (array_chunk($products, 500) as $chunk) {
                $ids = [];
                foreach ($chunk as $product) $ids[] = trim((string)($product['id'] ?? ''));
                $ids = array_values(array_unique(array_filter($ids, static fn($id) => $id !== '')));
                if (!$ids) continue;
                $values = implode(',', array_fill(0, count($ids), '(?)'));
                DB::q('INSERT IGNORE INTO tmp_supplier_import_ids (external_id) VALUES ' . $values, $ids);
            }

            DB::q('DELETE FROM categories WHERE supplier_id = :s', ['s' => $supplierId]);

            $categoryInsert = DB::pdo()->prepare('INSERT INTO categories (supplier_id, external_id, parent_external_id, name) VALUES (?, ?, ?, ?)');

            foreach ($categories as $c) {
                $categoryInsert->execute([
                    $supplierId,
                    (string)$c['id'],
                    (string)($c['parentID'] ?? '0'),
                    mb_substr((string)$c['name'], 0, 255),
                ]);
            }

            $insertFields = ['supplier_id','external_id','category_external_id','available','price','old_price','discount_percent','price_rrc_uah','currency','balance','quantity','image','is_deleted','name','article','vendor','url','video','description'];
            $quotedFields = implode(',', array_map(static fn($field) => '`' . $field . '`', $insertFields));
            $insertValues = implode(',', array_fill(0, count($insertFields), '?'));
            $productInsert = DB::pdo()->prepare('INSERT INTO products (' . $quotedFields . ') VALUES (' . $insertValues . ')');

            $baseFields = ['supplier_id','external_id','category_external_id','available','price','old_price','discount_percent','price_rrc_uah','currency','balance','quantity','image','is_deleted'];
            $baseSets = implode(',', array_map(static fn($field) => '`' . $field . '`=?', $baseFields));
            $productUpdateBase = DB::pdo()->prepare('UPDATE products SET ' . $baseSets . ' WHERE id=?');

            $allUpdateFields = array_merge($baseFields, ['name','article','vendor','url','video','description']);
            $allSets = implode(',', array_map(static fn($field) => '`' . $field . '`=?', $allUpdateFields));
            $productUpdateAll = DB::pdo()->prepare('UPDATE products SET ' . $allSets . ' WHERE id=?');

            $historyInsert = DB::pdo()->prepare('INSERT INTO product_history (product_id,supplier_id,field,old_value,new_value,source) VALUES (?,?,?,?,?,?)');

            // Feed attachment rows are often the most numerous writes (images and
            // characteristics). Queue them in bounded batches instead of issuing
            // one SQL round trip per image/parameter.
            $imageDeleteIds = $paramDeleteIds = $imageRows = $paramRows = [];
            $flushAttachments = static function () use (&$imageDeleteIds, &$paramDeleteIds, &$imageRows, &$paramRows): void {
                foreach ([['product_images', &$imageDeleteIds], ['product_params', &$paramDeleteIds]] as &$entry) {
                    [$table, $ids] = $entry;
                    foreach (array_chunk(array_values(array_unique($ids)), 500) as $chunk) {
                        DB::q('DELETE FROM `' . $table . '` WHERE product_id IN (' . implode(',', array_fill(0, count($chunk), '?')) . ')', $chunk);
                    }
                }
                unset($entry);
                foreach ([['product_images', 'product_id,url,sort', &$imageRows, 3], ['product_params', 'product_id,name,value,sort', &$paramRows, 4]] as &$entry) {
                    [$table, $columns, $rows, $width] = $entry;
                    foreach (array_chunk($rows, 500) as $chunk) {
                        $values = implode(',', array_fill(0, count($chunk), '(' . implode(',', array_fill(0, $width, '?')) . ')'));
                        DB::q('INSERT INTO `' . $table . '` (' . $columns . ') VALUES ' . $values, array_merge(...$chunk));
                    }
                }
                unset($entry);
                $imageDeleteIds = $paramDeleteIds = $imageRows = $paramRows = [];
            };

            $productTotal = count($products);
            $productDone = 0;
            foreach ($products as $p) {
                $identity = mb_strtolower((string)$p['id'], 'UTF-8');
                $existing = $existingByExternalId[$identity] ?? null;
                // Keep manually merged supplier rows archived when the same ID reappears in a feed.
                if ($existing && !empty($existing['merged_into_id'])) {
                    $productDone++;
                    if ($progress && ($productDone % 100 === 0 || $productDone === $productTotal)) $progress($productDone, $productTotal);
                    continue;
                }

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
                    foreach ([
                        'price'=>'_price_present','old_price'=>'_old_price_present','discount_percent'=>'_discount_present',
                        'price_rrc_uah'=>'_rrc_present','currency'=>'_currency_present',
                    ] as $field=>$presenceFlag) {
                        if (empty($p[$presenceFlag])) $data[$field]=$existing[$field];
                    }
                    if (empty($p['_stock_present'])) {
                        foreach (['available','quantity','balance'] as $field) $data[$field]=$existing[$field];
                    }
                    if (empty($p['_image_present'])) $data['image']=$existing['image'];
                    if (empty($p['_description_present'])) $editable['description']=$existing['description']??null;
                    if (trim((string)($p['categoryId']??''))==='') $data['category_external_id']=$existing['category_external_id'];
                    foreach (['article','vendor','url','video'] as $field) {
                        if (trim((string)($p[$field]??''))==='') $editable[$field]=$existing[$field];
                    }
                    if ((int)$existing['is_edited'] !== 1) $data += $editable;
                    $this->recordHistory($pid, $supplierId, $existing, $data, $historyInsert);
                    if ((int)$existing['is_edited'] !== 1) {
                        $productUpdateAll->execute(array_merge(array_values($data), [$pid]));
                    } else {
                        $productUpdateBase->execute(array_merge(array_values(array_intersect_key($data, array_flip($baseFields))), [$pid]));
                    }
                } else {
                    $insertData = $base + $editable;
                    $productInsert->execute(array_values($insertData));
                    $pid = (int)DB::pdo()->lastInsertId();
                    WebhookService::dispatch('product.created', ['product_id' => $pid, 'supplier_id' => $supplierId]);
                }

                if (!$existing || !empty($p['_image_present'])) {
                    if ($existing) $imageDeleteIds[] = $pid;
                    $sort = 0;
                    foreach ($p['images'] as $u) {
                        $imageRows[] = [$pid, mb_substr((string)$u, 0, 1000), $sort++];
                    }
                }
                if (!$existing || (!empty($p['_params_present']) && empty($existing['params_edited']))) {
                    if ($existing) $paramDeleteIds[] = $pid;
                    $sort = 0;
                    foreach ($p['params'] as $pr) {
                        if (!isset($pr['name']) || $pr['name'] === '') continue;
                        $paramRows[] = [$pid, mb_substr((string)$pr['name'], 0, 191), (string)($pr['value'] ?? ''), $sort++];
                    }
                }
                $productDone++;
                if ($productDone % 250 === 0) $flushAttachments();
                if ($progress && ($productDone % 100 === 0 || $productDone === $productTotal)) $progress($productDone, $productTotal);
            }
            $flushAttachments();

            // Products absent from this complete feed remain archived and unavailable.
            DB::q(
                'UPDATE products p LEFT JOIN tmp_supplier_import_ids incoming ON incoming.external_id=p.external_id
                    SET p.is_deleted=1,p.available=0
                  WHERE p.supplier_id=:s AND incoming.external_id IS NULL',
                ['s' => $supplierId]
            );

            DB::q(
                'UPDATE suppliers SET products_count = :p, categories_count = :c, format = :f WHERE id = :id',
                [
                    'p'  => count($products),
                    'c'  => count($categories),
                    'f'  => $this->result['format'],
                    'id' => $supplierId,
                ]
            );

            // One supplier-stock observation per product per day is enough for a conservative trend estimate.
            DB::q(
                'INSERT INTO inventory_snapshots (product_id,supplier_id,snapshot_date,quantity,available)
                 SELECT id,supplier_id,CURDATE(),quantity,available FROM products WHERE supplier_id=:supplier AND is_deleted=0
                 ON DUPLICATE KEY UPDATE supplier_id=VALUES(supplier_id),quantity=VALUES(quantity),available=VALUES(available),captured_at=NOW()',
                ['supplier'=>$supplierId]
            );
            DB::q('DELETE FROM inventory_snapshots WHERE snapshot_date<DATE_SUB(CURDATE(),INTERVAL 90 DAY)');

            return [
                'products'   => count($products),
                'categories' => count($categories),
            ];
        });
    }
    private function recordHistory(int $productId, int $supplierId, array $old, array $new, \PDOStatement $historyInsert): void
    {
        foreach (['price', 'old_price', 'quantity', 'balance', 'available'] as $field) {
            if (!array_key_exists($field, $new)) continue;
            $ov = $old[$field] ?? null;
            $nv = $new[$field] ?? null;
            if ((string)$ov === (string)$nv) continue;
            $historyInsert->execute([
                $productId,
                $supplierId,
                $field,
                $ov === null ? null : mb_substr((string)$ov, 0, 255),
                $nv === null ? null : mb_substr((string)$nv, 0, 255),
                'import',
            ]);
            $event = in_array($field, ['price', 'old_price'], true) ? 'price.changed' : 'stock.changed';
            WebhookService::dispatch($event, ['product_id' => $productId, 'supplier_id' => $supplierId, 'field' => $field, 'old' => $ov, 'new' => $nv]);
        }
    }
}

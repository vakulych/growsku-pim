<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Auth;
use App\DB;

final class ProductController
{
    public function __construct(private array $config) {}

    public function show(array $args): void
    {
        $id = (int)$args['id'];
        $p = DB::fetch('SELECT p.*, c.name AS category_name
                         FROM effective_products p
                         LEFT JOIN categories c
                                ON c.supplier_id = p.supplier_id
                               AND c.external_id  = p.category_external_id
                        WHERE p.id = :i', ['i' => $id]);
        if (!$p) { http_response_code(404); echo view('errors/404', []); return; }

        $offers = DB::fetchAll("SELECT p.id,p.name,p.price,p.currency,p.quantity,p.available,s.name AS supplier_name FROM products p JOIN suppliers s ON s.id=p.supplier_id WHERE p.is_deleted=0 AND p.id<>:id AND p.preferred_offer_id IS NULL AND ((:ean<>'' AND p.ean13=:ean2) OR (:article<>'' AND p.article=:article2) OR p.id=:chosen) ORDER BY s.name,p.id LIMIT 100", ['id'=>$id,'ean'=>$p['ean13']??'','ean2'=>$p['ean13']??'','article'=>$p['article']??'','article2'=>$p['article']??'','chosen'=>$p['preferred_offer_id']??0]);
        $images = DB::fetchAll('SELECT id, url, sort FROM product_images WHERE product_id = :i ORDER BY sort, id', ['i' => $id]);
        $params = DB::fetchAll('SELECT id, name, value, sort FROM product_params WHERE product_id = :i ORDER BY sort, id', ['i' => $id]);
        $history = DB::fetchAll('SELECT * FROM product_history WHERE product_id = :i ORDER BY created_at DESC LIMIT 30', ['i' => $id]);
        $translations = DB::fetchAll('SELECT * FROM product_translations WHERE product_id = :i ORDER BY lang', ['i' => $id]);

        $chain = [];
        $cur = $p['category_external_id'];
        $seen = [];
        while ($cur && !isset($seen[$cur])) {
            $seen[$cur] = 1;
            $row = DB::fetch('SELECT external_id, parent_external_id, name FROM categories WHERE supplier_id = :s AND external_id = :e', ['s' => $p['supplier_id'], 'e' => $cur]);
            if (!$row) break;
            array_unshift($chain, $row);
            $cur = $row['parent_external_id'] !== '0' ? $row['parent_external_id'] : '';
        }

        if (($_SERVER['HTTP_ACCEPT'] ?? '') && stripos($_SERVER['HTTP_ACCEPT'], 'application/json') !== false) {
            json_response(['product' => $p, 'images' => $images, 'params' => $params, 'chain' => $chain]);
        }

        echo view('products/show', [
            'app_name' => $this->config['app_name'],
            'user'     => Auth::user(),
            'p'        => $p,
            'images'   => $images,
            'offers'   => $offers,
            'params'   => $params,
            'history'  => $history,
            'translations' => $translations,
            'chain'    => $chain,
            'notice'   => flash('notice'),
            'error'    => flash('error'),
        ]);
    }

    public function update(array $args): void
    {
        csrf_check();
        $id = (int)$args['id'];
        $p = DB::fetch('SELECT * FROM products WHERE id = :i', ['i' => $id]);
        if (!$p) { http_response_code(404); exit('Not found'); }

        // Строковые поля
        $stringFields = [
            'name', 'article', 'supplier_article', 'manufacturer', 'vendor',
            'ean13', 'upc', 'currency', 'balance', 'url', 'video',
            'short_description', 'description', 'tags',
            'meta_title', 'meta_keywords', 'meta_description', 'slug',
            'unit_price_ratio', 'available_now_text', 'available_later_text',
            'warehouse', 'store_id', 'visibility', 'condition',
        ];
        $fields = [];
        foreach ($stringFields as $f) {
            if (!array_key_exists($f, $_POST)) continue;
            $v = trim((string)$_POST[$f]);
            $fields[$f] = $v === '' ? null : $v;
        }

        // Числовые (float)
        foreach (['price', 'wholesale_price', 'old_price', 'discount_amount', 'discount_percent',
                  'price_rrc_uah', 'ecotax', 'width', 'height', 'depth', 'weight', 'delivery_addcost'] as $f) {
            if (!array_key_exists($f, $_POST)) continue;
            $v = str_replace(',', '.', trim((string)$_POST[$f]));
            $fields[$f] = ($v !== '' && is_numeric($v)) ? (float)$v : null;
        }

        // Целые
        foreach (['tax_id', 'quantity', 'min_quantity'] as $f) {
            if (!array_key_exists($f, $_POST)) continue;
            $v = trim((string)$_POST[$f]);
            $fields[$f] = ($v !== '' && is_numeric($v)) ? (int)$v : null;
        }

        // Даты
        foreach (['discount_from', 'discount_to', 'available_date', 'product_created_at'] as $f) {
            if (!array_key_exists($f, $_POST)) continue;
            $v = trim((string)$_POST[$f]);
            $fields[$f] = preg_match('/^\d{4}-\d{2}-\d{2}$/', $v) ? $v : null;
        }

        // Boolean-чекбоксы (только если пришёл хотя бы hidden с _submit)
        if (!empty($_POST['_bool_submitted'])) {
            foreach (['available', 'active', 'online_only', 'on_sale', 'available_for_order',
                      'action_when_out_of_stock', 'advanced_stock_management', 'depends_on_stock',
                      'customizable', 'uploadable_files', 'text_fields'] as $f) {
                $fields[$f] = !empty($_POST[$f]) ? 1 : 0;
            }
        }

        if (!empty($p['preferred_offer_id'])) foreach (\App\PreferredOffer::FIELDS as $field) unset($fields[$field]);
        $fields['is_edited'] = 1;

        // Автогенерация slug если пустой
        if (empty($fields['slug']) && !empty($fields['name'])) {
            $fields['slug'] = self::slugify($fields['name']);
        }

        if (!Auth::isAdmin()) {
            DB::insert('product_drafts', [
                'product_id' => $id,
                'user_id' => Auth::user()['id'] ?? null,
                'payload' => json_encode($fields, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            ]);
            \App\WorkflowService::markChanged($id, (int)(Auth::user()['id'] ?? 0), 'draft_saved');
            \App\AuditLogger::log('product_draft_create', 'product', $id, ['fields' => array_keys($fields)]);
            flash('notice', 'Изменения сохранены как черновик и ожидают модерации администратора.');
            redirect('/product/' . $id);
        }

        $this->recordManualHistory($id, $p, $fields);
        DB::update('products', $fields, 'id = :id', ['id' => $id]);
        \App\WorkflowService::markChanged($id, (int)(Auth::user()['id'] ?? 0), 'product_update');
        $feedsOk = $this->refreshPublicFeeds($id);
        \App\AuditLogger::log('product_update', 'product', $id, ['fields' => array_keys($fields)]);
        \App\WebhookService::dispatch('product.updated', ['product_id' => $id, 'fields' => array_keys($fields)]);
        flash('notice', __('Changes saved'));
        if (!$feedsOk) flash('error', __('Public feeds not refreshed'));
        redirect('/product/' . $id);
    }

    public function preferredOffer(array $args): void
    {
        Auth::requireAdmin(); csrf_check();
        $id=(int)$args['id']; $offer=(int)($_POST['offer_id']??0);
        DB::tx(function() use ($id,$offer) {
            // Lock in a fixed order to serialize competing source selections.
            $rows=DB::fetchAll('SELECT id,preferred_offer_id,is_deleted FROM products WHERE id IN (:a,:b) ORDER BY id FOR UPDATE', ['a'=>$id,'b'=>$offer]);
            $by=[]; foreach($rows as $r) $by[(int)$r['id']]=$r;
            if (!isset($by[$id]) || $by[$id]['is_deleted']) { http_response_code(404); exit('Not found'); }
            if ($offer && ($offer===$id || !isset($by[$offer]) || $by[$offer]['is_deleted'] || $by[$offer]['preferred_offer_id'] || DB::fetch('SELECT id FROM products WHERE preferred_offer_id=:i LIMIT 1',['i'=>$id]))) {
                flash('notice', __('Invalid preferred offer')); redirect('/product/'.$id);
            }
            DB::update('products',['preferred_offer_id'=>$offer?:null, 'updated_at'=>date('Y-m-d H:i:s')],'id=:i',['i'=>$id]);
        });
        $ownSupplier=(int)DB::fetch('SELECT supplier_id FROM products WHERE id=:i',['i'=>$id])['supplier_id'];
        (new \App\ExportFeedService($this->config))->rebuildSupplierFeeds($ownSupplier);
        \App\CacheService::forgetPrefix('dashboard');
        \App\WorkflowService::markChanged($id, (int)(Auth::user()['id'] ?? 0), 'preferred_offer_update');
        \App\AuditLogger::log('preferred_offer_update','product',$id,['offer_id'=>$offer?:null]);
        flash('notice',__('Changes saved')); redirect('/product/'.$id);
    }

    public function updateParams(array $args): void
    {
        csrf_check();
        $id = (int)$args['id'];
        if (!DB::fetch('SELECT id FROM products WHERE id=:i AND is_deleted=0', ['i'=>$id])) { http_response_code(404); exit('Not found'); }
        $names  = $_POST['pname']  ?? [];
        $values = $_POST['pvalue'] ?? [];
        if (!is_array($names) || !is_array($values) || count($names) > 200) { http_response_code(422); exit('Invalid characteristics'); }
        DB::tx(function () use ($id, $names, $values) {
            DB::q('DELETE FROM product_params WHERE product_id = :i', ['i' => $id]);
            $sort = 0;
            foreach ($names as $k => $n) {
                $n = trim((string)$n);
                $v = trim((string)($values[$k] ?? ''));
                if ($n === '') continue;
                DB::insert('product_params', [
                    'product_id' => $id,
                    'name'       => mb_substr($n, 0, 191),
                    'value'      => $v,
                    'sort'       => $sort++,
                ]);
            }
            DB::q('UPDATE products SET is_edited = 1, params_edited = 1 WHERE id = :i', ['i' => $id]);
        });
        $feedsOk = $this->refreshPublicFeeds($id);
        \App\WorkflowService::markChanged($id, (int)(Auth::user()['id'] ?? 0), 'product_params_update');
        \App\AuditLogger::log('product_params_update', 'product', $id);
        flash('notice', __('Params updated'));
        if (!$feedsOk) flash('error', __('Public feeds not refreshed'));
        redirect('/product/' . $id);
    }

    public function updateImages(array $args): void
    {
        csrf_check();
        $id = (int)$args['id'];
        $urls = $_POST['image_url'] ?? [];
        DB::tx(function () use ($id, $urls) {
            DB::q('DELETE FROM product_images WHERE product_id = :i', ['i' => $id]);
            $sort = 0;
            $first = '';
            foreach ($urls as $u) {
                $u = trim((string)$u);
                if ($u === '') continue;
                DB::insert('product_images', [
                    'product_id' => $id,
                    'url'        => mb_substr($u, 0, 1000),
                    'sort'       => $sort++,
                ]);
                if ($first === '') $first = $u;
            }
            DB::q('UPDATE products SET image = :m, is_edited = 1 WHERE id = :i', ['i' => $id, 'm' => $first ?: null]);
        });
        $feedsOk = $this->refreshPublicFeeds($id);
        \App\WorkflowService::markChanged($id, (int)(Auth::user()['id'] ?? 0), 'product_images_update');
        \App\AuditLogger::log('product_images_update', 'product', $id);
        flash('notice', __('Photos updated'));
        if (!$feedsOk) flash('error', __('Public feeds not refreshed'));
        redirect('/product/' . $id);
    }


    public function updateTranslations(array $args): void
    {
        csrf_check();
        $id = (int)$args['id'];
        foreach (['uk','ru','en'] as $lang) {
            $name = trim((string)($_POST['tr_name'][$lang] ?? ''));
            $short = trim((string)($_POST['tr_short'][$lang] ?? ''));
            $desc = trim((string)($_POST['tr_desc'][$lang] ?? ''));
            if ($name === '' && $short === '' && $desc === '') {
                DB::q('DELETE FROM product_translations WHERE product_id=:p AND lang=:l', ['p'=>$id, 'l'=>$lang]);
                continue;
            }
            $exists = DB::fetch('SELECT id FROM product_translations WHERE product_id = :p AND lang = :l', ['p' => $id, 'l' => $lang]);
            $data = ['name' => $name ?: null, 'short_description' => $short ?: null, 'description' => $desc ?: null, 'updated_at' => date('Y-m-d H:i:s')];
            if ($exists) DB::update('product_translations', $data, 'id = :id', ['id' => (int)$exists['id']]);
            else DB::insert('product_translations', ['product_id' => $id, 'lang' => $lang] + $data);
        }
        $feedsOk = $this->refreshPublicFeeds($id);
        \App\WorkflowService::markChanged($id, (int)(Auth::user()['id'] ?? 0), 'product_translations_update');
        \App\AuditLogger::log('product_translations_update', 'product', $id);
        flash('notice', __('Translations saved'));
        if (!$feedsOk) flash('error', __('Public feeds not refreshed'));
        redirect('/product/' . $id);
    }

    /**
     * Auto-detects the source language of the text sent from the open form (so unsaved edits are
     * respected) and returns machine-translated drafts for the other two supported languages.
     * Front-end decides whether to fill empty fields only or overwrite everything.
     */
    public function autoTranslate(array $args): void
    {
        csrf_check();
        $id = (int)$args['id'];
        $name  = trim((string)($_POST['name'] ?? ''));
        $short = trim((string)($_POST['short_description'] ?? ''));
        $desc  = trim((string)($_POST['description'] ?? ''));

        if ($name === '' && $short === '' && $desc === '') {
            json_response(['ok' => false, 'error' => __('Nothing to translate')], 422);
        }

        if (mb_strlen($name.$short.$desc)>12000) json_response(['ok'=>false,'error'=>__('Translation too long')],422);
        set_time_limit(180);
        $sourceSample = $name . ' ' . $short . ' ' . mb_substr($desc, 0, 400);
        $requestedSource = (string)($_POST['source_language'] ?? 'auto');
        $source = in_array($requestedSource, ['uk','ru','en'], true) ? $requestedSource : \App\TranslationService::detect($sourceSample);
        $targets = array_diff(['uk', 'ru', 'en'], [$source]);

        $result = ['ok' => true, 'source' => $source, 'translations' => []];
        foreach ($targets as $lang) {
            $result['translations'][$lang] = [
                'name'              => $name  !== '' ? \App\TranslationService::translate($name, $source, $lang)  : '',
                'short_description' => $short !== '' ? \App\TranslationService::translate($short, $source, $lang) : '',
                'description'       => $desc  !== '' ? \App\TranslationService::translate($desc, $source, $lang)  : '',
            ];
            if (in_array(null, $result['translations'][$lang], true)) {
                json_response(['ok' => false, 'error' => __('Auto translate unavailable')], 502);
            }
        }
        // The source language's own card can just mirror the original text as-is.
        $result['translations'][$source] = ['name' => $name, 'short_description' => $short, 'description' => $desc];

        \App\AuditLogger::log('product_auto_translate', 'product', $id, ['source' => $source, 'targets' => array_values($targets)]);
        json_response($result);
    }

    private function recordManualHistory(int $id, array $old, array $fields): void
    {
        foreach (['price','old_price','quantity','balance','available'] as $field) {
            if (!array_key_exists($field, $fields)) continue;
            $ov = $old[$field] ?? null; $nv = $fields[$field];
            if ((string)$ov === (string)$nv) continue;
            DB::insert('product_history', [
                'product_id' => $id,
                'supplier_id' => (int)$old['supplier_id'],
                'field' => $field,
                'old_value' => $ov === null ? null : mb_substr((string)$ov, 0, 255),
                'new_value' => $nv === null ? null : mb_substr((string)$nv, 0, 255),
                'source' => 'manual',
            ]);
        }
    }

    private function refreshPublicFeeds(int $productId): bool
    {
        try {
            (new \App\ExportFeedService($this->config))->rebuildForProduct($productId);
            return true;
        } catch (\Throwable $e) {
            \App\AuditLogger::log('product_feed_refresh_failed', 'product', $productId, ['error'=>mb_substr($e->getMessage(),0,400)]);
            return false;
        }
    }

    /** Транслит + slugify UA/RU → латиница. */
    public static function slugify(string $s): string
    {
        $map = [
            'а'=>'a','б'=>'b','в'=>'v','г'=>'h','ґ'=>'g','д'=>'d','е'=>'e','є'=>'ie','ё'=>'e','ж'=>'zh','з'=>'z',
            'и'=>'y','і'=>'i','ї'=>'i','й'=>'i','к'=>'k','л'=>'l','м'=>'m','н'=>'n','о'=>'o','п'=>'p','р'=>'r',
            'с'=>'s','т'=>'t','у'=>'u','ф'=>'f','х'=>'kh','ц'=>'ts','ч'=>'ch','ш'=>'sh','щ'=>'shch','ъ'=>'','ы'=>'y',
            'ь'=>'','э'=>'e','ю'=>'iu','я'=>'ia','\''=>'','’'=>'','`'=>'',
        ];
        $s = mb_strtolower(trim($s));
        $s = strtr($s, $map);
        $s = preg_replace('/[^a-z0-9]+/u', '-', $s);
        return trim((string)$s, '-');
    }
}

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
        $mappedCount=count(array_filter($cats, static fn($c)=>trim((string)($c['target_category_id']??''))!==''||trim((string)($c['target_category_name']??''))!==''));
        echo view('tools/mappings', $this->vars(['suppliers'=>$suppliers, 'supplierId'=>$sid, 'marketplace'=>(string)($_GET['marketplace'] ?? 'generic'), 'cats'=>$cats, 'mappedCount'=>$mappedCount, 'notice'=>flash('notice')]));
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
            $items = DB::fetchAll("SELECT p.id,p.supplier_id,p.external_id,p.name,p.article,p.vendor,p.ean13,p.price,p.available,s.name supplier_name FROM products p JOIN suppliers s ON s.id=p.supplier_id WHERE p.is_deleted=0 AND p.$kind=:v ORDER BY s.name,p.id", ['v'=>(string)$_GET['val']]);
        }
        echo view('tools/duplicates', $this->vars(['groups'=>$groups, 'items'=>$items, 'notice'=>flash('notice'), 'error'=>flash('error')]));
    }

    public function mergeDuplicate(): void
    {
        csrf_check(); Auth::requireAdmin();
        $target = (int)($_POST['target_id'] ?? 0); $source = (int)($_POST['source_id'] ?? 0);
        $kind=($_POST['kind']??'')==='article'?'article':'ean13';
        $value=trim((string)($_POST['value']??''));
        if (!$target || !$source || $target===$source || $value==='') { flash('notice','Некорректная группа дублей'); redirect('/duplicates'); }
        try {
            $merged=DB::tx(function() use ($target,$source,$kind,$value) {
                $rows=DB::fetchAll('SELECT * FROM products WHERE id IN (:target,:source) ORDER BY id FOR UPDATE',['target'=>$target,'source'=>$source]);
                $byId=[]; foreach($rows as $row) $byId[(int)$row['id']]=$row;
                if(count($byId)!==2 || (int)$byId[$target]['is_deleted']===1 || (int)$byId[$source]['is_deleted']===1 || !empty($byId[$target]['merged_into_id']) || !empty($byId[$source]['merged_into_id'])) throw new \RuntimeException('Одна из карточек уже недоступна для объединения.');
                $matches=DB::fetchAll("SELECT id FROM products WHERE id IN (:target,:source) AND is_deleted=0 AND $kind=:value FOR UPDATE",['target'=>$target,'source'=>$source,'value'=>$value]);
                if(count($matches)!==2) throw new \RuntimeException('Товары больше не относятся к выбранной группе дублей. Обновите страницу.');
                $keep=$byId[$target]; $remove=$byId[$source];

                $fillFields=['article','supplier_article','manufacturer','vendor','ean13','upc','image','short_description','description','meta_title','meta_keywords','meta_description','slug','url','video'];
                $fill=[];
                foreach($fillFields as $field) if(trim((string)($keep[$field]??''))===''&&trim((string)($remove[$field]??''))!=='') $fill[$field]=$remove[$field];
                if(trim((string)($remove['tags']??''))!=='') {
                    $tags=[];
                    foreach(array_merge(explode(',',(string)($keep['tags']??'')),explode(',',(string)$remove['tags'])) as $tag) {
                        $tag=trim($tag); if($tag==='') continue;
                        $key=mb_strtolower($tag,'UTF-8'); if(!isset($tags[$key])) $tags[$key]=$tag;
                    }
                    if($tags) $fill['tags']=implode(', ',array_values($tags));
                }
                if($fill) DB::update('products',$fill,'id=:id',['id'=>$target]);

                $targetImages=DB::fetchAll('SELECT url,sort FROM product_images WHERE product_id=:id',['id'=>$target]);
                $imageUrls=[]; $nextImageSort=0;
                foreach($targetImages as $image){$imageUrls[trim((string)$image['url'])]=true;$nextImageSort=max($nextImageSort,(int)$image['sort']+1);}
                $imageCount=0;
                foreach(DB::fetchAll('SELECT id,url FROM product_images WHERE product_id=:id ORDER BY sort,id',['id'=>$source]) as $image){
                    $url=trim((string)$image['url']);
                    if(isset($imageUrls[$url])) DB::q('DELETE FROM product_images WHERE id=:id',['id'=>(int)$image['id']]);
                    else {DB::update('product_images',['product_id'=>$target,'sort'=>$nextImageSort++],'id=:id',['id'=>(int)$image['id']]);$imageUrls[$url]=true;$imageCount++;}
                }

                $targetParams=DB::fetchAll('SELECT name,value,sort FROM product_params WHERE product_id=:id',['id'=>$target]);
                $paramKeys=[]; $nextParamSort=0;
                foreach($targetParams as $param){$paramKeys[mb_strtolower(trim((string)$param['name'])."\0".trim((string)$param['value']),'UTF-8')]=true;$nextParamSort=max($nextParamSort,(int)$param['sort']+1);}
                $paramCount=0;
                foreach(DB::fetchAll('SELECT id,name,value FROM product_params WHERE product_id=:id ORDER BY sort,id',['id'=>$source]) as $param){
                    $key=mb_strtolower(trim((string)$param['name'])."\0".trim((string)$param['value']),'UTF-8');
                    if(isset($paramKeys[$key])) DB::q('DELETE FROM product_params WHERE id=:id',['id'=>(int)$param['id']]);
                    else {DB::update('product_params',['product_id'=>$target,'sort'=>$nextParamSort++],'id=:id',['id'=>(int)$param['id']]);$paramKeys[$key]=true;$paramCount++;}
                }

                $targetFeatures=DB::fetchAll('SELECT name,value,position FROM product_features WHERE product_id=:id',['id'=>$target]);
                $featureKeys=[]; $nextFeaturePosition=0;
                foreach($targetFeatures as $feature){$featureKeys[mb_strtolower(trim((string)$feature['name'])."\0".trim((string)$feature['value']),'UTF-8')]=true;$nextFeaturePosition=max($nextFeaturePosition,(int)$feature['position']+1);}
                $featureCount=0;
                foreach(DB::fetchAll('SELECT id,name,value FROM product_features WHERE product_id=:id ORDER BY position,id',['id'=>$source]) as $feature){
                    $key=mb_strtolower(trim((string)$feature['name'])."\0".trim((string)$feature['value']),'UTF-8');
                    if(isset($featureKeys[$key])) DB::q('DELETE FROM product_features WHERE id=:id',['id'=>(int)$feature['id']]);
                    else {DB::update('product_features',['product_id'=>$target,'position'=>$nextFeaturePosition++],'id=:id',['id'=>(int)$feature['id']]);$featureKeys[$key]=true;$featureCount++;}
                }

                foreach(DB::fetchAll('SELECT * FROM product_translations WHERE product_id=:id ORDER BY lang',['id'=>$source]) as $translation){
                    $targetTranslation=DB::fetch('SELECT * FROM product_translations WHERE product_id=:id AND lang=:lang',['id'=>$target,'lang'=>$translation['lang']]);
                    if(!$targetTranslation) DB::update('product_translations',['product_id'=>$target],'id=:id',['id'=>(int)$translation['id']]);
                    else {
                        $trFill=[];
                        foreach(['name','short_description','description'] as $field) if(trim((string)($targetTranslation[$field]??''))===''&&trim((string)($translation[$field]??''))!=='') $trFill[$field]=$translation[$field];
                        if($trFill) DB::update('product_translations',$trFill,'id=:id',['id'=>(int)$targetTranslation['id']]);
                        DB::q('DELETE FROM product_translations WHERE id=:id',['id'=>(int)$translation['id']]);
                    }
                }
                $sourceExportJobs=array_map('intval',array_column(DB::fetchAll('SELECT export_job_id FROM export_job_products WHERE product_id=:source',['source'=>$source]),'export_job_id'));
                DB::q('UPDATE product_history SET product_id=:target WHERE product_id=:source',['target'=>$target,'source'=>$source]);
                DB::q('UPDATE product_drafts SET product_id=:target WHERE product_id=:source',['target'=>$target,'source'=>$source]);
                DB::q('INSERT IGNORE INTO export_job_products (export_job_id,product_id) SELECT export_job_id,:target FROM export_job_products WHERE product_id=:source',['target'=>$target,'source'=>$source]);
                DB::q('DELETE FROM export_job_products WHERE product_id=:source',['source'=>$source]);
                DB::q('UPDATE products SET preferred_offer_id=:new_target WHERE preferred_offer_id=:old_source AND id<>:target_id AND id<>:source_id',['new_target'=>$target,'old_source'=>$source,'target_id'=>$target,'source_id'=>$source]);
                if((int)($keep['preferred_offer_id']??0)===$source) DB::update('products',['preferred_offer_id'=>null],'id=:id',['id'=>$target]);
                elseif(empty($keep['preferred_offer_id'])&&!empty($remove['preferred_offer_id'])&&(int)$remove['preferred_offer_id']!==$target) {
                    $offer=DB::fetch('SELECT id FROM products WHERE id=:id AND is_deleted=0',['id'=>(int)$remove['preferred_offer_id']]);
                    if($offer) DB::update('products',['preferred_offer_id'=>(int)$offer['id']],'id=:id',['id'=>$target]);
                }
                DB::update('products',['is_deleted'=>1,'available'=>0,'merged_into_id'=>$target],'id=:id',['id'=>$source]);
                DB::q('UPDATE products SET merged_into_id=:new_target WHERE merged_into_id=:old_source',['new_target'=>$target,'old_source'=>$source]);
                return ['images'=>$imageCount,'params'=>$paramCount,'features'=>$featureCount,'supplier_ids'=>array_values(array_unique([(int)$keep['supplier_id'],(int)$remove['supplier_id']])),'source_export_jobs'=>$sourceExportJobs];
            });
            \App\AuditLogger::log('product_duplicate_merge','product',$target,['source'=>$source,'group_kind'=>$kind,'group_value'=>$value]+$merged);
            $feedsOk=true;
            $feedService=new ExportFeedService($this->config); $feedErrors=[];
            foreach($merged['supplier_ids'] as $supplierId) {
                try { $feedService->rebuildSupplierFeeds((int)$supplierId); }
                catch(\Throwable $feedError) { $feedsOk=false; $feedErrors[]=$feedError->getMessage(); }
            }
            foreach($merged['source_export_jobs'] as $jobId) {
                try {
                    $job=DB::fetch('SELECT * FROM export_jobs WHERE id=:id AND public_enabled=1',['id'=>(int)$jobId]);
                    if($job) $feedService->rebuildJob($job);
                } catch(\Throwable $feedError) { $feedsOk=false; $feedErrors[]=$feedError->getMessage(); }
            }
            if(!$feedsOk) \App\AuditLogger::log('product_duplicate_feed_refresh_failed','product',$target,['source'=>$source,'errors'=>array_slice(array_map(static fn($e)=>mb_substr($e,0,200),$feedErrors),0,10)]);
            flash('notice','Дубликаты объединены; данные, история и черновики перенесены.');
            if(!$feedsOk) flash('error',__('Public feeds not refreshed'));
        } catch(\Throwable $e) { flash('error','Не удалось объединить товары: '.$e->getMessage()); }
        redirect('/duplicates?kind='.rawurlencode($kind).'&val='.rawurlencode($value));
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
        \App\WebhookService::resetActiveHooksCache();
        \App\AuditLogger::log('webhook_create', 'webhook'); flash('notice','Webhook сохранён'); redirect('/webhooks');
    }

    public function retryWebhooks(): void
    {
        csrf_check(); Auth::requireAdmin();
        $processed=\App\WebhookService::retryPending(100);
        flash('notice','Запущено попыток доставки вебхуков: '.$processed);
        redirect('/webhooks');
    }

    public function deleteWebhook(array $args): void
    {
        csrf_check(); Auth::requireAdmin(); $id=(int)$args['id'];
        DB::q('DELETE FROM webhooks WHERE id=:i', ['i'=>$id]);
        \App\WebhookService::resetActiveHooksCache();
        \App\AuditLogger::log('webhook_delete', 'webhook', $id); flash('notice','Webhook удалён'); redirect('/webhooks');
    }

    public function drafts(): void
    {
        Auth::requireAdmin();
        $drafts = DB::fetchAll('SELECT d.*, p.name AS product_name, u.login FROM product_drafts d LEFT JOIN products p ON p.id=d.product_id LEFT JOIN users u ON u.id=d.user_id ORDER BY d.created_at DESC LIMIT 200');
        echo view('tools/drafts', $this->vars(['drafts'=>$drafts, 'notice'=>flash('notice'), 'error'=>flash('error')]));
    }

    public function reviewDraft(array $args): void
    {
        csrf_check(); Auth::requireAdmin();
        $id=(int)$args['id']; $approve=(string)($_POST['decision']??'')==='approve'; $productId=0; $draftUserId=0; $finalStatus='rejected'; $pipelineParams=[];
        $allowed=['name','article','supplier_article','manufacturer','vendor','ean13','upc','currency','balance','url','video','short_description','description','tags','meta_title','meta_keywords','meta_description','slug','unit_price_ratio','available_now_text','available_later_text','warehouse','store_id','visibility','condition','price','wholesale_price','old_price','discount_amount','discount_percent','price_rrc_uah','ecotax','width','height','depth','weight','delivery_addcost','tax_id','quantity','min_quantity','discount_from','discount_to','available_date','product_created_at','available','active','online_only','on_sale','available_for_order','action_when_out_of_stock','advanced_stock_management','depends_on_stock','customizable','uploadable_files','text_fields','is_edited'];
        $found=DB::tx(function() use($id,$approve,$allowed,&$productId,&$draftUserId,&$finalStatus,&$pipelineParams): bool {
            $draft=DB::fetch("SELECT * FROM product_drafts WHERE id=:id AND status='pending' FOR UPDATE",['id'=>$id]);
            if(!$draft) return false;
            $productId=(int)$draft['product_id'];
            $draftUserId=(int)($draft['user_id']??0);
            $raw=json_decode((string)$draft['payload'],true);
            $payload=[];
            if(is_array($raw)) foreach($raw as $field=>$value) if(in_array((string)$field,$allowed,true)&&(is_scalar($value)||$value===null)) $payload[(string)$field]=$value;
            if(is_array($raw)&&is_array($raw['_pipeline_params']??null)) $pipelineParams=$raw['_pipeline_params'];
            $product=DB::fetch('SELECT id FROM products WHERE id=:id AND is_deleted=0',['id'=>$productId]);
            if($approve&&$payload&&$product) {
                DB::update('products',$payload,'id=:id',['id'=>$productId]);
                if($pipelineParams) {
                    DB::q('DELETE FROM product_params WHERE product_id=:id',['id'=>$productId]);
                    foreach(array_slice($pipelineParams,0,80) as $sort=>$row) if(is_array($row)&&trim((string)($row['name']??''))!=='') DB::insert('product_params',['product_id'=>$productId,'name'=>mb_substr(trim((string)$row['name']),0,191),'value'=>mb_substr((string)($row['value']??''),0,1000),'sort'=>$sort]);
                    DB::q('UPDATE products SET params_edited=1 WHERE id=:id',['id'=>$productId]);
                }
                $finalStatus='approved';
            }
            DB::update('product_drafts',['status'=>$finalStatus,'reviewed_at'=>date('Y-m-d H:i:s'),'reviewed_by'=>Auth::user()['id']??null],'id=:id AND status=\'pending\'',['id'=>$id]);
            return true;
        });
        if(!$found) { flash('notice',__('Draft not found')); redirect('/drafts'); }
        $feedsOk=true;
        if($finalStatus==='approved') {
            \App\WorkflowService::markChanged($productId,$draftUserId ?: (int)(Auth::user()['id']??0),'draft_approved');
            try { (new ExportFeedService($this->config))->rebuildForProduct($productId); }
            catch(\Throwable $feedError) { $feedsOk=false; \App\AuditLogger::log('product_feed_refresh_failed','product',$productId,['source'=>'draft_approval','error'=>mb_substr($feedError->getMessage(),0,400)]); }
            \App\WebhookService::dispatch('product.updated',['product_id'=>$productId,'source'=>'draft_approval']);
        }
        \App\AuditLogger::log('product_draft_'.$finalStatus,'product_draft',$id,['product_id'=>$productId]);
        flash('notice',$finalStatus==='approved'?__('Draft approved'):__('Draft rejected'));
        if(!$feedsOk) flash('error',__('Public feeds not refreshed'));
        redirect('/drafts');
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

    public function inventory(): void
    {
        $supplierId=max(0,(int)($_GET['supplier']??0));
        $status=(string)($_GET['status']??'exceptions');
        if(!in_array($status,['exceptions','out','low','unavailable','inconsistent','all'],true)) $status='exceptions';
        $search=trim((string)($_GET['q']??''));
        $suppliers=DB::fetchAll('SELECT id,name FROM suppliers ORDER BY name');
        $summary=DB::fetch("SELECT COUNT(*) total,
            SUM(CASE WHEN p.quantity<=0 THEN 1 ELSE 0 END) out_of_stock,
            SUM(CASE WHEN p.quantity>0 AND p.quantity<=p.min_quantity THEN 1 ELSE 0 END) low_stock,
            SUM(CASE WHEN p.quantity>0 AND p.available=0 THEN 1 ELSE 0 END) unavailable_with_stock,
            SUM(CASE WHEN p.quantity<=0 AND p.available=1 THEN 1 ELSE 0 END) available_without_stock
            FROM effective_products p WHERE p.is_deleted=0")??[];
        $where=['p.is_deleted=0']; $params=[];
        if($supplierId>0){$where[]='p.supplier_id=:supplier';$params['supplier']=$supplierId;}
        if($search!==''){$where[]='(p.name LIKE :q1 OR p.article LIKE :q2 OR p.vendor LIKE :q3)';$like='%'.$search.'%';$params+=['q1'=>$like,'q2'=>$like,'q3'=>$like];}
        $statusWhere=match($status){
            'out'=>'p.quantity<=0',
            'low'=>'p.quantity>0 AND p.quantity<=p.min_quantity',
            'unavailable'=>'p.quantity>0 AND p.available=0',
            'inconsistent'=>'p.quantity<=0 AND p.available=1',
            'all'=>'1=1',
            default=>'p.quantity<=p.min_quantity OR (p.quantity>0 AND p.available=0) OR (p.quantity<=0 AND p.available=1)',
        };
        $where[]='('.$statusWhere.')';
        $whereSql=implode(' AND ',$where);
        $totalRows=(int)(DB::fetch('SELECT COUNT(*) AS c FROM effective_products p JOIN suppliers s ON s.id=p.supplier_id WHERE '.$whereSql,$params)['c']??0);
        $perPage=100; $totalPages=max(1,(int)ceil($totalRows/$perPage));
        $page=min($totalPages,max(1,(int)($_GET['page']??1))); $offset=($page-1)*$perPage;
        $trendJoin="LEFT JOIN (
            SELECT product_id,COUNT(*) observations,MIN(snapshot_date) first_day,MAX(snapshot_date) last_day
            FROM inventory_snapshots WHERE snapshot_date>=DATE_SUB(CURDATE(),INTERVAL 30 DAY) GROUP BY product_id
        ) trend ON trend.product_id=COALESCE(p.preferred_offer_id,p.id)
        LEFT JOIN inventory_snapshots snap_first ON snap_first.product_id=trend.product_id AND snap_first.snapshot_date=trend.first_day
        LEFT JOIN inventory_snapshots snap_latest ON snap_latest.product_id=trend.product_id AND snap_latest.snapshot_date=trend.last_day";
        $rows=DB::fetchAll('SELECT p.id,p.name,p.article,p.vendor,p.supplier_id,p.quantity,p.min_quantity,p.balance,p.available,p.warehouse,s.name supplier_name,trend.observations,trend.first_day,trend.last_day,snap_first.quantity first_quantity,snap_latest.quantity latest_quantity FROM effective_products p JOIN suppliers s ON s.id=p.supplier_id '.$trendJoin.' WHERE '.$whereSql.' ORDER BY (p.quantity<=0) DESC,p.quantity ASC,p.name ASC LIMIT '.$perPage.' OFFSET '.$offset,$params);
        foreach($rows as &$row){
            $row['cover_days']=null;
            if((int)($row['observations']??0)>=4 && !empty($row['first_day']) && !empty($row['last_day'])){
                $days=(int)(new \DateTimeImmutable((string)$row['first_day']))->diff(new \DateTimeImmutable((string)$row['last_day']))->format('%a');
                $netDecrease=(int)($row['first_quantity']??0)-(int)($row['latest_quantity']??0);
                if($days>=7 && $netDecrease>0) $row['cover_days']=(int)ceil(max(0,(int)$row['quantity'])*$days/$netDecrease);
            }
        }
        unset($row);
        echo view('tools/inventory',$this->vars(['rows'=>$rows,'summary'=>$summary,'suppliers'=>$suppliers,'supplierId'=>$supplierId,'status'=>$status,'search'=>$search,'totalRows'=>$totalRows,'page'=>$page,'totalPages'=>$totalPages,'perPage'=>$perPage]));
    }

    public function quality(): void
    {
        $supplierId=max(0,(int)($_GET['supplier']??0));
        $maxScore=min(99,max(0,(int)($_GET['max_score']??70)));
        $search=trim((string)($_GET['q']??''));
        $suppliers=DB::fetchAll('SELECT id,name FROM suppliers ORDER BY name');
        $where=['p.is_deleted=0']; $params=[];
        if($supplierId>0) { $where[]='p.supplier_id=:supplier'; $params['supplier']=$supplierId; }
        if($search!=='') { $where[]='(p.name LIKE :q1 OR p.article LIKE :q2 OR p.vendor LIKE :q3 OR p.ean13 LIKE :q4)'; $like='%'.$search.'%'; $params+=['q1'=>$like,'q2'=>$like,'q3'=>$like,'q4'=>$like]; }
        $conditions="WHERE ".implode(' AND ',$where);
        $summary=DB::fetch("SELECT COUNT(*) total,
            SUM(CASE WHEN p.price IS NULL OR p.price<=0 THEN 1 ELSE 0 END) no_price,
            SUM(CASE WHEN (p.image IS NULL OR TRIM(p.image)='') AND NOT EXISTS (SELECT 1 FROM product_images pi WHERE pi.product_id=p.id) THEN 1 ELSE 0 END) no_image,
            SUM(CASE WHEN p.short_description IS NULL OR TRIM(p.short_description)='' THEN 1 ELSE 0 END) no_short,
            SUM(CASE WHEN p.description IS NULL OR TRIM(p.description)='' THEN 1 ELSE 0 END) no_description,
            SUM(CASE WHEN p.meta_title IS NULL OR TRIM(p.meta_title)='' THEN 1 ELSE 0 END) no_meta_title,
            SUM(CASE WHEN p.meta_description IS NULL OR TRIM(p.meta_description)='' THEN 1 ELSE 0 END) no_meta_description,
            SUM(CASE WHEN (p.article IS NULL OR TRIM(p.article)='') AND (p.ean13 IS NULL OR TRIM(p.ean13)='') THEN 1 ELSE 0 END) no_identifiers
            FROM effective_products p $conditions", $params)??[];
        $score="(CASE WHEN TRIM(p.name)<>'' THEN 10 ELSE 0 END
            + CASE WHEN p.price>0 THEN 10 ELSE 0 END
            + CASE WHEN p.vendor IS NOT NULL AND TRIM(p.vendor)<>'' THEN 8 ELSE 0 END
            + CASE WHEN (p.article IS NOT NULL AND TRIM(p.article)<>'') OR (p.ean13 IS NOT NULL AND TRIM(p.ean13)<>'') THEN 8 ELSE 0 END
            + CASE WHEN (p.image IS NOT NULL AND TRIM(p.image)<>'') OR COALESCE(i.image_count,0)>0 THEN 12 ELSE 0 END
            + CASE WHEN p.short_description IS NOT NULL AND TRIM(p.short_description)<>'' THEN 10 ELSE 0 END
            + CASE WHEN p.description IS NOT NULL AND TRIM(p.description)<>'' THEN 18 ELSE 0 END
            + CASE WHEN COALESCE(a.param_count,0)>=3 THEN 12 WHEN COALESCE(a.param_count,0)>0 THEN 6 ELSE 0 END
            + CASE WHEN p.meta_title IS NOT NULL AND TRIM(p.meta_title)<>'' THEN 5 ELSE 0 END
            + CASE WHEN p.meta_description IS NOT NULL AND TRIM(p.meta_description)<>'' THEN 5 ELSE 0 END
            + CASE WHEN p.tags IS NOT NULL AND TRIM(p.tags)<>'' THEN 2 ELSE 0 END)";
        $query="SELECT p.id,p.supplier_id,p.external_id,p.name,p.article,p.ean13,p.vendor,p.price,p.image,p.short_description,p.description,p.meta_title,p.meta_description,p.tags,p.category_external_id,s.name supplier_name,COALESCE(a.param_count,0) param_count,COALESCE(i.image_count,0) image_count,$score quality_score
            FROM effective_products p JOIN suppliers s ON s.id=p.supplier_id
            LEFT JOIN (SELECT product_id,COUNT(*) param_count FROM product_params GROUP BY product_id) a ON a.product_id=p.id
            LEFT JOIN (SELECT product_id,COUNT(*) image_count FROM product_images GROUP BY product_id) i ON i.product_id=p.id
            $conditions HAVING quality_score<=:max_score ORDER BY quality_score ASC,p.updated_at DESC,p.id DESC LIMIT 300";
        $rows=DB::fetchAll($query,$params+['max_score'=>$maxScore]);
        foreach($rows as &$row) {
            $row['issues']=[];
            foreach([['price',empty($row['price'])||((float)$row['price']<=0)],['vendor',trim((string)$row['vendor'])===''],['identifier',trim((string)$row['article'])===''&&trim((string)$row['ean13'])===''],['image',trim((string)$row['image'])===''&&(int)$row['image_count']===0],['short_description',trim((string)$row['short_description'])===''],['description',trim((string)$row['description'])===''],['attributes',(int)$row['param_count']===0],['meta_title',trim((string)$row['meta_title'])===''],['meta_description',trim((string)$row['meta_description'])===''],['tags',trim((string)$row['tags'])==='']] as [$issue,$missing]) if($missing) $row['issues'][]=$issue;
        }
        unset($row);
        echo view('tools/quality',$this->vars(['rows'=>$rows,'summary'=>$summary,'suppliers'=>$suppliers,'supplierId'=>$supplierId,'maxScore'=>$maxScore,'search'=>$search]));
    }

    public function processImages(): void
    {
        csrf_check(); Auth::requireAdmin();
        $limit = min(200, max(1, (int)($_POST['limit'] ?? 50)));
        $localPattern=rtrim(base_url('/media/images/'),'/').'/%';
        $rows = DB::fetchAll("SELECT id,image FROM products WHERE is_deleted=0 AND image LIKE 'http%' AND image NOT LIKE :local ORDER BY id LIMIT $limit",['local'=>$localPattern]);
        $dir = dirname(__DIR__, 2) . '/public/media/images';
        $done=0; $failed=0; $skipped=0; $processedUrls=[]; $failedUrls=[];
        foreach ($rows as $r) {
            try {
                $url=(string)$r['image'];
                if(isset($failedUrls[$url])) { $failed++; continue; }
                $result=$processedUrls[$url]??\App\ImageProcessor::process($url,$dir);
                $processedUrls[$url]=$result;
                $updated=DB::update('products',['image'=>base_url($result['url'])],'id=:id AND image=:old',['id'=>(int)$r['id'],'old'=>$url]);
                if($updated) $done++; else $skipped++;
            } catch (\Throwable $e) {
                $failedUrls[(string)$r['image']]=true; $failed++;
            }
        }
        \App\AuditLogger::log('images_process','products',null,['processed'=>$done,'failed'=>$failed,'skipped'=>$skipped,'limit'=>$limit]);
        flash('notice',sprintf(__('Images processed summary'),$done,$failed,$skipped));
        redirect('/excel');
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

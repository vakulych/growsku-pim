<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Auth;
use App\DB;

final class SuppliersController
{
    public function __construct(private array $config) {}

    public function index(): void
    {
        $suppliers = DB::fetchAll('SELECT s.*, u.login AS uploader FROM suppliers s LEFT JOIN users u ON u.id = s.imported_by ORDER BY s.imported_at DESC');
        $reviews=DB::fetchAll("SELECT l.*,s.name AS supplier_name FROM sync_logs l LEFT JOIN suppliers s ON s.id=l.supplier_id WHERE l.status='review' ORDER BY l.started_at ASC LIMIT 100");
        foreach($reviews as &$review) $review['summary']=json_decode((string)$review['preview_summary'],true)?:[];
        unset($review);
        \App\SupplierImportQueue::kickPending();
        $jobs = \App\SupplierImportQueue::jobs(12);
        echo view('suppliers/index', [
            'app_name'  => $this->config['app_name'],
            'suppliers' => $suppliers,
            'reviews'   => $reviews,
            'jobs'      => $jobs,
            'user'      => Auth::user(),
            'notice'    => flash('notice'),
            'error'     => flash('error'),
        ]);
    }

    public function upload(): void
    {
        csrf_check();
        $name = trim((string)($_POST['name'] ?? ''));
        if ($name === '') { flash('error', __('Enter supplier name')); redirect('/suppliers'); }
        $sourceUrl = trim((string)($_POST['source_url'] ?? ''));
        $fileError = (int)($_FILES['xml']['error'] ?? UPLOAD_ERR_NO_FILE);
        $hasFile = $fileError === UPLOAD_ERR_OK;
        if (!$hasFile && $fileError !== UPLOAD_ERR_NO_FILE) {
            flash('error', __('Supplier file upload failed'));
            redirect('/suppliers');
        }
        if (($sourceUrl !== '') === $hasFile) {
            flash('error', __('Supplier choose one source error'));
            redirect('/suppliers');
        }
        if ($sourceUrl !== '' && (!filter_var($sourceUrl, FILTER_VALIDATE_URL) || !in_array(strtolower((string)parse_url($sourceUrl, PHP_URL_SCHEME)), ['http', 'https'], true))) {
            flash('error', __('Invalid supplier URL'));
            redirect('/suppliers');
        }
        $markup = $this->num($_POST['markup_percent'] ?? '0');
        $interval = max(0, (int)($_POST['sync_interval_hours'] ?? 0)) ?: null;

        try {
            if ($sourceUrl !== '') {
                $origName = basename(parse_url($sourceUrl, PHP_URL_PATH) ?: 'supplier-feed.xml') ?: 'supplier-feed.xml';
                $stored = null;
            } else {
                [, $stored, $origName] = $this->obtainXml('');
            }
            $sid = (int)DB::insert('suppliers', [
                'name'            => mb_substr($name, 0, 160),
                'source_url'      => $sourceUrl !== '' ? mb_substr($sourceUrl, 0, 1000) : null,
                'source_filename' => mb_substr($origName, 0, 255),
                'stored_filename' => mb_substr($stored, 0, 255),
                'markup_percent'  => $markup,
                'sync_interval_hours' => $interval,
                'imported_by'     => Auth::user()['id'] ?? null,
            ]);
            $logId = (int)DB::insert('sync_logs', ['supplier_id' => $sid, 'status' => 'running']);
            \App\SupplierImportQueue::enqueue($sid, $logId, 'import', [], $this->config);
            flash('notice', 'Поставщика добавлено. Импорт выполняется в фоне; прогресс виден ниже.');
        } catch (\Throwable $e) {
            if (isset($logId) && $logId) DB::update('sync_logs', ['status' => 'error', 'message' => mb_substr($e->getMessage(), 0, 5000), 'finished_at' => date('Y-m-d H:i:s')], 'id = :id', ['id' => $logId]);
            flash('error', __('Parse error') . $e->getMessage());
        }
        redirect('/suppliers');
    }

    public function jobs(): void
    {
        json_response(['items'=>\App\SupplierImportQueue::jobs(25)]);
    }

    public function delete(array $args): void
    {
        csrf_check();
        $id = (int)$args['id'];
        if (DB::fetch("SELECT id FROM supplier_import_jobs WHERE supplier_id=:id AND status IN ('queued','running') LIMIT 1", ['id'=>$id])) {
            flash('error', 'Поставщика нельзя удалить, пока выполняется импорт.');
            redirect('/suppliers');
        }
        $sup = DB::fetch('SELECT * FROM suppliers WHERE id = :i', ['i' => $id]);
        if ($sup) {
            $file = ($this->config['storage']['uploads']) . '/' . $sup['stored_filename'];
            if ($sup['stored_filename'] && file_exists($file)) @unlink($file);
            DB::q('DELETE FROM suppliers WHERE id = :i', ['i' => $id]);
            \App\AuditLogger::log('supplier_delete', 'supplier', $id, ['name' => $sup['name']]);
            flash('notice', __('Supplier deleted'));
        }
        redirect('/suppliers');
    }

    public function reparse(array $args): void
    {
        csrf_check();
        $id = (int)$args['id'];
        $sup = DB::fetch('SELECT * FROM suppliers WHERE id = :i', ['i' => $id]);
        if (!$sup) { flash('error', __('Supplier not found')); redirect('/suppliers'); }
        if (DB::fetch("SELECT id FROM sync_logs WHERE supplier_id=:id AND status='review' LIMIT 1", ['id'=>$id])) {
            flash('notice', __('Import waiting for review')); redirect('/suppliers');
        }
        if (DB::fetch("SELECT id FROM supplier_import_jobs WHERE supplier_id=:id AND status IN ('queued','running') LIMIT 1", ['id'=>$id])) {
            flash('notice', 'Обновление этого поставщика уже стоит в очереди.'); redirect('/suppliers');
        }
        $file = $this->config['storage']['uploads'] . '/' . basename((string)($sup['stored_filename'] ?? ''));
        if (empty($sup['source_url']) && (!$sup['stored_filename'] || !file_exists($file))) {
            flash('error', __('File not found disk')); redirect('/suppliers');
        }
        try {
            $logId = (int)DB::insert('sync_logs', ['supplier_id' => $id, 'status' => 'running']);
            \App\SupplierImportQueue::enqueue($id, $logId, 'sync', [], $this->config);
            flash('notice', 'Оновлення прайсу поставлено в чергу. Роботу можна продовжувати.');
        } catch (\Throwable $e) {
            if (isset($logId) && $logId) DB::update('sync_logs', ['status' => 'error', 'message' => mb_substr($e->getMessage(), 0, 5000), 'finished_at' => date('Y-m-d H:i:s')], 'id = :id', ['id' => $logId]);
            flash('error', __('Parse error') . $e->getMessage());
        }
        redirect('/suppliers');
    }

    public function settings(array $args): void
    {
        csrf_check();
        $id = (int)$args['id'];
        $sup = DB::fetch('SELECT * FROM suppliers WHERE id = :i', ['i' => $id]);
        if (!$sup) { flash('error', __('Supplier not found')); redirect('/suppliers'); }
        $interval = max(0, (int)($_POST['sync_interval_hours'] ?? 0)) ?: null;
        DB::update('suppliers', [
            'name'                => mb_substr(trim((string)($_POST['name'] ?? $sup['name'])), 0, 160),
            'source_url'          => trim((string)($_POST['source_url'] ?? '')) ?: null,
            'markup_percent'      => $this->num($_POST['markup_percent'] ?? '0'),
            'sync_interval_hours' => $interval,
            'next_sync_at'        => $interval ? date('Y-m-d H:i:s', time() + $interval * 3600) : null,
        ], 'id = :id', ['id' => $id]);
        \App\AuditLogger::log('supplier_settings', 'supplier', $id);
        flash('notice', __('Supplier settings saved'));
        redirect('/suppliers');
    }

    public function mapping(array $args): void
    {
        Auth::requireAdmin();
        $id = (int)$args['id'];
        $supplier = DB::fetch('SELECT * FROM suppliers WHERE id=:id', ['id'=>$id]);
        if (!$supplier) { flash('error', __('Supplier not found')); redirect('/suppliers'); }
        $mapping = $this->supplierMapping($supplier);
        $stored=basename((string)($supplier['stored_filename']??''));
        $feedPath=$stored!==''?$this->config['storage']['uploads'].'/'.$stored:'';
        $headers=$feedPath!==''&&is_file($feedPath)?(new \App\SupplierFeedImporter())->headers($feedPath):[];
        $fields = [
            'id'=>__('Mapping product ID'), 'name'=>__('Name'), 'price'=>__('Price'), 'old_price'=>__('Old price'),
            'available'=>__('Available'), 'balance'=>__('Balance'), 'category'=>__('Category'), 'article'=>__('Article'),
            'vendor'=>__('Brand'), 'description'=>__('Description'), 'url'=>__('Product URL'), 'image'=>__('Image'),
            'images'=>__('Images'), 'currency'=>__('Currency'), 'discount'=>__('Discount'), 'price_rrc_UAH'=>__('Recommended price'),
        ];
        echo view('suppliers/mapping', [
            'app_name'=>$this->config['app_name'], 'user'=>Auth::user(), 'supplier'=>$supplier,
            'mapping'=>$mapping, 'fields'=>$fields, 'headers'=>$headers, 'notice'=>flash('notice'), 'error'=>flash('error'),
        ]);
    }

    public function saveMapping(array $args): void
    {
        csrf_check(); Auth::requireAdmin();
        $id=(int)$args['id'];
        $supplier=DB::fetch('SELECT id FROM suppliers WHERE id=:id',['id'=>$id]);
        if(!$supplier) { flash('error',__('Supplier not found')); redirect('/suppliers'); }
        if(DB::fetch("SELECT id FROM sync_logs WHERE supplier_id=:id AND status='review' LIMIT 1",['id'=>$id])) {
            flash('error',__('Resolve import review before changing mapping')); redirect('/suppliers/'.$id.'/mapping');
        }
        $allowed=['id','name','price','old_price','available','balance','category','article','vendor','description','url','image','images','currency','discount','price_rrc_UAH'];
        $posted=is_array($_POST['mapping']??null)?$_POST['mapping']:[];
        $mapping=[]; $used=[];
        foreach($allowed as $field) {
            $header=trim((string)($posted[$field]??''));
            if($header==='') continue;
            if(mb_strlen($header,'UTF-8')>120 || preg_match('/[\x00-\x1F\x7F]/',$header)) {
                flash('error',__('Mapping header invalid')); redirect('/suppliers/'.$id.'/mapping');
            }
            $key=mb_strtolower(preg_replace('/[^\p{L}\p{N}]+/u','',$header)??$header,'UTF-8');
            if(isset($used[$key])) { flash('error',__('Mapping headers must be unique')); redirect('/suppliers/'.$id.'/mapping'); }
            $used[$key]=true; $mapping[$field]=$header;
        }
        DB::update('suppliers',['field_mapping'=>$mapping?json_encode($mapping,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES):null],'id=:id',['id'=>$id]);
        \App\AuditLogger::log('supplier_field_mapping','supplier',$id,['mapped_fields'=>array_keys($mapping)]);
        flash('notice',__('Supplier mapping saved'));
        redirect('/suppliers/'.$id.'/mapping');
    }

    public function applyImport(array $args): void
    {
        csrf_check(); Auth::requireAdmin();
        $log=DB::fetch("SELECT * FROM sync_logs WHERE id=:i AND status='review'",['i'=>(int)$args['id']]);
        if(!$log) { flash('error',__('Import review missing')); redirect('/suppliers'); }
        $supplier=DB::fetch('SELECT * FROM suppliers WHERE id=:i',['i'=>(int)$log['supplier_id']]);
        if(!$supplier) { flash('error',__('Supplier not found')); redirect('/suppliers'); }
        try {
            DB::update('sync_logs',['status'=>'running','message'=>'Queued for approval'],'id=:id',['id'=>(int)$log['id']]);
            \App\SupplierImportQueue::enqueue((int)$supplier['id'],(int)$log['id'],'approve',['preview_filename'=>(string)$log['preview_filename']],$this->config);
            flash('notice','Застосування імпорту поставлено в чергу.');
        } catch(\Throwable $e) {
            DB::update('sync_logs',['status'=>'review','message'=>'Import needs review'],'id=:id',['id'=>(int)$log['id']]);
            flash('error',__('Parse error').$e->getMessage());
        }
        redirect('/suppliers');
    }

    public function rejectImport(array $args): void
    {
        csrf_check(); Auth::requireAdmin();
        $log=DB::fetch("SELECT * FROM sync_logs WHERE id=:i AND status='review'",['i'=>(int)$args['id']]);
        if(!$log) { flash('error',__('Import review missing')); redirect('/suppliers'); }
        $directory=$this->config['storage']['uploads'];
        \App\SupplierImportReview::remove($directory,(string)$log['preview_filename']);
        $supplier=DB::fetch('SELECT stored_filename,source_url,sync_interval_hours FROM suppliers WHERE id=:i',['i'=>(int)$log['supplier_id']]);
        if(!empty($log['preview_source_filename']) && ($supplier['stored_filename']??'')!==$log['preview_source_filename']) @unlink($directory.'/'.$log['preview_source_filename']);
        DB::update('sync_logs',['status'=>'rejected','message'=>'rejected by reviewer','preview_filename'=>null,'preview_source_filename'=>null,'finished_at'=>date('Y-m-d H:i:s')],'id=:id',['id'=>(int)$log['id']]);
        DB::update('supplier_import_jobs',['status'=>'success','stage'=>'rejected','progress'=>100,'message'=>'Import rejected','finished_at'=>date('Y-m-d H:i:s')],'sync_log_id=:id AND status=\'review\'',['id'=>(int)$log['id']]);
        $interval=(int)($supplier['sync_interval_hours']??0);
        if($interval>0) DB::update('suppliers',['next_sync_at'=>date('Y-m-d H:i:s',time()+$interval*3600)],'id=:id',['id'=>(int)$log['supplier_id']]);
        \App\AuditLogger::log('supplier_import_rejected','supplier',(int)$log['supplier_id'],['review_log_id'=>(int)$log['id']]);
        flash('notice',__('Import review rejected')); redirect('/suppliers');
    }

    private function obtainXml(string $sourceUrl): array
    {
        $storeDir = $this->config['storage']['uploads'];
        if (!is_dir($storeDir)) @mkdir($storeDir, 0775, true);
        if ($sourceUrl !== '') {
            $origName = basename(parse_url($sourceUrl, PHP_URL_PATH) ?: 'supplier.xml') ?: 'supplier.xml';
            $stored = date('Ymd_His') . '_' . bin2hex(random_bytes(4)) . '_' . preg_replace('/[^A-Za-z0-9._-]+/', '_', $origName);
            $finalPath = $storeDir . '/' . $stored;
            $this->downloadToFile($sourceUrl, $finalPath);
            return [$finalPath, $stored, $origName];
        }

        if (empty($_FILES['xml']) || $_FILES['xml']['error'] !== UPLOAD_ERR_OK) {
            flash('error', __('File not uploaded') . ' (' . ($_FILES['xml']['error'] ?? '?') . ')'); redirect('/suppliers');
        }
        $tmp = $_FILES['xml']['tmp_name'];
        $origName = $_FILES['xml']['name'];
        if (filesize($tmp) > ($this->config['upload_max_bytes'] ?? 0)) {
            flash('error', __('File too large')); redirect('/suppliers');
        }
        $stored = date('Ymd_His') . '_' . bin2hex(random_bytes(4)) . '_' . preg_replace('/[^A-Za-z0-9._-]+/', '_', $origName);
        $finalPath = $storeDir . '/' . $stored;
        if (!move_uploaded_file($tmp, $finalPath)) {
            flash('error', __('Could not save file')); redirect('/suppliers');
        }
        return [$finalPath, $stored, $origName];
    }

    private function num($value): float
    {
        $s = str_replace(',', '.', trim((string)$value));
        return is_numeric($s) ? (float)$s : 0.0;
    }

    private function supplierMapping(array $supplier): array
    {
        $mapping=json_decode((string)($supplier['field_mapping']??''),true);
        return is_array($mapping)?$mapping:[];
    }
}

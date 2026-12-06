<?php
declare(strict_types=1);
namespace App\Controllers;
use App\Auth;
use App\DB;
use App\AttributeAI;
final class AttributeAIController
{
    public function __construct(private array $config) {}
    public function settings(): void {
        Auth::requireAdmin();
        echo view('tools/attribute_ai',['user'=>Auth::user(),'notice'=>flash('notice'),'configured'=>AttributeAI::configured(),'rules'=>AttributeAI::setting('rules',AttributeAI::defaults()),'copyRules'=>AttributeAI::setting('copy_rules',AttributeAI::cardDefaults()),'model'=>AttributeAI::setting('model','gemini-2.5-flash'),'examples'=>json_decode(AttributeAI::setting('examples','[]'),true)?:[],'copyExamples'=>json_decode(AttributeAI::setting('copy_examples','[]'),true)?:[]]);
    }
    public function save(): void {
        Auth::requireAdmin();csrf_check();
        $model=trim((string)($_POST['model']??''));$rules=trim((string)($_POST['rules']??''));$copyRules=trim((string)($_POST['copy_rules']??''));
        if(!preg_match('/^gemini-[a-zA-Z0-9.\-]+$/',$model)||mb_strlen($rules)>12000||mb_strlen($copyRules)>12000) {http_response_code(422);exit(__('AI invalid model'));}
        AttributeAI::save('model',$model);AttributeAI::save('rules',$rules);AttributeAI::save('copy_rules',$copyRules);
        if(!empty($_POST['clear_examples']))AttributeAI::save('examples','[]');
        if(!empty($_POST['clear_copy_examples']))AttributeAI::save('copy_examples','[]');
        \App\AuditLogger::log('attribute_ai_settings','settings');flash('notice',__('Changes saved'));redirect('/features/ai');
    }
    public function example(array $args): void {
        Auth::requireAdmin();csrf_check();$id=(int)$args['id'];
        $p=DB::fetch('SELECT name,description FROM products WHERE id=:i AND is_deleted=0',['i'=>$id]);
        if(!$p){http_response_code(404);exit('Not found');}
        $params=DB::fetchAll('SELECT name,value FROM product_params WHERE product_id=:i ORDER BY sort,id',['i'=>$id]);
        if(!$params){flash('notice',__('AI example empty'));redirect('/product/'.$id);}
        $examples=json_decode(AttributeAI::setting('examples','[]'),true)?:[];
        $examples=array_values(array_filter($examples,fn($e)=>(int)($e['product_id']??0)!==$id));
        $examples[]=['product_id'=>$id,'name'=>$p['name'],'attributes'=>array_slice($params,0,40)];
        AttributeAI::save('examples',json_encode(array_slice($examples,-10),JSON_UNESCAPED_UNICODE));
        flash('notice',__('AI example saved'));redirect('/product/'.$id.'#params-form');
    }
    public function cardExample(array $args): void {
        Auth::requireAdmin(); csrf_check(); $id=(int)$args['id'];
        $product=DB::fetch('SELECT name,short_description,description,tags,meta_title,meta_description FROM products WHERE id=:i AND is_deleted=0',['i'=>$id]);
        if(!$product) { http_response_code(404); exit('Not found'); }
        $example=[];
        foreach(['name'=>500,'short_description'=>2000,'description'=>6000,'tags'=>500,'meta_title'=>255,'meta_description'=>500] as $field=>$limit) {
            $value=trim(strip_tags((string)($product[$field]??'')));
            if($value!=='')$example[$field]=mb_substr($value,0,$limit);
        }
        if(count($example)<2) { flash('notice',__('AI card example empty')); redirect('/product/'.$id); }
        $examples=json_decode(AttributeAI::setting('copy_examples','[]'),true)?:[];
        $examples=array_values(array_filter($examples,fn($e)=>(int)($e['product_id']??0)!==$id));
        $examples[]=['product_id'=>$id,'name'=>$product['name'],'card'=>$example];
        AttributeAI::save('copy_examples',json_encode(array_slice($examples,-10),JSON_UNESCAPED_UNICODE|JSON_INVALID_UTF8_SUBSTITUTE));
        flash('notice',__('AI card example saved')); redirect('/product/'.$id);
    }
    public function batchPage(): void {
        Auth::requireAdmin();
        $supplierId=(int)($_GET['supplier']??0);
        $suppliers=DB::fetchAll('SELECT id,name FROM suppliers ORDER BY name');
        $where="p.is_deleted=0 AND (TRIM(COALESCE(p.short_description,''))='' OR TRIM(COALESCE(p.description,''))='' OR TRIM(COALESCE(p.meta_title,''))='' OR TRIM(COALESCE(p.meta_description,''))='' OR TRIM(COALESCE(p.tags,''))='') AND NOT EXISTS (SELECT 1 FROM product_drafts d WHERE d.product_id=p.id AND d.status='pending')";
        $params=[];
        if($supplierId>0) { $where.=' AND p.supplier_id=:supplier'; $params['supplier']=$supplierId; }
        $products=DB::fetchAll("SELECT p.id,p.name,p.supplier_id,s.name AS supplier_name,p.short_description,p.description,p.meta_title,p.meta_description,p.tags FROM products p JOIN suppliers s ON s.id=p.supplier_id WHERE $where ORDER BY p.id DESC LIMIT 20",$params);
        foreach($products as &$product) {
            $product['missing']=[];
            foreach(['short_description','description','meta_title','meta_description','tags'] as $field) if(trim((string)($product[$field]??''))==='') $product['missing'][]=$field;
        }
        unset($product);
        echo view('tools/ai_batch',['user'=>Auth::user(),'products'=>$products,'suppliers'=>$suppliers,'supplierId'=>$supplierId,'configured'=>AttributeAI::configured(),'notice'=>flash('notice'),'error'=>flash('error')]);
    }

    public function batchGenerate(): void {
        Auth::requireAdmin(); csrf_check();
        $id=(int)($_POST['product_id']??0);
        if($id<1) json_response(['ok'=>false,'error'=>__('AI product missing')],400);
        if(!AttributeAI::configured()) json_response(['ok'=>false,'error'=>__('AI key missing')],503);
        if(time()-(int)($_SESSION['ai_batch_last']??0)<2) json_response(['ok'=>false,'error'=>__('AI quota error')],429);
        $product=DB::fetch('SELECT id,name,short_description,description,meta_title,meta_description,tags FROM products WHERE id=:id AND is_deleted=0',['id'=>$id]);
        if(!$product) json_response(['ok'=>false,'error'=>__('AI product missing')],404);
        if(DB::fetch("SELECT id FROM product_drafts WHERE product_id=:id AND status='pending' LIMIT 1",['id'=>$id])) json_response(['ok'=>false,'error'=>__('AI draft already pending')],409);
        $fields=['short_description','description','meta_title','meta_description','tags'];
        $missing=array_filter($fields,static fn($field)=>trim((string)($product[$field]??''))==='');
        if(!$missing) json_response(['ok'=>false,'error'=>__('AI product already complete')],409);
        $_SESSION['ai_batch_last']=time();
        $product['_language']=app_lang();
        $params=DB::fetchAll('SELECT name,value FROM product_params WHERE product_id=:id ORDER BY sort,id LIMIT 80',['id'=>$id]);
        try {
            $generated=AttributeAI::generateCard($product,$params); $payload=[];
            foreach($missing as $field) if(trim((string)($generated[$field]??''))!=='') $payload[$field]=$generated[$field];
            if(!$payload) throw new \RuntimeException(__('AI invalid response'));
            $payload['is_edited']=1;
            $draftId=(int)DB::insert('product_drafts',['product_id'=>$id,'user_id'=>Auth::user()['id']??null,'source'=>'ai_batch','payload'=>json_encode($payload,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES|JSON_INVALID_UTF8_SUBSTITUTE)]);
            \App\AuditLogger::log('ai_batch_draft_create','product',$id,['draft_id'=>$draftId,'fields'=>array_keys($payload)]);
            json_response(['ok'=>true,'draft_id'=>$draftId,'product_id'=>$id,'fields'=>array_keys($payload)]);
        } catch(\Throwable $e) {
            json_response(['ok'=>false,'error'=>$e instanceof \RuntimeException?$e->getMessage():__('AI unavailable')],502);
        }
    }
    public function generate(array $args): void {
        Auth::requireAuth();csrf_check();$id=(int)$args['id'];
        $p=DB::fetch('SELECT name,description,short_description FROM products WHERE id=:i AND is_deleted=0',['i'=>$id]);
        if(!$p)json_response(['ok'=>false,'error'=>'Not found'],404);
        if(time()-(int)($_SESSION['attribute_ai_last']??0)<10)json_response(['ok'=>false,'error'=>__('AI quota error')],429);
        $_SESSION['attribute_ai_last']=time();
        foreach(['name','description','short_description'] as $field)if(isset($_POST[$field])&&is_string($_POST[$field]))$p[$field]=mb_substr($_POST[$field],0,20000);
        $params=DB::fetchAll('SELECT name,value FROM product_params WHERE product_id=:i ORDER BY sort,id LIMIT 100',['i'=>$id]);
        try{$rows=AttributeAI::generate($p,$params);json_response(['ok'=>true,'attributes'=>$rows]);}
        catch(\RuntimeException $e){json_response(['ok'=>false,'error'=>$e->getMessage()],502);}
    }
    public function generateCard(array $args): void {
        Auth::requireAuth(); csrf_check(); $id=(int)$args['id'];
        $product=DB::fetch('SELECT name,description,short_description FROM products WHERE id=:i AND is_deleted=0',['i'=>$id]);
        if(!$product) json_response(['ok'=>false,'error'=>'Not found'],404);
        if(time()-(int)($_SESSION['attribute_ai_last']??0)<10) json_response(['ok'=>false,'error'=>__('AI quota error')],429);
        $_SESSION['attribute_ai_last']=time();
        foreach(['name','description','short_description'] as $field) {
            if(isset($_POST[$field]) && is_string($_POST[$field])) $product[$field]=mb_substr($_POST[$field],0,$field==='name'?500:12000);
        }
        $product['_language']=app_lang();
        $params=DB::fetchAll('SELECT name,value FROM product_params WHERE product_id=:i ORDER BY sort,id LIMIT 80',['i'=>$id]);
        $submitted=json_decode((string)($_POST['attributes']??''),true);
        if(is_array($submitted)) {
            $params=[];
            foreach(array_slice($submitted,0,80) as $row) if(is_array($row)&&is_string($row['name']??null)&&is_string($row['value']??null)) {
                $name=trim(strip_tags($row['name']));$value=trim(strip_tags($row['value']));
                if($name!=='')$params[]=['name'=>mb_substr($name,0,191),'value'=>mb_substr($value,0,500)];
            }
        }
        foreach($params as &$row) { $row['name']=mb_substr((string)$row['name'],0,191); $row['value']=mb_substr((string)$row['value'],0,500); }
        unset($row);
        try { json_response(['ok'=>true,'card'=>AttributeAI::generateCard($product,$params)]); }
        catch(\RuntimeException $e) { json_response(['ok'=>false,'error'=>$e->getMessage()],502); }
    }
}

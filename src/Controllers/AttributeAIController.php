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
        echo view('tools/attribute_ai',['user'=>Auth::user(),'notice'=>flash('notice'),'configured'=>AttributeAI::configured(),'rules'=>AttributeAI::setting('rules',AttributeAI::defaults()),'model'=>AttributeAI::setting('model','gemini-2.5-flash'),'examples'=>json_decode(AttributeAI::setting('examples','[]'),true)?:[]]);
    }
    public function save(): void {
        Auth::requireAdmin();csrf_check();
        $model=trim((string)($_POST['model']??''));$rules=trim((string)($_POST['rules']??''));
        if(!preg_match('/^gemini-[a-zA-Z0-9.\-]+$/',$model)||mb_strlen($rules)>12000) {http_response_code(422);exit(__('AI invalid model'));}
        $key=trim((string)($_POST['api_key']??''));
        if ($key!=='' && !Auth::isHttps()) { http_response_code(400); exit(__('AI HTTPS required')); }
        if($key!=='') {
            if(!preg_match('/^[a-zA-Z0-9_\-]{20,200}$/',$key)) {http_response_code(422);exit(__('AI access error'));}
            $dir=dirname(AttributeAI::keyPath());if(!is_dir($dir)&&!mkdir($dir,0700,true))throw new \RuntimeException('Cannot create key directory');
            $tmp=tempnam($dir,'key-');chmod($tmp,0600);
            if(file_put_contents($tmp,$key,LOCK_EX)===false||!rename($tmp,AttributeAI::keyPath()))throw new \RuntimeException('Cannot save API key');
        }
        if(!empty($_POST['delete_key'])&&is_file(AttributeAI::keyPath()))unlink(AttributeAI::keyPath());
        AttributeAI::save('model',$model);AttributeAI::save('rules',$rules);
        if(!empty($_POST['clear_examples']))AttributeAI::save('examples','[]');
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
}

<?php
declare(strict_types=1);

namespace App;

final class WorkflowService
{
    public static function markChanged(int $productId, int $userId, string $action): void
    {
        DB::q("INSERT INTO product_workflow (product_id,status,updated_by,updated_at) VALUES (:p,'draft',:u,NOW())
          ON DUPLICATE KEY UPDATE status='draft',task_id=NULL,updated_by=VALUES(updated_by),updated_at=NOW(),ready_by=NULL,ready_at=NULL,published_by=NULL,published_at=NULL,destination_id=NULL",
          ['p'=>$productId,'u'=>$userId]);
        DB::insert('product_workflow_events',['product_id'=>$productId,'user_id'=>$userId,'event_type'=>'edited','details'=>json_encode(['action'=>$action],JSON_UNESCAPED_UNICODE)]);
    }

    public static function markReady(array $ids, int $taskId, int $userId, int $orgId): int
    {
        $ids=array_values(array_unique(array_filter(array_map('intval',$ids),static fn($id)=>$id>0)));
        if (!$ids || count($ids)>500) throw new \RuntimeException('Оберіть від 1 до 500 карток.');
        return DB::tx(function() use($ids,$taskId,$userId,$orgId): int {
            $task=DB::fetch('SELECT id,target_cards,is_team_goal FROM team_daily_tasks WHERE id=:id AND org_id=:org AND work_date=CURDATE() FOR UPDATE',['id'=>$taskId,'org'=>$orgId]);
            if (!$task) throw new \RuntimeException('Оберіть активне завдання на сьогодні.');
            $assignment=DB::fetch('SELECT target_cards FROM team_daily_assignments WHERE task_id=:task AND user_id=:user FOR UPDATE',['task'=>$taskId,'user'=>$userId]);
            if (!$assignment) throw new \RuntimeException('Спочатку виділіть собі частину завдання.');
            $done=(int)(DB::fetch("SELECT COUNT(DISTINCT product_id) c FROM product_workflow_events WHERE task_id=:t AND user_id=:u AND event_type='published' AND DATE(created_at)=CURDATE()",['t'=>$taskId,'u'=>$userId])['c']??0);
            $remaining=max(0,(int)$assignment['target_cards']-$done);
            if (count($ids)>$remaining) throw new \RuntimeException("У плані залишилось карток: $remaining.");
            $ph=[];$params=[];
            foreach($ids as $i=>$id){$k='p'.$i;$ph[]=':'.$k;$params[$k]=$id;}
            $valid=DB::fetchAll('SELECT id FROM effective_products WHERE is_deleted=0 AND id IN ('.implode(',',$ph).')',$params);
            if (count($valid)!==count($ids)) throw new \RuntimeException('Частина вибраних товарів вже недоступна. Оновіть каталог і повторіть.');
            $pending=DB::fetch("SELECT COUNT(*) c FROM product_drafts WHERE status='pending' AND product_id IN (".implode(',',$ph).')',$params);
            if ((int)($pending['c']??0)>0) throw new \RuntimeException('Серед вибраних є чернетки, що чекають підтвердження адміністратора. Спочатку підтвердьте їх.');
            foreach($ids as $id){
                DB::q("INSERT INTO product_workflow (product_id,status,task_id,updated_by,updated_at,ready_by,ready_at,published_by,published_at,destination_id)
                  VALUES (:p,'ready',:t,:updated_by,NOW(),:ready_by,NOW(),NULL,NULL,NULL)
                  ON DUPLICATE KEY UPDATE status='ready',task_id=VALUES(task_id),ready_by=VALUES(ready_by),ready_at=NOW(),published_by=NULL,published_at=NULL,destination_id=NULL",
                  ['p'=>$id,'t'=>$taskId,'updated_by'=>$userId,'ready_by'=>$userId]);
                DB::insert('product_workflow_events',['product_id'=>$id,'user_id'=>$userId,'task_id'=>$taskId,'event_type'=>'ready']);
            }
            \App\AuditLogger::log('products_marked_ready','product',null,['count'=>count($ids),'task_id'=>$taskId]);
            return count($ids);
        });
    }

    public static function markPublished(int $productId, int $destinationId, int $userId): void
    {
        $state=DB::fetch("SELECT task_id,ready_by FROM product_workflow WHERE product_id=:p AND status='ready'",['p'=>$productId]);
        if (!$state) return;
        DB::q("UPDATE product_workflow SET status='published',published_by=:u,published_at=NOW(),destination_id=:d WHERE product_id=:p AND status='ready'",['u'=>$userId,'d'=>$destinationId,'p'=>$productId]);
        DB::insert('product_workflow_events',['product_id'=>$productId,'user_id'=>(int)($state['ready_by']?:$userId),'task_id'=>$state['task_id'],'destination_id'=>$destinationId,'event_type'=>'published','details'=>json_encode(['sent_by'=>$userId])]);
    }

    public static function productIdsFromSession(): array
    {
        $ids=array_values(array_unique(array_filter(array_map('intval',(array)($_SESSION['selection']??[])),static fn($id)=>$id>0)));
        return array_slice($ids,0,500);
    }
}

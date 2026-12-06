<?php
declare(strict_types=1);

namespace App\Controllers;

use App\ApiExportService;
use App\AuditLogger;
use App\Auth;
use App\DB;
use App\WorkflowService;

final class WorkflowController
{
    public function __construct(private array $config) {}

    public function index(): void
    {
        $me=Auth::user();$org=(int)$me['org_id'];$uid=(int)$me['id'];
        $tasks=DB::fetchAll("SELECT t.*,a.target_cards AS my_target,
          COALESCE((SELECT SUM(a2.target_cards) FROM team_daily_assignments a2 WHERE a2.task_id=t.id),0) AS assigned_total,
          (SELECT COUNT(DISTINCT e.product_id) FROM product_workflow_events e WHERE e.task_id=t.id AND e.event_type='published' AND e.user_id=:uid_done AND DATE(e.created_at)=CURDATE()) AS done_today
          FROM team_daily_tasks t LEFT JOIN team_daily_assignments a ON a.task_id=t.id AND a.user_id=:uid
          WHERE t.org_id=:org AND t.work_date=CURDATE() AND (t.is_team_goal=1 OR t.created_by=:creator)
          ORDER BY t.is_team_goal DESC,t.id DESC",['uid'=>$uid,'org'=>$org,'creator'=>$uid,'uid_done'=>$uid]);
        $members=DB::fetchAll('SELECT id,login,full_name,role FROM users WHERE org_id=:org AND is_active=1 ORDER BY full_name,login',['org'=>$org]);
        $destinations=DB::fetchAll('SELECT id,name,supplier_id,available_only FROM api_destinations WHERE is_active=1 ORDER BY name');
        $today=DB::fetch("SELECT COUNT(DISTINCT product_id) n FROM product_workflow_events WHERE user_id=:u AND event_type='published' AND DATE(created_at)=CURDATE()",['u'=>$uid]);
        $month=DB::fetch("SELECT COUNT(DISTINCT product_id) n FROM product_workflow_events WHERE user_id=:u AND event_type='published' AND created_at>=DATE_FORMAT(CURDATE(),'%Y-%m-01')",['u'=>$uid]);
        $checkin=DB::fetch('SELECT closed_at FROM team_daily_checkins WHERE user_id=:u AND work_date=CURDATE()',['u'=>$uid]);
        $monthly=DB::fetchAll("SELECT u.id,u.login,u.full_name,u.role,COUNT(DISTINCT e.product_id) AS cards FROM users u LEFT JOIN product_workflow_events e ON e.user_id=u.id AND e.event_type='published' AND e.created_at>=DATE_FORMAT(CURDATE(),'%Y-%m-01') WHERE u.org_id=:org AND u.is_active=1 GROUP BY u.id,u.login,u.full_name,u.role ORDER BY cards DESC,u.full_name",['org'=>$org]);
        $jobs=DB::fetchAll('SELECT j.*,d.name AS destination_name,u.full_name AS actor_name,u.login FROM workflow_update_jobs j JOIN api_destinations d ON d.id=j.destination_id JOIN users u ON u.id=j.requested_by WHERE j.org_id=:org ORDER BY j.id DESC LIMIT 15',['org'=>$org]);
        $ids=WorkflowService::productIdsFromSession();$selected=[];
        if($ids){$ph=[];$params=[];foreach($ids as $i=>$id){$k='p'.$i;$ph[]=':'.$k;$params[$k]=$id;}
          $selected=DB::fetchAll('SELECT p.id,p.name,p.article,w.status,w.task_id FROM effective_products p LEFT JOIN product_workflow w ON w.product_id=p.id WHERE p.is_deleted=0 AND p.id IN ('.implode(',',$ph).') ORDER BY p.name',$params);}
        echo view('workflow/index',['app_name'=>$this->config['app_name'],'user'=>$me,'tasks'=>$tasks,'members'=>$members,'destinations'=>$destinations,'todayCards'=>(int)($today['n']??0),'monthCards'=>(int)($month['n']??0),'monthly'=>$monthly,'checkin'=>$checkin,'jobs'=>$jobs,'selected'=>$selected,'canPublish'=>Auth::can('export.manage'),'notice'=>flash('notice'),'error'=>flash('error')]);
    }

    public function createTask(): void
    {
        csrf_check();$me=Auth::user();$org=(int)$me['org_id'];$uid=(int)$me['id'];
        $team=!empty($_POST['is_team_goal']);if($team&&!Auth::isAdmin()){http_response_code(403);exit('Тільки адміністратор команди може створити спільну ціль.');}
        $title=trim((string)($_POST['title']??''));$target=(int)($_POST['target_cards']??0);
        if($title===''||mb_strlen($title)>190||$target<1||$target>10000){flash('error','Вкажіть назву й ціль від 1 до 10 000 карток.');redirect('/team-work');}
        $date=(string)($_POST['work_date']??date('Y-m-d'));
        if($date!==date('Y-m-d')){flash('error','Поки що створюйте план на сьогодні.');redirect('/team-work');}
        $id=(int)DB::insert('team_daily_tasks',['org_id'=>$org,'work_date'=>$date,'title'=>$title,'target_cards'=>$target,'is_team_goal'=>$team?1:0,'created_by'=>$uid]);
        if(!$team) DB::insert('team_daily_assignments',['task_id'=>$id,'user_id'=>$uid,'target_cards'=>$target,'assigned_by'=>$uid]);
        AuditLogger::log('daily_task_create','team_daily_task',$id,['team_goal'=>$team,'target_cards'=>$target]);
        flash('notice',$team?'Спільну ціль створено. Учасники можуть розподілити її між собою.':'Особистий план на сьогодні створено.');redirect('/team-work');
    }

    public function assignTask(): void
    {
        csrf_check();$me=Auth::user();$uid=(int)$me['id'];$org=(int)$me['org_id'];$taskId=(int)($_POST['task_id']??0);$target=max(0,(int)($_POST['target_cards']??0));
        $targetUser=(int)($_POST['user_id']??$uid);if(!Auth::isAdmin())$targetUser=$uid;
        if($target>10000){flash('error','Значення розподілу завелике.');redirect('/team-work');}
        try{DB::tx(function()use($taskId,$target,$targetUser,$uid,$org):void{
            $task=DB::fetch('SELECT id,target_cards,is_team_goal FROM team_daily_tasks WHERE id=:id AND org_id=:org AND work_date=CURDATE() FOR UPDATE',['id'=>$taskId,'org'=>$org]);
            if(!$task||!(int)$task['is_team_goal'])throw new \RuntimeException('Спільне завдання не знайдено.');
            $current=(int)(DB::fetch('SELECT target_cards FROM team_daily_assignments WHERE task_id=:t AND user_id=:u',['t'=>$taskId,'u'=>$targetUser])['target_cards']??0);
            $sum=(int)(DB::fetch('SELECT COALESCE(SUM(target_cards),0) n FROM team_daily_assignments WHERE task_id=:t',['t'=>$taskId])['n']??0);
            if($sum-$current+$target>(int)$task['target_cards'])throw new \RuntimeException('Розподілена кількість перевищить загальну ціль.');
            if(!DB::fetch('SELECT id FROM users WHERE id=:u AND org_id=:org AND is_active=1',['u'=>$targetUser,'org'=>$org]))throw new \RuntimeException('Учасника не знайдено.');
            DB::q('INSERT INTO team_daily_assignments (task_id,user_id,target_cards,assigned_by) VALUES (:t,:u,:n,:by) ON DUPLICATE KEY UPDATE target_cards=VALUES(target_cards),assigned_by=VALUES(assigned_by),created_at=NOW()',['t'=>$taskId,'u'=>$targetUser,'n'=>$target,'by'=>$uid]);
        });flash('notice','План оновлено.');}catch(\Throwable $e){flash('error',$e->getMessage());}
        redirect('/team-work');
    }

    public function closeDay(): void
    {
        csrf_check();$me=Auth::user();
        DB::q('INSERT INTO team_daily_checkins (org_id,user_id,work_date,closed_at) VALUES (:org,:u,CURDATE(),NOW()) ON DUPLICATE KEY UPDATE closed_at=NOW()',['org'=>(int)$me['org_id'],'u'=>(int)$me['id']]);
        AuditLogger::log('daily_workday_closed','team_daily_checkin',null,['work_date'=>date('Y-m-d')]);flash('notice','Твій день закрито. Статистика збережена.');redirect('/team-work');
    }

    public function ready(): void
    {
        csrf_check();$ids=WorkflowService::productIdsFromSession();
        try{$n=WorkflowService::markReady($ids,(int)($_POST['task_id']??0),(int)Auth::user()['id'],(int)Auth::user()['org_id']);flash('notice',"Готово: $n карток позначено для відправлення.");}
        catch(\Throwable $e){flash('error',$e->getMessage());}
        redirect('/team-work');
    }

    public function send(): void
    {
        csrf_check();$me=Auth::user();$ids=WorkflowService::productIdsFromSession();
        if(!$ids){flash('error','Спочатку виберіть картки в каталозі.');redirect('/team-work');}
        $destinationId=(int)($_POST['destination_id']??0);
        $dest=DB::fetch('SELECT * FROM api_destinations WHERE id=:id AND is_active=1',['id'=>$destinationId]);
        if(!$dest){flash('error','Оберіть активне API-призначення.');redirect('/team-work');}
        $ph=[];$params=[];foreach($ids as $i=>$id){$k='p'.$i;$ph[]=':'.$k;$params[$k]=$id;}
        $ready=DB::fetchAll("SELECT p.id,p.supplier_id,p.available FROM effective_products p JOIN product_workflow w ON w.product_id=p.id WHERE p.is_deleted=0 AND w.status='ready' AND w.ready_at>=w.updated_at AND p.id IN (".implode(',',$ph).')',$params);
        if(!$ready){flash('error','У виборі немає актуальних карток зі статусом «Готова».');redirect('/team-work');}
        // A partial run leaves unsent cards ready and marks successful cards published. Retry only the remainder.
        $ids=array_map(static fn($p)=>(int)$p['id'],$ready);
        foreach($ready as $p){if((!empty($dest['supplier_id'])&&(int)$p['supplier_id']!==(int)$dest['supplier_id'])||(!empty($dest['available_only'])&&!(int)$p['available'])){flash('error','Частина готових карток не входить до налаштувань цього призначення. Оберіть інший канал або виправте склад вибору.');redirect('/team-work');}}
        $jobId=(int)DB::insert('workflow_update_jobs',['org_id'=>(int)$me['org_id'],'destination_id'=>$destinationId,'requested_by'=>(int)$me['id'],'product_ids'=>json_encode($ids),'status'=>'queued']);
        AuditLogger::log('workflow_update_queued','workflow_update_job',$jobId,['destination_id'=>$destinationId,'count'=>count($ids)]);
        if($this->startWorker($jobId)){flash('notice','Відправлення поставлено в чергу. Результат з’явиться нижче після обробки.');redirect('/team-work');}
        $this->runJob($jobId,20,25);
        flash('notice','Відправлення оброблено. Перевір результат у журналі нижче.');redirect('/team-work');
    }

    public static function runJob(int $jobId,int $budget=90,int $maxSends=500): void
    {
        $job=DB::fetch('SELECT * FROM workflow_update_jobs WHERE id=:id',['id'=>$jobId]);if(!$job||in_array($job['status'],['complete','error'],true))return;
        DB::q("UPDATE workflow_update_jobs SET status='running',started_at=COALESCE(started_at,NOW()),message=NULL WHERE id=:id",['id'=>$jobId]);
        $dest=DB::fetch('SELECT * FROM api_destinations WHERE id=:id AND is_active=1',['id'=>(int)$job['destination_id']]);
        if(!$dest){DB::q("UPDATE workflow_update_jobs SET status='error',message='API-призначення вимкнене',finished_at=NOW() WHERE id=:id",['id'=>$jobId]);return;}
        $ids=array_values(array_unique(array_filter(array_map('intval',json_decode((string)$job['product_ids'],true)?:[]),static fn($id)=>$id>0)));
        $total=['sent'=>0,'skipped'=>0,'removed'=>0,'errors'=>0,'remaining'=>0,'status'=>'ok','message'=>''];$deadline=microtime(true)+max(5,$budget);$loops=0;
        do{$s=ApiExportService::runDestination($dest,['trigger'=>'manual','time_budget'=>min(30,max(5,$deadline-microtime(true))),'max_sends'=>$maxSends,'product_ids'=>$ids,'actor_id'=>(int)$job['requested_by']]);foreach(['sent','skipped','removed','errors'] as $k)$total[$k]+=(int)($s[$k]??0);$total['remaining']=(int)($s['remaining']??0);$total['status']=$s['status']??'error';$total['message']=$s['message']??'';$loops++;if($total['remaining']<1||$total['errors']>0||in_array($total['status'],['error','aborted','locked'],true))break;}while(microtime(true)<$deadline&&$loops<20);
        $status=$total['remaining']>0?'partial':($total['errors']>0||in_array($total['status'],['error','aborted'],true)?'partial':'complete');
        DB::q('UPDATE workflow_update_jobs SET status=:status,stats=:stats,message=:message,finished_at=NOW() WHERE id=:id',['status'=>$status,'stats'=>json_encode($total),'message'=>$total['message']?:null,'id'=>$jobId]);
        AuditLogger::log('workflow_update_'.$status,'workflow_update_job',$jobId,$total);
    }

    private function startWorker(int $jobId): bool
    {
        $disabled=array_map('trim',explode(',',(string)ini_get('disable_functions')));if(!function_exists('exec')||in_array('exec',$disabled,true))return false;
        $php=PHP_BINDIR.'/php';$script=dirname(__DIR__,2).'/scripts/run_workflow_update.php';if(!is_executable($php)||!is_file($script))return false;
        $output=[];$exitCode=1;
        @exec(sprintf('%s %s --job=%d > /dev/null 2>&1 < /dev/null &',escapeshellarg($php),escapeshellarg($script),$jobId),$output,$exitCode);
        return $exitCode===0;
    }
}

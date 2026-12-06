<?php
declare(strict_types=1);

$root=dirname(__DIR__);
$config=require $root.'/config.php';
require $root.'/src/helpers.php';
require $root.'/src/DB.php';
require $root.'/src/DecimalValue.php';
require $root.'/src/Installer.php';
require $root.'/src/AuditLogger.php';
require $root.'/src/WorkflowService.php';
require $root.'/src/ApiExportService.php';
require $root.'/src/MarketplaceConnectorService.php';
require $root.'/src/Controllers/WorkflowController.php';
\App\MarketplaceConnectorService::configure((string)($config['app_secret'] ?? ''));
\App\DB::init($config['db']);
if(!empty($config['auto_install'])) \App\Installer::run($config);
$jobId=0;
foreach($argv as $arg) if(str_starts_with($arg,'--job=')) $jobId=(int)substr($arg,6);
if($jobId<1) {fwrite(STDERR,"Missing workflow job id\n");exit(2);}
try { \App\Controllers\WorkflowController::runJob($jobId,300,500); }
catch(\Throwable $e) {
    try { \App\DB::q("UPDATE workflow_update_jobs SET status='error',message=:m,finished_at=NOW() WHERE id=:id",['m'=>mb_substr($e->getMessage(),0,450),'id'=>$jobId]); } catch(\Throwable $ignored) {}
    fwrite(STDERR,"Workflow update failed for job {$jobId}\n");exit(1);
}

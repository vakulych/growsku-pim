<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Auth;
use App\DB;

final class DashboardController
{
    public function __construct(private array $config) {}

    public function index(): void
    {
        $stats = \App\CacheService::get('dashboard:stats');
        if (!$stats) {
            $stats = [
                'products' => (int)(DB::fetch('SELECT COUNT(*) c FROM products WHERE is_deleted = 0')['c'] ?? 0),
                'active' => (int)(DB::fetch('SELECT COUNT(*) c FROM products WHERE is_deleted = 0 AND active = 1')['c'] ?? 0),
                'in_stock' => (int)(DB::fetch('SELECT COUNT(*) c FROM effective_products WHERE is_deleted = 0 AND available = 1')['c'] ?? 0),
                'suppliers' => (int)(DB::fetch('SELECT COUNT(*) c FROM suppliers')['c'] ?? 0),
                'errors' => (int)(DB::fetch("SELECT COUNT(*) c FROM sync_logs WHERE status = 'error' AND started_at >= DATE_SUB(NOW(), INTERVAL 7 DAY)")['c'] ?? 0),
                'drafts' => (int)(DB::fetch("SELECT COUNT(*) c FROM product_drafts WHERE status = 'pending'")['c'] ?? 0),
                'no_image' => (int)(DB::fetch("SELECT COUNT(*) c FROM products WHERE is_deleted = 0 AND (image IS NULL OR image = '')")['c'] ?? 0),
                'no_description' => (int)(DB::fetch("SELECT COUNT(*) c FROM products WHERE is_deleted = 0 AND (description IS NULL OR description = '')")['c'] ?? 0),
            ];
            $stats['overdue'] = (int)(DB::fetch('SELECT COUNT(*) c FROM suppliers WHERE next_sync_at IS NOT NULL AND next_sync_at < NOW()')['c'] ?? 0);
            $stats['readiness'] = $stats['products'] ? round((($stats['products'] - $stats['no_image'] - $stats['no_description']) / max(1, $stats['products'] * 2)) * 100 + 50, 1) : 0;
            $stats['readiness'] = min(100, max(0, $stats['readiness']));
            \App\CacheService::set('dashboard:stats', $stats, 120);
        }
        $syncs = DB::fetchAll('SELECT l.*, s.name AS supplier_name FROM sync_logs l LEFT JOIN suppliers s ON s.id = l.supplier_id ORDER BY l.started_at DESC LIMIT 10');
        $suppliers = DB::fetchAll('SELECT * FROM suppliers ORDER BY COALESCE(next_sync_at, imported_at) ASC LIMIT 10');
        $stats['overdue'] = $stats['overdue'] ?? 0;   // cache written by an older version has no such key
        $user = Auth::user();
        $workDay = null;
        if ($user) {
            $workDay = DB::fetch("SELECT COALESCE(SUM(a.target_cards),0) AS target_cards,
                (SELECT COUNT(DISTINCT e.product_id) FROM product_workflow_events e WHERE e.user_id=:uid AND e.event_type='published' AND DATE(e.created_at)=CURDATE()) AS published_cards,
                (SELECT closed_at FROM team_daily_checkins c WHERE c.user_id=:uid2 AND c.work_date=CURDATE() LIMIT 1) AS closed_at
                FROM team_daily_assignments a JOIN team_daily_tasks t ON t.id=a.task_id
                WHERE a.user_id=:uid3 AND t.work_date=CURDATE()", ['uid'=>(int)$user['id'],'uid2'=>(int)$user['id'],'uid3'=>(int)$user['id']]);
        }
        try {
            $changes = DB::fetchAll("SELECT h.field, h.old_value, h.new_value, h.source, h.created_at, h.product_id, p.name AS product_name
                                     FROM product_history h JOIN products p ON p.id = h.product_id
                                     WHERE h.field IN ('price','old_price','quantity','balance','available')
                                     ORDER BY h.id DESC LIMIT 8");
        } catch (\Throwable $e) { $changes = []; }
        $activity = [];
        if ($user && in_array(($user['role'] ?? ''), ['owner','admin'], true)) {
            try { $activity = DB::fetchAll('SELECT user_login, action, entity_type, entity_id, created_at FROM audit_logs ORDER BY id DESC LIMIT 8'); }
            catch (\Throwable $e) { $activity = []; }
        }
        echo view('dashboard/index', ['app_name' => $this->config['app_name'], 'user' => $user, 'workDay'=>$workDay, 'stats' => $stats, 'syncs' => $syncs, 'suppliers' => $suppliers, 'changes' => $changes, 'activity' => $activity]);
    }
}

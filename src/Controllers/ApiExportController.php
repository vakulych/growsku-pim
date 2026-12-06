<?php
declare(strict_types=1);

namespace App\Controllers;

use App\ApiExportService;
use App\Auth;
use App\AuditLogger;
use App\DB;

final class ApiExportController
{
    public function __construct(private array $config) {}

    /* ------------------------------------------------------------------ page */

    public function index(): void
    {
        Auth::requireAdmin();

        $destinations = DB::fetchAll(
            "SELECT d.*, s.name AS supplier_name,
                    (SELECT COUNT(*) FROM api_export_state st WHERE st.destination_id = d.id AND st.status = 'synced') AS synced_count,
                    (SELECT COUNT(*) FROM api_export_state st WHERE st.destination_id = d.id AND (st.fail_count > 0 OR st.status = 'failed')) AS failed_count
               FROM api_destinations d
               LEFT JOIN suppliers s ON s.id = d.supplier_id
              ORDER BY d.id DESC"
        );
        foreach ($destinations as &$d) {
            $where = 'is_deleted = 0'; $params = [];
            if (!empty($d['available_only'])) $where .= ' AND available = 1';
            if (!empty($d['supplier_id'])) { $where .= ' AND supplier_id = :s'; $params['s'] = (int)$d['supplier_id']; }
            $d['eligible_count'] = (int)(DB::fetch("SELECT COUNT(*) c FROM products WHERE $where", $params)['c'] ?? 0);
            $d['running'] = ApiExportService::isRunning((int)$d['id']);
            $d['has_token'] = !empty($d['auth_token']);
            $d['has_secret'] = !empty($d['secret']);
            $d['last_run'] = DB::fetch('SELECT * FROM api_export_runs WHERE destination_id = :d AND finished_at IS NOT NULL ORDER BY id DESC LIMIT 1', ['d' => (int)$d['id']]);
        }
        unset($d);

        $suppliers = DB::fetchAll('SELECT id, name FROM suppliers ORDER BY name');

        $filterDest = (int)($_GET['destination'] ?? 0);
        $filterStatus = in_array($_GET['status'] ?? '', ['ok', 'error'], true) ? (string)$_GET['status'] : '';
        $filterEvent = in_array($_GET['event'] ?? '', ['product.created', 'product.updated', 'product.removed', 'ping'], true) ? (string)$_GET['event'] : '';
        $limit = min(500, max(25, (int)($_GET['limit'] ?? 100)));

        $where = []; $params = [];
        if ($filterDest)   { $where[] = 'l.destination_id = :d'; $params['d'] = $filterDest; }
        if ($filterStatus) { $where[] = 'l.ok = :ok'; $params['ok'] = $filterStatus === 'ok' ? 1 : 0; }
        if ($filterEvent)  { $where[] = 'l.event = :ev'; $params['ev'] = $filterEvent; }
        $whereSql = $where ? 'WHERE ' . implode(' AND ', $where) : '';
        $log = DB::fetchAll(
            "SELECT l.id, l.destination_id, l.product_id, l.event, l.action, l.delivery_id, l.payload, l.status_code, l.ok, l.error, l.response_snippet, l.duration_ms, l.attempts, l.created_at,
                    d.name AS destination_name, p.name AS product_name
               FROM api_export_log l
               LEFT JOIN api_destinations d ON d.id = l.destination_id
               LEFT JOIN products p ON p.id = l.product_id
               $whereSql
              ORDER BY l.id DESC
              LIMIT $limit",
            $params
        );

        $runs = DB::fetchAll(
            'SELECT r.*, d.name AS destination_name FROM api_export_runs r LEFT JOIN api_destinations d ON d.id = r.destination_id ORDER BY r.id DESC LIMIT 8'
        );

        $docs = ApiExportService::sampleExamples([
            'id' => 1, 'name' => 'My site', 'url' => 'https://example.com/api/products', 'auth_header' => 'Authorization',
            'auth_token' => 'x', 'secret' => 'x', 'payload_mode' => 'diff', 'include_wholesale' => 0,
        ]);

        echo view('tools/api_export', $this->vars([
            'destinations' => $destinations,
            'suppliers'    => $suppliers,
            'log'          => $log,
            'runs'         => $runs,
            'docs'         => $docs,
            'filterDest'   => $filterDest,
            'filterStatus' => $filterStatus,
            'filterEvent'  => $filterEvent,
            'limit'        => $limit,
            'anyRunning'   => (bool)array_filter($destinations, static fn($d) => $d['running']),
            'cronCommand'  => 'cd /root/skay-catalog && docker compose exec -T app php scripts/export_products_api.php',
            'notice'       => flash('notice'),
            'error'        => flash('error'),
        ]));
    }

    /* ------------------------------------------------------------ create/edit */

    public function save(): void
    {
        csrf_check();
        Auth::requireAdmin();

        [$data, $err] = $this->readForm(null);
        if ($err) { flash('error', $err); redirect('/api-export'); }

        $id = (int)DB::insert('api_destinations', $data);
        AuditLogger::log('api_destination_create', 'api_destination', $id);
        flash('notice', sprintf(__('ae_flash_created'), $data['name']));
        redirect('/api-export');
    }

    public function update(array $args): void
    {
        csrf_check();
        Auth::requireAdmin();
        $id = (int)$args['id'];
        $current = DB::fetch('SELECT * FROM api_destinations WHERE id = :i', ['i' => $id]);
        if (!$current) { flash('error', __('ae_flash_not_found')); redirect('/api-export'); }

        [$data, $err] = $this->readForm($current);
        if ($err) { flash('error', $err); redirect('/api-export'); }
        if (!ApiExportService::lockDestination($id)) { flash('error', __('ae_flash_already_running')); redirect('/api-export'); }
        try {
            $endpointChanged = rtrim((string)$current['url'], '/') !== rtrim((string)$data['url'], '/');
            $connectorChanged = (string)($current['connector_type'] ?? 'generic') !== (string)$data['connector_type'];
            DB::tx(function() use ($data,$id,$endpointChanged,$connectorChanged) {
                DB::update('api_destinations', $data, 'id = :id', ['id' => $id]);
                if ($endpointChanged || $connectorChanged) ApiExportService::resetDestination($id);
            });
            AuditLogger::log('api_destination_update', 'api_destination', $id, ['endpoint_changed'=>$endpointChanged,'connector_changed'=>$connectorChanged]);
        } finally { ApiExportService::unlockDestination($id); }
        flash('notice', sprintf(__('ae_flash_saved'), $data['name']) . ($endpointChanged ? ' · ' . __('ae_flash_endpoint_changed') : ''));
        redirect('/api-export');
    }

    /** @return array{0:array<string,mixed>,1:?string} */
    private function readForm(?array $current): array
    {
        $url = trim((string)($_POST['url'] ?? ''));
        if (!preg_match('#^https?://[^\s]+$#i', $url)) return [[], __('ae_err_url')];

        $connector = (string)($_POST['connector_type'] ?? 'generic');
        if (!in_array($connector, ['generic','horoshop','woocommerce','prom'], true)) return [[], 'Unknown connector type'];
        if ($connector === 'prom') $url = 'https://my.prom.ua/api/v1';

        $header = trim((string)($_POST['auth_header'] ?? '')) ?: 'Authorization';
        if (!preg_match('/^[A-Za-z0-9\-]{1,100}$/', $header)) return [[], __('ae_err_header')];

        $token = trim((string)($_POST['auth_token'] ?? ''));
        $secret = trim((string)($_POST['secret'] ?? ''));
        try {
            if ($current) {   // empty field on edit = keep what is stored; "clear" checkbox removes it
                $sameConnector = (string)($current['connector_type'] ?? 'generic') === $connector;
                if ($sameConnector && $token === '' && empty($_POST['clear_token'])) $token = MarketplaceConnectorService::unseal((string)($current['auth_token'] ?? ''));
                if ($sameConnector && $secret === '' && empty($_POST['clear_secret'])) $secret = MarketplaceConnectorService::unseal((string)($current['secret'] ?? ''));
            }
        } catch (\Throwable $e) { return [[], $e->getMessage()]; }

        if ($connector !== 'generic') {
            $parts = parse_url($url);
            if (strtolower((string)($parts['scheme'] ?? '')) !== 'https') return [[], 'Native store connectors require an HTTPS store URL'];
            if ($connector === 'prom') $secret = '';
            if (trim($token) === '' || ($connector !== 'prom' && trim($secret) === '')) return [[], $connector === 'prom' ? 'Enter the Prom company API token' : 'Enter both credential fields for the selected connector'];
            if (mb_strlen($token) > 800 || mb_strlen($secret) > 600) return [[], 'Marketplace credentials exceed the safe storage size'];
        }

        if ($connector !== 'generic') {
            try {
                $token = $token !== '' ? MarketplaceConnectorService::seal($token) : '';
                $secret = $secret !== '' ? MarketplaceConnectorService::seal($secret) : '';
            } catch (\Throwable $e) { return [[], $e->getMessage()]; }
        }

        $mode = $connector !== 'generic' ? 'full' : (($_POST['payload_mode'] ?? 'diff') === 'full' ? 'full' : 'diff');
        $data = [
            'name'              => mb_substr(trim((string)($_POST['name'] ?? '')) ?: 'Engine', 0, 160),
            'url'               => mb_substr($url, 0, 1000),
            'auth_header'       => $header,
            'auth_token'        => $token !== '' ? ($connector === 'generic' ? mb_substr($token, 0, 500) : $token) : null,
            'secret'            => $secret !== '' ? ($connector === 'generic' ? mb_substr($secret, 0, 191) : $secret) : null,
            'supplier_id'       => (int)($_POST['supplier_id'] ?? 0) ?: null,
            'marketplace'       => mb_substr(trim((string)($_POST['marketplace'] ?? 'generic')) ?: ($connector === 'generic' ? 'generic' : $connector), 0, 40),
            'connector_type'    => $connector,
            'available_only'    => !empty($_POST['available_only']) ? 1 : 0,
            'payload_mode'      => $mode,
            'include_wholesale' => !empty($_POST['include_wholesale']) ? 1 : 0,
            'send_removed'      => !empty($_POST['send_removed']) ? 1 : 0,
            'timeout_sec'       => min(120, max(3, (int)($_POST['timeout_sec'] ?? 15))),
            'delay_ms'          => min(5000, max(0, (int)($_POST['delay_ms'] ?? 0))),
            'max_per_run'       => min(5000, max(1, (int)($_POST['max_per_run'] ?? 500))),
        ];
        if (!$current) $data['is_active'] = !empty($_POST['is_active']) ? 1 : 0;
        return [$data, null];
    }

    /* ---------------------------------------------------------------- actions */

    public function toggle(array $args): void
    {
        csrf_check();
        Auth::requireAdmin();
        $id = (int)$args['id'];
        if (!ApiExportService::lockDestination($id)) { flash('error', __('ae_flash_already_running')); redirect('/api-export'); }
        try {
            $d = DB::fetch('SELECT is_active FROM api_destinations WHERE id = :i', ['i' => $id]);
            if ($d) {
                $new = $d['is_active'] ? 0 : 1;
                DB::q('UPDATE api_destinations SET is_active = :a WHERE id = :i', ['a' => $new, 'i' => $id]);
                AuditLogger::log($new ? 'api_destination_resume' : 'api_destination_pause', 'api_destination', $id);
                flash('notice', __($new ? 'ae_flash_resumed' : 'ae_flash_paused'));
            }
        } finally { ApiExportService::unlockDestination($id); }
        redirect('/api-export');
    }

    public function delete(array $args): void
    {
        csrf_check();
        Auth::requireAdmin();
        $id = (int)$args['id'];
        if (!ApiExportService::lockDestination($id)) { flash('error', __('ae_flash_already_running')); redirect('/api-export'); }
        try {
            DB::q('DELETE FROM api_destinations WHERE id = :i', ['i' => $id]);
            AuditLogger::log('api_destination_delete', 'api_destination', $id);
        } finally { ApiExportService::unlockDestination($id); }
        flash('notice', __('ae_flash_deleted'));
        redirect('/api-export');
    }

    /** "Send changes now": started in the background so the page does not wait for thousands of requests. */
    public function runNow(array $args): void
    {
        csrf_check();
        Auth::requireAdmin();
        $id = (int)$args['id'];
        $dest = DB::fetch('SELECT * FROM api_destinations WHERE id = :i', ['i' => $id]);
        if (!$dest) { flash('error', __('ae_flash_not_found')); redirect('/api-export'); }
        if (empty($dest['is_active'])) { flash('error', __('ae_flash_paused')); redirect('/api-export'); }
        if (ApiExportService::isRunning($id)) { flash('error', __('ae_flash_already_running')); redirect('/api-export'); }

        AuditLogger::log('api_destination_run', 'api_destination', $id);
        if ($this->startBackground($id)) {
            flash('notice', __('ae_flash_started'));
            redirect('/api-export');
        }

        // no CLI available: do a bounded run inside the request
        $stats = ApiExportService::runDestination($dest, ['trigger' => 'manual', 'time_budget' => 20]);
        flash($stats['status'] === 'ok' || $stats['status'] === 'partial' ? 'notice' : 'error', $this->summary($stats));
        redirect('/api-export');
    }

    /** Forget the delivery state and send every card again as product.created. */
    public function resync(array $args): void
    {
        csrf_check();
        Auth::requireAdmin();
        $id = (int)$args['id'];
        $dest = DB::fetch('SELECT * FROM api_destinations WHERE id = :i', ['i' => $id]);
        if (!$dest) { flash('error', __('ae_flash_not_found')); redirect('/api-export'); }
        if (!ApiExportService::lockDestination($id)) { flash('error', __('ae_flash_already_running')); redirect('/api-export'); }
        try {
            ApiExportService::resetDestination($id);
            AuditLogger::log('api_destination_resync', 'api_destination', $id);
        } finally { ApiExportService::unlockDestination($id); }
        if (empty($dest['is_active'])) { flash('notice', __('ae_flash_resync_reset')); redirect('/api-export'); }
        if ($this->startBackground($id)) {
            flash('notice', __('ae_flash_resync_started'));
        } else {
            $stats = ApiExportService::runDestination($dest, ['trigger'=>'manual','time_budget'=>20]);
            flash($stats['status'] === 'ok' || $stats['status'] === 'partial' ? 'notice' : 'error', $this->summary($stats));
        }
        redirect('/api-export');
    }

    public function retryFailed(array $args): void
    {
        csrf_check();
        Auth::requireAdmin();
        $id = (int)$args['id'];
        if (DB::fetch('SELECT id FROM api_destinations WHERE id = :i', ['i' => $id])) {
            if (!ApiExportService::lockDestination($id)) { flash('error', __('ae_flash_already_running')); redirect('/api-export'); }
            try { $n = ApiExportService::retryFailedNow($id); }
            finally { ApiExportService::unlockDestination($id); }
            $dest = DB::fetch('SELECT * FROM api_destinations WHERE id = :i', ['i' => $id]);
            if (!$dest || empty($dest['is_active'])) {
                flash('notice', sprintf(__('ae_flash_retry'), $n));
            } elseif ($this->startBackground($id)) {
                flash('notice', sprintf(__('ae_flash_retry'), $n));
            } else {
                $stats = ApiExportService::runDestination($dest, ['trigger'=>'manual','time_budget'=>20]);
                flash($stats['status'] === 'ok' || $stats['status'] === 'partial' ? 'notice' : 'error', $this->summary($stats));
            }
        }
        redirect('/api-export');
    }

    public function test(array $args): void
    {
        csrf_check();
        Auth::requireAdmin();
        $id = (int)$args['id'];
        $dest = DB::fetch('SELECT * FROM api_destinations WHERE id = :i', ['i' => $id]);
        if (!$dest) { flash('error', __('ae_flash_not_found')); redirect('/api-export'); }

        $res = ApiExportService::ping($dest);
        if ($res['ok']) {
            flash('notice', sprintf(__('ae_flash_ping_ok'), (int)$res['status_code'], (int)$res['duration_ms']));
        } else {
            $msg = sprintf(__('ae_flash_ping_fail'), (string)$res['error']);
            if (!empty($res['snippet'])) $msg .= ' — ' . $res['snippet'];
            flash('error', $msg);
        }
        redirect('/api-export');
    }

    /** JSON for the "request example" window: the real card of one of your products, as the engine will get it. */
    public function preview(array $args): void
    {
        Auth::requireAdmin();
        $dest = DB::fetch('SELECT * FROM api_destinations WHERE id = :i', ['i' => (int)$args['id']]);
        if (!$dest) json_response(['error' => 'not found'], 404);
        $productId = (int)($_GET['product'] ?? 0) ?: null;
        json_response(ApiExportService::preview($dest, $productId));
    }

    /* ---------------------------------------------------------------- helpers */

    private function summary(array $s): string
    {
        $text = sprintf(__('ae_flash_summary'), $s['sent'], $s['skipped'], $s['removed'], $s['errors']);
        if (($s['remaining'] ?? 0) > 0) $text .= ' ' . sprintf(__('ae_flash_remaining'), $s['remaining']);
        if (!empty($s['locked'])) $text = __('ae_flash_already_running');
        return $text;
    }

    private function startBackground(int $destinationId): bool
    {
        $disabled = array_map('trim', explode(',', (string)ini_get('disable_functions')));
        if (!function_exists('exec') || in_array('exec', $disabled, true)) return false;
        $php = PHP_BINDIR . '/php';
        if (!is_executable($php)) return false;
        $script = dirname(__DIR__, 2) . '/scripts/export_products_api.php';
        if (!is_file($script)) return false;

        $cmd = sprintf('%s %s --destination=%d --trigger=manual > /dev/null 2>&1 &', escapeshellarg($php), escapeshellarg($script), $destinationId);
        @exec($cmd);
        usleep(400000);   // give the worker a moment to take the lock so the page shows "running"
        return true;
    }

    private function vars(array $extra = []): array
    {
        return $extra + ['app_name' => $this->config['app_name'], 'user' => Auth::user()];
    }
}

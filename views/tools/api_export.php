<?php
/** @var array $destinations @var array $suppliers @var array $log @var array $runs @var array $docs
 *  @var int $filterDest @var string $filterStatus @var string $filterEvent @var int $limit @var bool $anyRunning
 *  @var string $cronCommand @var ?string $notice @var ?string $error */
$now = time();
$fmt = fn($dt) => $dt ? date('d.m.Y H:i:s', strtotime((string)$dt)) : '—';
$rel = function ($dt) use ($now): string {
    if (!$dt) return '—';
    $ts = strtotime((string)$dt);
    if (!$ts) return '—';
    $d = $now - $ts;
    if ($d < 60) return __('dash_ago_now');
    if ($d < 3600) return sprintf(__('dash_ago_min'), intdiv($d, 60));
    if ($d < 86400) return sprintf(__('dash_ago_h'), intdiv($d, 3600));
    return sprintf(__('dash_ago_d'), intdiv($d, 86400));
};
$n = fn($v) => number_format((int)$v, 0, '.', ' ');
/** "limit" / "time" / "aborted: <error>" -> localized text */
$runNote = function (?array $r): string {
    if (!$r) return '';
    $m = (string)($r['message'] ?? '');
    if ($m === 'limit') return __('ae_msg_limit') . ((int)$r['remaining'] > 0 ? ' · ' . sprintf(__('ae_flash_remaining'), (int)$r['remaining']) : '');
    if ($m === 'time')  return __('ae_msg_time') . ((int)$r['remaining'] > 0 ? ' · ' . sprintf(__('ae_flash_remaining'), (int)$r['remaining']) : '');
    if (str_starts_with($m, 'aborted: ')) return __('ae_msg_aborted') . ': ' . substr($m, 9);
    return $m;
};
$runSummary = fn(array $r): string => sprintf(__('ae_sum'), (int)$r['sent'], (int)$r['skipped'], (int)$r['removed'], (int)$r['errors']);

/** [css modifier, label] */
$statusOf = function (array $d): array {
    if (!empty($d['running']))                       return ['run',  __('ae_st_running')];
    if (!$d['is_active'])                            return ['off',  __('ae_st_paused')];
    if (empty($d['last_run_at']))                    return ['idle', __('ae_st_never')];
    if (in_array($d['last_run_status'], ['error', 'aborted'], true)) return ['bad', __('ae_st_failed')];
    if ($d['last_run_status'] === 'partial')         return ['warn', __('ae_st_partial')];
    return ['ok', __('ae_st_ok')];
};
$activeTab = ($filterDest || $filterStatus || $filterEvent || isset($_GET['limit'])) ? 'history' : 'destinations';
$jsonFlags = JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP | JSON_HEX_TAG;
?>
<div class="page ae" data-running="<?= $anyRunning ? '1' : '0' ?>" data-tab="<?= e($activeTab) ?>"
     data-preview-base="<?= e(base_url('/api-export')) ?>">

  <div class="dash-head">
    <div>
      <h1><?= e(__('ae_title')) ?></h1>
      <div class="page-sub"><?= e(__('ae_sub')) ?></div>
    </div>
    <div class="dash-actions">
      <button type="button" class="btn btn-primary" id="ae-add"><?= e(__('ae_add')) ?></button>
    </div>
  </div>

  <?php if ($notice): ?><div class="alert alert-ok"><?= e($notice) ?></div><?php endif; ?>
  <?php if ($error): ?><div class="alert alert-error"><?= e($error) ?></div><?php endif; ?>

  <div class="ae-tabs" role="tablist">
    <button type="button" class="ae-tab" data-ae-tab="destinations"><?= e(__('ae_tab_dest')) ?> <span class="ae-count"><?= count($destinations) ?></span></button>
    <button type="button" class="ae-tab" data-ae-tab="history"><?= e(__('ae_tab_history')) ?></button>
    <button type="button" class="ae-tab" data-ae-tab="docs"><?= e(__('ae_tab_docs')) ?></button>
  </div>

  <!-- ===================================================== DESTINATIONS -->
  <section class="ae-pane" data-ae-pane="destinations">

    <div class="card ae-form-card" id="ae-form-card" hidden>
      <div class="card-head"><h2 id="ae-form-title"><?= e(__('ae_new_dest')) ?></h2><button type="button" class="card-link ae-link-btn" id="ae-form-close"><?= e(__('ae_close')) ?></button></div>
      <form method="post" action="<?= e(base_url('/api-export')) ?>" class="form ae-form" id="ae-form" data-create-action="<?= e(base_url('/api-export')) ?>">
        <input type="hidden" name="_csrf" value="<?= e(csrf_token()) ?>">

        <div class="ae-fs">
          <h4><?= e(__('ae_fs_basic')) ?></h4>
          <div class="grid-2">
            <label><?= e(__('ae_f_name')) ?><input type="text" name="name" placeholder="<?= e(__('ae_f_name_ph')) ?>" required></label>
            <label><?= e(__('ae_f_url')) ?><input type="url" name="url" placeholder="https://your-store.example" required></label>
            <label>Тип інтеграції
              <select name="connector_type">
                <option value="generic">GrowSKU API / власний endpoint</option>
                <option value="horoshop">Хорошоп</option>
                <option value="woocommerce">WooCommerce</option>
                <option value="prom">Prom.ua (потрібен токен компанії; доступ може бути beta)</option>
                <option value="" disabled>ALLO — у публічному API немає методів каталогу</option>
              </select>
              <small class="ae-help">Prom оновлюється за external_id: назва, опис, ціна й наявність. У відкритій специфікації ALLO є API для замовлень і партнера, але немає редагування каталогу. Rozetka використовує окремий XML/YML-фід.</small>
            </label>
          </div>
        </div>

        <div class="ae-fs">
          <h4><?= e(__('ae_fs_auth')) ?></h4>
          <div class="grid-2">
            <label><?= e(__('ae_f_header')) ?><input type="text" name="auth_header" value="Authorization"></label>
            <label><?= e(__('ae_f_token')) ?><input type="password" name="auth_token" id="ae-token" placeholder="Bearer xxxxx або API login / Consumer Key" autocomplete="new-password"></label>
          </div>
          <label><?= e(__('ae_f_secret')) ?>
            <span class="ae-inline"><input type="password" name="secret" id="ae-secret" placeholder="<?= e(__('ae_f_secret_ph')) ?>" autocomplete="new-password"><button type="button" class="btn" id="ae-gen-secret"><?= e(__('ae_gen')) ?></button></span>
            <small class="ae-help"><?= e(__('ae_f_secret_help')) ?></small>
          </label>
          <div class="ae-edit-only" hidden>
            <label class="check-inline"><input type="checkbox" name="clear_token" value="1"> <?= e(__('ae_clear_token')) ?></label>
            <label class="check-inline"><input type="checkbox" name="clear_secret" value="1"> <?= e(__('ae_clear_secret')) ?></label>
          </div>
        </div>

        <div class="ae-fs">
          <h4><?= e(__('ae_fs_scope')) ?></h4>
          <div class="grid-2">
            <label><?= e(__('ae_f_supplier')) ?>
              <select name="supplier_id"><option value=""><?= e(__('ae_all_suppliers')) ?></option>
                <?php foreach ($suppliers as $s): ?><option value="<?= (int)$s['id'] ?>"><?= e($s['name']) ?></option><?php endforeach; ?>
              </select>
            </label>
            <label><?= e(__('ae_f_marketplace')) ?><input type="text" name="marketplace" value="generic" placeholder="horoshop"><small class="ae-help">Код для зіставлення категорій. Для нових інтеграцій за замовчуванням дорівнює типу конектора.</small></label>
            <label><?= e(__('ae_f_mode')) ?>
              <select name="payload_mode">
                <option value="diff"><?= e(__('ae_mode_diff')) ?></option>
                <option value="full"><?= e(__('ae_mode_full')) ?></option>
              </select>
            </label>
          </div>
          <div class="check-group">
            <label class="check-inline"><input type="checkbox" name="available_only" value="1" checked> <?= e(__('ae_f_avail_only')) ?></label>
            <label class="check-inline"><input type="checkbox" name="send_removed" value="1" checked> <?= e(__('ae_f_send_removed')) ?></label>
            <label class="check-inline"><input type="checkbox" name="include_wholesale" value="1"> <?= e(__('ae_f_wholesale')) ?></label>
            <label class="check-inline ae-create-only"><input type="checkbox" name="is_active" value="1" checked> <?= e(__('ae_f_active')) ?></label>
          </div>
        </div>

        <div class="ae-fs">
          <h4><?= e(__('ae_fs_reliability')) ?></h4>
          <div class="grid-3">
            <label><?= e(__('ae_f_timeout')) ?><input type="number" name="timeout_sec" value="15" min="3" max="120"></label>
            <label><?= e(__('ae_f_delay')) ?><input type="number" name="delay_ms" value="0" min="0" max="5000"></label>
            <label><?= e(__('ae_f_max')) ?><input type="number" name="max_per_run" value="500" min="1" max="5000"></label>
          </div>
        </div>

        <div class="ae-form-actions">
          <button class="btn btn-primary" type="submit" id="ae-submit"><?= e(__('ae_save_new')) ?></button>
          <button type="button" class="btn" id="ae-cancel"><?= e(__('ae_cancel')) ?></button>
        </div>
      </form>
    </div>

    <?php if (!$destinations): ?>
      <div class="card ae-empty">
        <h2><?= e(__('ae_empty_title')) ?></h2>
        <p><?= e(__('ae_empty_text')) ?></p>
        <ol class="ae-steps">
          <li><?= e(__('ae_step1')) ?></li>
          <li><?= e(__('ae_step2')) ?></li>
          <li><?= e(__('ae_step3')) ?></li>
        </ol>
        <button type="button" class="btn btn-primary" data-ae-open-form><?= e(__('ae_add')) ?></button>
        <button type="button" class="btn" data-ae-tab="docs"><?= e(__('ae_see_docs')) ?></button>
      </div>
    <?php endif; ?>

    <?php foreach ($destinations as $d):
        [$stCls, $stLabel] = $statusOf($d);
        $eligible = (int)$d['eligible_count'];
        $synced = (int)$d['synced_count'];
        $pct = $eligible > 0 ? min(100, (int)round($synced / $eligible * 100)) : 0;
        $queued = max(0, $eligible - $synced);
        $failed = (int)$d['failed_count'];
        $edit = [
            'id' => (int)$d['id'], 'name' => $d['name'], 'url' => $d['url'], 'auth_header' => $d['auth_header'], 'supplier_id' => $d['supplier_id'], 'marketplace' => $d['marketplace'] ?? 'generic', 'connector_type' => $d['connector_type'] ?? 'generic',
            'available_only' => (int)$d['available_only'], 'payload_mode' => $d['payload_mode'], 'include_wholesale' => (int)$d['include_wholesale'],
            'send_removed' => (int)$d['send_removed'], 'timeout_sec' => (int)$d['timeout_sec'], 'delay_ms' => (int)$d['delay_ms'], 'max_per_run' => (int)$d['max_per_run'],
            'has_token' => $d['has_token'], 'has_secret' => $d['has_secret'], 'action' => base_url('/api-export/' . (int)$d['id'] . '/update'),
        ];
        $post = fn(string $path) => e(base_url('/api-export/' . (int)$d['id'] . $path));
    ?>
    <div class="card ae-dest" id="dest-<?= (int)$d['id'] ?>" data-dest="<?= e(json_encode($edit, $jsonFlags)) ?>">
      <div class="ae-dest-top">
        <div class="ae-dest-id">
          <div class="ae-dest-title"><h3><?= e($d['name']) ?></h3><span class="ae-status ae-s-<?= e($stCls) ?>"><?= e($stLabel) ?></span></div>
          <div class="ae-dest-url mono" title="<?= e($d['url']) ?>"><?= e($d['url']) ?></div>
        </div>
        <div class="ae-dest-cta">
          <form method="post" action="<?= $post('/run') ?>"><input type="hidden" name="_csrf" value="<?= e(csrf_token()) ?>">
            <button class="btn btn-primary" <?= (!$d['is_active'] || $d['running']) ? 'disabled' : '' ?>><?= e(__('ae_send_now')) ?></button></form>
          <form method="post" action="<?= $post('/test') ?>"><input type="hidden" name="_csrf" value="<?= e(csrf_token()) ?>">
            <button class="btn"><?= e(__('ae_test')) ?></button></form>
          <button type="button" class="btn" data-ae-preview="<?= (int)$d['id'] ?>"><?= e(__('ae_preview')) ?></button>
          <details class="ae-menu">
            <summary class="btn" aria-label="menu">⋯</summary>
            <div class="ae-menu-pop">
              <button type="button" data-ae-edit="<?= (int)$d['id'] ?>"><?= e(__('ae_edit')) ?></button>
              <form method="post" action="<?= $post('/toggle') ?>"><input type="hidden" name="_csrf" value="<?= e(csrf_token()) ?>"><button><?= e(__($d['is_active'] ? 'ae_pause' : 'ae_resume')) ?></button></form>
              <?php if ($failed > 0): ?>
              <form method="post" action="<?= $post('/retry') ?>"><input type="hidden" name="_csrf" value="<?= e(csrf_token()) ?>"><button><?= e(sprintf(__('ae_retry_failed'), $failed)) ?></button></form>
              <?php endif; ?>
              <a href="<?= e(base_url('/api-export?destination=' . (int)$d['id'])) ?>#history"><?= e(__('ae_open_history')) ?></a>
              <form method="post" action="<?= $post('/resync') ?>" data-confirm="<?= e(__('ae_confirm_resync')) ?>"><input type="hidden" name="_csrf" value="<?= e(csrf_token()) ?>"><button><?= e(__('ae_resync')) ?></button></form>
              <form method="post" action="<?= $post('/delete') ?>" data-confirm="<?= e(__('ae_confirm_delete')) ?>"><input type="hidden" name="_csrf" value="<?= e(csrf_token()) ?>"><button class="danger"><?= e(__('ae_delete')) ?></button></form>
            </div>
          </details>
        </div>
      </div>

      <div class="ae-progress">
        <div class="ae-progress-top"><span><b><?= $n($synced) ?></b> / <?= $n($eligible) ?> <?= e(__('ae_synced_of')) ?></span><span class="ae-progress-pct"><?= $pct ?>%</span></div>
        <div class="q-bar"><u class="<?= $pct >= 100 ? 'ok' : 'mid' ?>" style="width:<?= $pct ?>%"></u></div>
      </div>

      <div class="ae-metrics">
        <div class="ae-metric"><b><?= $n($queued) ?></b><small><?= e(__('ae_m_queued')) ?></small></div>
        <div class="ae-metric <?= $failed > 0 ? 'bad' : '' ?>"><b><?= $n($failed) ?></b><small><?= e(__('ae_m_failed')) ?></small></div>
        <div class="ae-metric ae-metric-wide">
          <b class="ae-lastrun-text" title="<?= e($fmt($d['last_run_at'])) ?>"><?= e($d['last_run_at'] ? $rel($d['last_run_at']) : __('dash_never')) ?></b>
          <small><?= e(__('ae_m_lastrun')) ?><?= $d['last_run'] ? ' · ' . e($runSummary($d['last_run'])) : '' ?><?= $runNote($d['last_run']) !== '' ? ' · ' . e($runNote($d['last_run'])) : '' ?></small>
        </div>
      </div>

      <div class="ae-chips">
        <span class="ae-chip"><?= e($d['supplier_name'] ?: __('ae_all_suppliers')) ?></span>
        <span class="ae-chip"><?= e(match ((string)($d['connector_type'] ?? 'generic')) { 'horoshop'=>'Хорошоп', 'woocommerce'=>'WooCommerce', default=>'GrowSKU API' }) ?></span>
        <?php if ($d['available_only']): ?><span class="ae-chip"><?= e(__('ae_chip_avail')) ?></span><?php endif; ?>
        <span class="ae-chip"><?= e(__($d['payload_mode'] === 'full' ? 'ae_chip_full' : 'ae_chip_diff')) ?></span>
        <?php if ($d['send_removed']): ?><span class="ae-chip"><?= e(__('ae_chip_removed')) ?></span><?php endif; ?>
        <?php if ($d['include_wholesale']): ?><span class="ae-chip ae-chip-warn"><?= e(__('ae_chip_wholesale')) ?></span><?php endif; ?>
        <span class="ae-chip <?= $d['has_token'] ? '' : 'ae-chip-muted' ?>"><?= e(__($d['has_token'] ? 'ae_chip_token' : 'ae_chip_no_token')) ?></span>
        <span class="ae-chip <?= $d['has_secret'] ? '' : 'ae-chip-muted' ?>"><?= e(__($d['has_secret'] ? 'ae_chip_sign' : 'ae_chip_no_sign')) ?></span>
        <?php if ((int)$d['failed_runs'] > 1): ?><span class="ae-chip ae-chip-bad"><?= e(sprintf(__('ae_chip_failed_runs'), (int)$d['failed_runs'])) ?></span><?php endif; ?>
      </div>
    </div>
    <?php endforeach; ?>

    <div class="card ae-cron">
      <h2><?= e(__('ae_cron_title')) ?></h2>
      <p class="ae-help"><?= e(__('ae_cron_text')) ?></p>
      <div class="ae-code"><pre class="ae-pre"><code>*/10 * * * * <?= e($cronCommand) ?></code></pre><button type="button" class="btn btn-sm" data-ae-copy="*/10 * * * * <?= e($cronCommand) ?>"><?= e(__('ae_copy')) ?></button></div>
    </div>

    <?php if ($runs): ?>
    <div class="card">
      <h2><?= e(__('ae_runs_title')) ?></h2>
      <div class="dtable-wrap">
        <table class="dtable">
          <thead><tr>
            <th><?= e(__('dash_col_when')) ?></th><th><?= e(__('ae_col_dest')) ?></th><th><?= e(__('ae_col_trigger')) ?></th><th><?= e(__('Status')) ?></th>
            <th class="num"><?= e(__('ae_col_sent')) ?></th><th class="num"><?= e(__('ae_col_unchanged')) ?></th><th class="num"><?= e(__('ae_col_removed')) ?></th><th class="num"><?= e(__('ae_col_errors')) ?></th><th><?= e(__('ae_col_note')) ?></th>
          </tr></thead>
          <tbody>
          <?php foreach ($runs as $r): $rs = in_array($r['status'], ['ok','partial','aborted','error','running','locked'], true) ? $r['status'] : 'error'; ?>
            <tr>
              <td title="<?= e($fmt($r['started_at'])) ?>"><?= e($rel($r['started_at'])) ?></td>
              <td class="t-name"><?= e($r['destination_name'] ?? '—') ?></td>
              <td class="muted"><?= e(__($r['trigger_by'] === 'manual' ? 'ae_trig_manual' : 'ae_trig_cron')) ?></td>
              <td><span class="tag ae-run-<?= e($rs) ?>"><?= e(__('ae_run_' . $rs)) ?></span></td>
              <td class="num"><?= $n($r['sent']) ?></td><td class="num"><?= $n($r['skipped']) ?></td><td class="num"><?= $n($r['removed']) ?></td>
              <td class="num <?= (int)$r['errors'] > 0 ? 'ae-bad' : '' ?>"><?= $n($r['errors']) ?></td>
              <td class="muted t-cut" title="<?= e($runNote($r)) ?>"><?= e($runNote($r)) ?></td>
            </tr>
          <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    </div>
    <?php endif; ?>
  </section>

  <!-- ===================================================== HISTORY -->
  <section class="ae-pane" data-ae-pane="history" hidden>
    <div class="card">
      <form method="get" action="<?= e(base_url('/api-export')) ?>#history" class="ae-filters" id="ae-filters">
        <label><span><?= e(__('ae_col_dest')) ?></span>
          <select name="destination"><option value="0"><?= e(__('ae_all')) ?></option>
            <?php foreach ($destinations as $d): ?><option value="<?= (int)$d['id'] ?>" <?= $filterDest === (int)$d['id'] ? 'selected' : '' ?>><?= e($d['name']) ?></option><?php endforeach; ?>
          </select></label>
        <label><span><?= e(__('ae_col_result')) ?></span>
          <select name="status"><option value=""><?= e(__('ae_all')) ?></option>
            <option value="ok" <?= $filterStatus === 'ok' ? 'selected' : '' ?>><?= e(__('ae_res_ok')) ?></option>
            <option value="error" <?= $filterStatus === 'error' ? 'selected' : '' ?>><?= e(__('ae_res_error')) ?></option></select></label>
        <label><span><?= e(__('ae_col_event')) ?></span>
          <select name="event"><option value=""><?= e(__('ae_all')) ?></option>
            <?php foreach (['product.created','product.updated','product.removed','ping'] as $ev): ?><option value="<?= e($ev) ?>" <?= $filterEvent === $ev ? 'selected' : '' ?>><?= e($ev) ?></option><?php endforeach; ?>
          </select></label>
        <label><span><?= e(__('ae_f_limit')) ?></span>
          <select name="limit"><?php foreach ([50, 100, 250, 500] as $l): ?><option value="<?= $l ?>" <?= $limit === $l ? 'selected' : '' ?>><?= $l ?></option><?php endforeach; ?></select></label>
        <?php if ($filterDest || $filterStatus || $filterEvent): ?><a class="btn" href="<?= e(base_url('/api-export')) ?>#history"><?= e(__('ae_reset_filters')) ?></a><?php endif; ?>
      </form>
    </div>

    <div class="card ae-log-card">
      <p class="ae-help"><?= e(sprintf(__('ae_log_help'), 30)) ?></p>
      <?php if (!$log): ?><div class="dash-empty"><?= e(__('ae_log_empty')) ?></div><?php else: ?>
      <div class="dtable-wrap">
        <table class="dtable ae-log">
          <thead><tr>
            <th><?= e(__('dash_col_when')) ?></th><th><?= e(__('ae_col_dest')) ?></th><th><?= e(__('ae_col_event')) ?></th><th><?= e(__('ae_col_product')) ?></th>
            <th>HTTP</th><th><?= e(__('ae_col_result')) ?></th><th class="num"><?= e(__('ae_col_ms')) ?></th><th></th>
          </tr></thead>
          <tbody>
          <?php foreach ($log as $l):
              $ev = $l['event'] ?: ['create' => 'product.created', 'update' => 'product.updated', 'removed' => 'product.removed'][$l['action']] ?? 'ping';
              $evShort = str_replace('product.', '', $ev);
              $payload = json_decode((string)$l['payload'], true);
              $pretty = is_array($payload) ? json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRESERVE_ZERO_FRACTION | JSON_PRETTY_PRINT) : (string)$l['payload'];
          ?>
            <tr class="ae-log-row" data-ae-toggle="log-<?= (int)$l['id'] ?>">
              <td title="<?= e($fmt($l['created_at'])) ?>"><?= e(date('d.m H:i:s', strtotime((string)$l['created_at']))) ?></td>
              <td><a href="<?= e(base_url('/api-export?destination=' . (int)$l['destination_id'])) ?>#history"><?= e($l['destination_name'] ?? '—') ?></a></td>
              <td><span class="ae-ev ae-ev-<?= e($evShort) ?>"><?= e($evShort) ?></span></td>
              <td class="t-cut"><?php if ((int)$l['product_id'] > 0): ?><a href="<?= e(base_url('/product/' . (int)$l['product_id'])) ?>"><?= e($l['product_name'] ?: ('#' . (int)$l['product_id'])) ?></a><?php else: ?><span class="muted">—</span><?php endif; ?></td>
              <td class="mono"><?= e($l['status_code'] ?? '—') ?></td>
              <td><?php if ($l['ok']): ?><span class="tag tag-success"><?= e(__('ae_res_ok')) ?></span><?php else: ?><span class="tag tag-error"><?= e(__('ae_res_error')) ?></span><?php endif; ?></td>
              <td class="num"><?= $n($l['duration_ms']) ?><?= (int)$l['attempts'] > 1 ? ' <span class="muted" title="' . e(__('ae_attempts')) . '">×' . (int)$l['attempts'] . '</span>' : '' ?></td>
              <td class="ae-log-more"><span class="ae-chevron">▸</span></td>
            </tr>
            <tr class="ae-log-detail" id="log-<?= (int)$l['id'] ?>" hidden>
              <td colspan="8">
                <div class="ae-detail-grid">
                  <div>
                    <div class="ae-detail-h"><?= e(__('ae_request')) ?> <button type="button" class="btn btn-sm" data-ae-copy-pre><?= e(__('ae_copy')) ?></button></div>
                    <pre class="json ae-pre"><?= e($pretty) ?></pre>
                  </div>
                  <div>
                    <div class="ae-detail-h"><?= e(__('ae_response')) ?></div>
                    <dl class="ae-dl">
                      <dt>delivery_id</dt><dd class="mono"><?= e($l['delivery_id'] ?: '—') ?></dd>
                      <dt>HTTP</dt><dd class="mono"><?= e($l['status_code'] ?? '—') ?></dd>
                      <?php if ($l['error']): ?><dt><?= e(__('ae_col_error')) ?></dt><dd class="ae-bad"><?= e($l['error']) ?></dd><?php endif; ?>
                      <dt><?= e(__('ae_response_body')) ?></dt><dd class="mono"><?= e($l['response_snippet'] ?: '—') ?></dd>
                    </dl>
                  </div>
                </div>
              </td>
            </tr>
          <?php endforeach; ?>
          </tbody>
        </table>
      </div>
      <?php endif; ?>
    </div>
  </section>

  <!-- ===================================================== DOCS -->
  <section class="ae-pane" data-ae-pane="docs" hidden>

    <div class="card">
      <h2><?= e(__('ae_doc_how')) ?></h2>
      <p class="ae-lead"><?= e(__('ae_doc_how_text')) ?></p>
      <div class="ae-events">
        <div class="ae-event"><span class="ae-ev ae-ev-created">created</span><b>product.created</b><p><?= e(__('ae_doc_ev_created')) ?></p></div>
        <div class="ae-event"><span class="ae-ev ae-ev-updated">updated</span><b>product.updated</b><p><?= e(__('ae_doc_ev_updated')) ?></p></div>
        <div class="ae-event"><span class="ae-ev ae-ev-removed">removed</span><b>product.removed</b><p><?= e(__('ae_doc_ev_removed')) ?></p></div>
        <div class="ae-event"><span class="ae-ev ae-ev-ping">ping</span><b>ping</b><p><?= e(__('ae_doc_ev_ping')) ?></p></div>
      </div>
    </div>

    <div class="card">
      <div class="card-head"><h2><?= e(__('ae_doc_example')) ?></h2><span class="ae-help"><?= e(__('ae_doc_example_note')) ?></span></div>
      <div class="ae-sub-tabs" data-ae-subtabs>
        <button type="button" class="ae-subtab on" data-ae-sub="created">POST · product.created</button>
        <button type="button" class="ae-subtab" data-ae-sub="updated">POST · product.updated</button>
        <button type="button" class="ae-subtab" data-ae-sub="removed">POST · product.removed</button>
        <button type="button" class="ae-subtab" data-ae-sub="curl">cURL</button>
      </div>
      <?php foreach (['created', 'updated', 'removed', 'curl'] as $k): ?>
      <div class="ae-sub-pane" data-ae-subpane="<?= $k ?>" <?= $k !== 'created' ? 'hidden' : '' ?>>
        <?php if ($k === 'updated'): ?><p class="ae-help"><?= e(__('ae_doc_updated_note')) ?></p><?php endif; ?>
        <?php if ($k === 'removed'): ?><p class="ae-help"><?= e(__('ae_doc_removed_note')) ?></p><?php endif; ?>
        <div class="ae-code"><pre class="<?= $k === 'curl' ? '' : 'json ' ?>ae-pre"><?= e($docs[$k]) ?></pre><button type="button" class="btn btn-sm" data-ae-copy-pre><?= e(__('ae_copy')) ?></button></div>
      </div>
      <?php endforeach; ?>
    </div>

    <div class="card">
      <h2><?= e(__('ae_doc_headers')) ?></h2>
      <table class="dtable ae-ref">
        <tbody>
          <tr><td class="mono">Content-Type</td><td><?= e(__('ae_h_ct')) ?></td></tr>
          <tr><td class="mono">X-GrowSKU-Event</td><td><?= e(__('ae_h_event')) ?></td></tr>
          <tr><td class="mono">X-GrowSKU-Delivery<br>Idempotency-Key</td><td><?= e(__('ae_h_delivery')) ?></td></tr>
          <tr><td class="mono">Authorization</td><td><?= e(__('ae_h_auth')) ?></td></tr>
          <tr><td class="mono">X-GrowSKU-Timestamp<br>X-GrowSKU-Signature</td><td><?= e(__('ae_h_sign')) ?></td></tr>
        </tbody>
      </table>
    </div>

    <div class="card">
      <h2><?= e(__('ae_doc_reply')) ?></h2>
      <ul class="ae-list">
        <li><?= e(__('ae_reply_1')) ?></li>
        <li><?= e(__('ae_reply_2')) ?></li>
        <li><?= e(__('ae_reply_3')) ?></li>
        <li><?= e(__('ae_reply_4')) ?></li>
        <li><?= e(__('ae_reply_5')) ?></li>
      </ul>
      <h3 class="ae-h3"><?= e(__('ae_doc_verify')) ?></h3>
      <div class="ae-code"><pre class="ae-pre"><code>&lt;?php
$secret = getenv('GROWSKU_SECRET');
$body   = file_get_contents('php://input');
$ts     = $_SERVER['HTTP_X_GROWSKU_TIMESTAMP'] ?? '';
$sig    = $_SERVER['HTTP_X_GROWSKU_SIGNATURE'] ?? '';

$expected = 'sha256=' . hash_hmac('sha256', $ts . '.' . $body, $secret);
if (!hash_equals($expected, $sig) || abs(time() - (int)$ts) &gt; 300) {
    http_response_code(401); exit;
}

$event = json_decode($body, true);
switch ($event['event']) {
    case 'product.created':
    case 'product.updated':
        // upsert by $event['key']['external_id'] (or sku / ean13)
        break;
    case 'product.removed':
        // hide / delete the product, reason: $event['reason']
        break;
}
http_response_code(200);</code></pre><button type="button" class="btn btn-sm" data-ae-copy-pre><?= e(__('ae_copy')) ?></button></div>
    </div>

    <div class="card">
      <h2><?= e(__('ae_doc_fields')) ?></h2>
      <div class="dtable-wrap">
      <table class="dtable ae-ref">
        <thead><tr><th><?= e(__('ae_col_field')) ?></th><th><?= e(__('ae_col_type')) ?></th><th><?= e(__('ae_col_meaning')) ?></th></tr></thead>
        <tbody>
        <?php foreach ([
            ['key.*', 'object', 'ae_fld_key'],
            ['product.id / external_id', 'int / string', 'ae_fld_ids'],
            ['product.sku, supplier_sku, ean13, upc', 'string|null', 'ae_fld_codes'],
            ['product.name, slug, url', 'string', 'ae_fld_name'],
            ['product.brand, manufacturer', 'string|null', 'ae_fld_brand'],
            ['product.category.{id,name,path[]}', 'object', 'ae_fld_cat'],
            ['product.description.{short,full}', 'string|null', 'ae_fld_descr'],
            ['product.tags[]', 'string[]', 'ae_fld_tags'],
            ['product.price.{current,old,currency,rrc,discount,ecotax}', 'number|null', 'ae_fld_price'],
            ['product.price.wholesale', 'number|null', 'ae_fld_wholesale'],
            ['product.stock.{available,quantity,min_quantity,balance,warehouse,orderable,…}', 'bool / int', 'ae_fld_stock'],
            ['product.dimensions.{width,height,depth,weight}', 'number|null', 'ae_fld_dim'],
            ['product.seo.{title,description,keywords}', 'string|null', 'ae_fld_seo'],
            ['product.media.{cover,images[],video}', 'string / string[]', 'ae_fld_media'],
            ['product.attributes[]', '{name,value}[]', 'ae_fld_attrs'],
            ['product.flags.{active,visibility,condition,online_only,on_sale}', 'bool / string', 'ae_fld_flags'],
            ['product.supplier.{id,name}', 'object', 'ae_fld_supplier'],
            ['product.translations[]', '{lang,name,short,full}[]', 'ae_fld_tr'],
            ['changes["a.b.c"] = {old,new}', 'object', 'ae_fld_changes'],
            ['reason, merged_into', 'string / object', 'ae_fld_reason'],
        ] as [$f, $t, $m]): ?>
          <tr><td class="mono"><?= e($f) ?></td><td class="muted"><?= e($t) ?></td><td><?= e(__($m)) ?></td></tr>
        <?php endforeach; ?>
        </tbody>
      </table>
      </div>
    </div>
  </section>
</div>

<!-- preview window (filled by JS) -->
<div class="ae-modal" id="ae-modal" hidden>
  <div class="ae-modal-box" role="dialog" aria-modal="true">
    <div class="ae-modal-head">
      <div><h2 id="ae-modal-title"><?= e(__('ae_preview_title')) ?></h2><div class="ae-help" id="ae-modal-sub"></div></div>
      <button type="button" class="btn btn-sm" id="ae-modal-close"><?= e(__('ae_close')) ?></button>
    </div>
    <div class="ae-sub-tabs" id="ae-modal-tabs">
      <button type="button" class="ae-subtab on" data-k="created">created</button>
      <button type="button" class="ae-subtab" data-k="updated">updated</button>
      <button type="button" class="ae-subtab" data-k="removed">removed</button>
      <button type="button" class="ae-subtab" data-k="curl">cURL</button>
    </div>
    <div class="ae-code"><pre class="json ae-pre ae-modal-pre" id="ae-modal-pre"></pre><button type="button" class="btn btn-sm" id="ae-modal-copy"><?= e(__('ae_copy')) ?></button></div>
    <div class="ae-help" id="ae-modal-loading" hidden><?= e(__('Loading')) ?></div>
  </div>
</div>
<div hidden id="ae-i18n" data-copied="<?= e(__('ae_copied')) ?>" data-sample="<?= e(__('ae_preview_sample')) ?>" data-real="<?= e(__('ae_preview_real')) ?>" data-new="<?= e(__('ae_new_dest')) ?>" data-edit="<?= e(__('ae_edit_dest')) ?>" data-save="<?= e(__('ae_save')) ?>" data-save-new="<?= e(__('ae_save_new')) ?>" data-token-kept="<?= e(__('ae_token_kept')) ?>"></div>

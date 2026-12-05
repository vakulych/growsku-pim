<?php
/** @var array $stats @var array $syncs @var array $suppliers @var array $changes @var array $activity */
$total      = max(0, (int)$stats['products']);
$pct        = fn(int $part): int => $total > 0 ? (int)round($part / $total * 100) : 0;
$withImage  = max(0, $total - (int)$stats['no_image']);
$withDescr  = max(0, $total - (int)$stats['no_description']);
$now        = time();
$fmt        = fn($dt) => $dt ? date('d.m H:i', strtotime((string)$dt)) : '—';

/** "5 хв тому" / "через 3 год" */
$rel = function ($dt) use ($now): string {
    if (!$dt) return '—';
    $ts = strtotime((string)$dt);
    if (!$ts) return '—';
    $d = $now - $ts; $future = $d < 0; $d = abs($d);
    if ($d < 60) return __('dash_ago_now');
    if ($d < 3600)  return sprintf(__($future ? 'dash_in_min' : 'dash_ago_min'), intdiv($d, 60));
    if ($d < 86400) return sprintf(__($future ? 'dash_in_h'   : 'dash_ago_h'),   intdiv($d, 3600));
    return sprintf(__($future ? 'dash_in_d' : 'dash_ago_d'), intdiv($d, 86400));
};

$attention = [];
if ($stats['errors'] > 0)         $attention[] = ['bad',  $stats['errors'],         __('dash_att_errors'),   '/sync-logs'];
if ($stats['overdue'] > 0)        $attention[] = ['bad',  $stats['overdue'],        __('dash_att_overdue'),  '/suppliers'];
if ($stats['drafts'] > 0)         $attention[] = ['warn', $stats['drafts'],         __('dash_att_drafts'),   '/drafts'];
if ($stats['no_image'] > 0)       $attention[] = ['warn', $stats['no_image'],       __('dash_att_no_image'), '/catalog?f=only_no_image'];
if ($stats['no_description'] > 0) $attention[] = ['warn', $stats['no_description'], __('dash_att_no_descr'), '/catalog?f=only_no_descr'];

$fieldLabel = [
    'price' => 'dash_f_price', 'old_price' => 'dash_f_old_price', 'quantity' => 'dash_f_quantity',
    'balance' => 'dash_f_balance', 'available' => 'dash_f_available',
];
$fmtVal = function (string $field, $v): string {
    if ($v === null || $v === '') return '—';
    if ($field === 'available') return (string)$v === '1' ? __('dash_avail_yes') : __('dash_avail_no');
    return (string)$v;
};
?>
<div class="page dash">
  <div class="dash-head">
    <div>
      <h1><?= e(__('dash_title')) ?></h1>
      <div class="page-sub"><?= e(__('dash_sub')) ?></div>
    </div>
    <div class="dash-actions">
      <a class="btn" href="<?= e(base_url('/export')) ?>"><?= e(__('dash_export')) ?></a>
      <a class="btn btn-primary" href="<?= e(base_url('/catalog')) ?>"><?= e(__('dash_open_catalog')) ?></a>
    </div>
  </div>

  <!-- KPI row -->
  <div class="dash-kpis">
    <a class="kpi" href="<?= e(base_url('/catalog')) ?>">
      <small><?= e(__('dash_products')) ?></small>
      <b><?= number_format($total, 0, '.', ' ') ?></b>
      <span><?= e(sprintf(__('dash_products_sub'), (int)$stats['active'])) ?></span>
    </a>
    <a class="kpi" href="<?= e(base_url('/catalog?f=only_in_stock')) ?>">
      <small><?= e(__('dash_in_stock')) ?></small>
      <b><?= number_format((int)$stats['in_stock'], 0, '.', ' ') ?></b>
      <span><?= e(sprintf(__('dash_in_stock_sub'), $pct((int)$stats['in_stock']))) ?></span>
      <i class="kpi-bar"><u style="width:<?= $pct((int)$stats['in_stock']) ?>%"></u></i>
    </a>
    <a class="kpi" href="<?= e(base_url('/suppliers')) ?>">
      <small><?= e(__('dash_suppliers')) ?></small>
      <b><?= (int)$stats['suppliers'] ?></b>
      <span class="<?= $stats['overdue'] > 0 ? 'is-bad' : '' ?>"><?= e($stats['overdue'] > 0 ? sprintf(__('dash_suppliers_sub'), (int)$stats['overdue']) : __('dash_suppliers_ok')) ?></span>
    </a>
    <a class="kpi" href="<?= e(base_url('/sync-logs')) ?>">
      <small><?= e(__('dash_errors')) ?></small>
      <b class="<?= $stats['errors'] > 0 ? 'is-bad' : '' ?>"><?= (int)$stats['errors'] ?></b>
      <span><?= e($stats['errors'] > 0 ? __('dash_errors_sub') : __('dash_errors_sub_zero')) ?></span>
    </a>
    <a class="kpi" href="<?= e(base_url('/drafts')) ?>">
      <small><?= e(__('dash_drafts')) ?></small>
      <b class="<?= $stats['drafts'] > 0 ? 'is-warn' : '' ?>"><?= (int)$stats['drafts'] ?></b>
      <span><?= e($stats['drafts'] > 0 ? __('dash_drafts_sub') : __('dash_drafts_sub_zero')) ?></span>
    </a>
  </div>

  <div class="dash-grid">
    <!-- LEFT -->
    <div class="dash-col">
      <div class="card">
        <h2><?= e(__('dash_attention')) ?></h2>
        <?php if (!$attention): ?>
          <div class="dash-ok"><span class="dash-ok-dot"></span><?= e(__('dash_all_good')) ?></div>
        <?php else: ?>
          <div class="att-list">
            <?php foreach ($attention as [$tone, $n, $label, $href]): ?>
              <a class="att-row" href="<?= e(base_url($href)) ?>">
                <span class="att-n att-<?= e($tone) ?>"><?= number_format((int)$n, 0, '.', ' ') ?></span>
                <span class="att-label"><?= e($label) ?></span>
                <span class="att-go"><?= e(__('dash_open')) ?> →</span>
              </a>
            <?php endforeach; ?>
          </div>
        <?php endif; ?>
      </div>

      <div class="card">
        <h2><?= e(__('dash_suppliers')) ?></h2>
        <?php if (!$suppliers): ?><div class="dash-empty"><?= e(__('dash_empty')) ?></div><?php else: ?>
        <div class="dtable-wrap">
          <table class="dtable">
            <thead><tr>
              <th><?= e(__('Name')) ?></th>
              <th class="num"><?= e(__('Products')) ?></th>
              <th><?= e(__('dash_col_last')) ?></th>
              <th><?= e(__('dash_col_next')) ?></th>
            </tr></thead>
            <tbody>
            <?php foreach ($suppliers as $s):
                $interval = (int)($s['sync_interval_hours'] ?? 0);
                $overdue = !empty($s['next_sync_at']) && strtotime((string)$s['next_sync_at']) < $now;
            ?>
              <tr>
                <td class="t-name"><a href="<?= e(base_url('/catalog?supplier=' . (int)$s['id'])) ?>"><?= e($s['name']) ?></a></td>
                <td class="num"><?= number_format((int)$s['products_count'], 0, '.', ' ') ?></td>
                <td title="<?= e($fmt($s['last_sync_at'])) ?>"><?= e($s['last_sync_at'] ? $rel($s['last_sync_at']) : __('dash_never')) ?></td>
                <td>
                  <?php if ($overdue): ?>
                    <span class="tag tag-bad"><?= e(__('dash_overdue')) ?></span>
                  <?php elseif (!empty($s['next_sync_at'])): ?>
                    <span title="<?= e($fmt($s['next_sync_at'])) ?>"><?= e($rel($s['next_sync_at'])) ?></span>
                  <?php else: ?>
                    <span class="muted"><?= e($interval > 0 ? sprintf(__('dash_every_h'), $interval) : __('dash_manual')) ?></span>
                  <?php endif; ?>
                </td>
              </tr>
            <?php endforeach; ?>
            </tbody>
          </table>
        </div>
        <?php endif; ?>
      </div>

      <div class="card">
        <div class="card-head">
          <h2><?= e(__('dash_syncs')) ?></h2>
          <a class="card-link" href="<?= e(base_url('/sync-logs')) ?>"><?= e(__('dash_all_logs')) ?></a>
        </div>
        <?php if (!$syncs): ?><div class="dash-empty"><?= e(__('dash_empty')) ?></div><?php else: ?>
        <div class="dtable-wrap">
          <table class="dtable dtable-fixed">
            <thead><tr>
              <th style="width:92px"><?= e(__('dash_col_when')) ?></th>
              <th style="width:150px"><?= e(__('dash_col_supplier')) ?></th>
              <th style="width:108px"><?= e(__('Status')) ?></th>
              <th class="num" style="width:76px"><?= e(__('Products')) ?></th>
              <th><?= e(__('dash_col_msg')) ?></th>
            </tr></thead>
            <tbody>
            <?php foreach ($syncs as $l):
                $st = in_array($l['status'], ['success','error','running'], true) ? $l['status'] : 'running';
            ?>
              <tr>
                <td title="<?= e($fmt($l['started_at'])) ?>"><?= e($rel($l['started_at'])) ?></td>
                <td class="t-name t-cut"><?= e($l['supplier_name'] ?? '—') ?></td>
                <td><span class="tag tag-<?= e($st) ?>"><?= e(__('dash_st_' . $st)) ?></span></td>
                <td class="num"><?= number_format((int)$l['products_count'], 0, '.', ' ') ?></td>
                <td class="t-cut muted" title="<?= e((string)$l['message']) ?>"><?= e((string)$l['message']) ?></td>
              </tr>
            <?php endforeach; ?>
            </tbody>
          </table>
        </div>
        <?php endif; ?>
      </div>
    </div>

    <!-- RIGHT -->
    <div class="dash-col">
      <div class="card">
        <h2><?= e(__('dash_quality')) ?></h2>
        <?php foreach ([
            [__('dash_q_photo'),  $withImage,                 $pct($withImage)],
            [__('dash_q_descr'),  $withDescr,                 $pct($withDescr)],
        ] as [$label, $count, $p]): ?>
          <div class="q-row">
            <div class="q-top"><span><?= e($label) ?></span><b><?= $p ?>%</b></div>
            <div class="q-bar"><u class="<?= $p >= 90 ? 'ok' : ($p >= 60 ? 'mid' : 'low') ?>" style="width:<?= $p ?>%"></u></div>
            <div class="q-sub"><?= number_format((int)$count, 0, '.', ' ') ?> / <?= number_format($total, 0, '.', ' ') ?></div>
          </div>
        <?php endforeach; ?>
      </div>

      <div class="card">
        <h2><?= e(__('dash_changes')) ?></h2>
        <?php if (!$changes): ?><div class="dash-empty"><?= e(__('dash_empty')) ?></div><?php else: ?>
        <div class="feed">
          <?php foreach ($changes as $c): $f = (string)$c['field']; ?>
            <a class="feed-row" href="<?= e(base_url('/product/' . (int)$c['product_id'])) ?>">
              <span class="feed-main"><?= e($c['product_name']) ?></span>
              <span class="feed-sub">
                <?= e(__($fieldLabel[$f] ?? 'dash_f_price')) ?>:
                <span class="feed-old"><?= e($fmtVal($f, $c['old_value'])) ?></span> →
                <b><?= e($fmtVal($f, $c['new_value'])) ?></b>
                <span class="feed-time" title="<?= e($fmt($c['created_at'])) ?>"><?= e($rel($c['created_at'])) ?></span>
              </span>
            </a>
          <?php endforeach; ?>
        </div>
        <?php endif; ?>
      </div>

      <?php if (($user['role'] ?? '') === 'admin'): ?>
      <div class="card">
        <div class="card-head">
          <h2><?= e(__('dash_activity')) ?></h2>
          <a class="card-link" href="<?= e(base_url('/audit')) ?>"><?= e(__('dash_all_audit')) ?></a>
        </div>
        <?php if (!$activity): ?><div class="dash-empty"><?= e(__('dash_empty')) ?></div><?php else: ?>
        <div class="feed">
          <?php foreach ($activity as $a): ?>
            <div class="feed-row">
              <span class="feed-main"><?= e($a['action']) ?> <span class="muted"><?= e($a['entity_type']) ?><?= $a['entity_id'] !== null && $a['entity_id'] !== '' ? ' #' . e($a['entity_id']) : '' ?></span></span>
              <span class="feed-sub"><?= e($a['user_login'] ?: '—') ?> · <span title="<?= e($fmt($a['created_at'])) ?>"><?= e($rel($a['created_at'])) ?></span></span>
            </div>
          <?php endforeach; ?>
        </div>
        <?php endif; ?>
      </div>
      <?php endif; ?>
    </div>
  </div>
</div>

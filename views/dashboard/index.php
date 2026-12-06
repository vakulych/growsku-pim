<?php
/** @var array $stats @var array $syncs @var array $suppliers @var array $changes @var array $activity
 *  Контроллер не меняется: используются только уже переданные переменные. */
$__ru = app_lang() === 'ru';
$__t  = fn(string $uk, string $ru): string => $__ru ? $ru : $uk;

$total      = max(0, (int)$stats['products']);
$pct        = fn(int $part): int => $total > 0 ? (int)round($part / $total * 100) : 0;
$withImage  = max(0, $total - (int)$stats['no_image']);
$withDescr  = max(0, $total - (int)$stats['no_description']);
$inStock    = max(0, (int)$stats['in_stock']);
$outStock   = max(0, $total - $inStock);
$now        = time();
$nf         = fn($n): string => number_format((int)$n, 0, '.', ' ');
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

/* ---- иконки (inline SVG, currentColor) ---- */
$__icons = [
    'box'    => '<path d="M12 3l8 4.5v9L12 21l-8-4.5v-9L12 3z"/><path d="M4 7.5L12 12l8-4.5"/><path d="M12 12v9"/>',
    'stock'  => '<path d="M20 6L9 17l-5-5"/>',
    'truck'  => '<rect x="1.5" y="6.5" width="13" height="9.5" rx="1"/><path d="M14.5 10h4l3 3v3h-7z"/><circle cx="6" cy="18.2" r="1.7"/><circle cx="17.3" cy="18.2" r="1.7"/>',
    'alert'  => '<circle cx="12" cy="12" r="9"/><path d="M12 7.5v5"/><circle cx="12" cy="16.2" r=".6" fill="currentColor"/>',
    'warn'   => '<path d="M10.3 4l-8 14a2 2 0 001.7 3h16a2 2 0 001.7-3l-8-14a2 2 0 00-3.4 0z"/><path d="M12 9.5v4"/><circle cx="12" cy="17" r=".6" fill="currentColor"/>',
    'file'   => '<path d="M13.5 3H7a2 2 0 00-2 2v14a2 2 0 002 2h10a2 2 0 002-2V8.5z"/><path d="M13.5 3v5.5H19"/>',
    'arrow'  => '<path d="M5 12h14"/><path d="M13 6l6 6-6 6"/>',
    'up'     => '<path d="M12 19V5"/><path d="M6 11l6-6 6 6"/>',
    'down'   => '<path d="M12 5v14"/><path d="M6 13l6 6 6-6"/>',
    'okc'    => '<circle cx="12" cy="12" r="9"/><path d="M8 12.5l2.7 2.7L16 9.5"/>',
    'clock'  => '<circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/>',
    'dl'     => '<path d="M12 3v12"/><path d="M7 10l5 5 5-5"/><path d="M4 19h16"/>',
    'hand'   => '<path d="M8 11V6a1.5 1.5 0 013 0v4m0-1.5a1.5 1.5 0 013 0V11m0-1a1.5 1.5 0 013 0v5a6 6 0 01-6 6h-1a6 6 0 01-5-3l-2-4a1.5 1.5 0 012.5-1.5L8 15"/>',
];
$ic = fn(string $n): string => '<svg class="d2-ic" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' . ($__icons[$n] ?? $__icons['box']) . '</svg>';

/* ---- приветствие ---- */
$hour = (int)date('G');
$greet = $hour < 5 ? $__t('Доброї ночі', 'Доброй ночи')
       : ($hour < 12 ? $__t('Доброго ранку', 'Доброе утро')
       : ($hour < 18 ? $__t('Доброго дня', 'Добрый день') : $__t('Доброго вечора', 'Добрый вечер')));
$uname = trim((string)($user['name'] ?? '')) ?: (string)($user['login'] ?? '');

/* ---- требует внимания ---- */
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

/* ---- meter: severity задаёт цвет заливки, трек — светлый тон той же гаммы ---- */
$meterTone = fn(int $p): string => $p >= 90 ? 'ok' : ($p >= 60 ? 'mid' : 'low');
$quality = [
    [__('dash_q_photo'), $withImage, $pct($withImage)],
    [__('dash_q_descr'), $withDescr, $pct($withDescr)],
    [$__t('В наявності', 'В наличии'), $inStock, $pct($inStock)],
];
$qualityScore = (int)round(($pct($withImage) + $pct($withDescr)) / 2);

/* ---- поставщики: ранжированные бары по доле каталога ---- */
$sup = is_array($suppliers) ? $suppliers : [];
usort($sup, fn($a, $b) => (int)$b['products_count'] <=> (int)$a['products_count']);
$supMax = 0; foreach ($sup as $s) $supMax = max($supMax, (int)$s['products_count']);

/* ---- график синхронизаций: колонки по products_count, ошибки — красным ---- */
$chart = [];
if (!empty($syncs)) {
    $rows = array_values($syncs);
    usort($rows, fn($a, $b) => strtotime((string)$a['started_at']) <=> strtotime((string)$b['started_at']));
    $chart = array_slice($rows, -14);
}
$niceMax = function (int $v): int {
    if ($v <= 0) return 10;
    $p = 10 ** (int)floor(log10($v));
    foreach ([1, 2, 5, 10] as $m) if ($v <= $m * $p) return (int)($m * $p);
    return (int)(10 * $p);
};
$compact = fn(int $n): string => $n >= 1000000 ? rtrim(rtrim(number_format($n / 1000000, 1, '.', ''), '0'), '.') . 'M'
                               : ($n >= 1000 ? rtrim(rtrim(number_format($n / 1000, 1, '.', ''), '0'), '.') . 'K' : (string)$n);
$cMax = 0; foreach ($chart as $r) $cMax = max($cMax, (int)$r['products_count']);
$yMax = $niceMax($cMax);
?>
<div class="page dash d2">

  <!-- Шапка -->
  <div class="d2-head">
    <div>
      <div class="d2-eyebrow"><?= e(date('d.m.Y')) ?> · <?= e($__t('оновлено', 'обновлено')) ?> <?= e(date('H:i')) ?></div>
      <h1><?= e($greet) ?><?= $uname !== '' ? ', ' . e($uname) : '' ?></h1>
      <div class="page-sub"><?= e(__('dash_sub')) ?></div>
    </div>
    <div class="dash-actions">
      <a class="btn" href="<?= e(base_url('/export')) ?>"><?= $ic('dl') ?><?= e(__('dash_export')) ?></a>
      <a class="btn btn-primary" href="<?= e(base_url('/catalog')) ?>"><?= $ic('box') ?><?= e(__('dash_open_catalog')) ?></a>
    </div>
  </div>

  <?php if (!empty($workDay)): ?>
  <a class="card" href="<?= e(base_url('/team-work')) ?>" style="display:flex;align-items:center;justify-content:space-between;gap:16px;margin:16px 0;padding:18px;text-decoration:none;color:inherit">
    <div><strong><?= e($__t('Мій робочий день','Мой рабочий день')) ?></strong><div class="muted"><?= e($__t('План і прогрес команди','План и прогресс команды')) ?></div></div>
    <div><b><?= (int)$workDay['published_cards'] ?> / <?= (int)$workDay['target_cards'] ?></b> <?= e($__t('карток','карточек')) ?></div>
    <span class="pill"><?= !empty($workDay['closed_at']) ? e($__t('День закрито','День закрыт')) : e($__t('День відкритий','День открыт')) ?> →</span>
  </a>
  <?php endif; ?>

  <!-- Hero + KPI -->
  <div class="d2-top">
    <a class="d2-hero" href="<?= e(base_url('/catalog')) ?>">
      <span class="d2-hero-label"><?= e(__('dash_products')) ?></span>
      <span class="d2-hero-fig"><?= $nf($total) ?></span>
      <span class="d2-hero-sub"><?= e(sprintf(__('dash_products_sub'), (int)$stats['active'])) ?></span>
      <span class="d2-seg" role="img" aria-label="<?= e($__t('В наявності', 'В наличии')) ?> <?= $nf($inStock) ?>, <?= e($__t('немає', 'нет')) ?> <?= $nf($outStock) ?>">
        <?php if ($inStock > 0): ?><i class="d2-seg-a" style="flex:<?= $inStock ?>" data-tip="<?= e($__t('В наявності', 'В наличии')) ?>: <?= $nf($inStock) ?> (<?= $pct($inStock) ?>%)"></i><?php endif; ?>
        <?php if ($outStock > 0): ?><i class="d2-seg-b" style="flex:<?= $outStock ?>" data-tip="<?= e($__t('Немає в наявності', 'Нет в наличии')) ?>: <?= $nf($outStock) ?> (<?= $pct($outStock) ?>%)"></i><?php endif; ?>
      </span>
      <span class="d2-seg-legend">
        <span><i class="d2-dot d2-dot-a"></i><?= e($__t('В наявності', 'В наличии')) ?> <b><?= $nf($inStock) ?></b></span>
        <span><i class="d2-dot d2-dot-b"></i><?= e($__t('Немає', 'Нет')) ?> <b><?= $nf($outStock) ?></b></span>
      </span>
    </a>

    <a class="d2-kpi" href="<?= e(base_url('/catalog?f=only_in_stock')) ?>">
      <span class="d2-kpi-ico tone-blue"><?= $ic('stock') ?></span>
      <span class="d2-kpi-label"><?= e(__('dash_in_stock')) ?></span>
      <b class="d2-kpi-val"><?= $nf($inStock) ?></b>
      <span class="d2-kpi-sub"><?= e(sprintf(__('dash_in_stock_sub'), $pct($inStock))) ?></span>
    </a>
    <a class="d2-kpi" href="<?= e(base_url('/suppliers')) ?>">
      <span class="d2-kpi-ico tone-blue"><?= $ic('truck') ?></span>
      <span class="d2-kpi-label"><?= e(__('dash_suppliers')) ?></span>
      <b class="d2-kpi-val"><?= (int)$stats['suppliers'] ?></b>
      <span class="d2-kpi-sub <?= $stats['overdue'] > 0 ? 'is-bad' : 'is-ok' ?>"><?= $stats['overdue'] > 0 ? $ic('alert') : $ic('okc') ?><?= e($stats['overdue'] > 0 ? sprintf(__('dash_suppliers_sub'), (int)$stats['overdue']) : __('dash_suppliers_ok')) ?></span>
    </a>
    <a class="d2-kpi" href="<?= e(base_url('/sync-logs')) ?>">
      <span class="d2-kpi-ico <?= $stats['errors'] > 0 ? 'tone-red' : 'tone-blue' ?>"><?= $ic('alert') ?></span>
      <span class="d2-kpi-label"><?= e(__('dash_errors')) ?></span>
      <b class="d2-kpi-val <?= $stats['errors'] > 0 ? 'is-bad' : '' ?>"><?= (int)$stats['errors'] ?></b>
      <span class="d2-kpi-sub <?= $stats['errors'] > 0 ? 'is-bad' : 'is-ok' ?>"><?= $stats['errors'] > 0 ? $ic('alert') : $ic('okc') ?><?= e($stats['errors'] > 0 ? __('dash_errors_sub') : __('dash_errors_sub_zero')) ?></span>
    </a>
    <a class="d2-kpi" href="<?= e(base_url('/drafts')) ?>">
      <span class="d2-kpi-ico <?= $stats['drafts'] > 0 ? 'tone-amber' : 'tone-blue' ?>"><?= $ic('file') ?></span>
      <span class="d2-kpi-label"><?= e(__('dash_drafts')) ?></span>
      <b class="d2-kpi-val <?= $stats['drafts'] > 0 ? 'is-warn' : '' ?>"><?= (int)$stats['drafts'] ?></b>
      <span class="d2-kpi-sub"><?= e($stats['drafts'] > 0 ? __('dash_drafts_sub') : __('dash_drafts_sub_zero')) ?></span>
    </a>
  </div>

  <!-- Внимание + качество данных -->
  <div class="d2-row d2-row-a">
    <section class="d2-card">
      <header class="d2-card-head">
        <h2><?= e(__('dash_attention')) ?></h2>
        <?php if ($attention): ?><span class="d2-count"><?= count($attention) ?></span><?php endif; ?>
      </header>
      <?php if (!$attention): ?>
        <div class="d2-ok"><?= $ic('okc') ?><div><b><?= e(__('dash_all_good')) ?></b><span><?= e($__t('Критичних питань немає', 'Критичных вопросов нет')) ?></span></div></div>
      <?php else: ?>
        <div class="d2-att">
          <?php foreach ($attention as [$tone, $n, $label, $href]): ?>
            <a class="d2-att-row is-<?= e($tone) ?>" href="<?= e(base_url($href)) ?>">
              <span class="d2-att-ico"><?= $ic($tone === 'bad' ? 'alert' : 'warn') ?></span>
              <span class="d2-att-main">
                <span class="d2-att-label"><?= e($label) ?></span>
                <span class="d2-att-level"><?= e($tone === 'bad' ? $__t('Критично', 'Критично') : $__t('Потребує перевірки', 'Требует проверки')) ?></span>
              </span>
              <b class="d2-att-n"><?= $nf($n) ?></b>
              <span class="d2-att-go"><?= $ic('arrow') ?></span>
            </a>
          <?php endforeach; ?>
        </div>
      <?php endif; ?>
    </section>

    <section class="d2-card">
      <header class="d2-card-head">
        <h2><?= e(__('dash_quality')) ?></h2>
        <span class="d2-score tone-<?= e($meterTone($qualityScore)) ?>" title="<?= e($__t('Середнє по фото та опису', 'Среднее по фото и описанию')) ?>"><?= $qualityScore ?>%</span>
      </header>
      <div class="d2-meters">
        <?php foreach ($quality as [$label, $count, $p]): $tone = $meterTone($p); ?>
          <div class="d2-meter tone-<?= e($tone) ?>" data-tip="<?= e($label) ?>: <?= $nf($count) ?> / <?= $nf($total) ?> (<?= $p ?>%)" tabindex="0">
            <div class="d2-meter-top"><span><?= e($label) ?></span><b><?= $p ?>%</b></div>
            <div class="d2-meter-bar" role="progressbar" aria-valuemin="0" aria-valuemax="100" aria-valuenow="<?= $p ?>" aria-label="<?= e($label) ?>"><i style="width:<?= max(0, min(100, $p)) ?>%"></i></div>
            <div class="d2-meter-sub"><?= $nf($count) ?> / <?= $nf($total) ?></div>
          </div>
        <?php endforeach; ?>
      </div>
    </section>
  </div>

  <!-- Поставщики + график синхронизаций -->
  <div class="d2-row d2-row-b">
    <section class="d2-card">
      <header class="d2-card-head">
        <h2><?= e(__('dash_suppliers')) ?></h2>
        <a class="card-link" href="<?= e(base_url('/suppliers')) ?>"><?= e($__t('Усі постачальники', 'Все поставщики')) ?> →</a>
      </header>
      <?php if (!$sup): ?><div class="dash-empty"><?= e(__('dash_empty')) ?></div><?php else: ?>
      <div class="d2-sup">
        <?php foreach ($sup as $s):
            $cnt = (int)$s['products_count'];
            $share = $supMax > 0 ? max(2, (int)round($cnt / $supMax * 100)) : 0;
            $interval = (int)($s['sync_interval_hours'] ?? 0);
            $overdue = !empty($s['next_sync_at']) && strtotime((string)$s['next_sync_at']) < $now;
        ?>
          <div class="d2-sup-row">
            <div class="d2-sup-name">
              <a href="<?= e(base_url('/catalog?supplier=' . (int)$s['id'])) ?>"><?= e($s['name']) ?></a>
              <span class="d2-sup-last" title="<?= e($fmt($s['last_sync_at'])) ?>"><?= $ic('clock') ?><?= e($s['last_sync_at'] ? $rel($s['last_sync_at']) : __('dash_never')) ?></span>
            </div>
            <div class="d2-sup-bar" data-tip="<?= e($s['name']) ?>: <?= $nf($cnt) ?> <?= e($__t('товарів', 'товаров')) ?>"><i style="width:<?= $share ?>%"></i></div>
            <b class="d2-sup-n"><?= $nf($cnt) ?></b>
            <div class="d2-sup-next">
              <?php if ($overdue): ?>
                <span class="d2-chip is-bad"><?= $ic('alert') ?><?= e(__('dash_overdue')) ?></span>
              <?php elseif (!empty($s['next_sync_at'])): ?>
                <span class="d2-chip is-ok" title="<?= e($fmt($s['next_sync_at'])) ?>"><?= $ic('okc') ?><?= e($rel($s['next_sync_at'])) ?></span>
              <?php else: ?>
                <span class="d2-chip"><?= $ic($interval > 0 ? 'clock' : 'hand') ?><?= e($interval > 0 ? sprintf(__('dash_every_h'), $interval) : __('dash_manual')) ?></span>
              <?php endif; ?>
            </div>
          </div>
        <?php endforeach; ?>
      </div>
      <?php endif; ?>
    </section>

    <section class="d2-card">
      <header class="d2-card-head">
        <h2><?= e(__('dash_syncs')) ?></h2>
        <a class="card-link" href="<?= e(base_url('/sync-logs')) ?>"><?= e(__('dash_all_logs')) ?> →</a>
      </header>
      <?php if (!$chart): ?><div class="dash-empty"><?= e(__('dash_empty')) ?></div><?php else:
        $cW = 560; $cH = 170; $cL = 38; $cR = 6; $cT = 12; $cB = 26;
        $pw = $cW - $cL - $cR; $ph = $cH - $cT - $cB;
        $n = count($chart); $slot = $pw / $n; $bw = min(24, $slot * .62);
        $yAt = fn(int $v): float => $cT + $ph - ($yMax > 0 ? $v / $yMax * $ph : 0);
      ?>
        <div class="d2-legend">
          <span><i class="d2-dot d2-dot-a"></i><?= e(__('dash_st_success')) ?></span>
          <span><i class="d2-dot d2-dot-err"></i><?= e(__('dash_st_error')) ?></span>
        </div>
        <svg class="d2-chart" viewBox="0 0 <?= $cW ?> <?= $cH ?>" role="img" aria-label="<?= e(__('dash_syncs')) ?>" preserveAspectRatio="xMidYMid meet">
          <?php foreach ([0, .5, 1] as $g): $gv = (int)round($yMax * $g); $gy = $yAt($gv); ?>
            <line class="d2-grid" x1="<?= $cL ?>" x2="<?= $cW - $cR ?>" y1="<?= round($gy, 1) ?>" y2="<?= round($gy, 1) ?>"/>
            <text class="d2-tick" x="<?= $cL - 6 ?>" y="<?= round($gy + 3.5, 1) ?>" text-anchor="end"><?= e($compact($gv)) ?></text>
          <?php endforeach; ?>
          <?php foreach ($chart as $i => $r):
            $v = (int)$r['products_count']; $st = (string)$r['status'];
            $cx = $cL + $slot * $i + $slot / 2; $x = $cx - $bw / 2;
            $y = $yAt($v); $h = max(2, $cT + $ph - $y); $y = $cT + $ph - $h; $rad = min(4, $h, $bw / 2);
            $cls = $st === 'error' ? 'is-err' : ($st === 'running' ? 'is-run' : 'is-ok');
            $stLabel = __('dash_st_' . (in_array($st, ['success', 'error', 'running'], true) ? $st : 'running'));
            $tip = ($r['supplier_name'] ?? '—') . ' · ' . $fmt($r['started_at']) . "\n" . $stLabel . ' · ' . $nf($v);
            $path = sprintf('M%.1f %.1f V%.1f Q%.1f %.1f %.1f %.1f H%.1f Q%.1f %.1f %.1f %.1f V%.1f Z',
                $x, $cT + $ph, $y + $rad, $x, $y, $x + $rad, $y, $x + $bw - $rad, $x + $bw, $y, $x + $bw, $y + $rad, $cT + $ph);
          ?>
            <g class="d2-col <?= $cls ?>" tabindex="0" data-tip="<?= e($tip) ?>" aria-label="<?= e(str_replace("\n", ', ', $tip)) ?>">
              <rect class="d2-hit" x="<?= round($cx - $slot / 2, 1) ?>" y="<?= $cT ?>" width="<?= round($slot, 1) ?>" height="<?= $ph + $cB ?>"/>
              <path class="d2-bar" d="<?= e($path) ?>"/>
              <?php if ($i === $n - 1): ?><text class="d2-val" x="<?= round($cx, 1) ?>" y="<?= round($y - 5, 1) ?>" text-anchor="middle"><?= e($compact($v)) ?></text><?php endif; ?>
              <?php if ($n <= 10 || $i % 2 === ($n - 1) % 2): ?><text class="d2-tick" x="<?= round($cx, 1) ?>" y="<?= $cH - 8 ?>" text-anchor="middle"><?= e(date('d.m', strtotime((string)$r['started_at']))) ?></text><?php endif; ?>
            </g>
          <?php endforeach; ?>
        </svg>

        <details class="d2-table-view">
          <summary><?= e($__t('Показати таблицею', 'Показать таблицей')) ?></summary>
          <div class="dtable-wrap">
            <table class="dtable dtable-fixed">
              <thead><tr>
                <th style="width:92px"><?= e(__('dash_col_when')) ?></th>
                <th style="width:140px"><?= e(__('dash_col_supplier')) ?></th>
                <th style="width:112px"><?= e(__('Status')) ?></th>
                <th class="num" style="width:76px"><?= e(__('Products')) ?></th>
                <th><?= e(__('dash_col_msg')) ?></th>
              </tr></thead>
              <tbody>
              <?php foreach (array_reverse($chart) as $l):
                  $st = in_array($l['status'], ['success','error','running'], true) ? $l['status'] : 'running';
              ?>
                <tr>
                  <td title="<?= e($fmt($l['started_at'])) ?>"><?= e($rel($l['started_at'])) ?></td>
                  <td class="t-name t-cut"><?= e($l['supplier_name'] ?? '—') ?></td>
                  <td><span class="tag tag-<?= e($st) ?>"><?= e(__('dash_st_' . $st)) ?></span></td>
                  <td class="num"><?= $nf($l['products_count']) ?></td>
                  <td class="t-cut muted" title="<?= e((string)$l['message']) ?>"><?= e((string)$l['message']) ?></td>
                </tr>
              <?php endforeach; ?>
              </tbody>
            </table>
          </div>
        </details>
      <?php endif; ?>
    </section>
  </div>

  <!-- Изменения + активность -->
  <div class="d2-row d2-row-c">
    <section class="d2-card">
      <header class="d2-card-head"><h2><?= e(__('dash_changes')) ?></h2></header>
      <?php if (!$changes): ?><div class="dash-empty"><?= e(__('dash_empty')) ?></div><?php else: ?>
      <div class="d2-feed">
        <?php foreach ($changes as $c):
            $f = (string)$c['field']; $old = $c['old_value']; $new = $c['new_value'];
            $dir = 0; $pctTxt = '';
            if (is_numeric($old) && is_numeric($new) && (float)$old != (float)$new) {
                $dir = (float)$new > (float)$old ? 1 : -1;
                if ((float)$old != 0.0) $pctTxt = sprintf('%+.1f%%', ((float)$new - (float)$old) / abs((float)$old) * 100);
            }
            $stockish = in_array($f, ['quantity', 'balance', 'available'], true);
            $tone = $dir === 0 ? '' : ($stockish ? ($dir > 0 ? 'is-good' : 'is-badc') : 'is-neutral');
        ?>
          <a class="d2-feed-row" href="<?= e(base_url('/product/' . (int)$c['product_id'])) ?>">
            <span class="d2-feed-ico <?= $tone ?>"><?= $dir === 0 ? $ic('stock') : $ic($dir > 0 ? 'up' : 'down') ?></span>
            <span class="d2-feed-main">
              <span class="d2-feed-name"><?= e($c['product_name']) ?></span>
              <span class="d2-feed-sub"><?= e(__($fieldLabel[$f] ?? 'dash_f_price')) ?>:
                <span class="d2-old"><?= e($fmtVal($f, $old)) ?></span> → <b><?= e($fmtVal($f, $new)) ?></b>
                <?php if ($pctTxt !== ''): ?><span class="d2-pct <?= $tone ?>"><?= e($pctTxt) ?></span><?php endif; ?>
              </span>
            </span>
            <span class="d2-feed-time" title="<?= e($fmt($c['created_at'])) ?>"><?= e($rel($c['created_at'])) ?></span>
          </a>
        <?php endforeach; ?>
      </div>
      <?php endif; ?>
    </section>

    <?php if (in_array(($user['role'] ?? ''), ['owner','admin'], true)): ?>
    <section class="d2-card">
      <header class="d2-card-head">
        <h2><?= e(__('dash_activity')) ?></h2>
        <a class="card-link" href="<?= e(base_url('/audit')) ?>"><?= e(__('dash_all_audit')) ?> →</a>
      </header>
      <?php if (!$activity): ?><div class="dash-empty"><?= e(__('dash_empty')) ?></div><?php else: ?>
      <div class="d2-timeline">
        <?php foreach ($activity as $a): $who = (string)($a['user_login'] ?: '—'); ?>
          <div class="d2-tl-row">
            <span class="d2-tl-av"><?= e(mb_strtoupper(mb_substr($who, 0, 1))) ?></span>
            <span class="d2-tl-main">
              <span class="d2-tl-title"><?= e($a['action']) ?> <span class="muted"><?= e($a['entity_type']) ?><?= $a['entity_id'] !== null && $a['entity_id'] !== '' ? ' #' . e($a['entity_id']) : '' ?></span></span>
              <span class="d2-tl-sub"><?= e($who) ?></span>
            </span>
            <span class="d2-feed-time" title="<?= e($fmt($a['created_at'])) ?>"><?= e($rel($a['created_at'])) ?></span>
          </div>
        <?php endforeach; ?>
      </div>
      <?php endif; ?>
    </section>
    <?php endif; ?>
  </div>
</div>

<div class="d2-tip" id="d2-tip" role="tooltip" hidden></div>
<script>
(function () {
  var tip = document.getElementById('d2-tip');
  if (!tip) return;
  var cur = null;
  function show(el, x, y) {
    var t = el.getAttribute('data-tip'); if (!t) return;
    tip.textContent = t; tip.hidden = false; place(x, y);
  }
  function place(x, y) {
    var w = tip.offsetWidth, h = tip.offsetHeight, vw = window.innerWidth;
    var left = Math.min(Math.max(8, x - w / 2), vw - w - 8);
    var top = y - h - 12; if (top < 8) top = y + 18;
    tip.style.left = left + 'px'; tip.style.top = top + 'px';
  }
  document.addEventListener('mousemove', function (e) {
    var el = e.target.closest ? e.target.closest('[data-tip]') : null;
    if (!el) { tip.hidden = true; cur = null; return; }
    cur = el; show(el, e.clientX, e.clientY);
  });
  document.addEventListener('mouseleave', function () { tip.hidden = true; });
  document.addEventListener('focusin', function (e) {
    var el = e.target.closest ? e.target.closest('[data-tip]') : null;
    if (!el) return; var r = el.getBoundingClientRect(); show(el, r.left + r.width / 2, r.top);
  });
  document.addEventListener('focusout', function () { tip.hidden = true; });
})();
</script>

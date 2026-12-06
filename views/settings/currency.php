<?php
/* Settings page: interface language + currency rates.
   Variables from the controller are unchanged:
   $notice, $error, $source, $extraMarkup, $autoUpdate, $lastSync, $rates, $snapshots */
$__ru = app_lang() === 'ru';
$__t  = fn(string $uk, string $ru): string => $__ru ? $ru : $uk;
$__ico = [
    'globe' => '<circle cx="12" cy="12" r="9"/><path d="M3 12h18"/><path d="M12 3a14 14 0 010 18M12 3a14 14 0 000 18"/>',
    'trend' => '<path d="M3 17l6-6 4 4 8-8"/><path d="M14 7h7v7"/>',
    'coins' => '<ellipse cx="12" cy="6" rx="8" ry="3"/><path d="M4 6v6c0 1.7 3.6 3 8 3s8-1.3 8-3V6"/><path d="M4 12v6c0 1.7 3.6 3 8 3s8-1.3 8-3v-6"/>',
];
$__svg = fn(string $n): string => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">' . $__ico[$n] . '</svg>';
?>
<div class="page settings-page">
    <div class="page-head">
        <h1><?= e($__t('Налаштування', 'Настройки')) ?></h1>
        <div class="page-sub"><?= e($__t('Мова інтерфейсу, курси валют і параметри експорту', 'Язык интерфейса, курсы валют и параметры экспорта')) ?></div>
    </div>

    <?php if ($notice): ?><div class="alert alert-ok"><?= e($notice) ?></div><?php endif; ?>
    <?php if ($error):  ?><div class="alert alert-error"><?= e($error) ?></div><?php endif; ?>

    <div class="settings-layout">
        <nav class="settings-nav" id="settings-nav" aria-label="<?= e($__t('Розділи налаштувань', 'Разделы настроек')) ?>">
            <div class="settings-nav-title"><?= e($__t('Розділи', 'Разделы')) ?></div>
            <a href="#set-language" class="is-active"><?= $__svg('globe') ?><span><?= e($__t('Мова інтерфейсу', 'Язык интерфейса')) ?></span></a>
            <a href="#set-rates"><?= $__svg('trend') ?><span><?= e(__('Rate source')) ?></span></a>
            <a href="#set-export"><?= $__svg('coins') ?><span><?= e(__('Export currency')) ?></span></a>
        </nav>

        <div class="settings-body">
            <section class="set-card" id="set-language">
                <header class="set-card-head">
                    <span class="set-ico"><?= $__svg('globe') ?></span>
                    <div>
                        <h2><?= e($__t('Мова інтерфейсу', 'Язык интерфейса')) ?></h2>
                        <p><?= e($__t('Застосовується до всього інтерфейсу системи.', 'Применяется ко всему интерфейсу системы.')) ?></p>
                    </div>
                </header>
                <div class="lang-cards">
                    <a class="lang-card<?= !$__ru ? ' is-on' : '' ?>" href="<?= e(lang_url('uk')) ?>"<?= !$__ru ? ' aria-current="true"' : '' ?>>
                        <span class="lang-flag">UA</span>
                        <span class="lang-text"><span class="lang-name">Українська</span><span class="lang-sub">Ukrainian</span></span>
                        <span class="lang-check">✓</span>
                    </a>
                    <a class="lang-card<?= $__ru ? ' is-on' : '' ?>" href="<?= e(lang_url('ru')) ?>"<?= $__ru ? ' aria-current="true"' : '' ?>>
                        <span class="lang-flag">RU</span>
                        <span class="lang-text"><span class="lang-name">Русский</span><span class="lang-sub">Russian</span></span>
                        <span class="lang-check">✓</span>
                    </a>
                </div>
            </section>

            <form method="post" action="<?= e(base_url('/settings/currency')) ?>" class="form">
                <input type="hidden" name="_csrf" value="<?= e(csrf_token()) ?>">

                <section class="set-card" id="set-rates">
                    <header class="set-card-head">
                        <span class="set-ico"><?= $__svg('trend') ?></span>
                        <div>
                            <h2><?= e(__('Rate source')) ?></h2>
                            <p><?= e($__t('Звідки беруться курси та яку націнку додавати.', 'Откуда берутся курсы и какую наценку добавлять.')) ?></p>
                        </div>
                    </header>
                    <div class="grid-2">
                        <label><?= e(__('Source')) ?>
                            <select name="source">
                                <option value="nbu"          <?= $source==='nbu'?'selected':'' ?>>Національний банк України (НБУ)</option>
                                <option value="monobank"     <?= $source==='monobank'?'selected':'' ?>>Monobank API (комерційний)</option>
                                <option value="exchangerate" <?= $source==='exchangerate'?'selected':'' ?>>exchangerate.host (fallback)</option>
                            </select>
                        </label>
                        <label><?= e(__('Extra markup on FX rate, %')) ?>
                            <input type="text" name="extra_markup" value="<?= e($extraMarkup) ?>" placeholder="0">
                        </label>
                    </div>
                    <label class="check-inline">
                        <input type="checkbox" name="auto_update" value="1" <?= $autoUpdate?'checked':'' ?>>
                        <?= e(__('Auto refresh every hour')) ?>
                    </label>
                    <div class="help-text">
                        <?= e(__('Rates help')) ?>
                        <?php if ($lastSync): ?>
                            · <?= e(__('Last sync')) ?>: <span class="mono"><?= e($lastSync) ?></span>
                        <?php endif; ?>
                    </div>
                </section>

                <section class="set-card" id="set-export">
                    <header class="set-card-head">
                        <span class="set-ico"><?= $__svg('coins') ?></span>
                        <div>
                            <h2><?= e(__('Export currency')) ?></h2>
                            <p><?= e(__('Currency export help')) ?></p>
                        </div>
                    </header>
                    <div class="table-wrap">
                    <table class="table">
                        <thead><tr>
                            <th><?= e(__('Currency')) ?></th>
                            <th><?= e(__('Rate to UAH')) ?></th>
                            <th><?= e(__('Source')) ?></th>
                            <th><?= e(__('Fetched at')) ?></th>
                        </tr></thead>
                        <tbody>
                        <?php foreach ($rates as $code => $rate): $snap = $snapshots[$code] ?? null; ?>
                            <tr>
                                <td><input type="text" name="code[]" value="<?= e($code) ?>" style="width:80px" <?= $code === 'UAH' ? 'readonly' : '' ?>></td>
                                <td><input type="text" name="rate[]" value="<?= e($rate) ?>" style="width:130px" <?= $code === 'UAH' ? 'readonly' : '' ?>></td>
                                <td class="mono"><?= e($snap['source'] ?? '—') ?></td>
                                <td class="mono"><?= e($snap['fetched_at'] ?? '—') ?></td>
                            </tr>
                        <?php endforeach; ?>
                            <tr>
                                <td><input type="text" name="code[]" placeholder="GBP" style="width:80px"></td>
                                <td><input type="text" name="rate[]" placeholder="52.00" style="width:130px"></td>
                                <td class="mono muted">—</td><td class="mono muted">—</td>
                            </tr>
                        </tbody>
                    </table>
                    </div>
                </section>

                <div class="settings-actions">
                    <button class="btn btn-primary" type="submit"><?= e(__('Save')) ?></button>
                    <button class="btn" type="submit" name="refresh" value="1"><?= e(__('Sync now')) ?> ↻</button>
                    <span class="settings-actions-hint"><?= e($__t('Мова змінюється одразу, без збереження.', 'Язык меняется сразу, без сохранения.')) ?></span>
                </div>
            </form>
        </div>
    </div>
</div>
<script>
(function () {
  var nav = document.getElementById('settings-nav');
  if (!nav || !('IntersectionObserver' in window)) return;
  var links = [].slice.call(nav.querySelectorAll('a[href^="#"]'));
  var map = {};
  links.forEach(function (a) { var el = document.getElementById(a.getAttribute('href').slice(1)); if (el) map[el.id] = a; });
  function mark(id) { links.forEach(function (a) { a.classList.toggle('is-active', a === map[id]); }); }
  links.forEach(function (a) { a.addEventListener('click', function () { mark(a.getAttribute('href').slice(1)); }); });
  var io = new IntersectionObserver(function (entries) {
    entries.forEach(function (en) { if (en.isIntersecting) mark(en.target.id); });
  }, { rootMargin: '-20% 0px -65% 0px' });
  Object.keys(map).forEach(function (id) { io.observe(document.getElementById(id)); });
})();
</script>

<?php $uiLang = app_lang(); ?>
<div class="page settings-page">
    <div class="page-head">
        <h1><?= e(__('Currency settings')) ?></h1>
        <div class="page-sub"><?= e(__('Currency settings subtitle')) ?></div>
    </div>

    <?php if ($notice): ?><div class="alert alert-ok"><?= e($notice) ?></div><?php endif; ?>
    <?php if ($error):  ?><div class="alert alert-error"><?= e($error) ?></div><?php endif; ?>

    <div class="settings-layout">
      <aside class="settings-nav" aria-label="<?= e(__('Settings sections')) ?>">
        <div class="settings-nav-label"><?= e(__('Settings sections')) ?></div>
        <a class="active" href="#ui-language"><span aria-hidden="true">◎</span><?= e(__('Interface language')) ?></a>
        <a href="#rate-source"><span aria-hidden="true">↗</span><?= e(__('Rate source')) ?></a>
        <a href="#export-currencies"><span aria-hidden="true">◉</span><?= e(__('Export currencies nav')) ?></a>
      </aside>

      <div class="settings-main">
        <section class="card settings-section" id="ui-language">
          <h2><?= e(__('Interface language')) ?></h2>
          <div class="settings-section-head">
            <span class="settings-icon" aria-hidden="true">◎</span>
            <div><strong><?= e(__('Interface language')) ?></strong><p><?= e(__('Language applies throughout the system')) ?></p></div>
          </div>
          <div class="settings-language-options">
            <a class="settings-language<?= $uiLang === 'uk' ? ' active' : '' ?>" href="<?= e(lang_url('uk')) ?>">
              <span class="settings-language-code">UA</span><span class="settings-language-copy"><b><?= e(__('Ukrainian')) ?></b><small>Ukrainian</small></span>
              <?php if ($uiLang === 'uk'): ?><span class="settings-language-check" aria-label="<?= e(__('Selected')) ?>">✓</span><?php endif; ?>
            </a>
            <a class="settings-language<?= $uiLang === 'ru' ? ' active' : '' ?>" href="<?= e(lang_url('ru')) ?>">
              <span class="settings-language-code">RU</span><span class="settings-language-copy"><b><?= e(__('Russian')) ?></b><small>Russian</small></span>
              <?php if ($uiLang === 'ru'): ?><span class="settings-language-check" aria-label="<?= e(__('Selected')) ?>">✓</span><?php endif; ?>
            </a>
          </div>
        </section>

        <form method="post" action="<?= e(base_url('/settings/currency')) ?>" class="form">
        <input type="hidden" name="_csrf" value="<?= e(csrf_token()) ?>">

        <section class="card settings-section" id="rate-source">
            <h2><?= e(__('Rate source')) ?></h2>
            <div class="settings-section-head">
              <span class="settings-icon" aria-hidden="true">↗</span>
              <div><strong><?= e(__('Rate source')) ?></strong><p><?= e(__('Rate source subtitle')) ?></p></div>
            </div>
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
            <label class="check-inline settings-check-row">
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

        <section class="card settings-section" id="export-currencies">
            <h2><?= e(__('Export currency')) ?></h2>
            <div class="settings-section-head">
              <span class="settings-icon" aria-hidden="true">◉</span>
              <div><strong><?= e(__('Export currency')) ?></strong><p><?= e(__('Export currencies subtitle')) ?></p></div>
            </div>
            <p class="help-text"><?= e(__('Currency export help')) ?></p>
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

        <div class="form-row settings-form-actions">
            <button class="btn btn-primary" type="submit"><?= e(__('Save')) ?></button>
            <button class="btn" type="submit" name="refresh" value="1"><?= e(__('Sync now')) ?> ↻</button>
            <span class="settings-save-hint"><?= e(__('Language changes immediately')) ?></span>
        </div>
        </form>
      </div>
    </div>
</div>

<?php  ?>
<div class="page">
    <div class="page-head">
        <h1><?= e(__('Currency settings')) ?></h1>
        <div class="page-sub"><?= e(__('Currency settings subtitle')) ?></div>
    </div>

    <?php if ($notice): ?><div class="alert alert-ok"><?= e($notice) ?></div><?php endif; ?>
    <?php if ($error):  ?><div class="alert alert-error"><?= e($error) ?></div><?php endif; ?>

    <form method="post" action="<?= e(base_url('/settings/currency')) ?>" class="form">
        <input type="hidden" name="_csrf" value="<?= e(csrf_token()) ?>">

        <div class="card">
            <h2><?= e(__('Rate source')) ?></h2>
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
        </div>

        <div class="card">
            <h2><?= e(__('Export currency')) ?></h2>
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
        </div>

        <div class="form-row">
            <button class="btn btn-primary" type="submit"><?= e(__('Save')) ?></button>
            <button class="btn" type="submit" name="refresh" value="1"><?= e(__('Sync now')) ?> ↻</button>
        </div>
    </form>
</div>

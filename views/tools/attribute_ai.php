<div class="page"><h1><?= e(__('AI characteristics')) ?> · Gemini</h1>
<?php if($notice): ?><div class="alert alert-ok"><?= e($notice) ?></div><?php endif; ?>
<p><?= e(__('AI settings hint')) ?></p>
<?php if(!\App\Auth::isHttps()): ?><p><a href="https://catalog.88.198.159.249.sslip.io/features/ai"><?= e(__('AI HTTPS required')) ?></a></p><?php endif; ?>
<form method="post" action="<?= e(base_url('/features/ai')) ?>" class="form card">
<input type="hidden" name="_csrf" value="<?= e(csrf_token()) ?>">
<label><?= e(__('AI key')) ?>: <?= e($configured?__('Configured'):__('Not configured')) ?><input <?= \App\Auth::isHttps()?'':'disabled' ?> type="password" name="api_key" autocomplete="new-password" placeholder="<?= e(__('AI key placeholder')) ?>"></label>
<label class="check-inline"><input type="checkbox" name="delete_key" value="1"><?= e(__('Delete key')) ?></label>
<label><?= e(__('AI model')) ?><input name="model" value="<?= e($model) ?>" required></label>
<label><?= e(__('AI rules')) ?><textarea name="rules" rows="12" maxlength="12000"><?= e($rules) ?></textarea></label>
<h2><?= e(__('AI examples')) ?> (<?= count($examples) ?>/10)</h2>
<?php foreach($examples as $ex): ?><details><summary><?= e($ex['name']) ?></summary><table class="mini-table"><?php foreach($ex['attributes'] as $row): ?><tr><td><?= e($row['name']) ?></td><td><?= e($row['value']) ?></td></tr><?php endforeach; ?></table></details><?php endforeach; ?>
<label class="check-inline"><input type="checkbox" name="clear_examples" value="1"><?= e(__('Clear examples')) ?></label>
<button class="btn btn-primary"><?= e(__('Save')) ?></button></form></div>

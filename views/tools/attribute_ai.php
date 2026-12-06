<div class="page"><h1><?= e(__('AI characteristics')) ?> · Gemini</h1>
<?php if($notice): ?><div class="alert alert-ok"><?= e($notice) ?></div><?php endif; ?>
<p><?= e(__('AI settings hint')) ?></p>
<p><a class="btn" href="<?= e(base_url('/ai-batch')) ?>"><?= e(__('AI batch drafts')) ?></a></p>
<form method="post" action="<?= e(base_url('/features/ai')) ?>" class="form card">
<input type="hidden" name="_csrf" value="<?= e(csrf_token()) ?>">
<p class="muted"><?= e(__('AI key')) ?>: <strong><?= e($configured?__('Configured'):__('Not configured')) ?></strong> · <?= e(__('AI key managed by administrator')) ?></p>
<label><?= e(__('AI model')) ?><input name="model" value="<?= e($model) ?>" required></label>
<label><?= e(__('AI rules')) ?><textarea name="rules" rows="12" maxlength="12000"><?= e($rules) ?></textarea></label>
<label><?= e(__('AI card rules')) ?><small class="muted"><?= e(__('AI card hint')) ?></small><textarea name="copy_rules" rows="8" maxlength="12000"><?= e($copyRules) ?></textarea></label>
<h2><?= e(__('AI card examples')) ?> (<?= count($copyExamples) ?>/10)</h2>
<?php foreach($copyExamples as $ex): ?><details><summary><?= e($ex['name']??'') ?></summary><table class="mini-table"><?php foreach(($ex['card']??[]) as $field=>$value): ?><tr><th><?= e($field) ?></th><td><?= e($value) ?></td></tr><?php endforeach; ?></table></details><?php endforeach; ?>
<label class="check-inline"><input type="checkbox" name="clear_copy_examples" value="1"><?= e(__('AI clear card examples')) ?></label>
<h2><?= e(__('AI examples')) ?> (<?= count($examples) ?>/10)</h2>
<?php foreach($examples as $ex): ?><details><summary><?= e($ex['name']) ?></summary><table class="mini-table"><?php foreach($ex['attributes'] as $row): ?><tr><td><?= e($row['name']) ?></td><td><?= e($row['value']) ?></td></tr><?php endforeach; ?></table></details><?php endforeach; ?>
<label class="check-inline"><input type="checkbox" name="clear_examples" value="1"><?= e(__('Clear examples')) ?></label>
<button class="btn btn-primary"><?= e(__('Save')) ?></button></form></div>

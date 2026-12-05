<div class="page">
  <div class="page-head"><h1>Правила ценообразования</h1><div class="page-sub">Наценки по поставщикам, категориям и брендам, минимальная маржа и округление</div></div>
  <?php if ($notice): ?><div class="alert alert-ok"><?= e($notice) ?></div><?php endif; ?>
  <?php if ($error): ?><div class="alert alert-err"><?= e($error) ?></div><?php endif; ?>
  <div class="card"><h2>Новое правило</h2><form method="post" action="<?= e(base_url('/pricing')) ?>" class="form grid-2"><input type="hidden" name="_csrf" value="<?= e(csrf_token()) ?>">
    <label>Название<input type="text" name="name" required></label><label>Поставщик<select name="supplier_id"><option value="">Любой</option><?php foreach ($suppliers as $s): ?><option value="<?= (int)$s['id'] ?>"><?= e($s['name']) ?></option><?php endforeach; ?></select></label>
    <label>ID категории поставщика<input type="text" name="category_external_id"></label><label>Бренд<input type="text" name="brand"></label>
    <label>Наценка, %<input type="text" name="markup_percent" value="0"></label><label>Мин. маржа, %<input type="text" name="min_margin_percent"></label>
    <label>Округление<select name="rounding"><option value="none">2 знака</option><option value="integer">целое</option><option value="ten">до 10</option><option value="hundred">до 100</option><option value="psychological">психологическая .99</option></select></label><label>Приоритет<input type="text" name="priority" value="100"></label>
    <label class="check-inline"><input type="checkbox" name="is_active" value="1" checked> Активно</label><button class="btn btn-primary">Сохранить</button>
  </form></div>
  <div class="card"><h2>Список правил</h2><div class="table-wrap"><table class="mini-table"><tr><th>ID</th><th>Название</th><th>Поставщик</th><th>Категория</th><th>Бренд</th><th>Наценка</th><th>Маржа</th><th>Округление</th><th></th></tr><?php foreach ($rules as $r): ?><tr><td><?= (int)$r['id'] ?></td><td><?= e($r['name']) ?></td><td><?= e($r['supplier_name'] ?: 'Любой') ?></td><td><?= e($r['category_external_id']) ?></td><td><?= e($r['brand']) ?></td><td><?= e($r['markup_percent']) ?>%</td><td><?= e($r['min_margin_percent']) ?></td><td><?= e($r['rounding']) ?></td><td><form method="post" action="<?= e(base_url('/pricing/' . (int)$r['id'] . '/delete')) ?>"><input type="hidden" name="_csrf" value="<?= e(csrf_token()) ?>"><button class="btn btn-sm btn-danger">Удалить</button></form></td></tr><?php endforeach; ?></table></div></div>
</div>

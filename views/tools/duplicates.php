<?php $defaultTarget=(int)($items[0]['id']??0); $defaultSource=(int)($items[1]['id']??0); ?>
<div class="page">
    <div class="page-head"><div><h1>Поиск и объединение дублей</h1><div class="page-sub">Объединяйте карточки, сохраняя историю, характеристики, изображения, переводы и черновики.</div></div></div>
    <?php if ($notice): ?><div class="alert alert-ok"><?= e($notice) ?></div><?php endif; ?>
    <?php if ($error): ?><div class="alert alert-error"><?= e($error) ?></div><?php endif; ?>
    <div class="grid-2">
        <div class="card"><h2>Группы дублей</h2><div class="table-wrap"><table class="mini-table">
            <thead><tr><th>Тип</th><th>Значение</th><th>Кол-во</th></tr></thead><tbody>
            <?php foreach ($groups as $g): ?><tr><td><?= e($g['kind']) ?></td><td><a href="<?= e(base_url('/duplicates?kind=' . rawurlencode($g['kind']) . '&val=' . rawurlencode($g['val']))) ?>"><?= e($g['val']) ?></a></td><td><?= (int)$g['c'] ?></td></tr><?php endforeach; ?>
            </tbody></table></div></div>
        <div class="card"><h2>Товары группы</h2>
            <?php if (!$items): ?><div class="empty-state">Выберите группу дублей слева.</div><?php else: ?>
            <div class="table-wrap"><table class="mini-table"><thead><tr><th>ID</th><th>Товар</th><th>Поставщик</th><th>Артикул</th><th>EAN</th><th>Цена</th><th>Наличие</th></tr></thead><tbody>
                <?php foreach ($items as $it): ?><tr><td><?= (int)$it['id'] ?></td><td><?= e($it['name']) ?></td><td><?= e($it['supplier_name']) ?></td><td><?= e($it['article']) ?></td><td><?= e($it['ean13']) ?></td><td><?= e($it['price']) ?></td><td><?= (int)$it['available']?'Да':'Нет' ?></td></tr><?php endforeach; ?>
            </tbody></table></div>
            <?php if (count($items)>1): ?><form method="post" action="<?= e(base_url('/duplicates/merge')) ?>" class="form grid-2" onsubmit="return confirm('Объединить товары? Источник будет скрыт, а его дополнительные данные перенесены в основную карточку.')">
                <input type="hidden" name="_csrf" value="<?= e(csrf_token()) ?>"><input type="hidden" name="kind" value="<?= e($_GET['kind']==='article'?'article':'ean13') ?>"><input type="hidden" name="value" value="<?= e($_GET['val']??'') ?>">
                <label>Оставить основной карточкой<select name="target_id" required><?php foreach($items as $it): ?><option value="<?= (int)$it['id'] ?>" <?= (int)$it['id']===$defaultTarget?'selected':'' ?>>#<?= (int)$it['id'] ?> · <?= e($it['supplier_name']) ?> · <?= e($it['name']) ?></option><?php endforeach; ?></select></label>
                <label>Объединить и архивировать<select name="source_id" required><?php foreach($items as $it): ?><option value="<?= (int)$it['id'] ?>" <?= (int)$it['id']===$defaultSource?'selected':'' ?>>#<?= (int)$it['id'] ?> · <?= e($it['supplier_name']) ?> · <?= e($it['name']) ?></option><?php endforeach; ?></select></label>
                <button class="btn btn-primary" type="submit">Объединить выбранные карточки</button>
            </form><?php endif; ?>
            <?php endif; ?>
        </div>
    </div>
</div>

<div class="page">
  <div class="page-head"><h1>Команда</h1><div class="page-sub">Запрошуйте колег і керуйте доступом до розділів каталогу.</div></div>
  <?php if ($notice): ?><div class="alert alert-ok"><?= e($notice) ?></div><?php endif; ?>
  <?php if ($error): ?><div class="alert alert-error"><?= e($error) ?></div><?php endif; ?>
  <?php if (!empty($inviteUrl)): ?><div class="card" style="border-left:4px solid #3658dc"><strong>Посилання для запрошення</strong><p>Скопіюйте зараз і передайте учаснику. Після оновлення сторінки посилання сховається.</p><input class="cell-input" readonly value="<?= e($inviteUrl) ?>" onclick="this.select()"></div><?php endif; ?>
  <div class="card">
    <h2>Запросити учасника</h2>
    <p>Посилання діє 7 днів. Учасник самостійно задасть пароль; листи не надсилаються.</p>
    <form method="post" action="<?= e(base_url('/users')) ?>" class="form">
      <input type="hidden" name="_csrf" value="<?= e(csrf_token()) ?>">
      <label>Пошта учасника<input type="email" name="email" required><small>Це окрема контактна пошта, вона не буде логіном.</small></label>
      <?php if (($user['role']??'')==='owner'): ?><label>Роль<select name="role"><option value="manager">Контент-менеджер</option><option value="admin">Адміністратор</option></select></label><?php endif; ?>
      <fieldset style="border:1px solid var(--border,#d8e0f0);border-radius:12px;padding:16px"><legend>Права контент-менеджера</legend><div class="form" style="grid-template-columns:repeat(auto-fit,minmax(220px,1fr))">
      <?php foreach ($permissionLabels as $key=>$label): ?><label style="display:flex;gap:8px;align-items:center"><input type="checkbox" name="permissions[]" value="<?= e($key) ?>" <?= in_array($key,['dashboard.view','catalog.view','catalog.edit'],true)?'checked':'' ?>><?= e($label) ?></label><?php endforeach; ?>
      </div></fieldset>
      <button type="submit" class="btn btn-primary">Створити запрошення</button>
    </form>
  </div>
  <div class="card"><h2>Учасники</h2><div class="table-wrap"><table class="table"><thead><tr><th>Обліковий запис</th><th>Роль та доступ</th><th>Дії з картками · 30 днів</th><th>Стан</th><th>Дії</th></tr></thead><tbody>
  <?php foreach ($users as $u): $st=$stats[(int)$u['id']]??null; ?><tr><td><strong><?= e($u['full_name'] ?: $u['login']) ?></strong><br><span class="muted">Логін: <?= e($u['login']) ?><?php if (!empty($u['email'])): ?> · <?= e($u['email']) ?><?php endif; ?></span></td><td>
    <?php if ($u['role']==='owner' || ($u['role']==='admin' && ($user['role']??'')!=='owner')): ?><strong><?= $u['role']==='owner'?'Власник':'Адміністратор' ?></strong>
    <?php else: ?><form id="member-<?= (int)$u['id'] ?>" method="post" action="<?= e(base_url('/users/'.(int)$u['id'])) ?>"><input type="hidden" name="_csrf" value="<?= e(csrf_token()) ?>"><input class="cell-input" name="full_name" value="<?= e($u['full_name']) ?>" placeholder="Ім’я">
      <?php if (($user['role']??'')==='owner'): ?><select class="cell-input" name="role"><option value="manager" <?= $u['role']==='manager'?'selected':'' ?>>Контент-менеджер</option><option value="admin" <?= $u['role']==='admin'?'selected':'' ?>>Адміністратор</option></select><?php else: ?><input type="hidden" name="role" value="manager"><strong>Контент-менеджер</strong><?php endif; ?>
      <details><summary>Налаштувати права</summary><div class="form" style="grid-template-columns:repeat(auto-fit,minmax(190px,1fr));margin-top:10px"><?php foreach ($permissionLabels as $key=>$label): ?><label style="display:flex;gap:8px;align-items:center"><input type="checkbox" name="permissions[]" value="<?= e($key) ?>" <?= in_array($key,$u['permissions']??['dashboard.view','catalog.view','catalog.edit'],true)?'checked':'' ?>><?= e($label) ?></label><?php endforeach; ?></div></details>
      <label style="display:flex;gap:8px;align-items:center"><input type="checkbox" name="is_active" value="1" <?= $u['is_active']?'checked':'' ?>>Активний</label></form>
    <?php endif; ?>
    </td><td><strong><?= (int)($st['actions_30d']??0) ?></strong> дій<?php if (!empty($st['drafts_30d'])): ?><br><span class="muted"><?= (int)$st['drafts_30d'] ?> чернеток</span><?php endif; ?><?php if (!empty($st['last_activity'])): ?><br><span class="muted">Остання: <?= e($st['last_activity']) ?></span><?php endif; ?></td><td><?= $u['is_active']?'Активний':'Вимкнений' ?></td><td><?php if ($u['role']!=='owner' && !($u['role']==='admin' && ($user['role']??'')!=='owner') && (int)$u['id']!==(int)$user['id']): ?><button form="member-<?= (int)$u['id'] ?>" class="btn btn-sm" type="submit">Зберегти</button><?php endif; ?></td></tr><?php endforeach; ?>
  </tbody></table></div></div>
  <?php if ($invites): ?><div class="card"><h2>Очікують прийняття</h2><div class="table-wrap"><table class="table"><thead><tr><th>Пошта</th><th>Роль</th><th>Діє до</th><th></th></tr></thead><tbody><?php foreach($invites as $i): ?><tr><td><?= e($i['email']) ?></td><td><?= $i['role']==='admin'?'Адміністратор':'Контент-менеджер' ?></td><td><?= e($i['expires_at']) ?></td><td><form method="post" action="<?= e(base_url('/users/invitations/'.(int)$i['id'].'/revoke')) ?>"><input type="hidden" name="_csrf" value="<?= e(csrf_token()) ?>"><button class="btn btn-sm" type="submit">Відкликати</button></form></td></tr><?php endforeach; ?></tbody></table></div></div><?php endif; ?>
</div>

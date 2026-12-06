<?php  ?>
<div class="page">
    <div class="page-head">
        <h1><?= e(__('Users')) ?></h1>
        <div class="page-sub"><?= e(__('Users subtitle')) ?></div>
    </div>

    <?php if ($notice): ?><div class="alert alert-ok"><?= e($notice) ?></div><?php endif; ?>
    <?php if ($error):  ?><div class="alert alert-error"><?= e($error) ?></div><?php endif; ?>

    <div class="card">
        <h2><?= e(__('Create user')) ?></h2>
        <form method="post" action="<?= e(base_url('/users')) ?>" class="form user-create-form">
            <input type="hidden" name="_csrf" value="<?= e(csrf_token()) ?>">
            <label><?= e(__('Login field')) ?><input type="text" name="login" required></label>
            <label><?= e(__('Password')) ?><input type="password" name="password" required minlength="4"></label>
            <label><?= e(__('Full name')) ?><input type="text" name="full_name"></label>
            <label><?= e(__('Role')) ?>
                <select name="role">
                    <option value="manager">manager</option>
                    <option value="admin">admin</option>
                </select>
            </label>
            <button type="submit" class="btn btn-primary"><?= e(__('Create')) ?></button>
        </form>
    </div>

    <div class="card">
        <h2><?= e(__('List')) ?></h2>
        <?php foreach ($users as $u): $fid = 'uf' . (int)$u['id']; $dfid = 'df' . (int)$u['id']; ?>
            <form id="<?= $fid ?>"  method="post" action="<?= e(base_url('/users/' . (int)$u['id'])) ?>">
                <input type="hidden" name="_csrf" value="<?= e(csrf_token()) ?>">
            </form>
            <form id="<?= $dfid ?>" method="post" action="<?= e(base_url('/users/' . (int)$u['id'] . '/del')) ?>" onsubmit="return confirm('<?= e(__('Delete user confirm')) ?>')">
                <input type="hidden" name="_csrf" value="<?= e(csrf_token()) ?>">
            </form>
        <?php endforeach; ?>
        <div class="table-wrap">
        <table class="table">
            <thead><tr><th>ID</th><th><?= e(__('Login field')) ?></th><th><?= e(__('Full name')) ?></th><th><?= e(__('Role')) ?></th><th><?= e(__('Active')) ?></th><th><?= e(__('Password')) ?></th><th><?= e(__('Created')) ?></th><th><?= e(__('Actions')) ?></th></tr></thead>
            <tbody>
            <?php foreach ($users as $u): $fid = 'uf' . (int)$u['id']; $dfid = 'df' . (int)$u['id']; ?>
                <tr>
                    <td>#<?= (int)$u['id'] ?></td>
                    <td class="mono"><?= e($u['login']) ?></td>
                    <td><input form="<?= $fid ?>" class="cell-input" type="text" name="full_name" value="<?= e($u['full_name']) ?>"></td>
                    <td>
                        <select form="<?= $fid ?>" name="role" class="cell-input">
                            <option value="manager" <?= $u['role']=='manager'?'selected':'' ?>>manager</option>
                            <option value="admin" <?= $u['role']=='admin'?'selected':'' ?>>admin</option>
                        </select>
                    </td>
                    <td><input form="<?= $fid ?>" type="checkbox" name="is_active" value="1" <?= $u['is_active']?'checked':'' ?>></td>
                    <td><input form="<?= $fid ?>" class="cell-input" type="password" name="password" placeholder="<?= e(__('No changes')) ?>"></td>
                    <td class="mono"><?= e($u['created_at']) ?></td>
                    <td class="row-actions">
                        <button form="<?= $fid ?>"  type="submit" class="btn btn-sm"><?= e(__('Save')) ?></button>
                        <button form="<?= $dfid ?>" type="submit" class="btn btn-sm btn-danger">×</button>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
        </div>
    </div>
</div>

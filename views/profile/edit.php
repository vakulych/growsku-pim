<div class="page profile-page">
    <div class="page-head">
        <h1><?= e(__('Profile')) ?></h1>
        <div class="page-sub"><?= e($me['login']) ?> · <span class="pill"><?= e($me['role']) ?></span></div>
    </div>

    <?php if ($notice): ?><div class="alert alert-ok"><?= e($notice) ?></div><?php endif; ?>
    <?php if ($error): ?><div class="alert alert-error"><?= e($error) ?></div><?php endif; ?>

    <div class="two-col">
        <div>
            <form method="post" action="<?= e(base_url('/profile')) ?>" enctype="multipart/form-data" class="form" id="profile-form">
                <input type="hidden" name="_csrf" value="<?= e(csrf_token()) ?>">

                <div class="card">
                    <h2><?= e(__('Avatar')) ?></h2>
                    <div class="avatar-editor">
                        <div class="avatar-preview" id="avatar-preview">
                            <?php if (!empty($me['avatar_path'])): ?>
                                <img src="<?= e(base_url($me['avatar_path'])) ?>" alt="" id="avatar-preview-img">
                            <?php else: ?>
                                <span id="avatar-preview-letter"><?= e(mb_substr($me['full_name'] ?: $me['login'], 0, 1)) ?></span>
                                <img src="" alt="" id="avatar-preview-img" style="display:none">
                            <?php endif; ?>
                        </div>
                        <div class="avatar-editor-actions">
                            <label class="btn btn-sm" for="avatar-input"><?= e(__('Change avatar')) ?></label>
                            <input type="file" name="avatar" id="avatar-input" accept="image/png,image/jpeg,image/webp" style="display:none">
                            <?php if (!empty($me['avatar_path'])): ?>
                                <label class="check-inline avatar-remove"><input type="checkbox" name="remove_avatar" value="1"> <?= e(__('Remove avatar')) ?></label>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>

                <div class="card">
                    <h2><?= e(__('Account')) ?></h2>
                    <label><?= e(__('Full name')) ?><input type="text" name="full_name" value="<?= e($me['full_name']) ?>" required></label>
                    <div class="grid-2">
                        <label><?= e(__('Login field')) ?><input type="text" value="<?= e($me['login']) ?>" disabled></label>
                        <label><?= e(__('Member since')) ?><input type="text" value="<?= e($me['created_at']) ?>" disabled></label>
                    </div>
                </div>

                <div class="card">
                    <h2><?= e(__('Change password')) ?></h2>
                    <div class="grid-2">
                        <label><?= e(__('Current password')) ?><input type="password" name="current_password" autocomplete="current-password"></label>
                        <label><?= e(__('New password')) ?><input type="password" name="new_password" autocomplete="new-password"></label>
                    </div>
                    <div class="images-hint"><?= e(__('Leave blank to keep')) ?></div>
                </div>

                <button class="btn btn-primary btn-lg" type="submit"><?= e(__('Save changes')) ?></button>
            </form>
        </div>
    </div>
</div>
<script>
(function(){
  var input = document.getElementById('avatar-input');
  if (!input) return;
  input.addEventListener('change', function(){
    var f = input.files && input.files[0];
    if (!f) return;
    var reader = new FileReader();
    reader.onload = function(e){
      var img = document.getElementById('avatar-preview-img');
      var letter = document.getElementById('avatar-preview-letter');
      img.src = e.target.result;
      img.style.display = '';
      if (letter) letter.style.display = 'none';
    };
    reader.readAsDataURL(f);
  });
})();
</script>

<section class="card" id="menu-settings">
<h2><?= e(__('Customize menu')) ?></h2><p><?= e(__('Menu hint')) ?></p>
<form method="post" action="<?= e(base_url('/profile/menu')) ?>">
<input type="hidden" name="_csrf" value="<?= e(csrf_token()) ?>">
<div id="menu-options">
<?php $menuItems=\App\MenuPreferences::items(); $menuChosen=\App\MenuPreferences::get() ?? array_keys($menuItems);
foreach (array_unique(array_merge($menuChosen,array_keys($menuItems))) as $path): ?>
<div class="toolbar" style="margin:6px 0"><label class="check-inline"><input type="checkbox" name="menu[]" value="<?= e($path) ?>" <?= in_array($path,$menuChosen,true)?'checked':'' ?>><?= e(__($menuItems[$path])) ?></label>
<button type="button" class="btn btn-sm menu-up" aria-label="↑">↑</button><button type="button" class="btn btn-sm menu-down" aria-label="↓">↓</button></div>
<?php endforeach; ?></div>
<button class="btn btn-primary"><?= e(__('Save')) ?></button><button class="btn" name="reset" value="1"><?= e(__('Reset menu')) ?></button>
</form></section>
<script>document.getElementById('menu-options').addEventListener('click',function(e){const row=e.target.closest('.toolbar');if(!row)return;if(e.target.closest('.menu-up')&&row.previousElementSibling)row.before(row.previousElementSibling);if(e.target.closest('.menu-down')&&row.nextElementSibling)row.after(row.nextElementSibling);});</script>

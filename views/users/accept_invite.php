<!doctype html>
<html lang="uk">
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Приєднатися до команди</title>
<body style="margin:0;background:#edf2fa;color:#18233d;font:15px system-ui,-apple-system,sans-serif;min-height:100vh;display:grid;place-items:center">
<main style="width:min(440px,calc(100% - 32px));box-sizing:border-box;background:#fff;border:1px solid #e2e8f3;border-radius:18px;padding:28px;box-shadow:0 8px 28px #192c5410">
  <div style="font-weight:750;color:#3658dc;margin-bottom:28px">grow<span style="color:#1b2741">sku</span></div>
  <h1 style="font-size:24px;margin:0 0 8px">Приєднатися до команди</h1>
  <p style="color:#687694;margin:0 0 22px">Запрошення для <?= e($invite['email']) ?>. Заповніть свої дані для акаунта.</p>
  <?php if ($error): ?><div style="background:#fff0f0;color:#b42332;border-radius:9px;padding:12px;margin-bottom:16px"><?= e($error) ?></div><?php endif; ?>
  <form method="post">
    <input type="hidden" name="_csrf" value="<?= e(csrf_token()) ?>">
    <label style="display:block;font-weight:600;margin-bottom:14px">Ім’я<input type="text" name="first_name" maxlength="80" autocomplete="given-name" required style="display:block;box-sizing:border-box;width:100%;margin-top:7px;padding:12px;border:1px solid #d4dced;border-radius:9px"></label>
    <label style="display:block;font-weight:600;margin-bottom:14px">Прізвище<input type="text" name="last_name" maxlength="80" autocomplete="family-name" required style="display:block;box-sizing:border-box;width:100%;margin-top:7px;padding:12px;border:1px solid #d4dced;border-radius:9px"></label>
    <label style="display:block;font-weight:600;margin-bottom:14px">Логін<input type="text" name="login" minlength="3" maxlength="64" pattern="[A-Za-z0-9._-]{3,64}" autocomplete="username" autocapitalize="none" required style="display:block;box-sizing:border-box;width:100%;margin-top:7px;padding:12px;border:1px solid #d4dced;border-radius:9px"><small style="display:block;color:#687694;margin-top:5px">Логін не зобов’язаний збігатися з поштою.</small></label>
    <label style="display:block;font-weight:600;margin-bottom:14px">Електронна пошта<input type="email" name="email" value="<?= e($invite['email']) ?>" readonly required autocomplete="email" style="display:block;box-sizing:border-box;width:100%;margin-top:7px;padding:12px;border:1px solid #d4dced;border-radius:9px;background:#f7f9fd"></label>
    <label style="display:block;font-weight:600">Пароль<input type="password" name="password" minlength="10" required autocomplete="new-password" style="display:block;box-sizing:border-box;width:100%;margin-top:7px;padding:12px;border:1px solid #d4dced;border-radius:9px"></label>
    <p style="font-size:13px;color:#687694">Пароль має містити щонайменше 10 символів.</p>
    <button style="width:100%;border:0;border-radius:9px;padding:13px;background:#3658dc;color:#fff;font-weight:700;cursor:pointer">Створити акаунт</button>
  </form>
</main>
</body>
</html>

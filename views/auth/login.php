<?php $lang = app_lang(); ?>
<!DOCTYPE html>
<html lang="<?= e($lang) ?>">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title><?= e(__('Login')) ?> · GrowSKU</title>
<link rel="icon" href="<?= e(base_url('favicon.ico')) ?>" sizes="any">
<link rel="icon" type="image/png" sizes="32x32" href="<?= e(base_url('assets/img/logo-icon-32.png')) ?>">
<link rel="apple-touch-icon" href="<?= e(base_url('assets/img/logo-icon-180.png')) ?>">
<link rel="preconnect" href="https://fonts.googleapis.com">
<link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">
<link rel="stylesheet" href="<?= e(base_url('assets/app.css')) ?>?v=20261011a">
</head>
<body class="login-bg">
<div class="login-side">
    <span class="login-side-orb login-side-orb-1"></span>
    <span class="login-side-orb login-side-orb-2"></span>
    <span class="login-side-orb login-side-orb-3"></span>
    <div class="login-side-top">
        <span class="brand-logo-chip"><img class="brand-logo-icon" src="<?= e(base_url('assets/img/logo-icon-64.png')) ?>" alt="" width="18" height="18"></span>
        <b>GrowSKU</b>
    </div>
    <div class="login-side-mid">
        <h1><?= e(__('Login hero title')) ?></h1>
        <p><?= e(__('Login hero text')) ?></p>
    </div>
    <div class="login-side-stats">
        <div><b>XML/YML</b><span><?= e(__('Login stat feeds')) ?></span></div>
        <div><b>CSV · XLSX</b><span><?= e(__('Login stat export')) ?></span></div>
        <div><b>API</b><span><?= e(__('Login stat sync')) ?></span></div>
    </div>
</div>
<div class="login-form-col">
    <div class="login-card">
        <div class="login-brand-mobile">
            <img class="brand-logo-icon" src="<?= e(base_url('assets/img/logo-icon-64.png')) ?>" alt="" width="26" height="26">
            <b>GrowSKU</b>
        </div>
        <div class="login-brand">
            <div class="app-title"><?= e(__('Sign in')) ?></div>
            <div class="app-sub"><?= e(__('Login sub text')) ?></div>
        </div>
        <?php if (!empty($error)): ?>
            <div class="alert alert-error"><?= e($error) ?></div>
        <?php endif; ?>
        <form method="post" action="<?= e(base_url('/login')) ?>" class="form">
            <input type="hidden" name="_csrf" value="<?= e(csrf_token()) ?>">
            <input type="hidden" name="r" value="<?= e($return) ?>">
            <label><?= e(__('Login field')) ?><input type="text" name="login" required autofocus autocomplete="username"></label>
            <label><?= e(__('Password')) ?><input type="password" name="password" required autocomplete="current-password"></label>
            <button class="btn btn-primary btn-block btn-lg" type="submit"><?= e(__('Sign in')) ?></button>
        </form>
        <div class="login-foot"><?= e(__('Login foot text')) ?></div>
    </div>
</div>
</body>
</html>

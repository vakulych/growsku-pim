<?php

$user = $user ?? \App\Auth::user();
$appName = 'GrowSKU';
$lang = app_lang();

/* --- current path, used to highlight the active nav item --- */
$__reqPath = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';
$__base = rtrim($GLOBALS['config']['base_url'] ?? '', '/');
if ($__base !== '' && str_starts_with($__reqPath, $__base)) {
    $__reqPath = substr($__reqPath, strlen($__base));
}
$__reqPath = '/' . ltrim($__reqPath, '/');
if ($__reqPath !== '/' && str_ends_with($__reqPath, '/')) $__reqPath = rtrim($__reqPath, '/');

if (!function_exists('nav_is_active')) {
    function nav_is_active(string $href, string $current): bool {
        if ($href === '/dashboard') return $current === '/' || $current === '/dashboard';
        if ($href === '/catalog') return $current === '/catalog' || str_starts_with($current, '/product/');
        if ($href === '/settings/currency') return str_starts_with($current, '/settings');
        return $current === $href || str_starts_with($current, $href . '/');
    }
}
if (!function_exists('nav_icon')) {
    function nav_icon(string $name): string {
        $paths = [
            'grid'      => '<rect x="3" y="3" width="7" height="7" rx="1.5"/><rect x="14" y="3" width="7" height="7" rx="1.5"/><rect x="14" y="14" width="7" height="7" rx="1.5"/><rect x="3" y="14" width="7" height="7" rx="1.5"/>',
            'box'       => '<path d="M12 3l8 4.5v9L12 21l-8-4.5v-9L12 3z"/><path d="M4 7.5L12 12l8-4.5"/><path d="M12 12v9"/>',
            'truck'     => '<rect x="1.5" y="6.5" width="13" height="9.5" rx="1"/><path d="M14.5 10h4l3 3v3h-7z"/><circle cx="6" cy="18.2" r="1.7"/><circle cx="17.3" cy="18.2" r="1.7"/>',
            'tag'       => '<path d="M3 11.5V5a2 2 0 012-2h6.5L21 12.5l-8.5 8.5L3 11.5z"/><circle cx="8" cy="8" r="1.4"/>',
            'download'  => '<path d="M12 3v12"/><path d="M7 10l5 5 5-5"/><path d="M4 19h16"/>',
            'refresh'   => '<path d="M4 4v6h6"/><path d="M20 20v-6h-6"/><path d="M5.3 9.3a7 7 0 0112-3.1M18.7 14.7a7 7 0 01-12 3.1"/>',
            'sheet'     => '<rect x="3" y="3" width="18" height="18" rx="2"/><path d="M3 9h18M9 21V9"/>',
            'shuffle'   => '<path d="M4 5h3.5l7 14H18"/><path d="M4 19h3.5l2.2-4.4"/><path d="M14.5 5H18"/><path d="M18 5l-3.5 3.5M18 19l-3.5-3.5"/>',
            'copy'      => '<rect x="8.5" y="8.5" width="12" height="12" rx="2"/><path d="M4.5 14.5h-1a2 2 0 01-2-2v-9a2 2 0 012-2h9a2 2 0 012 2v1"/>',
            'file'      => '<path d="M13.5 3H7a2 2 0 00-2 2v14a2 2 0 002 2h10a2 2 0 002-2V8.5z"/><path d="M13.5 3v5.5H19"/>',
            'zap'       => '<path d="M12.5 2L4 13.5h6.5L10 22l8.5-11.5H12z"/>',
            'send'      => '<path d="M22 2L11 13"/><path d="M22 2l-7 20-4-9-9-4 20-7z"/>',
            'sliders'   => '<line x1="4" y1="6" x2="20" y2="6"/><circle cx="9" cy="6" r="2"/><line x1="4" y1="12" x2="20" y2="12"/><circle cx="15" cy="12" r="2"/><line x1="4" y1="18" x2="20" y2="18"/><circle cx="7" cy="18" r="2"/>',
            'percent'   => '<line x1="19" y1="5" x2="5" y2="19"/><circle cx="6.7" cy="6.7" r="2.4"/><circle cx="17.3" cy="17.3" r="2.4"/>',
            'settings'  => '<circle cx="12" cy="12" r="3"/><path d="M19.4 15a1.7 1.7 0 00.3 1.9l.1.1a2 2 0 11-2.9 2.9l-.1-.1a1.7 1.7 0 00-1.9-.3 1.7 1.7 0 00-1 1.6V21a2 2 0 01-4 0v-.2a1.7 1.7 0 00-1-1.6 1.7 1.7 0 00-1.9.3l-.1.1a2 2 0 11-2.9-2.9l.1-.1a1.7 1.7 0 00.3-1.9 1.7 1.7 0 00-1.6-1H3a2 2 0 010-4h.2a1.7 1.7 0 001.6-1 1.7 1.7 0 00-.3-1.9l-.1-.1a2 2 0 112.9-2.9l.1.1a1.7 1.7 0 001.9.3H9a1.7 1.7 0 001.6-1V3a2 2 0 014 0v.2a1.7 1.7 0 001.6 1 1.7 1.7 0 001.9-.3l.1-.1a2 2 0 112.9 2.9l-.1.1a1.7 1.7 0 00-.3 1.9v.1a1.7 1.7 0 001.6 1H21a2 2 0 010 4h-.2a1.7 1.7 0 00-1.6 1z"/>',
            'users'     => '<path d="M17 21v-2a4 4 0 00-4-4H6a4 4 0 00-4 4v2"/><circle cx="10" cy="7" r="4"/><path d="M23 21v-2a4 4 0 00-3-3.9"/><path d="M16 3.1a4 4 0 010 7.8"/>',
            'clipboard' => '<path d="M9 2h6a1 1 0 011 1v1H8V3a1 1 0 011-1z"/><rect x="5" y="4" width="14" height="18" rx="2"/><path d="M9 12h6M9 16h6"/>',
            'database'  => '<ellipse cx="12" cy="5" rx="8" ry="3"/><path d="M4 5v14c0 1.7 3.6 3 8 3s8-1.3 8-3V5"/><path d="M4 12c0 1.7 3.6 3 8 3s8-1.3 8-3"/>',
            'logout'    => '<path d="M9 21H5a2 2 0 01-2-2V5a2 2 0 012-2h4"/><polyline points="16 17 21 12 16 7"/><line x1="21" y1="12" x2="9" y2="12"/>',
            'menu'      => '<line x1="3" y1="6" x2="21" y2="6"/><line x1="3" y1="12" x2="21" y2="12"/><line x1="3" y1="18" x2="21" y2="18"/>',
            'chevron'   => '<polyline points="15 18 9 12 15 6"/>',
            'x'         => '<line x1="18" y1="6" x2="6" y2="18"/><line x1="6" y1="6" x2="18" y2="18"/>',
        ];
        $d = $paths[$name] ?? $paths['grid'];
        return '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">' . $d . '</svg>';
    }
}

$isAdmin = $user && ($user['role'] === 'admin');

/* nav model: [href, label, icon] plus optional group headers */
$navTop = [
    ['/dashboard', __('Dashboard nav'), 'grid'],
    ['/catalog', __('Catalog'), 'box'],
];
$navGroups = [
    __('Products and pricing nav') => [
        ['/suppliers', __('Suppliers'), 'truck'],
        ['/pricing', __('Pricing nav'), 'tag'],
        ['/margin', __('Margin nav'), 'percent'],
        ['/inventory', __('Inventory nav'), 'box'],
        ['/export', __('Export'), 'download'],
    ],
    __('Import and data nav') => [
        ['/sync-logs', __('Sync logs nav'), 'refresh'],
        ['/excel', __('Excel nav'), 'sheet'],
        ['/mappings', __('Mappings nav'), 'shuffle'],
        ['/duplicates', __('Duplicates nav'), 'copy'],
        ['/drafts', __('Drafts nav'), 'file'],
        ['/webhooks', __('Webhooks nav'), 'zap'],
        ['/api-export', __('Api export nav'), 'send'],
        ['/features', __('Features nav'), 'sliders'],
        ['/quality', __('Quality nav'), 'clipboard'],
    ],
    __('System nav') => array_values(array_filter([
        ['/settings/currency', __('Settings'), 'settings'],
        $isAdmin ? ['/users', __('Users'), 'users'] : null,
        $isAdmin ? ['/audit', __('Audit nav'), 'clipboard'] : null,
        $isAdmin ? ['/backups', __('Backups nav'), 'database'] : null,
    ])),
];
if ($user && ($menuPaths = \App\MenuPreferences::get()) !== null) {
    $allItems = $navTop;
    foreach ($navGroups as $items) $allItems = array_merge($allItems, $items);
    $byPath = []; foreach ($allItems as $item) $byPath[$item[0]] = $item;
    $navTop = []; foreach ($menuPaths as $path) if (isset($byPath[$path])) $navTop[] = $byPath[$path];
    $navGroups = [];
}
?><!DOCTYPE html>
<html lang="<?= e($lang) ?>">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title><?= e($appName) ?></title>
<link rel="icon" href="<?= e(base_url('favicon.ico')) ?>" sizes="any">
<link rel="icon" type="image/png" sizes="32x32" href="<?= e(base_url('assets/img/logo-icon-32.png')) ?>">
<link rel="apple-touch-icon" href="<?= e(base_url('assets/img/logo-icon-180.png')) ?>">
<link rel="preconnect" href="https://fonts.googleapis.com">
<link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">
<link rel="stylesheet" href="<?= e(base_url('assets/app.css')) ?>?v=20261205b">
<link rel="stylesheet" href="<?= e(base_url('assets/app-polish.css')) ?>?v=20261206f">
<link rel="stylesheet" href="<?= e(base_url('assets/workbench.css')) ?>?v=20261206h">
<?php if ($user): ?>
<meta id="csrf" data-token="<?= e(csrf_token()) ?>">

<script>
(function(){
  try {
    if (localStorage.getItem(<?= json_encode('sn_collapsed_'.(int)$user['id']) ?>) === '1') document.documentElement.classList.add('sn-collapsed');
  } catch (e) {}
})();
</script>
<?php endif; ?>
</head>
<body>
<div class="shell">
    <?php if ($user): ?>
    <div class="side-nav-backdrop" id="side-nav-backdrop"></div>
    <aside class="side-nav" id="side-nav">
        <div class="side-nav-head">
            <a class="side-nav-brand" href="<?= e(base_url('/')) ?>" aria-label="<?= e($appName) ?>">
                <img class="brand-logo-icon" src="<?= e(base_url('assets/img/logo-icon-64.png')) ?>" alt="" width="26" height="26">
                <span class="side-nav-brand-text brand-wordmark">grow<span class="brand-accent">sku</span></span>
            </a>
            <button type="button" class="side-nav-collapse-btn" id="side-nav-collapse-btn" title="<?= e(__('Collapse menu nav')) ?>"><?= nav_icon('chevron') ?></button>
            <button type="button" class="side-nav-close-btn" id="side-nav-close-btn" aria-label="<?= e(__('Close menu nav')) ?>"><?= nav_icon('x') ?></button>
        </div>
        <nav class="side-nav-body">
            <?php foreach ($navTop as [$href, $label, $icon]): ?>
                <a class="side-nav-link<?= nav_is_active($href, $__reqPath) ? ' active' : '' ?>" href="<?= e(base_url($href)) ?>" title="<?= e($label) ?>">
                    <?= nav_icon($icon) ?><span><?= e($label) ?></span>
                </a>
            <?php endforeach; ?>
            <?php foreach ($navGroups as $groupLabel => $items): if (!$items) continue; ?>
                <div class="side-nav-label"><span><?= e($groupLabel) ?></span></div>
                <?php foreach ($items as [$href, $label, $icon]): ?>
                    <a class="side-nav-link<?= nav_is_active($href, $__reqPath) ? ' active' : '' ?>" href="<?= e(base_url($href)) ?>" title="<?= e($label) ?>">
                        <?= nav_icon($icon) ?><span><?= e($label) ?></span>
                    </a>
                <?php endforeach; ?>
            <?php endforeach; ?>
        </nav>
        <a class="side-nav-link" href="<?= e(base_url('/profile#menu-settings')) ?>" title="<?= e(__('Customize menu')) ?>"><?= nav_icon('settings') ?><span><?= e(__('Customize menu')) ?></span></a>
        <div class="side-nav-foot">
            <a class="side-nav-user" href="<?= e(base_url('/profile')) ?>" title="<?= e(__('Profile')) ?>">
                <?php if (!empty($user['avatar'])): ?>
                    <div class="side-nav-avatar side-nav-avatar-img"><img src="<?= e(base_url($user['avatar'])) ?>" alt=""></div>
                <?php else: ?>
                    <div class="side-nav-avatar"><?= e(mb_substr($user['name'] ?: $user['login'], 0, 1)) ?></div>
                <?php endif; ?>
                <div class="side-nav-user-info">
                    <div class="side-nav-uname"><?= e($user['name'] ?: $user['login']) ?></div>
                    <div class="side-nav-urole"><?= e($user['role']) ?></div>
                </div>
            </a>
            <a class="side-nav-logout" href="<?= e(base_url('/logout')) ?>" title="<?= e(__('Logout')) ?>"><?= nav_icon('logout') ?></a>
        </div>
    </aside>
    <div class="app-main">
        <header class="topbar">
            <button type="button" class="topbar-burger" id="side-nav-burger" aria-label="<?= e(__('Open menu nav')) ?>"><?= nav_icon('menu') ?></button>
            <button type="button" class="topbar-rail-btn" id="topbar-rail-btn" title="<?= e(__('Toggle menu nav')) ?>"><?= nav_icon('menu') ?></button>
            <div class="lang-switch" aria-label="Language" style="margin-left:auto;">
                <a class="<?= $lang === 'uk' ? 'on' : '' ?>" href="<?= e(lang_url('uk')) ?>">UA</a>
                <a class="<?= $lang === 'ru' ? 'on' : '' ?>" href="<?= e(lang_url('ru')) ?>">RU</a>
            </div>
            <div class="topbar-user">
                <span class="uname"><?= e($user['name'] ?: $user['login']) ?></span>
                <a class="btn btn-sm btn-ghost" href="<?= e(base_url('/logout')) ?>"><?= nav_icon('logout') ?></a>
            </div>
        </header>
        <main class="content"><?= $content ?></main>
    </div>
    <?php else: ?>
    <main class="content" style="width:100%;"><?= $content ?></main>
    <?php endif; ?>
</div>
<script>
window.APP_BASE = <?= json_encode(rtrim($GLOBALS['config']['base_url'] ?? '', '/')) ?>;
window.APP_LANG = <?= json_encode($lang) ?>;
window.APP_I18N = <?= json_encode([
    'AI working'=>__('AI working'),'AI empty'=>__('AI empty'),'AI applied'=>__('AI applied'),'AI unavailable'=>__('AI unavailable'),
    'AI card working'=>__('AI card working'),'AI card ready'=>__('AI card ready'),'AI card applied'=>__('AI card applied'),
    'AI batch stopping'=>__('AI batch stopping'),'AI batch select first'=>__('AI batch select first'),'AI batch max products'=>__('AI batch max products'),
    'AI batch generating'=>__('AI batch generating'),'AI batch draft created'=>__('AI batch draft created'),'AI batch progress'=>__('AI batch progress'),
    'AI batch stopped'=>__('AI batch stopped'),'AI batch review note'=>__('AI batch review note'),
    'Name'=>__('Name'),'Short description'=>__('Short description'),'Description'=>__('Description'),'Meta title'=>__('Meta title'),'Meta description'=>__('Meta description'),'Tags'=>__('Tags'),
    'Selected' => __('Selected'),
    'categories stat' => __('categories stat'),
    'Mapping visible count' => __('Mapping visible count'),
    'products stat' => __('products stat'),
    'in stock stat' => __('in stock stat'),
    'brands stat' => __('brands stat'),
    'No categories' => __('No categories'),
    'products count' => __('products count'),
    'Choose category' => __('Choose category'),
    'Nothing found' => __('Nothing found'),
    'No image' => __('No image'),
    'In stock' => __('In stock'),
    'Out of stock' => __('Out of stock'),
    'Edited short' => __('Edited short'),
    'Select' => __('Select'),
    'Edit arrow' => __('Edit arrow'),
    'No description short' => __('No description short'),
    'Parameter name' => __('Parameter name'),
    'Value' => __('Value'),
    'Drag to reorder' => __('Drag to reorder'),
    'Cover photo' => __('Cover photo'),
    'Translating' => __('Translating'),
    'Translate failed' => __('Translate failed'),
    'Detected language' => __('Detected language'),
    'Nothing to translate' => __('Nothing to translate'),
    'All products' => __('All products'),
    'View grid' => __('View grid'),
    'View list' => __('View list'),
    'Per page' => __('Per page'),
    'Reset all' => __('Reset all'),
    'Expand all' => __('Expand all'),
    'Collapse all' => __('Collapse all'),
    'Of' => __('Of'),
    'Status' => __('Status'),
    'Search label' => __('Search label'),
    'Brand label' => __('Brand label'),
    'Load error' => __('Load error'),
    'Retry' => __('Retry'),
    'Filtered empty' => __('Filtered empty'),
    'Clear search' => __('Clear search'),
    'Filter by brand' => __('Filter by brand'),
    'Edit short' => __('Edit short'),
    'Loading' => __('Loading'),
    'Selected on page' => __('Selected on page'),
    'Shortcut hint' => __('Shortcut hint'),
    'Name' => __('Name'),
    'Article' => __('Article'),
    'Price' => __('Price'),
    'Brand' => __('Brand'),
    'Only in stock' => __('Only in stock'),
    'Only without image' => __('Only without image'),
    'Only without description' => __('Only without description'),
    'Only edited' => __('Only edited'),
    'Only exported' => __('Only exported'),
    'Not exported' => __('Not exported'),
    'Reset filters' => __('Reset filters'),
], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?>;
</script>
<script src="<?= e(base_url('assets/app.js')) ?>?v=20261206a"></script>
<?php if ($user): ?>
<script>
(function(){
    var html = document.documentElement;
    var burger = document.getElementById('side-nav-burger');
    var railBtn = document.getElementById('topbar-rail-btn');
    var collapseBtn = document.getElementById('side-nav-collapse-btn');
    var closeBtn = document.getElementById('side-nav-close-btn');
    var backdrop = document.getElementById('side-nav-backdrop');

    function openMobile(){ html.classList.add('sn-open'); }
    function closeMobile(){ html.classList.remove('sn-open'); }
    function toggleRail(){
        var collapsed = html.classList.toggle('sn-collapsed');
        try { localStorage.setItem(<?= json_encode('sn_collapsed_'.(int)$user['id']) ?>, collapsed ? '1' : '0'); } catch(e){}
    }

    burger && burger.addEventListener('click', openMobile);
    closeBtn && closeBtn.addEventListener('click', closeMobile);
    backdrop && backdrop.addEventListener('click', closeMobile);
    collapseBtn && collapseBtn.addEventListener('click', toggleRail);
    railBtn && railBtn.addEventListener('click', function(){
        // on mobile widths the rail button acts as the burger; on desktop it acts as collapse toggle
        if (window.matchMedia('(max-width: 920px)').matches) openMobile();
        else toggleRail();
    });
})();
</script>
<?php endif; ?>
</body>
</html>

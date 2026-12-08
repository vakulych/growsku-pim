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
    /* Icons: Lucide (https://lucide.dev), ISC license. */
    function nav_icon(string $name): string {
        $paths = [
            'grid'      => '<rect width="7" height="9" x="3" y="3" rx="1"/><rect width="7" height="5" x="14" y="3" rx="1"/><rect width="7" height="9" x="14" y="12" rx="1"/><rect width="7" height="5" x="3" y="16" rx="1"/>',
            'box'       => '<path d="M11 21.73a2 2 0 0 0 2 0l7-4A2 2 0 0 0 21 16V8a2 2 0 0 0-1-1.73l-7-4a2 2 0 0 0-2 0l-7 4A2 2 0 0 0 3 8v8a2 2 0 0 0 1 1.73z"/><path d="M12 22V12"/><polyline points="3.29 7 12 12 20.71 7"/><path d="m7.5 4.27 9 5.15"/>',
            'truck'     => '<path d="M14 18V6a2 2 0 0 0-2-2H4a2 2 0 0 0-2 2v11a1 1 0 0 0 1 1h2"/><path d="M15 18H9"/><path d="M19 18h2a1 1 0 0 0 1-1v-3.65a1 1 0 0 0-.22-.624l-3.48-4.35A1 1 0 0 0 17.52 8H14"/><circle cx="17" cy="18" r="2"/><circle cx="7" cy="18" r="2"/>',
            'tag'       => '<path d="M12.586 2.586A2 2 0 0 0 11.172 2H4a2 2 0 0 0-2 2v7.172a2 2 0 0 0 .586 1.414l8.704 8.704a2.426 2.426 0 0 0 3.42 0l6.58-6.58a2.426 2.426 0 0 0 0-3.42z"/><circle cx="7.5" cy="7.5" r=".5" fill="currentColor"/>',
            'download'  => '<path d="M12 15V3"/><path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"/><path d="m7 10 5 5 5-5"/>',
            'refresh'   => '<path d="M3 12a9 9 0 0 1 9-9 9.75 9.75 0 0 1 6.74 2.74L21 8"/><path d="M21 3v5h-5"/><path d="M21 12a9 9 0 0 1-9 9 9.75 9.75 0 0 1-6.74-2.74L3 16"/><path d="M8 16H3v5"/>',
            'sheet'     => '<path d="M6 22a2 2 0 0 1-2-2V4a2 2 0 0 1 2-2h8a2.4 2.4 0 0 1 1.704.706l3.588 3.588A2.4 2.4 0 0 1 20 8v12a2 2 0 0 1-2 2z"/><path d="M14 2v5a1 1 0 0 0 1 1h5"/><path d="M8 13h2"/><path d="M14 13h2"/><path d="M8 17h2"/><path d="M14 17h2"/>',
            'shuffle'   => '<path d="m18 14 4 4-4 4"/><path d="m18 2 4 4-4 4"/><path d="M2 18h1.973a4 4 0 0 0 3.3-1.7l5.454-8.6a4 4 0 0 1 3.3-1.7H22"/><path d="M2 6h1.972a4 4 0 0 1 3.6 2.2"/><path d="M22 18h-6.041a4 4 0 0 1-3.3-1.8l-.359-.45"/>',
            'copy'      => '<rect width="14" height="14" x="8" y="8" rx="2" ry="2"/><path d="M4 16c-1.1 0-2-.9-2-2V4c0-1.1.9-2 2-2h10c1.1 0 2 .9 2 2"/>',
            'file'      => '<path d="M12.659 22H18a2 2 0 0 0 2-2V8a2.4 2.4 0 0 0-.706-1.706l-3.588-3.588A2.4 2.4 0 0 0 14 2H6a2 2 0 0 0-2 2v9.34"/><path d="M14 2v5a1 1 0 0 0 1 1h5"/><path d="M10.378 12.622a1 1 0 0 1 3 3.003L8.36 20.637a2 2 0 0 1-.854.506l-2.867.837a.5.5 0 0 1-.62-.62l.836-2.869a2 2 0 0 1 .506-.853z"/>',
            'zap'       => '<path d="M18 16.98h-5.99c-1.1 0-1.95.94-2.48 1.9A4 4 0 0 1 2 17c.01-.7.2-1.4.57-2"/><path d="m6 17 3.13-5.78c.53-.97.1-2.18-.5-3.1a4 4 0 1 1 6.89-4.06"/><path d="m12 6 3.13 5.73C15.66 12.7 16.9 13 18 13a4 4 0 0 1 0 8"/>',
            'send'      => '<path d="M10.03 15.76a3 3 0 0 0-1.8-1.8l-5.71-2.08a1 1 0 0 1 .1-1.8l17-7a1 1 0 0 1 1.3 1.3l-7 17a1 1 0 0 1-1.86-.04z"/><path d="M20.7 3.3 9.34 14.66"/>',
            'calendar'  => '<rect x="3" y="4" width="18" height="17" rx="2"/><path d="M16 2v4M8 2v4M3 10h18"/><path d="M8 14h.01M12 14h.01M16 14h.01M8 17h.01M12 17h.01"/>',
            'sliders'   => '<path d="M10 5H3"/><path d="M12 19H3"/><path d="M14 3v4"/><path d="M16 17v4"/><path d="M21 12h-9"/><path d="M21 19h-5"/><path d="M21 5h-7"/><path d="M8 10v4"/><path d="M8 12H3"/>',
            'percent'   => '<line x1="19" x2="5" y1="5" y2="19"/><circle cx="6.5" cy="6.5" r="2.5"/><circle cx="17.5" cy="17.5" r="2.5"/>',
            'settings'  => '<path d="M9.671 4.136a2.34 2.34 0 0 1 4.659 0 2.34 2.34 0 0 0 3.319 1.915 2.34 2.34 0 0 1 2.33 4.033 2.34 2.34 0 0 0 0 3.831 2.34 2.34 0 0 1-2.33 4.033 2.34 2.34 0 0 0-3.319 1.915 2.34 2.34 0 0 1-4.659 0 2.34 2.34 0 0 0-3.32-1.915 2.34 2.34 0 0 1-2.33-4.033 2.34 2.34 0 0 0 0-3.831A2.34 2.34 0 0 1 6.35 6.051a2.34 2.34 0 0 0 3.319-1.915"/><circle cx="12" cy="12" r="3"/>',
            'users'     => '<path d="M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2"/><path d="M16 3.128a4 4 0 0 1 0 7.744"/><path d="M22 21v-2a4 4 0 0 0-3-3.87"/><circle cx="9" cy="7" r="4"/>',
            'clipboard' => '<rect width="8" height="4" x="8" y="2" rx="1" ry="1"/><path d="M16 4h2a2 2 0 0 1 2 2v14a2 2 0 0 1-2 2H6a2 2 0 0 1-2-2V6a2 2 0 0 1 2-2h2"/><path d="m9 14 2 2 4-4"/>',
            'scroll'    => '<path d="M15 12h-5"/><path d="M15 8h-5"/><path d="M19 17V5a2 2 0 0 0-2-2H4"/><path d="M8 21h12a2 2 0 0 0 2-2v-1a1 1 0 0 0-1-1H11a1 1 0 0 0-1 1v1a2 2 0 1 1-4 0V5a2 2 0 1 0-4 0v2a1 1 0 0 0 1 1h3"/>',
            'warehouse' => '<path d="M18 21V10a1 1 0 0 0-1-1H7a1 1 0 0 0-1 1v11"/><path d="M22 19a2 2 0 0 1-2 2H4a2 2 0 0 1-2-2V8a2 2 0 0 1 1.132-1.803l7.95-3.974a2 2 0 0 1 1.837 0l7.948 3.974A2 2 0 0 1 22 8z"/><path d="M6 13h12"/><path d="M6 17h12"/>',
            'database'  => '<ellipse cx="12" cy="5" rx="9" ry="3"/><path d="M3 12a9 3 0 0 0 5 2.69"/><path d="M21 9.3V5"/><path d="M3 5v14a9 3 0 0 0 6.47 2.88"/><path d="M12 12v4h4"/><path d="M13 20a5 5 0 0 0 9-3 4.5 4.5 0 0 0-4.5-4.5c-1.33 0-2.54.54-3.41 1.41L12 16"/>',
            'logout'    => '<path d="m16 17 5-5-5-5"/><path d="M21 12H9"/><path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4"/>',
            'menu'      => '<path d="M4 5h16"/><path d="M4 12h16"/><path d="M4 19h16"/>',
            'chevron'   => '<path d="m15 18-6-6 6-6"/>',
            'x'         => '<path d="M18 6 6 18"/><path d="m6 6 12 12"/>',
        ];
        $d = $paths[$name] ?? $paths['grid'];
        return '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">' . $d . '</svg>';
    }
}

$isAdmin = $user && in_array(($user['role'] ?? ''), ['owner', 'admin'], true);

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
        ['/inventory', __('Inventory nav'), 'warehouse'],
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
        ['/team-work', __('Team workflow'), 'calendar'],
    ],
    __('System nav') => array_values(array_filter([
        ['/settings/currency', __('Settings'), 'settings'],
        $isAdmin ? ['/users', __('Users'), 'users'] : null,
        $isAdmin ? ['/audit', __('Audit nav'), 'scroll'] : null,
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
<link rel="stylesheet" href="<?= e(base_url('assets/app-polish.css')) ?>?v=20261208a">
<link rel="stylesheet" href="<?= e(base_url('assets/workbench.css')) ?>?v=20261206f">
<link rel="stylesheet" href="<?= e(base_url('assets/studio.css')) ?>?v=20261206s">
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
    'Workflow draft' => __('Workflow draft'),
    'Workflow ready' => __('Workflow ready'),
    'Workflow published' => __('Workflow published'),
    'Edited by' => __('Edited by'),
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

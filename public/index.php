<?php
declare(strict_types=1);

$root = dirname(__DIR__);
$configPath = $root . '/config.php';
if (!file_exists($configPath)) {
    header('Content-Type: text/html; charset=UTF-8');
    echo '<h1>Setup required</h1><p>Скопіюйте <code>config.example.php</code> у <code>config.php</code> та налаштуйте підключення до БД.</p>';
    exit;
}
$config = require $configPath;

require $root . '/src/helpers.php';
require $root . '/src/DB.php';
require $root . '/src/DecimalValue.php';
require $root . '/src/Installer.php';
require $root . '/src/Auth.php';
require $root . '/src/Router.php';
require $root . '/src/XmlImporter.php';
require $root . '/src/SupplierFeedDownloader.php';
require $root . '/src/SupplierImportReview.php';
require $root . '/src/SupplierFeedImporter.php';
require $root . '/src/SupplierImportQueue.php';
require $root . '/src/ImageProcessor.php';
require $root . '/src/Exporter.php';
require $root . '/src/CurrencyService.php';
require $root . '/src/ExportFeedService.php';
require $root . '/src/AuditLogger.php';
require $root . '/src/CacheService.php';
require $root . '/src/PricingService.php';
require $root . '/src/WebhookService.php';
require $root . '/src/ApiExportService.php';
require $root . '/src/WorkflowService.php';
require $root . '/src/BackupService.php';
require $root . '/src/ExcelCatalogService.php';
require $root . '/src/Controllers/AuthController.php';
require $root . '/src/Controllers/SuppliersController.php';
require $root . '/src/Controllers/CatalogController.php';
require $root . '/src/Controllers/ProductController.php';
require $root . '/src/Controllers/ExportController.php';
require $root . '/src/Controllers/SettingsController.php';
require $root . '/src/Controllers/UsersController.php';
require $root . '/src/Controllers/DashboardController.php';
require $root . '/src/Controllers/PricingController.php';
require $root . '/src/Controllers/ApiController.php';
require $root . '/src/Controllers/ToolsController.php';
require $root . '/src/Controllers/ApiExportController.php';
require $root . '/src/MarketplaceConnectorService.php';
App\MarketplaceConnectorService::configure((string)($config['app_secret'] ?? ''));
require $root . '/src/Controllers/ProfileController.php';
require $root . '/src/TranslationService.php';
require $root . '/src/MenuPreferences.php';
require $root . '/src/AttributeAI.php';
require_once $root . '/src/PreferredOffer.php';
require $root . '/src/Controllers/AttributeAIController.php';
require $root . '/src/Controllers/WorkflowController.php';

App\DB::init($config['db']);
App\Auth::init($config);

// When a canonical HTTPS origin is configured, never serve login or form pages over HTTP.
$canonicalBase = rtrim((string)($config['base_url'] ?? ''), '/');
if (str_starts_with(strtolower($canonicalBase), 'https://') && !App\Auth::isHttps()) {
    $requestUri = (string)($_SERVER['REQUEST_URI'] ?? '/');
    if (!str_starts_with($requestUri, '/') || str_starts_with($requestUri, '//')) $requestUri = '/';
    header('Location: ' . $canonicalBase . $requestUri, true, 302);
    exit;
}

if (!empty($config['auto_install'])) {
    App\Installer::run($config);
}

$router = new App\Router($config);

$router->add('GET',  '/login',  [App\Controllers\AuthController::class, 'showLogin']);
$router->add('POST', '/login',  [App\Controllers\AuthController::class, 'doLogin']);
$router->add('GET',  '/logout', [App\Controllers\AuthController::class, 'logout']);
$router->add('GET',  '/feed/{token}', [App\Controllers\ExportController::class, 'feed']);
$router->add('GET',  '/invite/{token}', [App\Controllers\UsersController::class, 'accept']);
$router->add('POST', '/invite/{token}', [App\Controllers\UsersController::class, 'accept']);
$router->add('GET',  '/api/v1/stats', [App\Controllers\ApiController::class, 'stats']);
$router->add('GET',  '/api/v1/suppliers', [App\Controllers\ApiController::class, 'suppliers']);
$router->add('GET',  '/api/v1/products', [App\Controllers\ApiController::class, 'products']);
$router->add('GET',  '/api/v1/products/{id}', [App\Controllers\ApiController::class, 'product']);
$router->add('GET',  '/api/v1/sync-logs', [App\Controllers\ApiController::class, 'syncLogs']);
$router->add('GET',  '/api/v1/feed-products', [App\Controllers\ApiController::class, 'feedProducts']);

$router->group(function($r) {
    $r->add('GET',  '/',                        [App\Controllers\DashboardController::class, 'index']);
    $r->add('GET',  '/dashboard',                [App\Controllers\DashboardController::class, 'index']);
    $r->add('GET',  '/team-work',                [App\Controllers\WorkflowController::class, 'index']);
    $r->add('GET',  '/workflow/queue',           [App\Controllers\WorkflowController::class, 'queue']);
    $r->add('GET',  '/workflow/queue/product/{id}', [App\Controllers\WorkflowController::class, 'queueProduct']);
    $r->add('POST', '/workflow/queue/save',      [App\Controllers\WorkflowController::class, 'queueSave']);
    $r->add('POST', '/workflow/queue/send',      [App\Controllers\WorkflowController::class, 'queueSend']);
    $r->add('POST', '/team-work/tasks',          [App\Controllers\WorkflowController::class, 'createTask']);
    $r->add('POST', '/team-work/assign',         [App\Controllers\WorkflowController::class, 'assignTask']);
    $r->add('POST', '/team-work/close',          [App\Controllers\WorkflowController::class, 'closeDay']);
    $r->add('POST', '/workflow/ready',           [App\Controllers\WorkflowController::class, 'ready']);
    $r->add('POST', '/workflow/send',            [App\Controllers\WorkflowController::class, 'send']);
    $r->add('GET',  '/suppliers',               [App\Controllers\SuppliersController::class, 'index']);
    $r->add('GET',  '/suppliers/jobs',          [App\Controllers\SuppliersController::class, 'jobs']);
    $r->add('POST', '/suppliers/upload',        [App\Controllers\SuppliersController::class, 'upload']);
    $r->add('POST', '/suppliers/{id}/delete',   [App\Controllers\SuppliersController::class, 'delete']);
    $r->add('POST', '/suppliers/{id}/reparse',  [App\Controllers\SuppliersController::class, 'reparse']);
    $r->add('POST', '/suppliers/imports/{id}/apply', [App\Controllers\SuppliersController::class, 'applyImport']);
    $r->add('POST', '/suppliers/imports/{id}/reject', [App\Controllers\SuppliersController::class, 'rejectImport']);
    $r->add('GET',  '/suppliers/{id}/mapping', [App\Controllers\SuppliersController::class, 'mapping']);
    $r->add('POST', '/suppliers/{id}/mapping', [App\Controllers\SuppliersController::class, 'saveMapping']);
    $r->add('POST', '/suppliers/{id}/settings', [App\Controllers\SuppliersController::class, 'settings']);

    $r->add('GET',  '/catalog',                    [App\Controllers\CatalogController::class, 'index']);
    $r->add('GET',  '/api/tree',                   [App\Controllers\CatalogController::class, 'apiTree']);
    $r->add('GET',  '/api/products',               [App\Controllers\CatalogController::class, 'apiProducts']);
    $r->add('GET',  '/api/stats',                  [App\Controllers\CatalogController::class, 'apiStats']);
    $r->add('POST', '/api/inline',                 [App\Controllers\CatalogController::class, 'apiInlineUpdate']);
    $r->add('POST', '/api/bulk',                   [App\Controllers\CatalogController::class, 'apiBulk']);

    $r->add('GET',  '/product/{id}',              [App\Controllers\ProductController::class, 'show']);
    $r->add('POST', '/product/{id}',              [App\Controllers\ProductController::class, 'update']);
    $r->add('POST', '/product/{id}/preferred-offer', [App\Controllers\ProductController::class, 'preferredOffer']);
    $r->add('POST', '/product/{id}/params',       [App\Controllers\ProductController::class, 'updateParams']);
    $r->add('POST', '/product/{id}/images',       [App\Controllers\ProductController::class, 'updateImages']);
    $r->add('POST', '/product/{id}/translations', [App\Controllers\ProductController::class, 'updateTranslations']);
    $r->add('POST', '/product/{id}/translate-auto', [App\Controllers\ProductController::class, 'autoTranslate']);

    $r->add('POST', '/profile/menu', [App\Controllers\ProfileController::class, 'saveMenu']);
    $r->add('GET',  '/profile',  [App\Controllers\ProfileController::class, 'edit']);
    $r->add('POST', '/profile',  [App\Controllers\ProfileController::class, 'update']);

    $r->add('POST', '/api/selection',              [App\Controllers\ExportController::class, 'selection']);
    $r->add('GET',  '/export',                     [App\Controllers\ExportController::class, 'form']);
    $r->add('POST', '/export/build',               [App\Controllers\ExportController::class, 'build']);
    $r->add('GET',  '/export/download/{name}',     [App\Controllers\ExportController::class, 'download']);
    $r->add('POST', '/export/{id}/refresh',         [App\Controllers\ExportController::class, 'refresh']);
    $r->add('POST', '/export/{id}/delete',          [App\Controllers\ExportController::class, 'deleteJob']);
    $r->add('POST', '/export/refresh-all',           [App\Controllers\ExportController::class, 'refreshAll']);

    $r->add('GET',  '/pricing',                  [App\Controllers\PricingController::class, 'index']);
    $r->add('POST', '/pricing',                  [App\Controllers\PricingController::class, 'create']);
    $r->add('POST', '/pricing/{id}/delete',      [App\Controllers\PricingController::class, 'delete']);
    $r->add('GET',  '/sync-logs',                [App\Controllers\ToolsController::class, 'syncLogs']);
    $r->add('GET',  '/audit',                    [App\Controllers\ToolsController::class, 'audit']);
    $r->add('GET',  '/mappings',                 [App\Controllers\ToolsController::class, 'mappings']);
    $r->add('POST', '/mappings',                 [App\Controllers\ToolsController::class, 'saveMappings']);
    $r->add('GET',  '/duplicates',               [App\Controllers\ToolsController::class, 'duplicates']);
    $r->add('POST', '/duplicates/merge',         [App\Controllers\ToolsController::class, 'mergeDuplicate']);
    $r->add('GET',  '/excel',                    [App\Controllers\ToolsController::class, 'excel']);
    $r->add('GET',  '/excel/export',             [App\Controllers\ToolsController::class, 'excelExport']);
    $r->add('POST', '/excel/import',             [App\Controllers\ToolsController::class, 'excelImport']);
    $r->add('POST', '/images/process',           [App\Controllers\ToolsController::class, 'processImages']);
    $r->add('GET',  '/backups',                  [App\Controllers\ToolsController::class, 'backups']);
    $r->add('POST', '/backups/create',           [App\Controllers\ToolsController::class, 'createBackup']);
    $r->add('GET',  '/backups/download/{name}',  [App\Controllers\ToolsController::class, 'downloadBackup']);
    $r->add('POST', '/backups/restore',          [App\Controllers\ToolsController::class, 'restoreBackup']);
    $r->add('GET',  '/webhooks',                 [App\Controllers\ToolsController::class, 'webhooks']);
    $r->add('POST', '/webhooks',                 [App\Controllers\ToolsController::class, 'saveWebhook']);
    $r->add('POST', '/webhooks/retry',           [App\Controllers\ToolsController::class, 'retryWebhooks']);
    $r->add('POST', '/webhooks/{id}/delete',     [App\Controllers\ToolsController::class, 'deleteWebhook']);
    $r->add('GET',  '/api-export',               [App\Controllers\ApiExportController::class, 'index']);
    $r->add('POST', '/api-export',               [App\Controllers\ApiExportController::class, 'save']);
    $r->add('POST', '/api-export/{id}/delete',   [App\Controllers\ApiExportController::class, 'delete']);
    $r->add('POST', '/api-export/{id}/run',      [App\Controllers\ApiExportController::class, 'runNow']);
    $r->add('POST', '/api-export/{id}/update',     [App\Controllers\ApiExportController::class, 'update']);
    $r->add('POST', '/api-export/{id}/toggle',     [App\Controllers\ApiExportController::class, 'toggle']);
    $r->add('POST', '/api-export/{id}/resync',     [App\Controllers\ApiExportController::class, 'resync']);
    $r->add('POST', '/api-export/{id}/retry',      [App\Controllers\ApiExportController::class, 'retryFailed']);
    $r->add('POST', '/api-export/{id}/test',       [App\Controllers\ApiExportController::class, 'test']);
    $r->add('GET', '/api-export/{id}/preview',    [App\Controllers\ApiExportController::class, 'preview']);
    $r->add('GET',  '/drafts',                   [App\Controllers\ToolsController::class, 'drafts']);
    $r->add('POST', '/drafts/{id}/review',       [App\Controllers\ToolsController::class, 'reviewDraft']);
    $r->add('GET', '/features/ai', [App\Controllers\AttributeAIController::class,'settings']);
    $r->add('POST', '/features/ai', [App\Controllers\AttributeAIController::class,'save']);
    $r->add('POST', '/product/{id}/ai-params', [App\Controllers\AttributeAIController::class,'generate']);
    $r->add('POST', '/product/{id}/ai-card', [App\Controllers\AttributeAIController::class,'generateCard']);
    $r->add('POST', '/product/{id}/ai-example', [App\Controllers\AttributeAIController::class,'example']);
    $r->add('POST', '/product/{id}/ai-card-example', [App\Controllers\AttributeAIController::class,'cardExample']);
    $r->add('GET', '/ai-batch', [App\Controllers\AttributeAIController::class,'batchPage']);
    $r->add('POST', '/ai-batch/generate', [App\Controllers\AttributeAIController::class,'batchGenerate']);
    $r->add('GET',  '/features',                 [App\Controllers\ToolsController::class, 'features']);
    $r->add('GET',  '/margin',                   [App\Controllers\ToolsController::class, 'margin']);
    $r->add('GET',  '/inventory',                [App\Controllers\ToolsController::class, 'inventory']);
    $r->add('GET',  '/quality',                  [App\Controllers\ToolsController::class, 'quality']);

    $r->add('GET',  '/settings/currency',          [App\Controllers\SettingsController::class, 'currency']);
    $r->add('POST', '/settings/currency',          [App\Controllers\SettingsController::class, 'saveCurrency']);

    $r->add('GET',  '/users',           [App\Controllers\UsersController::class, 'index']);
    $r->add('POST', '/users',           [App\Controllers\UsersController::class, 'create']);
    $r->add('POST', '/users/{id}',      [App\Controllers\UsersController::class, 'update']);
    $r->add('POST', '/users/{id}/del',  [App\Controllers\UsersController::class, 'delete']);
    $r->add('POST', '/users/invitations/{id}/revoke', [App\Controllers\UsersController::class, 'revokeInvite']);
});

$router->dispatch();

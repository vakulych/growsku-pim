<?php
declare(strict_types=1);

namespace App;

final class Router
{
    private array $routes = [];
    private bool $inGroup = false;

    public function __construct(private array $config) {}

    public function add(string $method, string $path, array $handler): void
    {
        $this->routes[] = [
            'method'  => strtoupper($method),
            'path'    => $path,
            'handler' => $handler,
            'auth'    => $this->inGroup,
        ];
    }

    public function group(callable $fn): void
    {
        $prev = $this->inGroup;
        $this->inGroup = true;
        $fn($this);
        $this->inGroup = $prev;
    }

    public function dispatch(): void
    {
        $method = $_SERVER['REQUEST_METHOD'];
        $uri    = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH) ?: '/';
        $base   = rtrim($this->config['base_url'] ?? '', '/');
        if ($base && str_starts_with($uri, $base)) {
            $uri = substr($uri, strlen($base));
        }
        $uri = '/' . ltrim($uri, '/');
        if ($uri !== '/' && str_ends_with($uri, '/')) $uri = rtrim($uri, '/');

        foreach ($this->routes as $r) {
            if ($r['method'] !== $method && $r['method'] !== 'ANY') continue;
            $pattern = preg_replace('#\{([a-zA-Z_][a-zA-Z0-9_]*)\}#', '(?P<$1>[^/]+)', $r['path']);
            $regex = '#^' . $pattern . '$#u';
            if (preg_match($regex, $uri, $m)) {
                if ($r['auth']) {
                    Auth::requireAuth();
                    Auth::refreshAccess();
                    $permission = self::permissionFor($uri, $method);
                    Auth::setRoutePermission($permission);
                    if ($permission === null) Auth::requireAdmin();
                    else Auth::requirePermission($permission);
                }
                $args = array_filter($m, fn($k) => !is_int($k), ARRAY_FILTER_USE_KEY);
                [$class, $action] = $r['handler'];
                $ctrl = new $class($this->config);
                $ctrl->$action($args);
                Auth::setRoutePermission(null);
                return;
            }
        }

        http_response_code(404);
        echo view('errors/404', [], 'layout');
    }

    private static function permissionFor(string $path, string $method): ?string
    {
        if (preg_match('#^/users(?:/|$)#', $path)) return null;
        if (str_starts_with($path,'/workflow/send')) return 'export.manage';
        if (str_starts_with($path,'/workflow') || str_starts_with($path,'/team-work')) return 'catalog.edit';
        if (preg_match('#^/(?:audit|backups|webhooks|api-export|drafts|excel|images/process|features/ai|ai-batch|mappings|duplicates|sync-logs|settings/currency)#', $path)) return null;
        if (preg_match('#^/(?:dashboard)?$#', $path)) return 'dashboard.view';
        if (preg_match('#^/(?:catalog|api/tree|api/products|api/stats)$#', $path)) return 'catalog.view';
        if ($path === '/profile/menu' || $path === '/profile') return 'dashboard.view';
        if (preg_match('#^/(?:api/inline|api/bulk)#', $path)) return 'catalog.edit';
        if (preg_match('#^/product/[^/]+/ai-#', $path)) return null;
        if (preg_match('#^/product/#', $path)) return $method === 'GET' && preg_match('#^/product/[^/]+$#', $path) ? 'catalog.view' : 'catalog.edit';
        if (str_starts_with($path, '/suppliers')) return str_contains($path, 'upload') || str_contains($path, 'delete') || str_contains($path, 'settings') || str_contains($path, 'mapping') || str_contains($path, 'reparse') || str_contains($path, 'apply') || str_contains($path, 'reject') ? 'suppliers.manage' : 'suppliers.view';
        if (str_starts_with($path, '/pricing')) return 'pricing.manage';
        if (str_starts_with($path, '/export') || $path === '/api/selection') return in_array($method,['GET'],true) || str_contains($path, 'download') ? 'export.view' : 'export.manage';
        if ($path === '/quality' || $path === '/features') return 'quality.view';
        if ($path === '/inventory' || $path === '/margin') return 'inventory.view';
        if (str_starts_with($path, '/profile')) return 'dashboard.view';
        return null;
    }
}

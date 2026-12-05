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
                if ($r['auth']) Auth::requireAuth();
                $args = array_filter($m, fn($k) => !is_int($k), ARRAY_FILTER_USE_KEY);
                [$class, $action] = $r['handler'];
                $ctrl = new $class($this->config);
                $ctrl->$action($args);
                return;
            }
        }

        http_response_code(404);
        echo view('errors/404', [], 'layout');
    }
}

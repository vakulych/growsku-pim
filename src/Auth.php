<?php
declare(strict_types=1);

namespace App;

final class Auth
{
    private static array $config;
    private static ?string $routePermission = null;
    private const PERMISSIONS = ['dashboard.view','catalog.view','catalog.edit','suppliers.view','suppliers.manage','pricing.manage','export.view','export.manage','quality.view','inventory.view'];

    public static function init(array $config): void
    {
        self::$config = $config;
        if (session_status() !== PHP_SESSION_ACTIVE) {
            session_name('skay_sid');
            session_set_cookie_params([
                'lifetime' => 0,
                'path'     => '/',
                'httponly' => true,
                'samesite' => 'Lax',
                'secure'   => self::isHttps(),
            ]);
            session_start();
        }
    }

    public static function isHttps(): bool
    {
        if (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') return true;
        // Forwarded protocol is accepted only from a local/private reverse proxy.
        $remote = $_SERVER['REMOTE_ADDR'] ?? '';
        $private = filter_var($remote, FILTER_VALIDATE_IP) && !filter_var($remote, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE);
        return $private && ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https';
    }

    public static function attempt(string $login, string $password): bool
    {
        $u = DB::fetch('SELECT * FROM users WHERE login = :l AND is_active = 1', ['l' => $login]);
        if (!$u) return false;
        if (!password_verify($password, $u['password_hash'])) return false;
        $_SESSION['uid']    = (int)$u['id'];
        $_SESSION['login']  = $u['login'];
        $_SESSION['role']   = $u['role'];
        $_SESSION['permissions'] = $u['permissions'] ? (json_decode((string)$u['permissions'], true) ?: []) : null;
        $_SESSION['org_id'] = (int)($u['org_id'] ?? 0);
        $_SESSION['name']   = $u['full_name'] ?: $u['login'];
        $_SESSION['avatar'] = $u['avatar_path'] ?? null;
        session_regenerate_id(true);
        return true;
    }

    /** Refresh cached session fields (name/avatar) after a profile update, without re-login. */
    public static function refresh(): void
    {
        if (!self::check()) return;
        $u = DB::fetch('SELECT full_name, avatar_path FROM users WHERE id = :i', ['i' => (int)$_SESSION['uid']]);
        if (!$u) return;
        $_SESSION['name']   = $u['full_name'] ?: $_SESSION['login'];
        $_SESSION['avatar'] = $u['avatar_path'] ?? null;
    }

    public static function logout(): void
    {
        $_SESSION = [];
        session_destroy();
    }

    public static function check(): bool
    {
        return !empty($_SESSION['uid']);
    }

    public static function user(): ?array
    {
        if (!self::check()) return null;
        return [
            'id'     => $_SESSION['uid'],
            'login'  => $_SESSION['login'] ?? '',
            'role'   => $_SESSION['role']  ?? 'manager',
            'name'   => $_SESSION['name']  ?? '',
            'avatar' => $_SESSION['avatar'] ?? null,
            'org_id' => (int)($_SESSION['org_id'] ?? 0),
        ];
    }

    public static function isAdmin(): bool
    {
        return self::check() && in_array(($_SESSION['role'] ?? ''), ['owner','admin'], true);
    }

    public static function permissions(): array
    {
        if (self::isAdmin()) return self::PERMISSIONS;
        $permissions = $_SESSION['permissions'] ?? null;
        return is_array($permissions) ? array_values(array_intersect($permissions, self::PERMISSIONS)) : ['dashboard.view','catalog.view','catalog.edit','suppliers.view','export.view','quality.view','inventory.view'];
    }

    public static function can(string $permission): bool
    {
        self::refreshAccess();
        return self::isAdmin() || ($permission !== 'team.manage' && in_array($permission, self::permissions(), true));
    }

    public static function refreshAccess(): void
    {
        if (!self::check()) return;
        $account = DB::fetch('SELECT role,permissions,org_id,is_active FROM users WHERE id=:id', ['id'=>(int)$_SESSION['uid']]);
        if (!$account || !(int)$account['is_active']) {
            self::logout();
            redirect('/login');
        }
        $_SESSION['role'] = $account['role'];
        $_SESSION['permissions'] = $account['permissions'] ? (json_decode((string)$account['permissions'], true) ?: []) : null;
        $_SESSION['org_id'] = (int)($account['org_id'] ?? 0);
    }

    public static function setRoutePermission(?string $permission): void { self::$routePermission = $permission; }

    public static function requirePermission(string $permission): void
    {
        self::requireAuth();
        if (!self::can($permission)) { http_response_code(403); exit('Недостаточно прав для этого действия.'); }
    }

    public static function requireAuth(): void
    {
        if (!self::check()) {
            redirect('/login?r=' . urlencode($_SERVER['REQUEST_URI'] ?? '/'));
        }
    }

    public static function requireAdmin(): void
    {
        self::requireAuth();
        if (!self::isAdmin() && !(self::$routePermission && self::can(self::$routePermission))) {
            http_response_code(403);
            exit(__('Access denied admin required'));
        }
    }
}

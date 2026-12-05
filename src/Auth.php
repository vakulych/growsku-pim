<?php
declare(strict_types=1);

namespace App;

final class Auth
{
    private static array $config;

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
        ];
    }

    public static function isAdmin(): bool
    {
        return self::check() && ($_SESSION['role'] ?? '') === 'admin';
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
        if (!self::isAdmin()) {
            http_response_code(403);
            exit(__('Access denied admin required'));
        }
    }
}

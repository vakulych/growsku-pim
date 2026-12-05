<?php
declare(strict_types=1);

namespace App;

use PDO;

/**
 * Мультитенантность: центральная БД (users/organizations/api_tokens)
 * + отдельная БД каталога на каждую организацию.
 *
 * Центральная БД = config['db_central'] (если не задана — config['db']).
 * После логина Tenant переключает App\DB на БД организации пользователя.
 */
final class Tenant
{
    private static ?PDO $central = null;
    private static array $org = [];
    private static bool $resolved = false;

    public static function init(array $config): void
    {
        $cfg = $config['db_central'] ?? $config['db'];
        $dsn = sprintf('mysql:host=%s;port=%d;dbname=%s;charset=%s',
            $cfg['host'], $cfg['port'], $cfg['name'], $cfg['charset'] ?? 'utf8mb4');
        self::$central = new PDO($dsn, $cfg['user'], $cfg['pass'], [
            PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES   => false,
        ]);
    }

    public static function central(): PDO
    {
        if (!self::$central) throw new \RuntimeException('Tenant not initialized');
        return self::$central;
    }

    /** Вызвать сразу после Auth::requireAuth() в защищённой группе роутов. */
    public static function resolveForUser(): void
    {
        if (self::$resolved) return;
        self::$resolved = true;

        $uid = (int)($_SESSION['uid'] ?? 0);
        if (!$uid) return;

        $u = self::$central->prepare('SELECT org_id FROM users WHERE id = ? AND is_active = 1');
        $u->execute([$uid]);
        $user = $u->fetch();
        $orgId = (int)($user['org_id'] ?? 0);

        if (!$orgId) return; // супер-админ платформы / legacy — текущая БД

        $st = self::$central->prepare('SELECT * FROM organizations WHERE id = ? AND is_active = 1');
        $st->execute([$orgId]);
        $org = $st->fetch();

        if (!$org) {
            Auth::logout();
            redirect('/login');
        }

        self::$org = $org;
        DB::useDatabase($org['db_name']);
    }

    /** Контекст организации по API-токену. */
    public static function resolveByApiToken(array $tokenRow): bool
    {
        $st = self::$central->prepare('SELECT * FROM organizations WHERE id = ? AND is_active = 1');
        $st->execute([(int)$tokenRow['org_id']]);
        $org = $st->fetch();
        if (!$org) return false;
        self::$org = $org;
        DB::useDatabase($org['db_name']);
        return true;
    }

    public static function org(): array { return self::$org; }
    public static function orgId(): ?int { return self::$org['id'] ?? null; }
    public static function isResolved(): bool { return self::$resolved && (bool)self::$org; }

    /** Иерархия: owner (главный организации) > admin > manager. */
    public static function isOwner(): bool
    {
        return Auth::check() && ($_SESSION['role'] ?? '') === 'owner';
    }

    public static function requireOwner(): void
    {
        Auth::requireAuth();
        if (!self::isOwner()) {
            http_response_code(403);
            exit('Только владелец организации может это делать.');
        }
    }
}

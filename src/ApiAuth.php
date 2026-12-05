<?php
declare(strict_types=1);

namespace App;

/**
 * Аутентификация API по Bearer-токену + rate limit.
 * Токен выдаётся в открытом виде ОДИН раз, в БД — только sha256.
 */
final class ApiAuth
{
    public const RATE_LIMIT = 120; // запросов в минуту на токен

    /** Проверить Bearer-токен. При успехе — контекст организации. Иначе 401 и exit. */
    public static function requireToken(string $scope = 'read'): array
    {
        $header = $_SERVER['HTTP_AUTHORIZATION'] ?? $_SERVER['REDIRECT_HTTP_AUTHORIZATION'] ?? '';
        if (!preg_match('/^Bearer\s+(.+)$/i', $header, $m)) self::fail(401, 'missing_token');

        $hash = hash('sha256', trim($m[1]));
        $st = Tenant::central()->prepare(
            'SELECT * FROM api_tokens WHERE token_hash = ? AND is_active = 1'
        );
        $st->execute([$hash]);
        $token = $st->fetch();

        if (!$token || !self::checkRate((int)$token['id'])) self::fail(401, 'invalid_token');
        if (!in_array($scope, array_map('trim', explode(',', $token['scopes'])), true)) {
            self::fail(403, 'insufficient_scope');
        }

        Tenant::central()->prepare('UPDATE api_tokens SET last_used_at = NOW() WHERE id = ?')
            ->execute([(int)$token['id']]);

        if (!Tenant::resolveByApiToken($token)) self::fail(403, 'org_inactive');

        return $token;
    }

    private static function checkRate(int $tokenId): bool
    {
        $win = (int)(time() / 60);
        Tenant::central()->prepare(
            'INSERT INTO api_rate (token_id, window_min, hits) VALUES (?, ?, 1)
             ON DUPLICATE KEY UPDATE hits = hits + 1'
        )->execute([$tokenId, $win]);
        $r = Tenant::central()->prepare('SELECT hits FROM api_rate WHERE token_id = ? AND window_min = ?');
        $r->execute([$tokenId, $win]);
        return (int)$r->fetchColumn() <= self::RATE_LIMIT;
    }

    public static function fail(int $code, string $err): void
    {
        http_response_code($code);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(['ok' => false, 'error' => $err]);
        exit;
    }
}

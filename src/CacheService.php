<?php
declare(strict_types=1);

namespace App;

final class CacheService
{
    private static $redis = false;

    public static function get(string $key)
    {
        $key = self::key($key);
        try {
            if ($r = self::redis()) {
                $raw = $r->get($key);
                return $raw === false ? null : json_decode($raw, true);
            }
            $row = DB::fetch('SELECT value FROM cache_entries WHERE cache_key = :k AND expires_at > NOW()', ['k' => $key]);
            return $row ? json_decode((string)$row['value'], true) : null;
        } catch (\Throwable $e) {
            return null;
        }
    }

    public static function set(string $key, $value, int $ttl = 300): void
    {
        $key = self::key($key);
        $raw = json_encode($value, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        try {
            if ($r = self::redis()) {
                $r->setex($key, $ttl, $raw);
                return;
            }
            $exists = DB::fetch('SELECT cache_key FROM cache_entries WHERE cache_key = :k', ['k' => $key]);
            $data = ['value' => $raw, 'expires_at' => date('Y-m-d H:i:s', time() + $ttl)];
            if ($exists) DB::update('cache_entries', $data, 'cache_key = :k', ['k' => $key]);
            else DB::insert('cache_entries', ['cache_key' => $key] + $data);
        } catch (\Throwable $e) { }
    }

    public static function forgetPrefix(string $prefix): void
    {
        try {
            DB::q('DELETE FROM cache_entries WHERE cache_key LIKE :p', ['p' => self::key($prefix) . '%']);
        } catch (\Throwable $e) { }
    }

    private static function redis()
    {
        if (self::$redis !== false) return self::$redis;
        self::$redis = null;
        try {
            $enabled = DB::fetch('SELECT value FROM app_settings WHERE name = :n', ['n' => 'redis_cache_enabled']);
            if (($enabled['value'] ?? '0') !== '1' || !class_exists(\Redis::class)) return null;
            $r = new \Redis();
            $host = getenv('REDIS_HOST') ?: '127.0.0.1';
            $port = (int)(getenv('REDIS_PORT') ?: 6379);
            if (@$r->connect($host, $port, 0.2)) self::$redis = $r;
        } catch (\Throwable $e) { self::$redis = null; }
        return self::$redis;
    }

    private static function key(string $key): string
    {
        return mb_substr('skay:' . preg_replace('/[^a-zA-Z0-9:_-]+/', '_', $key), 0, 191);
    }
}

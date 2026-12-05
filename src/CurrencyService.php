<?php
declare(strict_types=1);

namespace App;

/**
 * CurrencyService — тянет актуальные курсы гривны к USD/EUR/PLN/GBP/CHF/CNY и др.
 *
 * Источники (по приоритету):
 *   1) NBU (bank.gov.ua) — официальный курс НБУ (пары X→UAH).
 *   2) monobank (api.monobank.ua) — курс наличного/безналичного.
 *   3) exchangerate.host — fallback (кросс-курс USD → любая валюта).
 *
 * Значения кэшируются в таблице `currency_rates_snapshot` и в `app_settings`
 * (для обратной совместимости с ExportFeedService::rates()).
 */
final class CurrencyService
{
    /** Валюты, которые обязательно храним. */
    public const TRACKED = ['USD', 'EUR', 'PLN', 'GBP', 'CHF', 'CNY', 'RON', 'HUF', 'CZK', 'TRY'];

    /** Как долго кэш считается свежим (сек). */
    public const CACHE_TTL_SEC = 3600;

    /**
     * Запустить синхронизацию курсов. Возвращает [rates, meta].
     * $force=true — игнорирует TTL.
     */
    public static function sync(bool $force = false): array
    {
        $lastSync = self::setting('currency_last_sync_at', '');
        if (!$force && $lastSync) {
            $ts = strtotime($lastSync) ?: 0;
            if ($ts > 0 && (time() - $ts) < self::CACHE_TTL_SEC) {
                return [self::currentRates(), ['source' => self::setting('currency_source', 'nbu'), 'cached' => true, 'fetched_at' => $lastSync]];
            }
        }

        $source = strtolower(self::setting('currency_source', 'nbu'));
        $rates  = [];
        $usedSource = $source;
        $err = null;

        try {
            if ($source === 'monobank') {
                $rates = self::fetchMonobank();
            } elseif ($source === 'exchangerate') {
                $rates = self::fetchExchangerate();
            } else {
                $rates = self::fetchNbu();
                $usedSource = 'nbu';
            }
        } catch (\Throwable $e) {
            $err = $e->getMessage();
        }

        if (!$rates && $source !== 'nbu') {
            try { $rates = self::fetchNbu(); $usedSource = 'nbu-fallback'; } catch (\Throwable $e) { $err = $err ?: $e->getMessage(); }
        }

        if (!$rates) {
            return [self::currentRates(), ['source' => 'cache', 'cached' => true, 'error' => $err, 'fetched_at' => $lastSync]];
        }

        $extra = (float) str_replace(',', '.', self::setting('currency_extra_markup', '0'));
        $factor = 1 + ($extra / 100);

        $now = date('Y-m-d H:i:s');
        foreach ($rates as $code => $rate) {
            $rate = (float)$rate;
            if ($rate <= 0) continue;
            $adjusted = round($rate * $factor, 6);
            self::upsertSnapshot($code, $adjusted, $usedSource, $now);
            self::saveSetting('currency_rate_' . $code, (string)$adjusted);
        }
        self::saveSetting('currency_rate_UAH', '1');
        self::saveSetting('currency_last_sync_at', $now);
        self::saveSetting('currency_source', $usedSource === 'nbu-fallback' ? $source : $usedSource);

        return [self::currentRates(), ['source' => $usedSource, 'cached' => false, 'fetched_at' => $now]];
    }

    /** Текущие курсы из БД, включая UAH => 1. */
    public static function currentRates(): array
    {
        $rows = DB::fetchAll("SELECT name, value FROM app_settings WHERE name LIKE 'currency_rate_%'");
        $rates = ['UAH' => 1.0];
        foreach ($rows as $r) {
            $code = strtoupper(substr((string)$r['name'], strlen('currency_rate_')));
            $val  = (float) str_replace(',', '.', (string)$r['value']);
            if ($code !== '' && $val > 0) $rates[$code] = $val;
        }
        return $rates;
    }

    /** Снепшоты по каждой валюте (для отображения даты/источника). */
    public static function snapshots(): array
    {
        $rows = DB::fetchAll('SELECT code, rate, source, fetched_at FROM currency_rates_snapshot');
        $out = [];
        foreach ($rows as $r) $out[strtoupper((string)$r['code'])] = $r;
        return $out;
    }

    /* --------------------------------------------------------------- */
    /* fetchers                                                         */
    /* --------------------------------------------------------------- */

    private static function fetchNbu(): array
    {
        $url = 'https://bank.gov.ua/NBU_Exchange/exchange?json';
        $json = self::httpGet($url);
        $data = json_decode($json, true);
        if (!is_array($data)) throw new \RuntimeException('NBU: bad JSON');
        $rates = [];
        foreach ($data as $row) {
            $code = strtoupper((string)($row['CurrencyCodeL'] ?? ''));
            $amount = (float)($row['Amount'] ?? 0);
            $units = (float)($row['Units'] ?? 1);
            if ($code === '' || $amount <= 0 || $units <= 0) continue;
            if (!in_array($code, self::TRACKED, true)) continue;
            $rates[$code] = round($amount / $units, 6);
        }
        return $rates;
    }

    private static function fetchMonobank(): array
    {
        $url = 'https://api.monobank.ua/bank/currency';
        $json = self::httpGet($url);
        $data = json_decode($json, true);
        if (!is_array($data)) throw new \RuntimeException('Monobank: bad JSON');
        $codeByNum = [
            840 => 'USD', 978 => 'EUR', 985 => 'PLN', 826 => 'GBP',
            756 => 'CHF', 156 => 'CNY', 946 => 'RON', 348 => 'HUF',
            203 => 'CZK', 949 => 'TRY',
        ];
        $rates = [];
        foreach ($data as $row) {
            $a = (int)($row['currencyCodeA'] ?? 0);
            $b = (int)($row['currencyCodeB'] ?? 0);
            if ($b !== 980) continue; // 980 = UAH
            if (!isset($codeByNum[$a])) continue;
            $code = $codeByNum[$a];
            $rate = (float)($row['rateSell'] ?? $row['rateCross'] ?? $row['rateBuy'] ?? 0);
            if ($rate <= 0) continue;
            $rates[$code] = round($rate, 6);
        }
        return $rates;
    }

    private static function fetchExchangerate(): array
    {
        $codes = implode(',', self::TRACKED);
        $url = 'https://api.exchangerate.host/latest?base=UAH&symbols=' . $codes;
        $json = self::httpGet($url);
        $data = json_decode($json, true);
        if (!is_array($data) || empty($data['rates'])) throw new \RuntimeException('Exchangerate: bad JSON');
        $rates = [];
        foreach ($data['rates'] as $code => $v) {
            $code = strtoupper((string)$code);
            $rate = (float)$v;
            if (!in_array($code, self::TRACKED, true) || $rate <= 0) continue;
            // API вернул сколько 1 UAH = X валюты, нам нужен обратный курс.
            $rates[$code] = round(1 / $rate, 6);
        }
        return $rates;
    }

    /* --------------------------------------------------------------- */
    /* util                                                             */
    /* --------------------------------------------------------------- */

    private static function httpGet(string $url): string
    {
        $ctx = stream_context_create([
            'http' => [
                'timeout'    => 12,
                'user_agent' => 'SKAY Catalog Manager (currency-sync)',
                'header'     => "Accept: application/json\r\n",
            ],
            'ssl'  => ['verify_peer' => true, 'verify_peer_name' => true],
        ]);
        $data = @file_get_contents($url, false, $ctx);
        if ($data === false || $data === '') throw new \RuntimeException('HTTP fetch failed: ' . $url);
        return $data;
    }

    private static function upsertSnapshot(string $code, float $rate, string $source, string $now): void
    {
        DB::pdo()->prepare(
            'INSERT INTO currency_rates_snapshot (code, rate, source, fetched_at)
             VALUES (:c, :r, :s, :f)
             ON DUPLICATE KEY UPDATE rate = VALUES(rate), source = VALUES(source), fetched_at = VALUES(fetched_at)'
        )->execute(['c' => $code, 'r' => $rate, 's' => $source, 'f' => $now]);
    }

    public static function setting(string $name, string $default = ''): string
    {
        $row = DB::fetch('SELECT value FROM app_settings WHERE name = :n', ['n' => $name]);
        return $row ? (string)$row['value'] : $default;
    }

    private static function saveSetting(string $name, string $value): void
    {
        $exists = DB::fetch('SELECT name FROM app_settings WHERE name = :n', ['n' => $name]);
        if ($exists) DB::update('app_settings', ['value' => $value], 'name = :n', ['n' => $name]);
        else DB::insert('app_settings', ['name' => $name, 'value' => $value]);
    }
}

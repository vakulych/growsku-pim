<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Auth;
use App\CurrencyService;
use App\DB;

final class SettingsController
{
    public function __construct(private array $config) {}

    public function currency(): void
    {
        // Автообновление курсов при первом заходе за час
        if (CurrencyService::setting('currency_auto_update', '1') === '1') {
            try { CurrencyService::sync(false); } catch (\Throwable $e) { /* ignore */ }
        }

        $rates = CurrencyService::currentRates();
        $snap  = CurrencyService::snapshots();
        foreach (['UAH', 'USD', 'EUR', 'PLN', 'GBP', 'CHF', 'CNY'] as $code) {
            if (!isset($rates[$code])) $rates[$code] = $code === 'UAH' ? 1.0 : 0.0;
        }
        ksort($rates);

        echo view('settings/currency', [
            'app_name'    => $this->config['app_name'],
            'user'        => Auth::user(),
            'rates'       => $rates,
            'snapshots'   => $snap,
            'source'      => CurrencyService::setting('currency_source', 'nbu'),
            'autoUpdate'  => CurrencyService::setting('currency_auto_update', '1') === '1',
            'extraMarkup' => CurrencyService::setting('currency_extra_markup', '0'),
            'lastSync'    => CurrencyService::setting('currency_last_sync_at', ''),
            'notice'      => flash('notice'),
            'error'       => flash('error'),
        ]);
    }

    public function saveCurrency(): void
    {
        csrf_check();
        // Настройки источника / авто-режим / доп. наценка
        $source = strtolower((string)($_POST['source'] ?? 'nbu'));
        if (!in_array($source, ['nbu', 'monobank', 'exchangerate'], true)) $source = 'nbu';
        $auto = !empty($_POST['auto_update']) ? '1' : '0';
        $markup = str_replace(',', '.', trim((string)($_POST['extra_markup'] ?? '0')));
        if (!is_numeric($markup)) $markup = '0';

        $this->setSetting('currency_source', $source);
        $this->setSetting('currency_auto_update', $auto);
        $this->setSetting('currency_extra_markup', $markup);

        // Ручные курсы (если введены)
        $codes = $_POST['code'] ?? [];
        $values = $_POST['rate'] ?? [];
        foreach ($codes as $i => $code) {
            $code = preg_replace('/[^A-Z]/', '', strtoupper((string)$code));
            if ($code === '') continue;
            $value = str_replace(',', '.', trim((string)($values[$i] ?? '')));
            if ($code === 'UAH') $value = '1';
            if ($value === '' || !is_numeric($value) || (float)$value <= 0) continue;
            $this->setSetting('currency_rate_' . $code, $value);
        }

        // Если нажали "Синхронизировать" — принудительно тянем
        if (!empty($_POST['refresh'])) {
            try {
                [, $meta] = CurrencyService::sync(true);
                flash('notice', __('Currency settings saved') . ' · ' . __('Source') . ': ' . strtoupper((string)($meta['source'] ?? '')));
            } catch (\Throwable $e) {
                flash('error', 'Sync error: ' . $e->getMessage());
            }
        } else {
            flash('notice', __('Currency settings saved'));
        }
        redirect('/settings/currency');
    }

    private function setSetting(string $name, string $value): void
    {
        $exists = DB::fetch('SELECT name FROM app_settings WHERE name = :n', ['n' => $name]);
        if ($exists) DB::update('app_settings', ['value' => $value], 'name = :n', ['n' => $name]);
        else DB::insert('app_settings', ['name' => $name, 'value' => $value]);
    }
}

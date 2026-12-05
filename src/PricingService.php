<?php
declare(strict_types=1);

namespace App;

final class PricingService
{
    public static function applyToRow(array $row): array
    {
        $price = self::toFloat($row['price'] ?? null);
        if ($price === null) return $row;

        $rule = self::bestRule($row);
        $markup = (float)($row['markup_percent'] ?? 0) + (float)($rule['markup_percent'] ?? 0);
        $final = $price * (1 + max(-99.0, $markup) / 100);

        $cost = self::toFloat($row['wholesale_price'] ?? null) ?? $price;
        $minMargin = self::toFloat($rule['min_margin_percent'] ?? null);
        if ($minMargin !== null && $minMargin > 0) {
            $minPrice = $cost / max(0.01, 1 - $minMargin / 100);
            if ($final < $minPrice) $final = $minPrice;
        }

        $row['price'] = self::roundByRule($final, (string)($rule['rounding'] ?? 'none'));
        $row['pricing_rule_id'] = $rule['id'] ?? null;
        return $row;
    }

    public static function applyMany(array $rows): array
    {
        foreach ($rows as &$row) $row = self::applyToRow($row);
        unset($row);
        return $rows;
    }

    private static function bestRule(array $row): ?array
    {
        $sid = (int)($row['supplier_id'] ?? 0);
        $cat = (string)($row['category_external_id'] ?? '');
        $brand = mb_strtolower(trim((string)($row['vendor'] ?? '')), 'UTF-8');
        $rules = DB::fetchAll(
            "SELECT * FROM pricing_rules WHERE is_active = 1
              AND (supplier_id IS NULL OR supplier_id = :s)
              AND (category_external_id IS NULL OR category_external_id = '' OR category_external_id = :c)
              ORDER BY priority ASC, id ASC",
            ['s' => $sid, 'c' => $cat]
        );
        foreach ($rules as $r) {
            $rb = mb_strtolower(trim((string)($r['brand'] ?? '')), 'UTF-8');
            if ($rb !== '' && $rb !== $brand) continue;
            return $r;
        }
        return null;
    }

    private static function roundByRule(float $value, string $mode): float
    {
        return match ($mode) {
            'integer'       => round($value),
            'ten'           => ceil($value / 10) * 10,
            'hundred'       => ceil($value / 100) * 100,
            'psychological' => max(0, ceil($value) - 0.01),
            default         => round($value, 2),
        };
    }

    private static function toFloat($v): ?float
    {
        if ($v === null || $v === '') return null;
        $s = str_replace(',', '.', (string)$v);
        return is_numeric($s) ? (float)$s : null;
    }
}

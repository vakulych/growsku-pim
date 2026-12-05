<?php
declare(strict_types=1);

namespace App;

/**
 * История правок карточки: КТО и КОГДА изменил, и какие поля.
 * Таблица product_edits живёт в БД организации.
 */
final class EditHistory
{
    /** Записать diff. $diff: ['price' => ['old'=>100,'new'=>120], ...] */
    public static function record(int $productId, array $diff): void
    {
        if (!$diff) return;
        $u = Auth::user();
        DB::insert('product_edits', [
            'product_id' => $productId,
            'user_id'    => (int)$u['id'],
            'user_name'  => (string)($u['name'] ?: $u['login']),
            'changes'    => json_encode($diff, JSON_UNESCAPED_UNICODE),
        ]);
    }

    /** Подсветка для карточки: 5 последних правок. */
    public static function latest(int $productId, int $limit = 5): array
    {
        return DB::fetchAll(
            'SELECT * FROM product_edits WHERE product_id = :p ORDER BY id DESC LIMIT ' . (int)$limit,
            ['p' => $productId]
        );
    }

    /** Последний редактор + время (для списка/шапки карточки). */
    public static function lastTouch(int $productId): ?array
    {
        return DB::fetch(
            'SELECT user_name, created_at FROM product_edits WHERE product_id = :p ORDER BY id DESC LIMIT 1',
            ['p' => $productId]
        );
    }

    /** Сводка по полям для вывода: "цена, остаток". */
    public static function changedFields(?string $changesJson): string
    {
        $d = json_decode((string)$changesJson, true);
        if (!is_array($d)) return '';
        return implode(', ', array_map(fn($k) => (string)$k, array_keys($d)));
    }
}

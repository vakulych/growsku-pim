<?php
declare(strict_types=1);

namespace App;

final class AuditLogger
{
    public static function log(string $action, string $entityType, $entityId = null, array $details = []): void
    {
        try {
            $user = class_exists(Auth::class) ? Auth::user() : null;
            DB::insert('audit_logs', [
                'user_id'    => $user['id'] ?? null,
                'user_login' => $user['login'] ?? null,
                'action'     => mb_substr($action, 0, 80),
                'entity_type'=> mb_substr($entityType, 0, 80),
                'entity_id'  => $entityId === null ? null : mb_substr((string)$entityId, 0, 80),
                'details'    => $details ? json_encode($details, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) : null,
                'ip'         => $_SERVER['REMOTE_ADDR'] ?? null,
            ]);
        } catch (\Throwable $e) {
            // Аудит не должен ломать основное действие.
        }
    }
}

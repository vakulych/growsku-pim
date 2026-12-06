<?php
declare(strict_types=1);

/**
 * Выдача API-токена для организации.
 *
 * Создать:   php scripts/api_token.php create --org=1 --name="1C обмен"
 * Список:    php scripts/api_token.php list --org=1
 * Отозвать:  php scripts/api_token.php revoke --id=3
 *
 * Токен показывается ОДИН раз — сохрани его сразу!
 */

require __DIR__ . '/../src/DB.php';

$config = require __DIR__ . '/../config.php';
App\DB::init($config['db']);

$args = getopt('', ['org::', 'name::', 'id::']);
$cmd = $argv[1] ?? 'help';

if ($cmd === 'create') {
    $orgId = (int)($args['org'] ?? 0);
    $name = $args['name'] ?? 'API';
    if (!$orgId) exit("Укажи --org=ID\n");
    $token = 'sk_live_' . bin2hex(random_bytes(24));
    $st = App\DB::pdo()->prepare(
        'INSERT INTO api_tokens (org_id, name, token_hash) VALUES (?, ?, ?)'
    );
    $st->execute([$orgId, $name, hash('sha256', $token)]);
    echo "Токен для орг #$orgId (\"$name\"):\n\n  $token\n\nСохрани его — больше он не покажется!\n";
} elseif ($cmd === 'list') {
    $orgId = (int)($args['org'] ?? 0);
    foreach (App\DB::fetchAll('SELECT id, name, is_active, last_used_at, created_at FROM api_tokens WHERE org_id = ?', [$orgId]) as $t) {
        printf("#%d  %-20s %s  last_used=%s\n", $t['id'], $t['name'], $t['is_active'] ? 'active' : 'revoked', $t['last_used_at'] ?? '—');
    }
} elseif ($cmd === 'revoke') {
    $id = (int)($args['id'] ?? 0);
    App\DB::q('UPDATE api_tokens SET is_active = 0 WHERE id = ?', [$id]);
    echo "Токен #$id отозван\n";
} else {
    echo file_get_contents(__FILE__, false, null, 5, 700);
}

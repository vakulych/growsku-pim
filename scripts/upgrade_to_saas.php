<?php
declare(strict_types=1);

/**
 * Апгрейд сингл-tenant установки -> SaaS:
 * 1. Создаёт organizations (текущая БД становится организацией #1)
 * 2. Привязывает существующего admin как owner организации
 * 3. Создаёт недостающие таблицы/колонки центральной БД
 *
 * Запуск: php scripts/upgrade_to_saas.php
 */

require __DIR__ . '/../src/DB.php';
require __DIR__ . '/../src/Tenant.php';

$config = require __DIR__ . '/../config.php';
App\DB::init($config['db']);

echo "== SKAY SaaS upgrade ==\n";

$central = App\DB::pdo();

// Колонки users
foreach ([
    "ALTER TABLE users ADD COLUMN org_id INT UNSIGNED NULL AFTER id",
    "ALTER TABLE users ADD INDEX idx_users_org (org_id)",
    "ALTER TABLE users ADD COLUMN lang VARCHAR(5) NOT NULL DEFAULT 'uk' AFTER role",
    "ALTER TABLE users ADD COLUMN last_login_at DATETIME NULL",
] as $sql) {
    try { $central->exec($sql); echo "OK: $sql\n"; }
    catch (PDOException $e) { echo "SKIP: $sql (". $e->getMessage() .")\n"; }
}

// Таблицы центральной БД
foreach ([
    "CREATE TABLE IF NOT EXISTS organizations (
      id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
      name VARCHAR(190) NOT NULL, slug VARCHAR(64) NOT NULL UNIQUE,
      db_name VARCHAR(64) NOT NULL, is_active TINYINT(1) NOT NULL DEFAULT 1,
      created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
      owner_id INT UNSIGNED NULL) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
    "CREATE TABLE IF NOT EXISTS api_tokens (
      id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, org_id INT UNSIGNED NOT NULL,
      name VARCHAR(120) NOT NULL, token_hash CHAR(64) NOT NULL UNIQUE,
      scopes VARCHAR(255) NOT NULL DEFAULT 'read,write',
      is_active TINYINT(1) NOT NULL DEFAULT 1, last_used_at DATETIME NULL,
      created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
      INDEX idx_api_tokens_org (org_id)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
    "CREATE TABLE IF NOT EXISTS api_rate (
      token_id INT UNSIGNED NOT NULL, window_min INT UNSIGNED NOT NULL,
      hits INT UNSIGNED NOT NULL DEFAULT 0, PRIMARY KEY (token_id, window_min)) ENGINE=InnoDB",
    "CREATE TABLE IF NOT EXISTS login_attempts (
      id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, login VARCHAR(190) NOT NULL,
      ip VARBINARY(16) NOT NULL, attempts TINYINT UNSIGNED NOT NULL DEFAULT 0,
      locked_until DATETIME NULL,
      updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
      UNIQUE KEY uq_login_ip (login, ip(16))) ENGINE=InnoDB",
    "CREATE TABLE IF NOT EXISTS product_edits (
      id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, product_id INT UNSIGNED NOT NULL,
      user_id INT UNSIGNED NOT NULL, user_name VARCHAR(190) NOT NULL,
      changes JSON NULL, created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
      INDEX idx_pe_product (product_id, created_at)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
] as $sql) {
    try { $central->exec($sql); echo "OK: table created\n"; }
    catch (PDOException $e) { echo "SKIP: " . $e->getMessage() . "\n"; }
}

// Организация #1 = текущая БД
$org = $central->query("SELECT id FROM organizations ORDER BY id LIMIT 1")->fetch();
if (!$org) {
    $admin = $central->query("SELECT id FROM users WHERE role IN ('admin','owner') AND is_active = 1 ORDER BY id LIMIT 1")->fetch();
    $dbName = $config['db']['name'];
    $st = $central->prepare("INSERT INTO organizations (name, slug, db_name, owner_id) VALUES ('Моя організація', 'org-1', ?, ?)");
    $st->execute([$dbName, (int)($admin['id'] ?? 0)]);
    $orgId = (int)$central->lastInsertId();
    echo "Создана организация #$orgId (БД: $dbName)\n";
} else {
    $orgId = (int)$org['id'];
    echo "Организация уже есть: #$orgId\n";
}

// Все существующие пользователи -> в организацию, admin -> owner
$central->prepare("UPDATE users SET org_id = ? WHERE org_id IS NULL")->execute([$orgId]);
$central->prepare("UPDATE users SET role = 'owner' WHERE role = 'admin' AND org_id = ?")->execute([$orgId]);
echo "Пользователи привязаны к организации #$orgId, admin -> owner\n";

echo "\nГотово. Дальше: скопируй файлы из архива, примени патчи (см. README-UPGRADE.md).\n";

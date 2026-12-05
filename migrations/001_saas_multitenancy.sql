-- ============================================================
-- SKAY SaaS: мультитенантность, история правок, API-токены
-- Центральная БД (пользователи, организации, токены)
-- ============================================================

CREATE TABLE IF NOT EXISTS organizations (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  name VARCHAR(190) NOT NULL,
  slug VARCHAR(64) NOT NULL UNIQUE,
  db_name VARCHAR(64) NOT NULL,
  is_active TINYINT(1) NOT NULL DEFAULT 1,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  owner_id INT UNSIGNED NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- users: добавить колонки (пропусти, если уже есть — ошибка дубликата колонки):
-- ALTER TABLE users ADD COLUMN org_id INT UNSIGNED NULL AFTER id, ADD INDEX idx_users_org (org_id);
-- ALTER TABLE users ADD COLUMN lang VARCHAR(5) NOT NULL DEFAULT 'uk' AFTER role;
-- ALTER TABLE users ADD COLUMN last_login_at DATETIME NULL;

-- Роли: owner (владелец организации) > admin > manager

CREATE TABLE IF NOT EXISTS api_tokens (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  org_id INT UNSIGNED NOT NULL,
  name VARCHAR(120) NOT NULL,
  token_hash CHAR(64) NOT NULL UNIQUE,          -- sha256 токена, в открытом виде не храним
  scopes VARCHAR(255) NOT NULL DEFAULT 'read,write',
  is_active TINYINT(1) NOT NULL DEFAULT 1,
  last_used_at DATETIME NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_api_tokens_org (org_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Простой rate-limit: счётчик запросов токена за минуту
CREATE TABLE IF NOT EXISTS api_rate (
  token_id INT UNSIGNED NOT NULL,
  window_min INT UNSIGNED NOT NULL,             -- unixtime / 60
  hits INT UNSIGNED NOT NULL DEFAULT 0,
  PRIMARY KEY (token_id, window_min)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Защита от брутфорса логина
CREATE TABLE IF NOT EXISTS login_attempts (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  login VARCHAR(190) NOT NULL,
  ip VARBINARY(16) NOT NULL,
  attempts TINYINT UNSIGNED NOT NULL DEFAULT 0,
  locked_until DATETIME NULL,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  UNIQUE KEY uq_login_ip (login, ip(16))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================
-- В БД КАЖДОЙ ОРГАНИЗАЦИИ (каталог) выполнить:
-- ============================================================
CREATE TABLE IF NOT EXISTS product_edits (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  product_id INT UNSIGNED NOT NULL,
  user_id INT UNSIGNED NOT NULL,
  user_name VARCHAR(190) NOT NULL,
  changes JSON NULL,                            -- {"price": {"old": 100, "new": 120}, ...}
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_pe_product (product_id, created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

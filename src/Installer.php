<?php
declare(strict_types=1);

namespace App;

final class Installer
{
    public static function run(array $config): void
    {
        $pdo = DB::pdo();

        $hadUsers = false;
        try {
            $chk = $pdo->query("SHOW TABLES LIKE 'users'");
            $hadUsers = (bool)($chk && $chk->fetch());
        } catch (\Throwable $e) {  }

        $sql = <<<SQL
CREATE TABLE IF NOT EXISTS `users` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `login` VARCHAR(64) NOT NULL,
  `email` VARCHAR(190) NULL,
  `first_name` VARCHAR(80) NULL,
  `last_name` VARCHAR(80) NULL,
  `password_hash` VARCHAR(255) NOT NULL,
  `role` ENUM('admin','manager') NOT NULL DEFAULT 'manager',
  `full_name` VARCHAR(120) NULL,
  `is_active` TINYINT(1) NOT NULL DEFAULT 1,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY(`id`),
  UNIQUE KEY `uq_login`(`login`),
  UNIQUE KEY `uq_user_email`(`email`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `suppliers` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `name` VARCHAR(160) NOT NULL,
  `source_url` VARCHAR(1000) NULL,
  `source_filename` VARCHAR(255) NULL,
  `stored_filename` VARCHAR(255) NULL,
  `field_mapping` TEXT NULL,
  `format` VARCHAR(32) NULL,
  `markup_percent` DECIMAL(8,3) NOT NULL DEFAULT 0,
  `sync_interval_hours` INT UNSIGNED NULL,
  `last_sync_at` DATETIME NULL,
  `next_sync_at` DATETIME NULL,
  `products_count` INT UNSIGNED NOT NULL DEFAULT 0,
  `categories_count` INT UNSIGNED NOT NULL DEFAULT 0,
  `imported_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `imported_by` INT UNSIGNED NULL,
  PRIMARY KEY(`id`),
  KEY `k_supplier_name`(`name`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `categories` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `supplier_id` INT UNSIGNED NOT NULL,
  `external_id` VARCHAR(191) NOT NULL,
  `parent_external_id` VARCHAR(191) NOT NULL DEFAULT '0',
  `name` VARCHAR(255) NOT NULL,
  PRIMARY KEY(`id`),
  UNIQUE KEY `uq_cat`(`supplier_id`,`external_id`),
  KEY `k_parent`(`supplier_id`,`parent_external_id`),
  CONSTRAINT `fk_cat_sup` FOREIGN KEY(`supplier_id`) REFERENCES `suppliers`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `products` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `supplier_id` INT UNSIGNED NOT NULL,
  `external_id` VARCHAR(191) NOT NULL,
  `category_external_id` VARCHAR(191) NOT NULL DEFAULT '',
  `name` VARCHAR(500) NOT NULL,
  `article` VARCHAR(191) NULL,
  `supplier_article` VARCHAR(191) NULL,
  `manufacturer` VARCHAR(191) NULL,
  `vendor` VARCHAR(191) NULL,
  `ean13` VARCHAR(32) NULL,
  `upc` VARCHAR(32) NULL,
  `tax_id` INT UNSIGNED NULL,
  `available` TINYINT(1) NOT NULL DEFAULT 0,
  `active` TINYINT(1) NOT NULL DEFAULT 1,
  `visibility` VARCHAR(20) NOT NULL DEFAULT 'both',
  `condition` VARCHAR(20) NOT NULL DEFAULT 'new',
  `online_only` TINYINT(1) NOT NULL DEFAULT 0,
  `on_sale` TINYINT(1) NOT NULL DEFAULT 0,
  `price` DECIMAL(14,4) NULL,
  `wholesale_price` DECIMAL(14,4) NULL,
  `old_price` DECIMAL(14,4) NULL,
  `discount_amount` DECIMAL(14,4) NULL,
  `discount_percent` DECIMAL(8,3) NULL,
  `discount_from` DATE NULL,
  `discount_to` DATE NULL,
  `price_rrc_uah` DECIMAL(14,4) NULL,
  `ecotax` DECIMAL(10,4) NULL,
  `currency` VARCHAR(8) NULL,
  `balance` VARCHAR(64) NULL,
  `quantity` INT NOT NULL DEFAULT 0,
  `min_quantity` INT UNSIGNED NOT NULL DEFAULT 1,
  `width` DECIMAL(10,3) NULL,
  `height` DECIMAL(10,3) NULL,
  `depth` DECIMAL(10,3) NULL,
  `weight` DECIMAL(10,3) NULL,
  `delivery_addcost` DECIMAL(10,2) NULL,
  `unit_price_ratio` VARCHAR(32) NULL,
  `available_now_text` VARCHAR(191) NULL,
  `available_later_text` VARCHAR(191) NULL,
  `available_for_order` TINYINT(1) NOT NULL DEFAULT 1,
  `available_date` DATE NULL,
  `product_created_at` DATE NULL,
  `action_when_out_of_stock` TINYINT(1) NOT NULL DEFAULT 1,
  `advanced_stock_management` TINYINT(1) NOT NULL DEFAULT 0,
  `depends_on_stock` TINYINT(1) NOT NULL DEFAULT 0,
  `warehouse` VARCHAR(120) NULL,
  `store_id` VARCHAR(120) NULL,
  `customizable` TINYINT(1) NOT NULL DEFAULT 0,
  `uploadable_files` TINYINT(1) NOT NULL DEFAULT 0,
  `text_fields` TINYINT(1) NOT NULL DEFAULT 0,
  `url` VARCHAR(1000) NULL,
  `video` VARCHAR(1000) NULL,
  `image` VARCHAR(1000) NULL,
  `short_description` TEXT NULL,
  `description` MEDIUMTEXT NULL,
  `tags` VARCHAR(500) NULL,
  `meta_title` VARCHAR(255) NULL,
  `meta_keywords` VARCHAR(500) NULL,
  `meta_description` VARCHAR(500) NULL,
  `slug` VARCHAR(255) NULL,
  `is_edited` TINYINT(1) NOT NULL DEFAULT 0,
  `is_deleted` TINYINT(1) NOT NULL DEFAULT 0,
  `export_count` INT UNSIGNED NOT NULL DEFAULT 0,
  `last_exported_at` DATETIME NULL,
  `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY(`id`),
  UNIQUE KEY `uq_prod`(`supplier_id`,`external_id`),
  KEY `k_cat`(`supplier_id`,`category_external_id`),
  KEY `k_vendor`(`supplier_id`,`vendor`),
  KEY `k_avail`(`supplier_id`,`available`),
  KEY `k_exp`(`last_exported_at`),
  KEY `k_ean`(`ean13`),
  FULLTEXT KEY `ft_search`(`name`,`article`,`vendor`),
  CONSTRAINT `fk_prod_sup` FOREIGN KEY(`supplier_id`) REFERENCES `suppliers`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `product_images` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `product_id` INT UNSIGNED NOT NULL,
  `url` VARCHAR(1000) NOT NULL,
  `sort` INT UNSIGNED NOT NULL DEFAULT 0,
  PRIMARY KEY(`id`),
  KEY `k_img_prod`(`product_id`),
  CONSTRAINT `fk_img_prod` FOREIGN KEY(`product_id`) REFERENCES `products`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `product_params` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `product_id` INT UNSIGNED NOT NULL,
  `name` VARCHAR(191) NOT NULL,
  `value` TEXT NOT NULL,
  `sort` INT UNSIGNED NOT NULL DEFAULT 0,
  PRIMARY KEY(`id`),
  KEY `k_par_prod`(`product_id`),
  CONSTRAINT `fk_par_prod` FOREIGN KEY(`product_id`) REFERENCES `products`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `export_jobs` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `user_id` INT UNSIGNED NULL,
  `format` VARCHAR(16) NOT NULL,
  `source` VARCHAR(24) NULL,
  `supplier_id` INT UNSIGNED NULL,
  `marketplace` VARCHAR(40) NOT NULL DEFAULT 'generic',
  `marketplace` VARCHAR(32) NOT NULL DEFAULT 'generic',
  `available_only` TINYINT(1) NOT NULL DEFAULT 0,
  `filename` VARCHAR(255) NOT NULL,
  `public_token` VARCHAR(64) NULL,
  `public_enabled` TINYINT(1) NOT NULL DEFAULT 0,
  `products_count` INT UNSIGNED NOT NULL DEFAULT 0,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` DATETIME NULL,
  PRIMARY KEY(`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `export_job_products` (
  `export_job_id` INT UNSIGNED NOT NULL,
  `product_id` INT UNSIGNED NOT NULL,
  PRIMARY KEY(`export_job_id`,`product_id`),
  KEY `k_export_product`(`product_id`),
  CONSTRAINT `fk_export_job_products_job` FOREIGN KEY(`export_job_id`) REFERENCES `export_jobs`(`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_export_job_products_product` FOREIGN KEY(`product_id`) REFERENCES `products`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `app_settings` (
  `name` VARCHAR(80) NOT NULL,
  `value` TEXT NULL,
  `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY(`name`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `product_features` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `product_id` INT UNSIGNED NOT NULL,
  `name` VARCHAR(191) NOT NULL,
  `value` TEXT NOT NULL,
  `position` INT UNSIGNED NOT NULL DEFAULT 0,
  `custom` TINYINT(1) NOT NULL DEFAULT 0,
  PRIMARY KEY(`id`),
  KEY `k_feat_prod`(`product_id`),
  CONSTRAINT `fk_feat_prod` FOREIGN KEY(`product_id`) REFERENCES `products`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `taxes` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `name` VARCHAR(80) NOT NULL,
  `rate` DECIMAL(6,3) NOT NULL DEFAULT 0,
  `is_active` TINYINT(1) NOT NULL DEFAULT 1,
  PRIMARY KEY(`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `currency_rates_snapshot` (
  `code` VARCHAR(8) NOT NULL,
  `rate` DECIMAL(14,6) NOT NULL,
  `source` VARCHAR(32) NULL,
  `fetched_at` DATETIME NOT NULL,
  PRIMARY KEY(`code`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `sync_logs` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `supplier_id` INT UNSIGNED NULL,
  `status` ENUM('running','success','error','review','rejected') NOT NULL DEFAULT 'running',
  `message` TEXT NULL,
  `preview_filename` VARCHAR(255) NULL,
  `preview_source_filename` VARCHAR(255) NULL,
  `preview_source_name` VARCHAR(255) NULL,
  `preview_summary` MEDIUMTEXT NULL,
  `products_count` INT UNSIGNED NOT NULL DEFAULT 0,
  `categories_count` INT UNSIGNED NOT NULL DEFAULT 0,
  `started_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `finished_at` DATETIME NULL,
  PRIMARY KEY(`id`),
  KEY `k_sync_supplier`(`supplier_id`,`started_at`),
  CONSTRAINT `fk_sync_supplier` FOREIGN KEY(`supplier_id`) REFERENCES `suppliers`(`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `supplier_import_jobs` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `supplier_id` INT UNSIGNED NULL,
  `sync_log_id` BIGINT UNSIGNED NULL,
  `kind` VARCHAR(24) NOT NULL DEFAULT 'sync',
  `payload` MEDIUMTEXT NULL,
  `status` ENUM('queued','running','review','success','error') NOT NULL DEFAULT 'queued',
  `stage` VARCHAR(32) NOT NULL DEFAULT 'queued',
  `progress` TINYINT UNSIGNED NOT NULL DEFAULT 0,
  `message` VARCHAR(500) NULL,
  `heartbeat_at` DATETIME NULL,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `started_at` DATETIME NULL,
  `finished_at` DATETIME NULL,
  PRIMARY KEY(`id`),
  KEY `k_supplier_job_queue`(`status`,`created_at`),
  KEY `k_supplier_job_supplier`(`supplier_id`,`status`),
  CONSTRAINT `fk_supplier_job_supplier` FOREIGN KEY(`supplier_id`) REFERENCES `suppliers`(`id`) ON DELETE SET NULL,
  CONSTRAINT `fk_supplier_job_log` FOREIGN KEY(`sync_log_id`) REFERENCES `sync_logs`(`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `product_history` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `product_id` INT UNSIGNED NOT NULL,
  `supplier_id` INT UNSIGNED NOT NULL,
  `field` VARCHAR(40) NOT NULL,
  `old_value` VARCHAR(255) NULL,
  `new_value` VARCHAR(255) NULL,
  `source` VARCHAR(40) NOT NULL DEFAULT 'import',
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY(`id`),
  KEY `k_hist_product`(`product_id`,`created_at`),
  KEY `k_hist_supplier`(`supplier_id`,`created_at`),
  CONSTRAINT `fk_hist_product` FOREIGN KEY(`product_id`) REFERENCES `products`(`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_hist_supplier` FOREIGN KEY(`supplier_id`) REFERENCES `suppliers`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `inventory_snapshots` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `product_id` INT UNSIGNED NOT NULL,
  `supplier_id` INT UNSIGNED NOT NULL,
  `snapshot_date` DATE NOT NULL,
  `quantity` INT NOT NULL DEFAULT 0,
  `available` TINYINT(1) NOT NULL DEFAULT 0,
  `captured_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY(`id`),
  UNIQUE KEY `uq_inventory_product_day`(`product_id`,`snapshot_date`),
  KEY `k_inventory_supplier_day`(`supplier_id`,`snapshot_date`),
  KEY `k_inventory_date`(`snapshot_date`),
  CONSTRAINT `fk_inventory_product` FOREIGN KEY(`product_id`) REFERENCES `products`(`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_inventory_supplier` FOREIGN KEY(`supplier_id`) REFERENCES `suppliers`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `pricing_rules` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `name` VARCHAR(160) NOT NULL,
  `supplier_id` INT UNSIGNED NULL,
  `category_external_id` VARCHAR(191) NULL,
  `brand` VARCHAR(191) NULL,
  `markup_percent` DECIMAL(8,3) NOT NULL DEFAULT 0,
  `min_margin_percent` DECIMAL(8,3) NULL,
  `rounding` ENUM('none','integer','ten','hundred','psychological') NOT NULL DEFAULT 'none',
  `priority` INT NOT NULL DEFAULT 100,
  `is_active` TINYINT(1) NOT NULL DEFAULT 1,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY(`id`),
  KEY `k_price_rule`(`is_active`,`supplier_id`,`category_external_id`,`brand`,`priority`),
  CONSTRAINT `fk_price_rule_supplier` FOREIGN KEY(`supplier_id`) REFERENCES `suppliers`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `audit_logs` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `user_id` INT UNSIGNED NULL,
  `user_login` VARCHAR(64) NULL,
  `action` VARCHAR(80) NOT NULL,
  `entity_type` VARCHAR(80) NOT NULL,
  `entity_id` VARCHAR(80) NULL,
  `details` MEDIUMTEXT NULL,
  `ip` VARCHAR(64) NULL,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY(`id`),
  KEY `k_audit_entity`(`entity_type`,`entity_id`,`created_at`),
  KEY `k_audit_user`(`user_id`,`created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `category_mappings` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `supplier_id` INT UNSIGNED NOT NULL,
  `source_category_id` VARCHAR(191) NOT NULL,
  `target_marketplace` VARCHAR(40) NOT NULL DEFAULT 'generic',
  `target_category_id` VARCHAR(191) NOT NULL,
  `target_category_name` VARCHAR(255) NOT NULL,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` DATETIME NULL,
  PRIMARY KEY(`id`),
  UNIQUE KEY `uq_mapping`(`supplier_id`,`source_category_id`,`target_marketplace`),
  CONSTRAINT `fk_map_supplier` FOREIGN KEY(`supplier_id`) REFERENCES `suppliers`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `product_translations` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `product_id` INT UNSIGNED NOT NULL,
  `lang` VARCHAR(8) NOT NULL,
  `name` VARCHAR(500) NULL,
  `short_description` TEXT NULL,
  `description` MEDIUMTEXT NULL,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` DATETIME NULL,
  PRIMARY KEY(`id`),
  UNIQUE KEY `uq_product_lang`(`product_id`,`lang`),
  CONSTRAINT `fk_translation_product` FOREIGN KEY(`product_id`) REFERENCES `products`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `product_drafts` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `product_id` INT UNSIGNED NOT NULL,
  `user_id` INT UNSIGNED NULL,
  `source` VARCHAR(16) NOT NULL DEFAULT 'manual',
  `status` ENUM('pending','approved','rejected') NOT NULL DEFAULT 'pending',
  `payload` MEDIUMTEXT NOT NULL,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `reviewed_at` DATETIME NULL,
  `reviewed_by` INT UNSIGNED NULL,
  PRIMARY KEY(`id`),
  KEY `k_draft_status`(`status`,`created_at`),
  CONSTRAINT `fk_draft_product` FOREIGN KEY(`product_id`) REFERENCES `products`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `webhooks` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `name` VARCHAR(160) NOT NULL,
  `url` VARCHAR(1000) NOT NULL,
  `events` VARCHAR(500) NOT NULL DEFAULT 'product.updated,price.changed,stock.changed,supplier.synced',
  `secret` VARCHAR(120) NULL,
  `is_active` TINYINT(1) NOT NULL DEFAULT 1,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY(`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `webhook_deliveries` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `webhook_id` INT UNSIGNED NOT NULL,
  `event` VARCHAR(80) NOT NULL,
  `delivery_id` VARCHAR(48) NULL,
  `payload` MEDIUMTEXT NULL,
  `status_code` INT NULL,
  `ok` TINYINT(1) NOT NULL DEFAULT 0,
  `error` TEXT NULL,
  `attempts` SMALLINT UNSIGNED NOT NULL DEFAULT 0,
  `next_retry_at` DATETIME NULL,
  `locked_until` DATETIME NULL,
  `response_snippet` VARCHAR(500) NULL,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY(`id`),
  KEY `k_delivery_webhook`(`webhook_id`,`created_at`),
  UNIQUE KEY `uq_webhook_delivery`(`delivery_id`),
  KEY `k_webhook_retry`(`ok`,`next_retry_at`,`locked_until`,`id`),
  CONSTRAINT `fk_delivery_webhook` FOREIGN KEY(`webhook_id`) REFERENCES `webhooks`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `api_destinations` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `name` VARCHAR(160) NOT NULL,
  `url` VARCHAR(1000) NOT NULL,
  `auth_header` VARCHAR(120) NULL DEFAULT 'Authorization',
  `auth_token` VARCHAR(500) NULL,
  `supplier_id` INT UNSIGNED NULL,
  `marketplace` VARCHAR(40) NOT NULL DEFAULT 'generic',
  `available_only` TINYINT(1) NOT NULL DEFAULT 1,
  `is_active` TINYINT(1) NOT NULL DEFAULT 1,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY(`id`),
  CONSTRAINT `fk_apidest_sup` FOREIGN KEY(`supplier_id`) REFERENCES `suppliers`(`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `api_export_state` (
  `destination_id` INT UNSIGNED NOT NULL,
  `product_id` INT UNSIGNED NOT NULL,
  `external_key` VARCHAR(191) NULL,
  `last_payload` MEDIUMTEXT NOT NULL,
  `last_hash` CHAR(64) NOT NULL,
  `last_sent_at` DATETIME NOT NULL,
  PRIMARY KEY(`destination_id`,`product_id`),
  KEY `k_state_hash`(`destination_id`,`last_hash`),
  CONSTRAINT `fk_state_dest` FOREIGN KEY(`destination_id`) REFERENCES `api_destinations`(`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_state_prod` FOREIGN KEY(`product_id`) REFERENCES `products`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `api_export_log` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `destination_id` INT UNSIGNED NOT NULL,
  `product_id` INT UNSIGNED NOT NULL,
  `action` VARCHAR(16) NOT NULL,
  `payload` MEDIUMTEXT NOT NULL,
  `status_code` INT NULL,
  `ok` TINYINT(1) NOT NULL DEFAULT 0,
  `error` TEXT NULL,
  `duration_ms` INT UNSIGNED NULL,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY(`id`),
  KEY `k_log_dest`(`destination_id`,`created_at`),
  KEY `k_log_prod`(`product_id`,`created_at`),
  CONSTRAINT `fk_log_dest` FOREIGN KEY(`destination_id`) REFERENCES `api_destinations`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `api_export_runs` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `destination_id` INT UNSIGNED NOT NULL,
  `trigger_by` VARCHAR(16) NOT NULL DEFAULT 'cron',
  `status` VARCHAR(16) NOT NULL DEFAULT 'running',
  `sent` INT UNSIGNED NOT NULL DEFAULT 0,
  `skipped` INT UNSIGNED NOT NULL DEFAULT 0,
  `removed` INT UNSIGNED NOT NULL DEFAULT 0,
  `errors` INT UNSIGNED NOT NULL DEFAULT 0,
  `remaining` INT UNSIGNED NOT NULL DEFAULT 0,
  `message` VARCHAR(500) NULL,
  `started_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `finished_at` DATETIME NULL,
  PRIMARY KEY(`id`),
  KEY `k_run_dest`(`destination_id`,`started_at`),
  CONSTRAINT `fk_run_dest` FOREIGN KEY(`destination_id`) REFERENCES `api_destinations`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `cache_entries` (
  `cache_key` VARCHAR(191) NOT NULL,
  `value` MEDIUMTEXT NOT NULL,
  `expires_at` DATETIME NOT NULL,
  PRIMARY KEY(`cache_key`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
SQL;

        foreach (array_filter(array_map('trim', explode(';', $sql))) as $stmt) {
            $pdo->exec($stmt);
        }

        self::migrateExistingSchema();
        self::seedSettings();

        $exists = DB::fetch('SELECT id FROM users WHERE login = :l', ['l' => $config['default_admin']['login']]);
        if (!$exists) {
            DB::insert('users', [
                'login'         => $config['default_admin']['login'],
                'password_hash' => password_hash($config['default_admin']['password'], PASSWORD_BCRYPT),
                'role'          => 'admin',
                'full_name'     => 'Administrator',
            ]);
        }

        self::ensureTeamSchema($config);
        self::ensureWorkflowSchema();

        if (!DB::fetch("SHOW FULL TABLES LIKE 'effective_products'")) {
            require_once __DIR__.'/PreferredOffer.php';
            PreferredOffer::installView();
        }
        foreach ([$config['storage']['uploads'], $config['storage']['exports']] as $d) {
            if (!is_dir($d)) @mkdir($d, 0775, true);
            @file_put_contents($d . '/.htaccess', "Require all denied\nDeny from all\n");
            @file_put_contents($d . '/index.html', '');
        }
    }

    private static function ensureTeamSchema(array $config): void
    {
        $pdo = DB::pdo();
        $roleColumn = $pdo->query("SHOW COLUMNS FROM users LIKE 'role'")->fetch(\PDO::FETCH_ASSOC);
        if ($roleColumn && !str_contains((string)$roleColumn['Type'], "'owner'")) {
            $pdo->exec("ALTER TABLE users MODIFY role ENUM('owner','admin','manager') NOT NULL DEFAULT 'manager'");
        }
        $columns = $pdo->query('SHOW COLUMNS FROM users')->fetchAll(\PDO::FETCH_COLUMN);
        if (!in_array('org_id', $columns, true)) $pdo->exec('ALTER TABLE users ADD COLUMN org_id INT UNSIGNED NULL AFTER id');
        if (!in_array('permissions', $columns, true)) $pdo->exec('ALTER TABLE users ADD COLUMN permissions JSON NULL AFTER role');
        if (!in_array('email', $columns, true)) $pdo->exec('ALTER TABLE users ADD COLUMN email VARCHAR(190) NULL AFTER login');
        if (!in_array('first_name', $columns, true)) $pdo->exec('ALTER TABLE users ADD COLUMN first_name VARCHAR(80) NULL AFTER email');
        if (!in_array('last_name', $columns, true)) $pdo->exec('ALTER TABLE users ADD COLUMN last_name VARCHAR(80) NULL AFTER first_name');
        $emailIndex = $pdo->query("SHOW INDEX FROM users WHERE Key_name='uq_user_email'")->fetch();
        if (!$emailIndex) $pdo->exec('ALTER TABLE users ADD UNIQUE KEY uq_user_email (email)');
        $pdo->exec("CREATE TABLE IF NOT EXISTS organizations (
          id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, name VARCHAR(190) NOT NULL,
          slug VARCHAR(64) NOT NULL UNIQUE, db_name VARCHAR(64) NOT NULL,
          is_active TINYINT(1) NOT NULL DEFAULT 1, created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
          owner_id INT UNSIGNED NULL
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
        $pdo->exec("CREATE TABLE IF NOT EXISTS team_invitations (
          id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, org_id INT UNSIGNED NOT NULL,
          login VARCHAR(64) NULL, email VARCHAR(190) NOT NULL, full_name VARCHAR(120) NULL, role ENUM('admin','manager') NOT NULL DEFAULT 'manager',
          permissions JSON NOT NULL, token_hash CHAR(64) NOT NULL UNIQUE,
          invited_by INT UNSIGNED NOT NULL, expires_at DATETIME NOT NULL,
          accepted_at DATETIME NULL, revoked_at DATETIME NULL, created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
          INDEX idx_team_invites_org (org_id, accepted_at)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
        $inviteColumns = $pdo->query('SHOW COLUMNS FROM team_invitations')->fetchAll(\PDO::FETCH_COLUMN);
        if (!in_array('email', $inviteColumns, true)) $pdo->exec('ALTER TABLE team_invitations ADD COLUMN email VARCHAR(190) NULL AFTER login');
        if (!in_array('role', $inviteColumns, true)) $pdo->exec("ALTER TABLE team_invitations ADD COLUMN role ENUM('admin','manager') NOT NULL DEFAULT 'manager' AFTER full_name");
        if (!in_array('revoked_at', $inviteColumns, true)) $pdo->exec('ALTER TABLE team_invitations ADD COLUMN revoked_at DATETIME NULL AFTER accepted_at');
        $loginColumn = $pdo->query("SHOW COLUMNS FROM team_invitations LIKE 'login'")->fetch(\PDO::FETCH_ASSOC);
        if ($loginColumn && $loginColumn['Null'] === 'NO') $pdo->exec('ALTER TABLE team_invitations MODIFY login VARCHAR(64) NULL');
        $pdo->exec('UPDATE team_invitations SET email=login WHERE email IS NULL AND login IS NOT NULL');
        $org = $pdo->query('SELECT id FROM organizations ORDER BY id LIMIT 1')->fetchColumn();
        if (!$org) {
            $ins = $pdo->prepare('INSERT INTO organizations (name,slug,db_name) VALUES (?,?,?)');
            $ins->execute(['Моя команда', 'main-team', $config['db']['name']]);
            $org = (int)$pdo->lastInsertId();
        }
        $org = (int)$org;
        $pdo->prepare('UPDATE users SET org_id = ? WHERE org_id IS NULL')->execute([$org]);
        $owner = $pdo->query("SELECT id FROM users WHERE role IN ('owner','admin') AND is_active=1 ORDER BY CASE role WHEN 'owner' THEN 0 ELSE 1 END, id LIMIT 1")->fetchColumn();
        if (!$owner) $owner = $pdo->query('SELECT id FROM users WHERE is_active=1 ORDER BY id LIMIT 1')->fetchColumn();
        if ($owner) {
            $pdo->prepare("UPDATE users SET role='owner' WHERE id=? AND role<>'owner'")->execute([(int)$owner]);
            $pdo->prepare('UPDATE organizations SET owner_id=? WHERE id=? AND (owner_id IS NULL OR owner_id<>?)')->execute([(int)$owner, $org, (int)$owner]);
        }
    }

    private static function ensureWorkflowSchema(): void
    {
        $pdo=DB::pdo();
        $pdo->exec("CREATE TABLE IF NOT EXISTS team_daily_tasks (
          id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, org_id INT UNSIGNED NOT NULL,
          work_date DATE NOT NULL, title VARCHAR(190) NOT NULL, target_cards INT UNSIGNED NOT NULL DEFAULT 0,
          is_team_goal TINYINT(1) NOT NULL DEFAULT 0, created_by INT UNSIGNED NOT NULL,
          created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
          INDEX idx_daily_tasks_org_date (org_id,work_date,is_team_goal)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
        $pdo->exec("CREATE TABLE IF NOT EXISTS team_daily_assignments (
          id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, task_id BIGINT UNSIGNED NOT NULL,
          user_id INT UNSIGNED NOT NULL, target_cards INT UNSIGNED NOT NULL DEFAULT 0,
          assigned_by INT UNSIGNED NOT NULL, created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
          UNIQUE KEY uq_daily_assignment (task_id,user_id), INDEX idx_daily_assignment_user (user_id,task_id),
          CONSTRAINT fk_daily_assignment_task FOREIGN KEY(task_id) REFERENCES team_daily_tasks(id) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
        $pdo->exec("CREATE TABLE IF NOT EXISTS team_daily_checkins (
          id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, org_id INT UNSIGNED NOT NULL,
          user_id INT UNSIGNED NOT NULL, work_date DATE NOT NULL,
          closed_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
          UNIQUE KEY uq_daily_checkin (user_id,work_date), INDEX idx_checkin_org_date (org_id,work_date)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
        $pdo->exec("CREATE TABLE IF NOT EXISTS product_workflow (
          product_id INT UNSIGNED NOT NULL PRIMARY KEY,
          status ENUM('draft','ready','published') NOT NULL DEFAULT 'draft', task_id BIGINT UNSIGNED NULL,
          updated_by INT UNSIGNED NULL, updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
          ready_by INT UNSIGNED NULL, ready_at DATETIME NULL, published_by INT UNSIGNED NULL,
          published_at DATETIME NULL, destination_id INT UNSIGNED NULL,
          INDEX idx_workflow_status (status,updated_at), INDEX idx_workflow_task (task_id,status)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
        $pdo->exec("CREATE TABLE IF NOT EXISTS product_workflow_events (
          id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, product_id INT UNSIGNED NOT NULL,
          user_id INT UNSIGNED NOT NULL, task_id BIGINT UNSIGNED NULL, destination_id INT UNSIGNED NULL,
          event_type VARCHAR(24) NOT NULL, details JSON NULL,
          created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
          INDEX idx_workflow_event_user_day (user_id,event_type,created_at),
          INDEX idx_workflow_event_task (task_id,event_type,created_at),
          INDEX idx_workflow_event_product (product_id,created_at)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
        $pdo->exec("CREATE TABLE IF NOT EXISTS workflow_update_jobs (
          id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, org_id INT UNSIGNED NOT NULL,
          destination_id INT UNSIGNED NOT NULL, requested_by INT UNSIGNED NOT NULL,
          product_ids JSON NOT NULL, status ENUM('queued','running','complete','partial','error') NOT NULL DEFAULT 'queued',
          stats JSON NULL, message VARCHAR(500) NULL, created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
          started_at DATETIME NULL, finished_at DATETIME NULL,
          INDEX idx_workflow_jobs_org (org_id,created_at), INDEX idx_workflow_jobs_status (status,created_at)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    }

    private static function migrateExistingSchema(): void
    {
        $adds = [
            ['sync_logs', 'preview_filename', "ALTER TABLE `sync_logs` ADD COLUMN `preview_filename` VARCHAR(255) NULL AFTER `message`"],
            ['sync_logs', 'preview_source_filename', "ALTER TABLE `sync_logs` ADD COLUMN `preview_source_filename` VARCHAR(255) NULL AFTER `preview_filename`"],
            ['sync_logs', 'preview_source_name', "ALTER TABLE `sync_logs` ADD COLUMN `preview_source_name` VARCHAR(255) NULL AFTER `preview_source_filename`"],
            ['sync_logs', 'preview_summary', "ALTER TABLE `sync_logs` ADD COLUMN `preview_summary` MEDIUMTEXT NULL AFTER `preview_source_name`"],
            ['suppliers', 'field_mapping', "ALTER TABLE `suppliers` ADD COLUMN `field_mapping` TEXT NULL AFTER `stored_filename`"],
            ['product_drafts', 'source', "ALTER TABLE `product_drafts` ADD COLUMN `source` VARCHAR(16) NOT NULL DEFAULT 'manual' AFTER `user_id`"],
            ['suppliers', 'source_url',          "ALTER TABLE `suppliers` ADD COLUMN `source_url` VARCHAR(1000) NULL AFTER `name`"],
            ['suppliers', 'markup_percent',     "ALTER TABLE `suppliers` ADD COLUMN `markup_percent` DECIMAL(8,3) NOT NULL DEFAULT 0 AFTER `format`"],
            ['suppliers', 'sync_interval_hours',"ALTER TABLE `suppliers` ADD COLUMN `sync_interval_hours` INT UNSIGNED NULL AFTER `markup_percent`"],
            ['suppliers', 'last_sync_at',       "ALTER TABLE `suppliers` ADD COLUMN `last_sync_at` DATETIME NULL AFTER `sync_interval_hours`"],
            ['suppliers', 'next_sync_at',       "ALTER TABLE `suppliers` ADD COLUMN `next_sync_at` DATETIME NULL AFTER `last_sync_at`"],
            ['products', 'preferred_offer_id', "ALTER TABLE products ADD COLUMN preferred_offer_id INT UNSIGNED NULL"],
            ['products', 'params_edited', "ALTER TABLE products ADD COLUMN params_edited TINYINT(1) NOT NULL DEFAULT 0"],
            ['products',  'old_price',          "ALTER TABLE `products` ADD COLUMN `old_price` DECIMAL(14,4) NULL AFTER `price`"],
            ['products',  'discount_percent',   "ALTER TABLE `products` ADD COLUMN `discount_percent` DECIMAL(8,3) NULL AFTER `old_price`"],
            ['products',  'supplier_article',   "ALTER TABLE `products` ADD COLUMN `supplier_article` VARCHAR(191) NULL AFTER `article`"],
            ['products',  'manufacturer',       "ALTER TABLE `products` ADD COLUMN `manufacturer` VARCHAR(191) NULL AFTER `supplier_article`"],
            ['products',  'ean13',              "ALTER TABLE `products` ADD COLUMN `ean13` VARCHAR(32) NULL AFTER `vendor`"],
            ['products',  'upc',                "ALTER TABLE `products` ADD COLUMN `upc` VARCHAR(32) NULL AFTER `ean13`"],
            ['products',  'tax_id',             "ALTER TABLE `products` ADD COLUMN `tax_id` INT UNSIGNED NULL AFTER `upc`"],
            ['products',  'active',             "ALTER TABLE `products` ADD COLUMN `active` TINYINT(1) NOT NULL DEFAULT 1 AFTER `available`"],
            ['products',  'visibility',         "ALTER TABLE `products` ADD COLUMN `visibility` VARCHAR(20) NOT NULL DEFAULT 'both' AFTER `active`"],
            ['products',  'condition',          "ALTER TABLE `products` ADD COLUMN `condition` VARCHAR(20) NOT NULL DEFAULT 'new' AFTER `visibility`"],
            ['products',  'online_only',        "ALTER TABLE `products` ADD COLUMN `online_only` TINYINT(1) NOT NULL DEFAULT 0 AFTER `condition`"],
            ['products',  'on_sale',            "ALTER TABLE `products` ADD COLUMN `on_sale` TINYINT(1) NOT NULL DEFAULT 0 AFTER `online_only`"],
            ['products',  'wholesale_price',    "ALTER TABLE `products` ADD COLUMN `wholesale_price` DECIMAL(14,4) NULL AFTER `price`"],
            ['products',  'discount_amount',    "ALTER TABLE `products` ADD COLUMN `discount_amount` DECIMAL(14,4) NULL AFTER `discount_percent`"],
            ['products',  'discount_from',      "ALTER TABLE `products` ADD COLUMN `discount_from` DATE NULL AFTER `discount_amount`"],
            ['products',  'discount_to',        "ALTER TABLE `products` ADD COLUMN `discount_to` DATE NULL AFTER `discount_from`"],
            ['products',  'ecotax',             "ALTER TABLE `products` ADD COLUMN `ecotax` DECIMAL(10,4) NULL AFTER `price_rrc_uah`"],
            ['products',  'quantity',           "ALTER TABLE `products` ADD COLUMN `quantity` INT NOT NULL DEFAULT 0 AFTER `balance`"],
            ['products',  'min_quantity',       "ALTER TABLE `products` ADD COLUMN `min_quantity` INT UNSIGNED NOT NULL DEFAULT 1 AFTER `quantity`"],
            ['products',  'width',              "ALTER TABLE `products` ADD COLUMN `width` DECIMAL(10,3) NULL AFTER `min_quantity`"],
            ['products',  'height',             "ALTER TABLE `products` ADD COLUMN `height` DECIMAL(10,3) NULL AFTER `width`"],
            ['products',  'depth',              "ALTER TABLE `products` ADD COLUMN `depth` DECIMAL(10,3) NULL AFTER `height`"],
            ['products',  'weight',             "ALTER TABLE `products` ADD COLUMN `weight` DECIMAL(10,3) NULL AFTER `depth`"],
            ['products',  'delivery_addcost',   "ALTER TABLE `products` ADD COLUMN `delivery_addcost` DECIMAL(10,2) NULL AFTER `weight`"],
            ['products',  'unit_price_ratio',   "ALTER TABLE `products` ADD COLUMN `unit_price_ratio` VARCHAR(32) NULL AFTER `delivery_addcost`"],
            ['products',  'available_now_text', "ALTER TABLE `products` ADD COLUMN `available_now_text` VARCHAR(191) NULL AFTER `unit_price_ratio`"],
            ['products',  'available_later_text',"ALTER TABLE `products` ADD COLUMN `available_later_text` VARCHAR(191) NULL AFTER `available_now_text`"],
            ['products',  'available_for_order',"ALTER TABLE `products` ADD COLUMN `available_for_order` TINYINT(1) NOT NULL DEFAULT 1 AFTER `available_later_text`"],
            ['products',  'available_date',     "ALTER TABLE `products` ADD COLUMN `available_date` DATE NULL AFTER `available_for_order`"],
            ['products',  'product_created_at', "ALTER TABLE `products` ADD COLUMN `product_created_at` DATE NULL AFTER `available_date`"],
            ['products',  'action_when_out_of_stock',"ALTER TABLE `products` ADD COLUMN `action_when_out_of_stock` TINYINT(1) NOT NULL DEFAULT 1 AFTER `product_created_at`"],
            ['products',  'advanced_stock_management',"ALTER TABLE `products` ADD COLUMN `advanced_stock_management` TINYINT(1) NOT NULL DEFAULT 0 AFTER `action_when_out_of_stock`"],
            ['products',  'depends_on_stock',   "ALTER TABLE `products` ADD COLUMN `depends_on_stock` TINYINT(1) NOT NULL DEFAULT 0 AFTER `advanced_stock_management`"],
            ['products',  'warehouse',          "ALTER TABLE `products` ADD COLUMN `warehouse` VARCHAR(120) NULL AFTER `depends_on_stock`"],
            ['products',  'store_id',           "ALTER TABLE `products` ADD COLUMN `store_id` VARCHAR(120) NULL AFTER `warehouse`"],
            ['products',  'customizable',       "ALTER TABLE `products` ADD COLUMN `customizable` TINYINT(1) NOT NULL DEFAULT 0 AFTER `store_id`"],
            ['products',  'uploadable_files',   "ALTER TABLE `products` ADD COLUMN `uploadable_files` TINYINT(1) NOT NULL DEFAULT 0 AFTER `customizable`"],
            ['products',  'text_fields',        "ALTER TABLE `products` ADD COLUMN `text_fields` TINYINT(1) NOT NULL DEFAULT 0 AFTER `uploadable_files`"],
            ['products',  'short_description',  "ALTER TABLE `products` ADD COLUMN `short_description` TEXT NULL AFTER `image`"],
            ['products',  'tags',               "ALTER TABLE `products` ADD COLUMN `tags` VARCHAR(500) NULL AFTER `description`"],
            ['products',  'meta_title',         "ALTER TABLE `products` ADD COLUMN `meta_title` VARCHAR(255) NULL AFTER `tags`"],
            ['products',  'meta_keywords',      "ALTER TABLE `products` ADD COLUMN `meta_keywords` VARCHAR(500) NULL AFTER `meta_title`"],
            ['products',  'meta_description',   "ALTER TABLE `products` ADD COLUMN `meta_description` VARCHAR(500) NULL AFTER `meta_keywords`"],
            ['products',  'slug',                "ALTER TABLE `products` ADD COLUMN `slug` VARCHAR(255) NULL AFTER `meta_description`"],
            ['products',  'export_count',       "ALTER TABLE `products` ADD COLUMN `export_count` INT UNSIGNED NOT NULL DEFAULT 0 AFTER `is_deleted`"],
            ['products',  'last_exported_at',   "ALTER TABLE `products` ADD COLUMN `last_exported_at` DATETIME NULL AFTER `export_count`"],
            ['export_jobs', 'source',           "ALTER TABLE `export_jobs` ADD COLUMN `source` VARCHAR(24) NULL AFTER `format`"],
            ['export_jobs', 'supplier_id',      "ALTER TABLE `export_jobs` ADD COLUMN `supplier_id` INT UNSIGNED NULL AFTER `source`"],
            ['export_jobs', 'marketplace',      "ALTER TABLE `export_jobs` ADD COLUMN `marketplace` VARCHAR(32) NOT NULL DEFAULT 'generic' AFTER `supplier_id`"],
            ['export_jobs', 'available_only',   "ALTER TABLE `export_jobs` ADD COLUMN `available_only` TINYINT(1) NOT NULL DEFAULT 0 AFTER `marketplace`"],
            ['export_jobs', 'public_token',     "ALTER TABLE `export_jobs` ADD COLUMN `public_token` VARCHAR(64) NULL AFTER `filename`"],
            ['export_jobs', 'public_enabled',   "ALTER TABLE `export_jobs` ADD COLUMN `public_enabled` TINYINT(1) NOT NULL DEFAULT 0 AFTER `public_token`"],
            ['export_jobs', 'updated_at',       "ALTER TABLE `export_jobs` ADD COLUMN `updated_at` DATETIME NULL AFTER `created_at`"],
            ['products', 'merged_into_id',     "ALTER TABLE `products` ADD COLUMN `merged_into_id` INT UNSIGNED NULL AFTER `is_deleted`"],
            ['api_destinations', 'payload_mode', "ALTER TABLE `api_destinations` ADD COLUMN `payload_mode` VARCHAR(8) NOT NULL DEFAULT 'diff' AFTER `available_only`"],
            ['api_destinations', 'marketplace', "ALTER TABLE `api_destinations` ADD COLUMN `marketplace` VARCHAR(40) NOT NULL DEFAULT 'generic' AFTER `supplier_id`"],
            ['api_destinations', 'connector_type', "ALTER TABLE `api_destinations` ADD COLUMN `connector_type` VARCHAR(24) NOT NULL DEFAULT 'generic' AFTER `marketplace`"],
            ['api_destinations', 'include_wholesale', "ALTER TABLE `api_destinations` ADD COLUMN `include_wholesale` TINYINT(1) NOT NULL DEFAULT 0 AFTER `payload_mode`"],
            ['api_destinations', 'send_removed', "ALTER TABLE `api_destinations` ADD COLUMN `send_removed` TINYINT(1) NOT NULL DEFAULT 1 AFTER `include_wholesale`"],
            ['api_destinations', 'secret', "ALTER TABLE `api_destinations` ADD COLUMN `secret` VARCHAR(191) NULL AFTER `auth_token`"],
            ['api_destinations', 'timeout_sec', "ALTER TABLE `api_destinations` ADD COLUMN `timeout_sec` TINYINT UNSIGNED NOT NULL DEFAULT 15 AFTER `send_removed`"],
            ['api_destinations', 'delay_ms', "ALTER TABLE `api_destinations` ADD COLUMN `delay_ms` INT UNSIGNED NOT NULL DEFAULT 0 AFTER `timeout_sec`"],
            ['api_destinations', 'max_per_run', "ALTER TABLE `api_destinations` ADD COLUMN `max_per_run` INT UNSIGNED NOT NULL DEFAULT 500 AFTER `delay_ms`"],
            ['api_destinations', 'last_run_at', "ALTER TABLE `api_destinations` ADD COLUMN `last_run_at` DATETIME NULL AFTER `is_active`"],
            ['api_destinations', 'last_run_status', "ALTER TABLE `api_destinations` ADD COLUMN `last_run_status` VARCHAR(16) NULL AFTER `last_run_at`"],
            ['api_destinations', 'last_run_summary', "ALTER TABLE `api_destinations` ADD COLUMN `last_run_summary` VARCHAR(255) NULL AFTER `last_run_status`"],
            ['api_destinations', 'failed_runs', "ALTER TABLE `api_destinations` ADD COLUMN `failed_runs` INT UNSIGNED NOT NULL DEFAULT 0 AFTER `last_run_summary`"],
            ['api_export_state', 'status', "ALTER TABLE `api_export_state` ADD COLUMN `status` VARCHAR(10) NOT NULL DEFAULT 'synced' AFTER `external_key`"],
            ['api_export_state', 'payload_version', "ALTER TABLE `api_export_state` ADD COLUMN `payload_version` TINYINT UNSIGNED NOT NULL DEFAULT 1 AFTER `status`"],
            ['api_export_state', 'fail_count', "ALTER TABLE `api_export_state` ADD COLUMN `fail_count` SMALLINT UNSIGNED NOT NULL DEFAULT 0 AFTER `last_sent_at`"],
            ['api_export_state', 'next_retry_at', "ALTER TABLE `api_export_state` ADD COLUMN `next_retry_at` DATETIME NULL AFTER `fail_count`"],
            ['api_export_state', 'last_error', "ALTER TABLE `api_export_state` ADD COLUMN `last_error` VARCHAR(255) NULL AFTER `next_retry_at`"],
            ['api_export_log', 'event', "ALTER TABLE `api_export_log` ADD COLUMN `event` VARCHAR(24) NULL AFTER `action`"],
            ['api_export_log', 'delivery_id', "ALTER TABLE `api_export_log` ADD COLUMN `delivery_id` VARCHAR(48) NULL AFTER `event`"],
            ['api_export_log', 'attempts', "ALTER TABLE `api_export_log` ADD COLUMN `attempts` TINYINT UNSIGNED NOT NULL DEFAULT 1 AFTER `duration_ms`"],
            ['api_export_log', 'response_snippet', "ALTER TABLE `api_export_log` ADD COLUMN `response_snippet` VARCHAR(600) NULL AFTER `error`"],
            ['webhook_deliveries', 'delivery_id', "ALTER TABLE `webhook_deliveries` ADD COLUMN `delivery_id` VARCHAR(48) NULL AFTER `event`"],
            ['webhook_deliveries', 'payload', "ALTER TABLE `webhook_deliveries` ADD COLUMN `payload` MEDIUMTEXT NULL AFTER `delivery_id`"],
            ['webhook_deliveries', 'attempts', "ALTER TABLE `webhook_deliveries` ADD COLUMN `attempts` SMALLINT UNSIGNED NOT NULL DEFAULT 0 AFTER `ok`"],
            ['webhook_deliveries', 'next_retry_at', "ALTER TABLE `webhook_deliveries` ADD COLUMN `next_retry_at` DATETIME NULL AFTER `attempts`"],
            ['webhook_deliveries', 'locked_until', "ALTER TABLE `webhook_deliveries` ADD COLUMN `locked_until` DATETIME NULL AFTER `next_retry_at`"],
            ['webhook_deliveries', 'response_snippet', "ALTER TABLE `webhook_deliveries` ADD COLUMN `response_snippet` VARCHAR(500) NULL AFTER `error`"],
            ['users', 'avatar_path',           "ALTER TABLE `users` ADD COLUMN `avatar_path` VARCHAR(255) NULL AFTER `full_name`"],
        ];
        foreach ($adds as [$table, $column, $sql]) {
            if (!self::columnExists($table, $column)) {
                DB::pdo()->exec($sql);
                if ($table==='products' && $column==='params_edited') DB::q('UPDATE products SET params_edited=1 WHERE is_edited=1');
            }
        }
        foreach (['auth_token'=>1600, 'secret'=>1200] as $credentialColumn=>$maxLength) {
            $columnType = DB::fetch('SELECT COLUMN_TYPE FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME="api_destinations" AND COLUMN_NAME=:c', ['c'=>$credentialColumn]);
            if ($columnType && preg_match('/varchar\\((\\d+)\\)/i', (string)$columnType['COLUMN_TYPE'], $m) && (int)$m[1] < $maxLength) {
                DB::pdo()->exec('ALTER TABLE `api_destinations` MODIFY `' . $credentialColumn . '` VARCHAR(' . $maxLength . ') NULL');
            }
        }
        $syncStatus = DB::fetch('SELECT COLUMN_TYPE FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME="sync_logs" AND COLUMN_NAME="status"');
        if ($syncStatus && (!str_contains((string)$syncStatus['COLUMN_TYPE'], "'review'") || !str_contains((string)$syncStatus['COLUMN_TYPE'], "'rejected'"))) {
            DB::pdo()->exec("ALTER TABLE `sync_logs` MODIFY `status` ENUM('running','success','error','review','rejected') NOT NULL DEFAULT 'running'");
        }
        if (!self::indexExists('sync_logs', 'k_sync_review')) {
            DB::pdo()->exec("ALTER TABLE `sync_logs` ADD KEY `k_sync_review` (`status`,`supplier_id`,`started_at`)");
        }
        if (self::columnIsNotNull('api_export_state', 'last_sent_at')) {
            DB::pdo()->exec("ALTER TABLE `api_export_state` MODIFY `last_sent_at` DATETIME NULL");
        }
        if (!self::indexExists('api_export_state', 'k_state_retry')) {
            DB::pdo()->exec("ALTER TABLE `api_export_state` ADD KEY `k_state_retry` (`destination_id`,`status`,`next_retry_at`)");
        }
        if (!self::indexExists('export_jobs', 'uq_public_token')) {
            DB::pdo()->exec("ALTER TABLE `export_jobs` ADD UNIQUE KEY `uq_public_token` (`public_token`)");
        }
        if (!self::indexExists('export_jobs', 'k_export_supplier')) {
            DB::pdo()->exec("ALTER TABLE `export_jobs` ADD KEY `k_export_supplier` (`supplier_id`,`public_enabled`)");
        }
        if (!self::indexExists('suppliers', 'k_next_sync')) {
            DB::pdo()->exec("ALTER TABLE `suppliers` ADD KEY `k_next_sync` (`next_sync_at`)");
        }
        if (!self::indexExists('products', 'k_product_merge')) {
            DB::pdo()->exec("ALTER TABLE `products` ADD KEY `k_product_merge` (`merged_into_id`)");
        }
        if (!self::indexExists('webhook_deliveries', 'uq_webhook_delivery')) {
            DB::pdo()->exec("ALTER TABLE `webhook_deliveries` ADD UNIQUE KEY `uq_webhook_delivery` (`delivery_id`)");
        }
        if (!self::indexExists('webhook_deliveries', 'k_webhook_retry')) {
            DB::pdo()->exec("ALTER TABLE `webhook_deliveries` ADD KEY `k_webhook_retry` (`ok`,`next_retry_at`,`locked_until`,`id`)");
        }
    }

    private static function seedSettings(): void
    {
        $defaults = [
            'currency_rate_UAH' => '1',
            'currency_rate_USD' => '41.50',
            'currency_rate_EUR' => '45.00',
            'currency_rate_PLN' => '10.50',
            'currency_source'        => 'nbu',
            'currency_auto_update'   => '1',
            'currency_extra_markup'  => '0',
            'currency_last_sync_at'  => '',
            'integration_api_token' => bin2hex(random_bytes(24)),
            'redis_cache_enabled'   => '0',
            'catalog_columns'       => 'image,name,article,vendor,price,quantity,available',
        ];
        foreach ($defaults as $name => $value) {
            $exists = DB::fetch('SELECT name FROM app_settings WHERE name = :n', ['n' => $name]);
            if (!$exists) DB::insert('app_settings', ['name' => $name, 'value' => $value]);
        }
    }

    private static function columnExists(string $table, string $column): bool
    {
        $row = DB::fetch(
            'SELECT 1 FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = :t AND COLUMN_NAME = :c',
            ['t' => $table, 'c' => $column]
        );
        return (bool)$row;
    }

    private static function columnIsNotNull(string $table, string $column): bool
    {
        $row = DB::fetch(
            'SELECT IS_NULLABLE FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = :t AND COLUMN_NAME = :c',
            ['t' => $table, 'c' => $column]
        );
        return $row !== null && strtoupper((string)$row['IS_NULLABLE']) === 'NO';
    }

    private static function indexExists(string $table, string $index): bool
    {
        $row = DB::fetch(
            'SELECT 1 FROM INFORMATION_SCHEMA.STATISTICS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = :t AND INDEX_NAME = :i',
            ['t' => $table, 'i' => $index]
        );
        return (bool)$row;
    }
}

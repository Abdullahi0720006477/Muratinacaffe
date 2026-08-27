<?php
/**
 * Idempotent migration runner for Expenses + Deleted-records audit.
 *
 * Run from the browser:  /database/run_orders_expenses_migration.php  (manager login)
 * or from the CLI:       php database/run_orders_expenses_migration.php
 *
 * Safe to run multiple times — CREATE TABLE IF NOT EXISTS leaves existing
 * tables and data untouched.
 */
require_once __DIR__ . '/../config/database.php';

$cli = (php_sapi_name() === 'cli');

if (!$cli) {
    require_once __DIR__ . '/../includes/auth.php';
    require_permission('users'); // managers only
    header('Content-Type: text/plain; charset=utf-8');
}

$pdo = db();
$log = [];

try {
    $pdo->exec(
        "CREATE TABLE IF NOT EXISTS expenses (
          id         INT AUTO_INCREMENT PRIMARY KEY,
          date       DATE NOT NULL,
          title      VARCHAR(150) NOT NULL,
          amount     DECIMAL(12,2) NOT NULL DEFAULT 0,
          category   VARCHAR(60) DEFAULT 'Other',
          note       VARCHAR(255) DEFAULT NULL,
          user_id    INT DEFAULT NULL,
          created_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP,
          KEY (date), KEY (user_id),
          FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE SET NULL
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
    );
    $log[] = 'Ensured expenses table';

    $pdo->exec(
        "CREATE TABLE IF NOT EXISTS deleted_records (
          id                  BIGINT AUTO_INCREMENT PRIMARY KEY,
          record_type         VARCHAR(40) NOT NULL DEFAULT 'order',
          original_id         INT DEFAULT NULL,
          receipt_no          VARCHAR(40) DEFAULT NULL,
          table_number        VARCHAR(60) DEFAULT NULL,
          customer_name       VARCHAR(120) DEFAULT NULL,
          original_amount     DECIMAL(12,2) NOT NULL DEFAULT 0,
          items_json          LONGTEXT DEFAULT NULL,
          deleted_by          INT DEFAULT NULL,
          deleted_by_name     VARCHAR(120) NOT NULL,
          user_role           VARCHAR(40) NOT NULL,
          reason              VARCHAR(255) DEFAULT NULL,
          original_created_at DATETIME DEFAULT NULL,
          deleted_at          TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
          KEY idx_deleted_type_date (record_type, deleted_at),
          KEY idx_deleted_receipt (receipt_no),
          KEY (deleted_by),
          FOREIGN KEY (deleted_by) REFERENCES users(id) ON DELETE SET NULL
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
    );
    $log[] = 'Ensured deleted_records table';

    // Dedicated Order Deletion Password (stored hashed on the settings row).
    $col = $pdo->query(
        "SELECT COUNT(*) FROM information_schema.COLUMNS
         WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'settings'
           AND COLUMN_NAME = 'order_delete_password_hash'"
    )->fetchColumn();
    if (!$col) {
        $pdo->exec('ALTER TABLE settings ADD COLUMN order_delete_password_hash VARCHAR(255) DEFAULT NULL');
        $log[] = 'Added settings.order_delete_password_hash';
    } else {
        $log[] = 'settings.order_delete_password_hash already present — skipped';
    }

    $log[] = '';
    $log[] = 'MIGRATION COMPLETE ✔';
} catch (Throwable $e) {
    http_response_code(500);
    $log[] = 'MIGRATION FAILED: ' . $e->getMessage();
}

echo implode("\n", $log) . "\n";

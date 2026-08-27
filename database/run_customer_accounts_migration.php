<?php
/**
 * Idempotent migration runner for the Customer Credit / Account Payment feature.
 *
 * Run from the browser:  /database/run_customer_accounts_migration.php
 *   (manager login required)
 * or from the CLI:       php database/run_customer_accounts_migration.php
 *
 * Safe to run multiple times — every step checks first and only applies what
 * is missing. Existing data and existing features are left untouched.
 */
require_once __DIR__ . '/../config/database.php';

$cli = (php_sapi_name() === 'cli');

if (!$cli) {
    // Browser access must be an authenticated manager.
    require_once __DIR__ . '/../includes/auth.php';
    require_permission('users'); // managers only
    header('Content-Type: text/plain; charset=utf-8');
}

$pdo = db();
$log = [];

function column_exists(PDO $pdo, string $table, string $column): bool
{
    $stmt = $pdo->prepare(
        'SELECT COUNT(*) FROM information_schema.COLUMNS
         WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME = ?'
    );
    $stmt->execute([$table, $column]);
    return (int) $stmt->fetchColumn() > 0;
}

try {
    // 1. customers.account_type
    if (!column_exists($pdo, 'customers', 'account_type')) {
        $pdo->exec(
            "ALTER TABLE customers
             ADD COLUMN account_type ENUM('normal','weekly','monthly')
             NOT NULL DEFAULT 'normal' AFTER email"
        );
        $log[] = 'Added customers.account_type';
    } else {
        $log[] = 'customers.account_type already present — skipped';
    }

    // 2. sales.entry_type
    if (!column_exists($pdo, 'sales', 'entry_type')) {
        $pdo->exec(
            "ALTER TABLE sales
             ADD COLUMN entry_type ENUM('sale','account_payment')
             NOT NULL DEFAULT 'sale' AFTER note"
        );
        $log[] = 'Added sales.entry_type';
    } else {
        $log[] = 'sales.entry_type already present — skipped';
    }

    // 3. credit_orders
    $pdo->exec(
        "CREATE TABLE IF NOT EXISTS credit_orders (
          id             INT AUTO_INCREMENT PRIMARY KEY,
          order_no       VARCHAR(40) NOT NULL UNIQUE,
          client_order_id VARCHAR(64) DEFAULT NULL UNIQUE,
          customer_id    INT NOT NULL,
          user_id        INT DEFAULT NULL,
          waiter_id      INT DEFAULT NULL,
          table_id       INT DEFAULT NULL,
          table_name     VARCHAR(50) DEFAULT NULL,
          subtotal       DECIMAL(12,2) NOT NULL DEFAULT 0,
          discount       DECIMAL(12,2) NOT NULL DEFAULT 0,
          tax            DECIMAL(12,2) NOT NULL DEFAULT 0,
          service_charge DECIMAL(12,2) NOT NULL DEFAULT 0,
          total          DECIMAL(12,2) NOT NULL DEFAULT 0,
          amount_paid    DECIMAL(12,2) NOT NULL DEFAULT 0,
          status         ENUM('unpaid','partial','paid') NOT NULL DEFAULT 'unpaid',
          note           VARCHAR(255) DEFAULT NULL,
          created_at     TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
          paid_at        DATETIME DEFAULT NULL,
          INDEX (customer_id), INDEX (status), INDEX (created_at),
          FOREIGN KEY (customer_id) REFERENCES customers(id) ON DELETE CASCADE,
          FOREIGN KEY (user_id)     REFERENCES users(id)      ON DELETE SET NULL,
          FOREIGN KEY (waiter_id)   REFERENCES users(id)      ON DELETE SET NULL,
          FOREIGN KEY (table_id)    REFERENCES restaurant_tables(id) ON DELETE SET NULL
        ) ENGINE=InnoDB"
    );
    $log[] = 'Ensured credit_orders table';

    // 4. credit_order_items
    $pdo->exec(
        "CREATE TABLE IF NOT EXISTS credit_order_items (
          id              INT AUTO_INCREMENT PRIMARY KEY,
          credit_order_id INT NOT NULL,
          product_id      INT DEFAULT NULL,
          product_name    VARCHAR(150) NOT NULL,
          qty             INT NOT NULL DEFAULT 1,
          price           DECIMAL(12,2) NOT NULL DEFAULT 0,
          cost            DECIMAL(12,2) NOT NULL DEFAULT 0,
          line_total      DECIMAL(12,2) NOT NULL DEFAULT 0,
          INDEX (credit_order_id), INDEX (product_id),
          FOREIGN KEY (credit_order_id) REFERENCES credit_orders(id) ON DELETE CASCADE,
          FOREIGN KEY (product_id)      REFERENCES products(id)      ON DELETE SET NULL
        ) ENGINE=InnoDB"
    );
    $log[] = 'Ensured credit_order_items table';

    // 5. account_payments
    $pdo->exec(
        "CREATE TABLE IF NOT EXISTS account_payments (
          id                INT AUTO_INCREMENT PRIMARY KEY,
          customer_id       INT NOT NULL,
          user_id           INT DEFAULT NULL,
          sale_id           INT DEFAULT NULL,
          amount            DECIMAL(12,2) NOT NULL DEFAULT 0,
          payment_method    ENUM('Cash','M-Pesa','Card') NOT NULL DEFAULT 'Cash',
          previous_balance  DECIMAL(12,2) NOT NULL DEFAULT 0,
          remaining_balance DECIMAL(12,2) NOT NULL DEFAULT 0,
          note              VARCHAR(255) DEFAULT NULL,
          created_at        TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
          INDEX (customer_id), INDEX (created_at),
          FOREIGN KEY (customer_id) REFERENCES customers(id) ON DELETE CASCADE,
          FOREIGN KEY (user_id)     REFERENCES users(id)      ON DELETE SET NULL,
          FOREIGN KEY (sale_id)     REFERENCES sales(id)       ON DELETE SET NULL
        ) ENGINE=InnoDB"
    );
    $log[] = 'Ensured account_payments table';

    $log[] = '';
    $log[] = 'MIGRATION COMPLETE ✔';
} catch (Throwable $e) {
    http_response_code(500);
    $log[] = 'MIGRATION FAILED: ' . $e->getMessage();
}

echo implode("\n", $log) . "\n";

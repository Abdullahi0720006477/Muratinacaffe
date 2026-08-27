-- ============================================================
-- Migration: Customer Credit / Account Payment feature
-- ------------------------------------------------------------
-- Adds:
--   * customers.account_type   (normal | weekly | monthly)
--   * sales.entry_type         (sale | account_payment)  -- lets account
--                                payments count toward Today's Sales without
--                                polluting item-level product/profit reports.
--   * credit_orders            -- orders charged to a customer account (NOT
--                                stored in `sales`, so they never touch
--                                Today's Sales until the money is received).
--   * credit_order_items       -- line items for each credit order.
--   * account_payments         -- payment history against customer accounts.
--
-- NOTE: This project runs on MySQL 8.x which does NOT support
--       "ADD COLUMN IF NOT EXISTS". Apply this migration through
--       database/run_customer_accounts_migration.php which performs the
--       column additions idempotently. This .sql file documents the schema.
-- ============================================================
USE muratina_pos;

-- 1. Customer account type ----------------------------------------------------
ALTER TABLE customers
  ADD COLUMN account_type ENUM('normal','weekly','monthly') NOT NULL DEFAULT 'normal' AFTER email;

-- 2. Mark account-payment revenue rows inside the existing sales table --------
ALTER TABLE sales
  ADD COLUMN entry_type ENUM('sale','account_payment') NOT NULL DEFAULT 'sale' AFTER note;

-- 3. Credit orders (unpaid orders charged to a customer account) --------------
CREATE TABLE IF NOT EXISTS credit_orders (
  id             INT AUTO_INCREMENT PRIMARY KEY,
  order_no       VARCHAR(40) NOT NULL UNIQUE,
  client_order_id VARCHAR(64) DEFAULT NULL UNIQUE,   -- idempotency guard
  customer_id    INT NOT NULL,
  user_id        INT DEFAULT NULL,                   -- staff who charged it
  waiter_id      INT DEFAULT NULL,
  table_id       INT DEFAULT NULL,
  table_name     VARCHAR(50) DEFAULT NULL,
  subtotal       DECIMAL(12,2) NOT NULL DEFAULT 0,
  discount       DECIMAL(12,2) NOT NULL DEFAULT 0,
  tax            DECIMAL(12,2) NOT NULL DEFAULT 0,
  service_charge DECIMAL(12,2) NOT NULL DEFAULT 0,
  total          DECIMAL(12,2) NOT NULL DEFAULT 0,
  amount_paid    DECIMAL(12,2) NOT NULL DEFAULT 0,   -- allocated from payments
  status         ENUM('unpaid','partial','paid') NOT NULL DEFAULT 'unpaid',
  note           VARCHAR(255) DEFAULT NULL,
  created_at     TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  paid_at        DATETIME DEFAULT NULL,
  INDEX (customer_id), INDEX (status), INDEX (created_at),
  FOREIGN KEY (customer_id) REFERENCES customers(id) ON DELETE CASCADE,
  FOREIGN KEY (user_id)     REFERENCES users(id)      ON DELETE SET NULL,
  FOREIGN KEY (waiter_id)   REFERENCES users(id)      ON DELETE SET NULL,
  FOREIGN KEY (table_id)    REFERENCES restaurant_tables(id) ON DELETE SET NULL
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS credit_order_items (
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
) ENGINE=InnoDB;

-- 4. Account payment history -------------------------------------------------
CREATE TABLE IF NOT EXISTS account_payments (
  id                INT AUTO_INCREMENT PRIMARY KEY,
  customer_id       INT NOT NULL,
  user_id           INT DEFAULT NULL,                -- staff who received it
  sale_id           INT DEFAULT NULL,                -- linked Today's-Sales row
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
) ENGINE=InnoDB;

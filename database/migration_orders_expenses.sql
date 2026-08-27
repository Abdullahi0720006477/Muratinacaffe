-- ============================================================
-- Migration: Expenses tracking + Deleted-records audit
--   * expenses         — operating expenses, separate from sales
--   * deleted_records  — audit trail of password-protected order deletions
--
-- Idempotent (CREATE TABLE IF NOT EXISTS). Safe to run on an existing DB.
-- Import via phpMyAdmin, or run database/run_orders_expenses_migration.php
-- ============================================================
USE muratina_pos;

CREATE TABLE IF NOT EXISTS expenses (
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
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS deleted_records (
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
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Dedicated Order Deletion Password (hashed) on the single settings row.
-- Run once; ignore the "duplicate column" error if it already exists.
ALTER TABLE settings ADD COLUMN order_delete_password_hash VARCHAR(255) DEFAULT NULL;

-- Business M-Pesa Paybill/Till for the POS "Pay Bill" button, receipt and printed bill.
ALTER TABLE settings ADD COLUMN mpesa_paybill VARCHAR(20) DEFAULT NULL;
ALTER TABLE settings ADD COLUMN mpesa_account VARCHAR(60) DEFAULT NULL;
ALTER TABLE settings ADD COLUMN mpesa_number_size INT DEFAULT 22;

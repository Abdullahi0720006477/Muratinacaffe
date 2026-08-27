-- Production stabilization migration (2026-08-04)
-- Safe to re-run: each schema object is created only when absent.
USE muratina_pos;

DELIMITER $$
DROP PROCEDURE IF EXISTS migrate_stabilization_20260804$$
CREATE PROCEDURE migrate_stabilization_20260804()
BEGIN
  IF NOT EXISTS (
    SELECT 1 FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'sales' AND COLUMN_NAME = 'client_order_id'
  ) THEN
    ALTER TABLE sales ADD COLUMN client_order_id VARCHAR(64) DEFAULT NULL AFTER receipt_no;
  END IF;

  IF NOT EXISTS (
    SELECT 1 FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'sales' AND COLUMN_NAME = 'points_redeemed'
  ) THEN
    ALTER TABLE sales ADD COLUMN points_redeemed INT NOT NULL DEFAULT 0 AFTER note;
  END IF;

  IF NOT EXISTS (
    SELECT 1 FROM information_schema.STATISTICS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'sales' AND INDEX_NAME = 'uq_sales_client_order_id'
  ) THEN
    ALTER TABLE sales ADD UNIQUE INDEX uq_sales_client_order_id (client_order_id);
  END IF;

  IF NOT EXISTS (
    SELECT 1 FROM information_schema.STATISTICS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'sales' AND INDEX_NAME = 'idx_sales_user_created'
  ) THEN
    ALTER TABLE sales ADD INDEX idx_sales_user_created (user_id, created_at);
  END IF;
END$$
CALL migrate_stabilization_20260804()$$
DROP PROCEDURE migrate_stabilization_20260804$$
DELIMITER ;

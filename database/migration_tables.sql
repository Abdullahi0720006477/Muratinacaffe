-- ============================================================
-- Migration: Add Restaurant Tables (Table A1 - Table A40) + sales table_id / table_name
-- ============================================================
USE muratina_pos;

CREATE TABLE IF NOT EXISTS restaurant_tables (
  id           INT AUTO_INCREMENT PRIMARY KEY,
  table_number VARCHAR(30) NOT NULL UNIQUE,
  capacity     INT NOT NULL DEFAULT 4,
  status       ENUM('available','occupied','reserved') NOT NULL DEFAULT 'available',
  created_at   TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;

-- Seed Tables A1 through A40
INSERT IGNORE INTO restaurant_tables (table_number, capacity, status) VALUES
('Table A1', 4, 'available'),
('Table A2', 4, 'available'),
('Table A3', 4, 'available'),
('Table A4', 4, 'available'),
('Table A5', 4, 'available'),
('Table A6', 4, 'available'),
('Table A7', 4, 'available'),
('Table A8', 4, 'available'),
('Table A9', 4, 'available'),
('Table A10', 4, 'available'),
('Table A11', 4, 'available'),
('Table A12', 4, 'available'),
('Table A13', 4, 'available'),
('Table A14', 4, 'available'),
('Table A15', 4, 'available'),
('Table A16', 4, 'available'),
('Table A17', 4, 'available'),
('Table A18', 4, 'available'),
('Table A19', 4, 'available'),
('Table A20', 4, 'available'),
('Table A21', 6, 'available'),
('Table A22', 6, 'available'),
('Table A23', 6, 'available'),
('Table A24', 6, 'available'),
('Table A25', 6, 'available'),
('Table A26', 6, 'available'),
('Table A27', 6, 'available'),
('Table A28', 6, 'available'),
('Table A29', 6, 'available'),
('Table A30', 6, 'available'),
('Table A31', 8, 'available'),
('Table A32', 8, 'available'),
('Table A33', 8, 'available'),
('Table A34', 8, 'available'),
('Table A35', 8, 'available'),
('Table A36', 8, 'available'),
('Table A37', 8, 'available'),
('Table A38', 8, 'available'),
('Table A39', 8, 'available'),
('Table A40', 8, 'available');

DELIMITER $$
DROP PROCEDURE IF EXISTS migrate_tables_20260809$$
CREATE PROCEDURE migrate_tables_20260809()
BEGIN
  IF NOT EXISTS (
    SELECT 1 FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'sales' AND COLUMN_NAME = 'table_id'
  ) THEN
    ALTER TABLE sales ADD COLUMN table_id INT DEFAULT NULL AFTER customer_id;
    ALTER TABLE sales ADD CONSTRAINT fk_sales_table FOREIGN KEY (table_id) REFERENCES restaurant_tables(id) ON DELETE SET NULL;
  END IF;

  IF NOT EXISTS (
    SELECT 1 FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'sales' AND COLUMN_NAME = 'table_name'
  ) THEN
    ALTER TABLE sales ADD COLUMN table_name VARCHAR(50) DEFAULT NULL AFTER table_id;
  END IF;
END$$
CALL migrate_tables_20260809()$$
DROP PROCEDURE migrate_tables_20260809$$
DELIMITER ;

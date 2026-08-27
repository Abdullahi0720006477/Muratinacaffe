-- ============================================================
-- Migration: Add Table Orders persistence, Kitchen Order & Bill tracking
-- Add Breakfast category & food items (Chapati, Cup of Tea, Mandazi, etc.)
-- ============================================================
USE muratina_pos;

-- 1. Update restaurant_tables status ENUM to include 'bill_printed'
ALTER TABLE restaurant_tables 
  MODIFY COLUMN status ENUM('available','occupied','bill_printed','reserved') NOT NULL DEFAULT 'available';

-- 2. Create table_orders (active draft orders per table)
CREATE TABLE IF NOT EXISTS table_orders (
  id           INT AUTO_INCREMENT PRIMARY KEY,
  table_id     INT NOT NULL UNIQUE,
  waiter_id    INT DEFAULT NULL,
  customer_id  INT DEFAULT NULL,
  discount     DECIMAL(12,2) NOT NULL DEFAULT 0,
  note         VARCHAR(255) DEFAULT NULL,
  status       ENUM('open','kitchen_sent','bill_printed') NOT NULL DEFAULT 'open',
  created_at   TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  updated_at   TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  FOREIGN KEY (table_id) REFERENCES restaurant_tables(id) ON DELETE CASCADE,
  FOREIGN KEY (waiter_id) REFERENCES users(id) ON DELETE SET NULL,
  FOREIGN KEY (customer_id) REFERENCES customers(id) ON DELETE SET NULL
) ENGINE=InnoDB;

-- 3. Create table_order_items
CREATE TABLE IF NOT EXISTS table_order_items (
  id                 INT AUTO_INCREMENT PRIMARY KEY,
  order_id           INT NOT NULL,
  product_id         INT NOT NULL,
  qty                INT NOT NULL DEFAULT 1,
  price              DECIMAL(12,2) NOT NULL DEFAULT 0,
  printed_to_kitchen TINYINT(1) NOT NULL DEFAULT 0,
  INDEX (order_id),
  FOREIGN KEY (order_id) REFERENCES table_orders(id) ON DELETE CASCADE,
  FOREIGN KEY (product_id) REFERENCES products(id) ON DELETE CASCADE
) ENGINE=InnoDB;

-- 4. Seed Breakfast category if missing
INSERT IGNORE INTO categories (id, name, icon) VALUES (7, 'Breakfast', 'fa-egg');

-- 5. Seed Breakfast food items (Chapati, Cup of Tea, Mandazi, Eggs & Toast)
INSERT IGNORE INTO products (name, sku, barcode, category_id, supplier_id, purchase_price, selling_price, stock_qty, low_stock) VALUES
('Chapati',         'BRK-001', '6001000060', 7, 3, 10,  30, 100, 20),
('Cup of Tea',      'BRK-002', '6001000061', 7, 2, 15,  50, 150, 30),
('Mandazi',         'BRK-003', '6001000062', 7, 3, 8,   20, 120, 20),
('Eggs & Toast',    'BRK-004', '6001000063', 7, 2, 40, 120,  50, 10),
('Spanish Omelette','BRK-005', '6001000064', 7, 2, 60, 180,  40, 10);

-- ============================================================
--  MediFlow Pharmacy POS & Inventory Management System
--  NOTE: This is an alternate demo schema for pharmacy POS.
--  Do NOT import into an active 'muratina_pos' cafe database.
--  MySQL schema + seed data (Kenyan Pharmacy / Chemist Setup)
--  Import via Laragon / phpMyAdmin or CLI: mysql -u root < database/pharmacy_schema.sql
-- ============================================================

CREATE DATABASE IF NOT EXISTS mediflow_pos
  CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE mediflow_pos;

SET FOREIGN_KEY_CHECKS = 0;

-- ----------------------------------------------------------
--  Users & Role-Based Access Control
-- ----------------------------------------------------------
DROP TABLE IF EXISTS users;
CREATE TABLE users (
  id            INT AUTO_INCREMENT PRIMARY KEY,
  full_name     VARCHAR(120) NOT NULL,
  username      VARCHAR(60)  NOT NULL UNIQUE,
  email         VARCHAR(150) DEFAULT NULL,
  phone         VARCHAR(30)  DEFAULT NULL,
  password_hash VARCHAR(255) NOT NULL,
  passcode      VARCHAR(255) DEFAULT NULL, -- Hashed PIN for fast staff sign-in
  role          ENUM('manager','pharmacist','dispenser','inventory') NOT NULL DEFAULT 'dispenser',
  ppb_license   VARCHAR(60)  DEFAULT NULL, -- Pharmacist & Poisons Board license no
  is_active     TINYINT(1)   NOT NULL DEFAULT 1,
  last_login    DATETIME     DEFAULT NULL,
  created_at    TIMESTAMP    DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;

DROP TABLE IF EXISTS login_history;
CREATE TABLE login_history (
  id         INT AUTO_INCREMENT PRIMARY KEY,
  user_id    INT DEFAULT NULL,
  username   VARCHAR(60) DEFAULT NULL,
  ip_address VARCHAR(45) DEFAULT NULL,
  user_agent VARCHAR(255) DEFAULT NULL,
  success    TINYINT(1) NOT NULL DEFAULT 0,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  INDEX (user_id)
) ENGINE=InnoDB;

DROP TABLE IF EXISTS audit_logs;
CREATE TABLE audit_logs (
  id         INT AUTO_INCREMENT PRIMARY KEY,
  user_id    INT DEFAULT NULL,
  action     VARCHAR(120) NOT NULL,
  details    VARCHAR(500) DEFAULT NULL,
  ip_address VARCHAR(45)  DEFAULT NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  INDEX (user_id)
) ENGINE=InnoDB;

-- ----------------------------------------------------------
--  Drug Categories & Suppliers
-- ----------------------------------------------------------
DROP TABLE IF EXISTS categories;
CREATE TABLE categories (
  id         INT AUTO_INCREMENT PRIMARY KEY,
  name       VARCHAR(80) NOT NULL UNIQUE,
  icon       VARCHAR(40) DEFAULT 'fa-pills',
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;

DROP TABLE IF EXISTS suppliers;
CREATE TABLE suppliers (
  id         INT AUTO_INCREMENT PRIMARY KEY,
  name       VARCHAR(120) NOT NULL,
  phone      VARCHAR(30)  DEFAULT NULL,
  email      VARCHAR(150) DEFAULT NULL,
  address    VARCHAR(255) DEFAULT NULL,
  license_no VARCHAR(60)  DEFAULT NULL, -- Supplier PPB Wholesale License
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;

-- ----------------------------------------------------------
--  Drug Master Catalog
-- ----------------------------------------------------------
DROP TABLE IF EXISTS drugs;
CREATE TABLE drugs (
  id                   INT AUTO_INCREMENT PRIMARY KEY,
  brand_name           VARCHAR(150) NOT NULL,
  generic_name         VARCHAR(150) NOT NULL,
  sku                  VARCHAR(60)  DEFAULT NULL,
  barcode              VARCHAR(60)  DEFAULT NULL,
  category_id          INT          DEFAULT NULL,
  dosage_form          VARCHAR(50)  NOT NULL DEFAULT 'Tablet', -- Tablet, Syrup, Capsule, Injection, Ointment, etc.
  strength             VARCHAR(50)  DEFAULT NULL,             -- e.g. 500mg, 250mg/5ml
  unit_of_measure      VARCHAR(50)  NOT NULL DEFAULT 'Strip',  -- Box, Strip, Bottle, Tablet
  units_per_pack       INT          NOT NULL DEFAULT 1,       -- Pack size multiplier (e.g. 1 Box = 100 Tablets)
  is_prescription_only TINYINT(1)   NOT NULL DEFAULT 0,       -- 1 = POM (Prescription-Only Medicine)
  poison_class         VARCHAR(20)  DEFAULT NULL,             -- Class A, B, C (for PPB Poison Register)
  reorder_level        INT          NOT NULL DEFAULT 10,
  image                VARCHAR(255) DEFAULT NULL,
  is_active            TINYINT(1)   NOT NULL DEFAULT 1,
  created_at           TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  INDEX (category_id), INDEX (brand_name), INDEX (generic_name),
  FOREIGN KEY (category_id) REFERENCES categories(id) ON DELETE SET NULL
) ENGINE=InnoDB;

-- ----------------------------------------------------------
--  Drug Batches & Expiry Management (FEFO Core)
-- ----------------------------------------------------------
DROP TABLE IF EXISTS drug_batches;
CREATE TABLE drug_batches (
  id                 INT AUTO_INCREMENT PRIMARY KEY,
  drug_id            INT NOT NULL,
  batch_no           VARCHAR(80) NOT NULL,
  expiry_date        DATE NOT NULL,
  supplier_id        INT DEFAULT NULL,
  cost_price         DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  selling_price_unit DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  quantity_received  INT NOT NULL DEFAULT 0,
  quantity_remaining INT NOT NULL DEFAULT 0,
  is_quarantined     TINYINT(1) NOT NULL DEFAULT 0, -- 1 = Quarantined (Expired/Damaged)
  created_at         TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  INDEX (drug_id), INDEX (expiry_date), INDEX (batch_no),
  FOREIGN KEY (drug_id) REFERENCES drugs(id) ON DELETE CASCADE,
  FOREIGN KEY (supplier_id) REFERENCES suppliers(id) ON DELETE SET NULL
) ENGINE=InnoDB;

-- ----------------------------------------------------------
--  Patients & Medical History
-- ----------------------------------------------------------
DROP TABLE IF EXISTS patients;
CREATE TABLE patients (
  id                 INT AUTO_INCREMENT PRIMARY KEY,
  full_name          VARCHAR(120) NOT NULL,
  phone              VARCHAR(30)  DEFAULT NULL,
  email              VARCHAR(150) DEFAULT NULL,
  id_number          VARCHAR(40)  DEFAULT NULL, -- Patient National ID
  allergy_notes      TEXT         DEFAULT NULL,
  chronic_conditions TEXT         DEFAULT NULL,
  loyalty_points     INT NOT NULL DEFAULT 0,
  created_at         TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;

-- ----------------------------------------------------------
--  Sales & Transactions
-- ----------------------------------------------------------
DROP TABLE IF EXISTS sales;
CREATE TABLE sales (
  id             INT AUTO_INCREMENT PRIMARY KEY,
  receipt_no     VARCHAR(40) NOT NULL UNIQUE,
  user_id        INT DEFAULT NULL,        -- Pharmacist / Dispenser
  patient_id     INT DEFAULT NULL,        -- Patient
  subtotal       DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  discount       DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  tax            DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  total          DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  paid           DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  change_due     DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  payment_method ENUM('Cash','M-Pesa','Card','Bank Transfer','Insurance') NOT NULL DEFAULT 'Cash',
  mpesa_code     VARCHAR(40)  DEFAULT NULL, -- M-Pesa Transaction Ref (e.g., QGH89231KL)
  mpesa_phone    VARCHAR(30)  DEFAULT NULL,
  points_redeemed INT         NOT NULL DEFAULT 0,
  note           VARCHAR(255) DEFAULT NULL,
  created_at     TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  INDEX (user_id), INDEX (patient_id), INDEX (created_at),
  FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE SET NULL,
  FOREIGN KEY (patient_id) REFERENCES patients(id) ON DELETE SET NULL
) ENGINE=InnoDB;

DROP TABLE IF EXISTS sale_items;
CREATE TABLE sale_items (
  id            INT AUTO_INCREMENT PRIMARY KEY,
  sale_id       INT NOT NULL,
  drug_id       INT DEFAULT NULL,
  batch_id      INT DEFAULT NULL,
  drug_name     VARCHAR(150) NOT NULL,
  batch_no      VARCHAR(80)  DEFAULT NULL,
  expiry_date   DATE         DEFAULT NULL,
  qty           INT NOT NULL DEFAULT 1,
  unit_price    DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  cost_price    DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  line_total    DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  INDEX (sale_id), INDEX (drug_id), INDEX (batch_id),
  FOREIGN KEY (sale_id) REFERENCES sales(id) ON DELETE CASCADE,
  FOREIGN KEY (drug_id) REFERENCES drugs(id) ON DELETE SET NULL,
  FOREIGN KEY (batch_id) REFERENCES drug_batches(id) ON DELETE SET NULL
) ENGINE=InnoDB;

-- ----------------------------------------------------------
--  Prescription Register & PPB Poison Book Logging
-- ----------------------------------------------------------
DROP TABLE IF EXISTS prescriptions;
CREATE TABLE prescriptions (
  id                     INT AUTO_INCREMENT PRIMARY KEY,
  sale_id                INT NOT NULL,
  doctor_name            VARCHAR(120) NOT NULL,
  doctor_reg_no          VARCHAR(60)  DEFAULT NULL, -- KMPDC License Number
  hospital_clinic        VARCHAR(150) DEFAULT NULL,
  patient_name           VARCHAR(120) NOT NULL,
  patient_age            INT          DEFAULT NULL,
  poison_register_class  VARCHAR(20)  DEFAULT NULL, -- Class A / Controlled Substance
  dosage_instructions    TEXT         DEFAULT NULL,
  dispensed_by_user_id   INT          DEFAULT NULL,
  created_at             TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  INDEX (sale_id), INDEX (patient_name),
  FOREIGN KEY (sale_id) REFERENCES sales(id) ON DELETE CASCADE,
  FOREIGN KEY (dispensed_by_user_id) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB;

-- ----------------------------------------------------------
--  Inventory Movements & Audit
-- ----------------------------------------------------------
DROP TABLE IF EXISTS stock_movements;
CREATE TABLE stock_movements (
  id          INT AUTO_INCREMENT PRIMARY KEY,
  drug_id     INT NOT NULL,
  batch_id    INT DEFAULT NULL,
  type        ENUM('in','out','adjust','quarantine') NOT NULL,
  qty         INT NOT NULL,
  reason      VARCHAR(150) DEFAULT NULL,
  user_id     INT DEFAULT NULL,
  created_at  TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  INDEX (drug_id), INDEX (batch_id),
  FOREIGN KEY (drug_id) REFERENCES drugs(id) ON DELETE CASCADE,
  FOREIGN KEY (batch_id) REFERENCES drug_batches(id) ON DELETE SET NULL
) ENGINE=InnoDB;

-- ----------------------------------------------------------
--  Application & M-Pesa Settings
-- ----------------------------------------------------------
DROP TABLE IF EXISTS settings;
CREATE TABLE settings (
  id                  INT AUTO_INCREMENT PRIMARY KEY,
  company_name        VARCHAR(150) DEFAULT 'MediFlow Pharmacy',
  ppb_license_no      VARCHAR(80)  DEFAULT 'PPB/RET/2026/0942',
  logo                VARCHAR(255) DEFAULT NULL,
  currency            VARCHAR(10)  DEFAULT 'KSh',
  tax_rate            DECIMAL(5,2) DEFAULT 0.00,  -- Medicine in Kenya is often 0% VAT / exempt
  expiry_warn_days    INT          DEFAULT 60,    -- Warn if expiring in 60 days
  low_stock_default   INT          DEFAULT 10,
  address             VARCHAR(255) DEFAULT 'Kimathi Street, Nairobi CBD, Kenya',
  phone               VARCHAR(40)  DEFAULT '+254 712 345 678',
  email               VARCHAR(150) DEFAULT 'info@mediflowpharmacy.co.ke',
  kra_pin             VARCHAR(40)  DEFAULT 'A019827364X',
  default_theme       ENUM('light','dark') DEFAULT 'light',
  session_timeout     INT        DEFAULT 30,
  
  -- M-Pesa Daraja 2.0 Credentials (Sandbox defaults)
  mpesa_env           ENUM('sandbox','live') DEFAULT 'sandbox',
  mpesa_consumer_key  VARCHAR(255) DEFAULT 'sandbox_consumer_key_here',
  mpesa_consumer_secret VARCHAR(255) DEFAULT 'sandbox_consumer_secret_here',
  mpesa_shortcode     VARCHAR(40)  DEFAULT '174379',
  mpesa_passkey       VARCHAR(255) DEFAULT 'bfb279f9aa9bdbcf158e97dd71a467cd2e0c893059b10f78e6b72ada1ed2c919',
  mpesa_callback_url  VARCHAR(255) DEFAULT 'http://localhost/Muratinacaffe-main/api/stk_callback.php',

  -- Receipt Configuration
  receipt_name        VARCHAR(150) DEFAULT 'MEDIFLOW PHARMACY & CHEMIST',
  receipt_header_note VARCHAR(255) DEFAULT 'PPB Licensed Pharmacy • Quality Medicines Guaranteed',
  receipt_footer      VARCHAR(255) DEFAULT 'Keep out of reach of children. Quick recovery!',
  receipt_width       ENUM('80','58') DEFAULT '80',
  receipt_show_batch  TINYINT(1) DEFAULT 1,
  receipt_show_expiry TINYINT(1) DEFAULT 1,
  receipt_show_patient TINYINT(1) DEFAULT 1
) ENGINE=InnoDB;

SET FOREIGN_KEY_CHECKS = 1;

-- ============================================================
--  Seed Data (Realistic Kenyan Medicines & Batches)
-- ============================================================

INSERT INTO users (full_name, username, email, phone, password_hash, passcode, role, ppb_license) VALUES
('Dr. Faith Wanjiru', 'admin',     'pharmacist@mediflow.co.ke', '+254712345678', '$2y$12$gFagdw0AGMmV8gBp/j6hsOHjcsu/hDTkXvv6GRfdJ34GFSdVz.2Xq', '$2y$12$QyHa75WDHWQyKkBgPKlmbeRjY04K.JSgxALgya6xMhiqtv4tBwwJ2', 'manager', 'PPB/PHARM/18293'),
('Alex Kimani',       'dispenser', 'alex@mediflow.co.ke',     '+254723456789', '$2y$12$gFagdw0AGMmV8gBp/j6hsOHjcsu/hDTkXvv6GRfdJ34GFSdVz.2Xq', '$2y$12$Mg/sHZuRwLLBEsxClMGO8efrU4JOS6drGamqOq3pgSBJ7OYsXDyo.', 'dispenser', NULL),
('Grace Mutua',       'stock',     'grace@mediflow.co.ke',    '+254734567890', '$2y$12$gFagdw0AGMmV8gBp/j6hsOHjcsu/hDTkXvv6GRfdJ34GFSdVz.2Xq', NULL, 'inventory', NULL);

INSERT INTO categories (name, icon) VALUES
('Analgesics & Painkillers', 'fa-pills'),
('Antibiotics & Anti-infectives', 'fa-capsules'),
('Cough & Cold Syrups', 'fa-prescription-bottle'),
('Vitamins & Supplements', 'fa-apple-whole'),
('Cardiovascular & Hypertension', 'fa-heart-pulse'),
('Gastrointestinal', 'fa-stethoscope'),
('First Aid & Dressings', 'fa-kit-medical');

INSERT INTO suppliers (name, phone, email, address, license_no) VALUES
('Laborex Kenya Ltd', '+254711000111', 'orders@laborex.co.ke', 'Industrial Area, Nairobi', 'PPB/WHL/0482'),
('Harleys Pharmaceuticals', '+254722000222', 'sales@harleyslimited.com', 'Westlands, Nairobi', 'PPB/WHL/0193'),
('Cosmos Limited', '+254733000333', 'info@cosmos-pharm.com', 'Enterprise Road, Nairobi', 'PPB/MFG/0024');

-- Seed Drugs (Brand Name, Generic Name, Dosage Form, Unit, Prescription Flag)
INSERT INTO drugs (id, brand_name, generic_name, sku, barcode, category_id, dosage_form, strength, unit_of_measure, units_per_pack, is_prescription_only, poison_class, reorder_level) VALUES
(1, 'Panadol Extra',      'Paracetamol + Caffeine',  'MED-001', '6002000001', 1, 'Tablet', '500mg/65mg', 'Strip (10 tabs)', 10, 0, NULL, 20),
(2, 'Amoxil Capsules',    'Amoxicillin Trihydrate', 'MED-002', '6002000002', 2, 'Capsule', '500mg',        'Box (100 caps)',  100, 1, 'Class B', 10),
(3, 'Benylin 4 Flu',      'Diphenhydramine + Pseudoephedrine', 'MED-003', '6002000003', 3, 'Syrup', '100ml', 'Bottle', 1, 0, NULL, 15),
(4, 'Seven Seas Cod Liver','Omega 3 + Vitamin A,D','MED-004', '6002000004', 4, 'Capsule', '500mg',        'Bottle (100 caps)', 100, 0, NULL, 10),
(5, 'Amlodipine Tablets', 'Amlodipine Besylate',   'MED-005', '6002000005', 5, 'Tablet', '10mg',         'Strip (10 tabs)', 10, 1, 'Class B', 15),
(6, 'Augmentin 625mg',    'Amoxicillin + Clavulanate', 'MED-006', '6002000006', 2, 'Tablet', '625mg',       'Strip (14 tabs)', 14, 1, 'Class B', 10),
(7, 'Ascoril Cough Syrup','Salbutamol + Guaiphenesin', 'MED-007', '6002000007', 3, 'Syrup', '100ml', 'Bottle', 1, 0, NULL, 12),
(8, 'Eno Antacid Powder', 'Sodium Bicarbonate',     'MED-008', '6002000008', 6, 'Sachet', '5g',           'Sachet', 1, 0, NULL, 30);

-- Seed Drug Batches (FEFO Test Data: Batch A expiring soon, Batch B expiring later)
INSERT INTO drug_batches (drug_id, batch_no, expiry_date, supplier_id, cost_price, selling_price_unit, quantity_received, quantity_remaining) VALUES
(1, 'BATCH-PAN-2026A', DATE_ADD(CURRENT_DATE, INTERVAL 45 DAY),  1, 50.00,  120.00, 100, 85),  -- Near Expiry Warning!
(1, 'BATCH-PAN-2027B', DATE_ADD(CURRENT_DATE, INTERVAL 400 DAY), 1, 50.00,  120.00, 200, 200),
(2, 'BATCH-AMX-8842',  DATE_ADD(CURRENT_DATE, INTERVAL 250 DAY), 2, 450.00, 900.00, 50,  42),
(3, 'BATCH-BEN-1029',  DATE_ADD(CURRENT_DATE, INTERVAL 180 DAY), 1, 280.00, 450.00, 40,  30),
(4, 'BATCH-SEV-5521',  DATE_ADD(CURRENT_DATE, INTERVAL 300 DAY), 2, 600.00, 1100.00,30,  25),
(5, 'BATCH-AML-9912',  DATE_ADD(CURRENT_DATE, INTERVAL 360 DAY), 3, 120.00, 250.00, 60,  50),
(6, 'BATCH-AUG-7721',  DATE_ADD(CURRENT_DATE, INTERVAL 150 DAY), 2, 850.00, 1600.00,25,  18),
(7, 'BATCH-ASC-3312',  DATE_ADD(CURRENT_DATE, INTERVAL 210 DAY), 1, 220.00, 380.00, 35,  28),
(8, 'BATCH-ENO-0012',  DATE_ADD(CURRENT_DATE, INTERVAL 500 DAY), 3, 20.00,  45.00,  150, 140);

INSERT INTO patients (full_name, phone, email, id_number, allergy_notes, chronic_conditions, loyalty_points) VALUES
('Walk-in Patient', NULL, NULL, NULL, NULL, NULL, 0),
('John Kamau', '+254712999888', 'kamau@gmail.com', '28912834', 'Penicillin Allergy', 'Hypertension', 140),
('Mary Wambui', '+254722888777', 'wambui@yahoo.com', '31293847', 'None', 'Asthma', 60);

INSERT INTO settings (company_name, ppb_license_no) VALUES ('MediFlow Pharmacy & Chemist', 'PPB/RET/2026/0942');

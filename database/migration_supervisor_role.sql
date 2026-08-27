-- ============================================================
-- Migration: Enable the Supervisor role
--   Adds 'supervisor' to users.role so supervisor accounts can be created.
--   The permission mapping for supervisor already exists in includes/auth.php.
--   Safe to re-run (MODIFY simply re-applies the same ENUM).
-- ============================================================
USE muratina_pos;

ALTER TABLE users
  MODIFY COLUMN role ENUM('manager','supervisor','cashier','inventory','waiter')
  NOT NULL DEFAULT 'cashier';

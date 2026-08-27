-- Migration: Add missing receipt detail toggles to settings table
ALTER TABLE settings 
  ADD COLUMN IF NOT EXISTS receipt_show_table TINYINT(1) NOT NULL DEFAULT 1,
  ADD COLUMN IF NOT EXISTS receipt_show_phone TINYINT(1) NOT NULL DEFAULT 1,
  ADD COLUMN IF NOT EXISTS receipt_show_kra TINYINT(1) NOT NULL DEFAULT 1,
  ADD COLUMN IF NOT EXISTS receipt_show_payment_method TINYINT(1) NOT NULL DEFAULT 1;

-- =====================================================================
--  Hybrid Distributed POS — Master Node Schema
--  Target: MariaDB 10.4+  /  utf8mb4  /  InnoDB
--  หมายเหตุ: ไฟล์นี้ถูกเรียกใช้โดย install.php (idempotent / reinstall ได้)
-- =====================================================================
SET NAMES utf8mb4;
SET FOREIGN_KEY_CHECKS = 0;

-- ---------- Branches / Terminals / Users -----------------------------
CREATE TABLE IF NOT EXISTS branches (
  id            BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  code          VARCHAR(20)  NOT NULL,
  name          VARCHAR(120) NOT NULL,
  vat_rate      DECIMAL(5,2) NOT NULL DEFAULT 7.00,
  vat_inclusive TINYINT(1)   NOT NULL DEFAULT 1,
  address       VARCHAR(255) NULL,
  phone         VARCHAR(40)  NULL,
  tax_id        VARCHAR(20)  NULL,
  logo_url      VARCHAR(255) NULL,
  is_active     TINYINT(1)   NOT NULL DEFAULT 1,
  created_at    DATETIME(3)  NOT NULL DEFAULT CURRENT_TIMESTAMP(3),
  PRIMARY KEY (id),
  UNIQUE KEY uq_branch_code (code)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS terminals (
  id                BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  branch_id         BIGINT UNSIGNED NOT NULL,
  code              VARCHAR(20) NOT NULL,
  role              ENUM('MASTER','CLIENT') NOT NULL DEFAULT 'CLIENT',
  ui_mode           ENUM('LIST','GRID') NOT NULL DEFAULT 'GRID',
  permissions       JSON NULL,
  printer_config    JSON NULL,
  last_seen_at      DATETIME(3) NULL,
  last_sync_version BIGINT NULL,
  is_active         TINYINT(1) NOT NULL DEFAULT 1,
  PRIMARY KEY (id),
  UNIQUE KEY uq_terminal_code (code),
  KEY idx_terminal_branch (branch_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS users (
  id            BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  uuid          CHAR(36) NOT NULL,
  branch_id     BIGINT UNSIGNED NULL,
  username      VARCHAR(60) NOT NULL,
  password_hash VARCHAR(255) NOT NULL,
  full_name     VARCHAR(120) NOT NULL,
  role          ENUM('OWNER','MANAGER','CASHIER','STAFF') NOT NULL DEFAULT 'CASHIER',
  pin           VARCHAR(255) NULL,
  is_active     TINYINT(1) NOT NULL DEFAULT 1,
  created_at    DATETIME(3) NOT NULL DEFAULT CURRENT_TIMESTAMP(3),
  PRIMARY KEY (id),
  UNIQUE KEY uq_user_uuid (uuid),
  UNIQUE KEY uq_user_name (username),
  KEY idx_user_branch (branch_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ---------- Catalog --------------------------------------------------
CREATE TABLE IF NOT EXISTS categories (
  id          BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  name_th     VARCHAR(120) NOT NULL,
  name_en     VARCHAR(120) NULL,
  color       VARCHAR(12)  NULL,
  sort_order  SMALLINT NOT NULL DEFAULT 100,
  is_active   TINYINT(1) NOT NULL DEFAULT 1,
  PRIMARY KEY (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS products (
  id            BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  uuid          CHAR(36) NOT NULL,
  sku           VARCHAR(40) NOT NULL,
  name_th       VARCHAR(160) NOT NULL,
  name_en       VARCHAR(160) NULL,
  category_id   BIGINT UNSIGNED NULL,
  unit          VARCHAR(20) NOT NULL DEFAULT 'ชิ้น',
  price         DECIMAL(12,2) NOT NULL DEFAULT 0,
  cost          DECIMAL(12,2) NOT NULL DEFAULT 0,
  vat_type      ENUM('INCLUDE','EXCLUDE','EXEMPT') NOT NULL DEFAULT 'INCLUDE',
  track_stock   TINYINT(1) NOT NULL DEFAULT 1,
  reorder_point INT NOT NULL DEFAULT 0,
  image_url     VARCHAR(255) NULL,
  is_active     TINYINT(1) NOT NULL DEFAULT 1,
  row_version   BIGINT NOT NULL DEFAULT 1,
  updated_at    DATETIME(3) NOT NULL DEFAULT CURRENT_TIMESTAMP(3),
  PRIMARY KEY (id),
  UNIQUE KEY uq_product_uuid (uuid),
  UNIQUE KEY uq_product_sku (sku),
  KEY idx_product_category (category_id),
  KEY idx_product_rowver (row_version)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS product_barcodes (
  barcode    VARCHAR(64) NOT NULL,
  product_id BIGINT UNSIGNED NOT NULL,
  pack_qty   DECIMAL(12,3) NOT NULL DEFAULT 1,
  PRIMARY KEY (barcode),
  KEY idx_barcode_product (product_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ---------- Stock ----------------------------------------------------
CREATE TABLE IF NOT EXISTS stock_ledger (
  id          BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  uuid        CHAR(36) NOT NULL,
  branch_id   BIGINT UNSIGNED NOT NULL,
  product_id  BIGINT UNSIGNED NOT NULL,
  qty_delta   DECIMAL(12,3) NOT NULL,
  reason      ENUM('SALE','RETURN','RECEIVE','TRANSFER','ADJUST','COUNT') NOT NULL,
  ref_type    VARCHAR(20) NULL,
  ref_uuid    CHAR(36) NULL,
  terminal_id BIGINT UNSIGNED NULL,
  occurred_at DATETIME(3) NOT NULL,
  recorded_at DATETIME(3) NOT NULL DEFAULT CURRENT_TIMESTAMP(3),
  PRIMARY KEY (id),
  UNIQUE KEY uq_ledger_uuid (uuid),
  KEY idx_ledger_bpo (branch_id, product_id, occurred_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS stock_balance (
  branch_id     BIGINT UNSIGNED NOT NULL,
  product_id    BIGINT UNSIGNED NOT NULL,
  qty_on_hand   DECIMAL(12,3) NOT NULL DEFAULT 0,
  qty_reserved  DECIMAL(12,3) NOT NULL DEFAULT 0,
  offline_quota DECIMAL(12,3) NOT NULL DEFAULT 0,
  row_version   BIGINT NOT NULL DEFAULT 1,
  PRIMARY KEY (branch_id, product_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ---------- Members --------------------------------------------------
CREATE TABLE IF NOT EXISTS members (
  id             BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  uuid           CHAR(36) NOT NULL,
  code           VARCHAR(24) NULL,
  phone          VARCHAR(20) NULL,
  name           VARCHAR(120) NOT NULL,
  tier           ENUM('SILVER','GOLD','PLATINUM') NOT NULL DEFAULT 'SILVER',
  points_balance INT NOT NULL DEFAULT 0,
  tax_id         VARCHAR(20) NULL,
  credit_limit   DECIMAL(12,2) NOT NULL DEFAULT 0,
  credit_used    DECIMAL(12,2) NOT NULL DEFAULT 0,
  row_version    BIGINT NOT NULL DEFAULT 1,
  is_active      TINYINT(1) NOT NULL DEFAULT 1,
  PRIMARY KEY (id),
  UNIQUE KEY uq_member_uuid (uuid),
  UNIQUE KEY uq_member_code (code),
  UNIQUE KEY uq_member_phone (phone)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ---------- Sales ----------------------------------------------------
CREATE TABLE IF NOT EXISTS sales (
  id             BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  sale_uuid      CHAR(36) NOT NULL,
  receipt_no     VARCHAR(24) NULL,
  local_no       VARCHAR(24) NULL,
  branch_id      BIGINT UNSIGNED NOT NULL,
  terminal_id    BIGINT UNSIGNED NULL,
  user_id        BIGINT UNSIGNED NULL,
  member_id      BIGINT UNSIGNED NULL,
  subtotal       DECIMAL(12,2) NOT NULL DEFAULT 0,
  discount_total DECIMAL(12,2) NOT NULL DEFAULT 0,
  vat_amount     DECIMAL(12,2) NOT NULL DEFAULT 0,
  grand_total    DECIMAL(12,2) NOT NULL DEFAULT 0,
  status         ENUM('PAID','VOID','REFUNDED','PARKED') NOT NULL DEFAULT 'PAID',
  sync_status    ENUM('LOCAL','PENDING','SYNCED','CONFLICT') NOT NULL DEFAULT 'SYNCED',
  is_offline_sale TINYINT(1) NOT NULL DEFAULT 0,
  promo_snapshot JSON NULL,
  occurred_at    DATETIME(3) NOT NULL,
  synced_at      DATETIME(3) NULL,
  client_seq     BIGINT NULL,
  PRIMARY KEY (id),
  UNIQUE KEY uq_sale_uuid (sale_uuid),
  UNIQUE KEY uq_sale_receipt (receipt_no),
  KEY idx_sale_branch (branch_id, occurred_at),
  KEY idx_sale_sync (sync_status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS sale_items (
  id            BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  sale_uuid     CHAR(36) NOT NULL,
  line_no       SMALLINT NOT NULL,
  product_id    BIGINT UNSIGNED NULL,
  name_snapshot VARCHAR(160) NOT NULL,
  qty           DECIMAL(12,3) NOT NULL,
  unit_price    DECIMAL(12,2) NOT NULL,
  discount      DECIMAL(12,2) NOT NULL DEFAULT 0,
  line_total    DECIMAL(12,2) NOT NULL,
  promo_id      BIGINT UNSIGNED NULL,
  options       JSON NULL,
  PRIMARY KEY (id),
  KEY idx_item_sale (sale_uuid)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS sale_payments (
  id               BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  sale_uuid        CHAR(36) NOT NULL,
  method_code      VARCHAR(20) NOT NULL,
  amount           DECIMAL(12,2) NOT NULL,
  change_amount    DECIMAL(12,2) NOT NULL DEFAULT 0,
  ref_no           VARCHAR(64) NULL,
  captured_offline TINYINT(1) NOT NULL DEFAULT 0,
  PRIMARY KEY (id),
  KEY idx_pay_sale (sale_uuid)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ---------- Payment methods & Promotions -----------------------------
CREATE TABLE IF NOT EXISTS payment_methods (
  code            VARCHAR(20) NOT NULL,
  label_th        VARCHAR(60) NOT NULL,
  label_en        VARCHAR(60) NULL,
  requires_online TINYINT(1) NOT NULL DEFAULT 0,
  allow_partial   TINYINT(1) NOT NULL DEFAULT 1,
  needs_ref       TINYINT(1) NOT NULL DEFAULT 0,
  opens_drawer    TINYINT(1) NOT NULL DEFAULT 0,
  config          JSON NULL,
  sort_order      SMALLINT NOT NULL DEFAULT 100,
  is_enabled      TINYINT(1) NOT NULL DEFAULT 1,
  PRIMARY KEY (code)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS promotions (
  id                   BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  uuid                 CHAR(36) NOT NULL,
  name                 VARCHAR(160) NOT NULL,
  type                 ENUM('PERCENT','AMOUNT','BUY_X_GET_Y','BUNDLE_FIXED','MIX_MATCH','STEP_QTY') NOT NULL,
  scope                ENUM('ITEM','CATEGORY','CART') NOT NULL DEFAULT 'CART',
  priority             SMALLINT NOT NULL DEFAULT 100,
  stackable            TINYINT(1) NOT NULL DEFAULT 0,
  member_tier_required VARCHAR(20) NULL,
  branch_scope         JSON NULL,
  starts_at            DATETIME NULL,
  ends_at              DATETIME NULL,
  day_of_week          JSON NULL,
  time_from            TIME NULL,
  time_to              TIME NULL,
  usage_limit          INT NULL,
  usage_count          INT NOT NULL DEFAULT 0,
  row_version          BIGINT NOT NULL DEFAULT 1,
  is_active            TINYINT(1) NOT NULL DEFAULT 1,
  PRIMARY KEY (id),
  UNIQUE KEY uq_promo_uuid (uuid)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ---------- App settings (key/value) ---------------------------------
CREATE TABLE IF NOT EXISTS settings (
  skey       VARCHAR(80) NOT NULL,
  svalue     TEXT NULL,
  updated_at DATETIME(3) NOT NULL DEFAULT CURRENT_TIMESTAMP(3),
  PRIMARY KEY (skey)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

SET FOREIGN_KEY_CHECKS = 1;

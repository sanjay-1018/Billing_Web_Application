
-- ============================================================
-- TABLE 1: admin_users
-- ============================================================
CREATE TABLE IF NOT EXISTS admin_users (
  id            INT AUTO_INCREMENT PRIMARY KEY,
  username      VARCHAR(50)   NOT NULL,
  password_hash VARCHAR(255)  NOT NULL,
  full_name     VARCHAR(100),
  email         VARCHAR(100),
  is_active     TINYINT(1)    DEFAULT 1,
  last_login    DATETIME,
  created_at    DATETIME      DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uq_username (username)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Default login: admin / admin123
INSERT INTO admin_users (username, password_hash, full_name)
SELECT 'admin', 'admin123', 'Shop Administrator'
WHERE NOT EXISTS (SELECT 1 FROM admin_users WHERE username='admin');


-- ============================================================
-- TABLE 2: customers
-- ============================================================
CREATE TABLE IF NOT EXISTS customers (
  id                INT AUTO_INCREMENT PRIMARY KEY,
  full_name         VARCHAR(100) NOT NULL,
  phone             VARCHAR(15)  NOT NULL,
  alt_phone         VARCHAR(15),
  address           TEXT,
  vehicle_name      VARCHAR(100) NOT NULL,
  reg_number        VARCHAR(20)  NOT NULL,
  last_service_date DATE,
  last_service_km   INT          DEFAULT 0,
  next_service_date DATE,
  next_service_km   INT          DEFAULT 0,
  created_at        DATETIME     DEFAULT CURRENT_TIMESTAMP,
  updated_at        DATETIME     DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  KEY idx_phone    (phone),
  KEY idx_reg      (reg_number),
  KEY idx_nxt_date (next_service_date)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;


-- ============================================================
-- TABLE 3: spare_parts
-- ============================================================
CREATE TABLE IF NOT EXISTS spare_parts (
  id          INT AUTO_INCREMENT PRIMARY KEY,
  part_name   VARCHAR(150)  NOT NULL,
  part_number VARCHAR(50),
  category    VARCHAR(50)   DEFAULT 'Others',
  quantity    INT           DEFAULT 0,
  unit_price  DECIMAL(10,2) DEFAULT 0.00,
  min_stock   INT           DEFAULT 5,
  is_active   TINYINT(1)    DEFAULT 1,
  created_at  DATETIME      DEFAULT CURRENT_TIMESTAMP,
  updated_at  DATETIME      DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  KEY idx_category  (category),
  KEY idx_part_name (part_name)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Sample spare parts
INSERT INTO spare_parts (part_name, part_number, category, quantity, unit_price, min_stock)
SELECT * FROM (
  SELECT 'Engine Oil (1L)',    'EO-001', 'Lubricants',       20, 350.00, 5  UNION ALL
  SELECT 'Air Filter',         'AF-002', 'Filters',           12, 180.00, 3  UNION ALL
  SELECT 'Brake Pad (Front)',  'BP-001', 'Brake Parts',        8, 420.00, 4  UNION ALL
  SELECT 'Chain Kit',          'CK-001', 'Chain & Sprocket',   6, 950.00, 2  UNION ALL
  SELECT 'Spark Plug',         'SP-001', 'Engine Parts',        8, 150.00, 5  UNION ALL
  SELECT 'Clutch Plate',       'CP-001', 'Engine Parts',        4, 600.00, 2  UNION ALL
  SELECT 'Brake Cable',        'BC-001', 'Brake Parts',        10, 120.00, 3  UNION ALL
  SELECT 'Gear Cable',         'GC-001', 'Engine Parts',        6, 130.00, 3
) AS tmp
WHERE NOT EXISTS (SELECT 1 FROM spare_parts LIMIT 1);


-- ============================================================
-- TABLE 4: service_bills
-- (No FOREIGN KEY — InfinityFree shared hosting compatibility)
-- ============================================================
CREATE TABLE IF NOT EXISTS service_bills (
  id                INT AUTO_INCREMENT PRIMARY KEY,
  bill_number       VARCHAR(20)   NOT NULL,
  bill_date         DATE          NOT NULL,
  customer_id       INT           NOT NULL,
  vehicle_name      VARCHAR(100),
  reg_number        VARCHAR(20),
  current_km        INT           DEFAULT 0,
  next_service_date DATE,
  next_service_km   INT           DEFAULT 0,
  labour_name       VARCHAR(100)  NOT NULL,
  labour_charge     DECIMAL(10,2) DEFAULT 0.00,
  spares_total      DECIMAL(10,2) DEFAULT 0.00,
  grand_total       DECIMAL(10,2) DEFAULT 0.00,
  notes             TEXT,
  created_at        DATETIME      DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uq_bill_number (bill_number),
  KEY idx_bill_date    (bill_date),
  KEY idx_customer_id  (customer_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;


-- ============================================================
-- TABLE 5: bill_spare_items
-- NOTE: line_total is a plain column (not GENERATED/computed)
--       because InfinityFree may not support generated columns.
--       It is calculated and saved by PHP when inserting.
-- ============================================================
CREATE TABLE IF NOT EXISTS bill_spare_items (
  id            INT AUTO_INCREMENT PRIMARY KEY,
  bill_id       INT           NOT NULL,
  spare_part_id INT,
  item_name     VARCHAR(150)  NOT NULL,
  quantity      INT           NOT NULL DEFAULT 1,
  unit_price    DECIMAL(10,2) NOT NULL DEFAULT 0.00,
  line_total    DECIMAL(10,2) NOT NULL DEFAULT 0.00,
  KEY idx_bill_id (bill_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ============================================================
-- DONE. No VIEWs, no FOREIGN KEYs, no computed columns,
-- no CREATE DATABASE / USE — fully InfinityFree compatible.
-- ============================================================

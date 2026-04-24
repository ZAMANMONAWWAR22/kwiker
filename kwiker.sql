-- ============================================================
-- KWIKER SERVICE APP - Database Schema
-- Compatible with: MySQL 5.7+ / MariaDB 10.3+
--
-- Auth design:
--   users          — base table for ALL account types (role column)
--   technicians    — extends users (user_id FK) with tech-specific fields
--   seeks          — extends users (user_id FK) with seeker-specific fields
--
-- Default password for all demo accounts: "password"
--   Admin     : phone 9999999999
--   Technician: phone 8765432100 – 8765432109
--   Seeker    : phone 9876543210 – 9876543229
-- ============================================================

CREATE DATABASE IF NOT EXISTS kwiker
    CHARACTER SET utf8mb4
    COLLATE utf8mb4_unicode_ci;

USE kwiker;

-- ============================================================
-- TABLE: users  (base – all roles)
-- ============================================================
CREATE TABLE IF NOT EXISTS users (
    id          INT UNSIGNED    AUTO_INCREMENT PRIMARY KEY,
    name        VARCHAR(100)    NOT NULL,
    email       VARCHAR(100)    DEFAULT NULL,
    phone       VARCHAR(15)     NOT NULL UNIQUE,
    password    VARCHAR(255)    NOT NULL,
    role        ENUM('admin','technician','seeker') NOT NULL DEFAULT 'seeker',
    avatar      VARCHAR(255)    DEFAULT NULL,
    status      ENUM('active','inactive','blocked') DEFAULT 'active',
    created_at  TIMESTAMP       DEFAULT CURRENT_TIMESTAMP,
    updated_at  TIMESTAMP       DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB;

-- ============================================================
-- TABLE: service_categories  (lookup – referenced by services & technicians)
-- ============================================================
CREATE TABLE IF NOT EXISTS service_categories (
    id          INT UNSIGNED    AUTO_INCREMENT PRIMARY KEY,
    name        VARCHAR(100)    NOT NULL,
    icon        VARCHAR(100)    DEFAULT 'fa-tools',
    color_hex   VARCHAR(10)     DEFAULT '#3b82f6',
    status      ENUM('active','inactive') DEFAULT 'active',
    created_at  TIMESTAMP       DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;

-- ============================================================
-- TABLE: services
-- ============================================================
CREATE TABLE IF NOT EXISTS services (
    id                  INT UNSIGNED    AUTO_INCREMENT PRIMARY KEY,
    category_id         INT UNSIGNED    NOT NULL,
    name                VARCHAR(150)    NOT NULL,
    description         TEXT            DEFAULT NULL,
    base_price          DECIMAL(10,2)   NOT NULL DEFAULT 0.00,
    duration_minutes    INT             DEFAULT 60,
    status              ENUM('active','inactive') DEFAULT 'active',
    created_at          TIMESTAMP       DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (category_id) REFERENCES service_categories(id) ON DELETE RESTRICT
) ENGINE=InnoDB;

-- ============================================================
-- TABLE: technicians  (extends users)
-- ============================================================
CREATE TABLE IF NOT EXISTS technicians (
    id              INT UNSIGNED    AUTO_INCREMENT PRIMARY KEY,
    user_id         INT UNSIGNED    NOT NULL UNIQUE,
    category_id     INT UNSIGNED    DEFAULT NULL,
    city            VARCHAR(100)    DEFAULT NULL,
    rating          DECIMAL(3,2)    DEFAULT 0.00,
    total_jobs      INT             DEFAULT 0,
    total_earnings  DECIMAL(12,2)   DEFAULT 0.00,
    availability    ENUM('available','busy','offline') DEFAULT 'available',
    created_at      TIMESTAMP       DEFAULT CURRENT_TIMESTAMP,
    updated_at      TIMESTAMP       DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (user_id)     REFERENCES users(id)              ON DELETE CASCADE,
    FOREIGN KEY (category_id) REFERENCES service_categories(id) ON DELETE SET NULL
) ENGINE=InnoDB;

-- ============================================================
-- TABLE: seeks  (extends users — service seekers / customers)
-- ============================================================
CREATE TABLE IF NOT EXISTS seeks (
    id          INT UNSIGNED    AUTO_INCREMENT PRIMARY KEY,
    user_id     INT UNSIGNED    NOT NULL UNIQUE,
    city        VARCHAR(100)    DEFAULT NULL,
    address     TEXT            DEFAULT NULL,
    created_at  TIMESTAMP       DEFAULT CURRENT_TIMESTAMP,
    updated_at  TIMESTAMP       DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB;

-- ============================================================
-- TABLE: bookings
-- ============================================================
CREATE TABLE IF NOT EXISTS bookings (
    id              INT UNSIGNED    AUTO_INCREMENT PRIMARY KEY,
    booking_no      VARCHAR(20)     NOT NULL UNIQUE,
    seeker_id       INT UNSIGNED    NOT NULL,           -- FK → seeks.id
    technician_id   INT UNSIGNED    DEFAULT NULL,       -- FK → technicians.id
    service_id      INT UNSIGNED    NOT NULL,
    status          ENUM('pending','in_progress','completed','cancelled') DEFAULT 'pending',
    amount          DECIMAL(10,2)   NOT NULL DEFAULT 0.00,
    payment_mode    ENUM('upi','cash','card') DEFAULT 'cash',
    city            VARCHAR(100)    DEFAULT NULL,
    address         TEXT            DEFAULT NULL,
    scheduled_at    DATETIME        DEFAULT NULL,
    completed_at    DATETIME        DEFAULT NULL,
    notes           TEXT            DEFAULT NULL,
    created_at      TIMESTAMP       DEFAULT CURRENT_TIMESTAMP,
    updated_at      TIMESTAMP       DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (seeker_id)     REFERENCES seeks(id)       ON DELETE RESTRICT,
    FOREIGN KEY (technician_id) REFERENCES technicians(id) ON DELETE SET NULL,
    FOREIGN KEY (service_id)    REFERENCES services(id)    ON DELETE RESTRICT
) ENGINE=InnoDB;

-- ============================================================
-- TABLE: earnings
-- ============================================================
CREATE TABLE IF NOT EXISTS earnings (
    id                  INT UNSIGNED    AUTO_INCREMENT PRIMARY KEY,
    booking_id          INT UNSIGNED    NOT NULL UNIQUE,
    total_amount        DECIMAL(10,2)   NOT NULL,
    platform_fee        DECIMAL(10,2)   NOT NULL,
    technician_payout   DECIMAL(10,2)   NOT NULL,
    payment_mode        ENUM('upi','cash','card') DEFAULT 'cash',
    created_at          TIMESTAMP       DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (booking_id) REFERENCES bookings(id) ON DELETE CASCADE
) ENGINE=InnoDB;

-- ============================================================
-- TABLE: reviews
-- ============================================================
CREATE TABLE IF NOT EXISTS reviews (
    id              INT UNSIGNED    AUTO_INCREMENT PRIMARY KEY,
    booking_id      INT UNSIGNED    NOT NULL UNIQUE,
    seeker_id       INT UNSIGNED    NOT NULL,           -- FK → seeks.id
    technician_id   INT UNSIGNED    NOT NULL,           -- FK → technicians.id
    rating          TINYINT         NOT NULL,
    comment         TEXT            DEFAULT NULL,
    created_at      TIMESTAMP       DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT chk_rating CHECK (rating BETWEEN 1 AND 5),
    FOREIGN KEY (booking_id)    REFERENCES bookings(id)    ON DELETE CASCADE,
    FOREIGN KEY (seeker_id)     REFERENCES seeks(id)       ON DELETE CASCADE,
    FOREIGN KEY (technician_id) REFERENCES technicians(id) ON DELETE CASCADE
) ENGINE=InnoDB;

-- ============================================================
-- TABLE: coupons
-- ============================================================
CREATE TABLE IF NOT EXISTS coupons (
    id                  INT UNSIGNED    AUTO_INCREMENT PRIMARY KEY,
    code                VARCHAR(50)     NOT NULL UNIQUE,
    discount_type       ENUM('percentage','fixed') NOT NULL,
    discount_value      DECIMAL(10,2)   NOT NULL,
    min_order_value     DECIMAL(10,2)   DEFAULT 0.00,
    max_uses            INT             DEFAULT 100,
    used_count          INT             DEFAULT 0,
    expiry_date         DATE            DEFAULT NULL,
    status              ENUM('active','inactive','expired') DEFAULT 'active',
    created_at          TIMESTAMP       DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;

-- ============================================================
-- TABLE: cities  (lookup)
-- ============================================================
CREATE TABLE IF NOT EXISTS cities (
    id      INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    name    VARCHAR(100) NOT NULL,
    state   VARCHAR(100) DEFAULT NULL,
    status  ENUM('active','inactive') DEFAULT 'active'
) ENGINE=InnoDB;

-- ============================================================
-- SAMPLE DATA
-- ============================================================

-- Service Categories
INSERT INTO service_categories (name, icon, color_hex) VALUES
('AC Repair',              'fa-wind',            '#3b82f6'),
('Refrigerator Repair',    'fa-temperature-low', '#22c55e'),
('Washing Machine Repair', 'fa-tint',            '#f97316'),
('TV Repair',              'fa-tv',              '#a855f7'),
('RO / Water Purifier',    'fa-water',           '#06b6d4'),
('Geyser Repair',          'fa-fire',            '#ef4444');

-- Services
INSERT INTO services (category_id, name, base_price, duration_minutes) VALUES
(1, 'AC Gas Refilling',               1500.00, 90),
(1, 'AC Deep Cleaning',                800.00, 120),
(1, 'AC Installation',                1200.00, 180),
(2, 'Refrigerator Gas Refilling',     1200.00, 90),
(2, 'Refrigerator Thermostat Repair',  600.00, 60),
(3, 'Washing Machine Drum Repair',     700.00, 90),
(3, 'Washing Machine Motor Repair',    900.00, 120),
(4, 'TV Screen Repair',               2000.00, 120),
(4, 'TV PCB Repair',                   800.00, 90),
(5, 'RO Membrane Replacement',        1500.00, 60),
(5, 'RO Installation',                1000.00, 120),
(6, 'Geyser Thermostat Repair',        600.00, 60),
(6, 'Geyser Element Replacement',      700.00, 90);

-- Cities
INSERT INTO cities (name, state) VALUES
('Patna',    'Bihar'),
('Delhi',    'Delhi'),
('Kolkata',  'West Bengal'),
('Ranchi',   'Jharkhand'),
('Lucknow',  'Uttar Pradesh'),
('Varanasi', 'Uttar Pradesh'),
('Gaya',     'Bihar');

-- ============================================================
-- users  — 1 admin  +  10 technicians  +  20 seekers
--          password = 'password' for all
-- ============================================================
INSERT INTO users (name, email, phone, password, role, status) VALUES
-- admin (id = 1)
('Admin',          'admin@kwiker.com',    '9999999999', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'admin',      'active'),

-- technicians (id = 2 – 11)
('Ravi Kumar',     'ravi@kwiker.com',     '8765432100', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'technician', 'active'),
('Imran Ansari',   'imran@kwiker.com',    '8765432101', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'technician', 'active'),
('Aman Verma',     'aman@kwiker.com',     '8765432102', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'technician', 'active'),
('Akash Singh',    'akash@kwiker.com',    '8765432103', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'technician', 'active'),
('Vikas Raj',      'vikas@kwiker.com',    '8765432104', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'technician', 'active'),
('Sunil Sharma',   'sunil@kwiker.com',    '8765432105', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'technician', 'active'),
('Deepak Gupta',   'deepak@kwiker.com',   '8765432106', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'technician', 'active'),
('Naresh Yadav',   'naresh@kwiker.com',   '8765432107', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'technician', 'active'),
('Mohan Lal',      'mohan@kwiker.com',    '8765432108', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'technician', 'active'),
('Ramesh Kumar',   'ramesh@kwiker.com',   '8765432109', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'technician', 'active'),

-- seekers (id = 12 – 31)
('Rahul Kumar',    'rahul@example.com',   '9876543210', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'seeker',     'active'),
('Neha Singh',     'neha@example.com',    '9876543211', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'seeker',     'active'),
('Amit Raj',       'amit@example.com',    '9876543212', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'seeker',     'active'),
('Pooja Gupta',    'pooja@example.com',   '9876543213', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'seeker',     'active'),
('Saurabh Verma',  'saurabh@example.com', '9876543214', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'seeker',     'active'),
('Priya Sharma',   'priya@example.com',   '9876543215', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'seeker',     'active'),
('Vikash Mishra',  'vikash@example.com',  '9876543216', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'seeker',     'active'),
('Anjali Dubey',   'anjali@example.com',  '9876543217', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'seeker',     'active'),
('Rohit Prasad',   'rohit@example.com',   '9876543218', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'seeker',     'active'),
('Kavita Yadav',   'kavita@example.com',  '9876543219', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'seeker',     'active'),
('Suresh Kumar',   'suresh@example.com',  '9876543220', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'seeker',     'active'),
('Meena Kumari',   'meena@example.com',   '9876543221', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'seeker',     'active'),
('Arun Tiwari',    'arun@example.com',    '9876543222', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'seeker',     'active'),
('Sunita Pandey',  'sunita@example.com',  '9876543223', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'seeker',     'active'),
('Manoj Singh',    'manoj@example.com',   '9876543224', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'seeker',     'active'),
('Renu Jha',       'renu@example.com',    '9876543225', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'seeker',     'active'),
('Dinesh Ojha',    'dinesh@example.com',  '9876543226', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'seeker',     'active'),
('Seema Devi',     'seema@example.com',   '9876543227', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'seeker',     'active'),
('Rahul Sinha',    'rahuls@example.com',  '9876543228', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'seeker',     'active'),
('Puja Mishra',    'puja@example.com',    '9876543229', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'seeker',     'active');

-- ============================================================
-- technicians  (user_id 2–11 → tech profiles id 1–10)
-- ============================================================
INSERT INTO technicians (user_id, category_id, city, rating, total_jobs, total_earnings, availability) VALUES
(2,  1, 'Patna',    4.90, 186, 28540.00, 'available'),  -- Ravi Kumar
(3,  2, 'Delhi',    4.80, 153, 23410.00, 'available'),  -- Imran Ansari
(4,  3, 'Kolkata',  4.70, 142, 19870.00, 'available'),  -- Aman Verma
(5,  4, 'Ranchi',   4.60, 128, 17920.00, 'available'),  -- Akash Singh
(6,  5, 'Lucknow',  4.50, 115, 15230.00, 'available'),  -- Vikas Raj
(7,  6, 'Varanasi', 4.40,  98, 13450.00, 'available'),  -- Sunil Sharma
(8,  1, 'Patna',    4.30,  87, 11200.00, 'available'),  -- Deepak Gupta
(9,  2, 'Gaya',     4.20,  76,  9800.00, 'available'),  -- Naresh Yadav
(10, 3, 'Delhi',    4.10,  65,  8400.00, 'busy'),       -- Mohan Lal
(11, 4, 'Kolkata',  4.00,  54,  7200.00, 'available');  -- Ramesh Kumar

-- ============================================================
-- seeks  (user_id 12–31 → seeker profiles id 1–20)
-- ============================================================
INSERT INTO seeks (user_id, city) VALUES
(12, 'Patna'),     -- Rahul Kumar
(13, 'Delhi'),     -- Neha Singh
(14, 'Kolkata'),   -- Amit Raj
(15, 'Ranchi'),    -- Pooja Gupta
(16, 'Lucknow'),   -- Saurabh Verma
(17, 'Patna'),     -- Priya Sharma
(18, 'Delhi'),     -- Vikash Mishra
(19, 'Varanasi'),  -- Anjali Dubey
(20, 'Gaya'),      -- Rohit Prasad
(21, 'Kolkata'),   -- Kavita Yadav
(22, 'Ranchi'),    -- Suresh Kumar
(23, 'Patna'),     -- Meena Kumari
(24, 'Lucknow'),   -- Arun Tiwari
(25, 'Delhi'),     -- Sunita Pandey
(26, 'Kolkata'),   -- Manoj Singh
(27, 'Patna'),     -- Renu Jha
(28, 'Ranchi'),    -- Dinesh Ojha
(29, 'Varanasi'),  -- Seema Devi
(30, 'Gaya'),      -- Rahul Sinha
(31, 'Delhi');     -- Puja Mishra

-- ============================================================
-- bookings  (seeker_id → seeks.id 1–20, technician_id → technicians.id 1–10)
-- ============================================================
INSERT INTO bookings (booking_no, seeker_id, technician_id, service_id, status, amount, payment_mode, city, scheduled_at, completed_at, created_at) VALUES
('KWK1001', 1,    1, 1,  'completed',  1500.00, 'upi',  'Patna',    NOW()-INTERVAL 1 DAY,  NOW()-INTERVAL 23 HOUR,  NOW()-INTERVAL 1 DAY),
('KWK1002', 2,    3, 6,  'in_progress', 700.00, 'cash', 'Delhi',    NOW(),                  NULL,                    NOW()),
('KWK1003', 3,  NULL, 4, 'pending',    1200.00, 'upi',  'Kolkata',  NOW()+INTERVAL 2 HOUR,  NULL,                    NOW()),
('KWK1004', 4,    2, 10, 'completed',  1500.00, 'card', 'Ranchi',   NOW()-INTERVAL 2 DAY,  NOW()-INTERVAL 47 HOUR,  NOW()-INTERVAL 2 DAY),
('KWK1005', 5,    5, 8,  'cancelled',  2000.00, 'cash', 'Lucknow',  NOW()-INTERVAL 3 DAY,   NULL,                    NOW()-INTERVAL 3 DAY),
('KWK1006', 6,    1, 2,  'completed',   800.00, 'upi',  'Patna',    NOW()-INTERVAL 3 DAY,  NOW()-INTERVAL 70 HOUR,  NOW()-INTERVAL 3 DAY),
('KWK1007', 7,    4, 9,  'completed',   800.00, 'upi',  'Delhi',    NOW()-INTERVAL 4 DAY,  NOW()-INTERVAL 95 HOUR,  NOW()-INTERVAL 4 DAY),
('KWK1008', 8,  NULL, 12,'pending',     600.00, 'cash', 'Varanasi', NOW()+INTERVAL 3 HOUR,  NULL,                    NOW()),
('KWK1009', 9,    6, 13, 'completed',   700.00, 'upi',  'Gaya',     NOW()-INTERVAL 5 DAY,  NOW()-INTERVAL 119 HOUR, NOW()-INTERVAL 5 DAY),
('KWK1010', 10,   3, 7,  'completed',   900.00, 'card', 'Kolkata',  NOW()-INTERVAL 5 DAY,  NOW()-INTERVAL 120 HOUR, NOW()-INTERVAL 5 DAY),
('KWK1011', 11,   2, 5,  'completed',   600.00, 'upi',  'Ranchi',   NOW()-INTERVAL 6 DAY,  NOW()-INTERVAL 143 HOUR, NOW()-INTERVAL 6 DAY),
('KWK1012', 12,   1, 3,  'completed',  1200.00, 'cash', 'Patna',    NOW()-INTERVAL 6 DAY,  NOW()-INTERVAL 144 HOUR, NOW()-INTERVAL 6 DAY),
('KWK1013', 13,   5, 11, 'completed',  1000.00, 'upi',  'Lucknow',  NOW()-INTERVAL 7 DAY,  NOW()-INTERVAL 168 HOUR, NOW()-INTERVAL 7 DAY),
('KWK1014', 14,   4, 8,  'cancelled',  2000.00, 'cash', 'Delhi',    NOW()-INTERVAL 7 DAY,   NULL,                    NOW()-INTERVAL 7 DAY),
('KWK1015', 15,   7, 1,  'completed',  1500.00, 'upi',  'Kolkata',  NOW()-INTERVAL 8 DAY,  NOW()-INTERVAL 192 HOUR, NOW()-INTERVAL 8 DAY),
('KWK1016', 16, NULL, 6, 'pending',     700.00, 'cash', 'Patna',    NOW()+INTERVAL 4 HOUR,  NULL,                    NOW()),
('KWK1017', 17,   8, 4,  'completed',  1200.00, 'upi',  'Ranchi',   NOW()-INTERVAL 9 DAY,  NOW()-INTERVAL 216 HOUR, NOW()-INTERVAL 9 DAY),
('KWK1018', 18,   9, 7,  'completed',   900.00, 'card', 'Varanasi', NOW()-INTERVAL 9 DAY,  NOW()-INTERVAL 217 HOUR, NOW()-INTERVAL 9 DAY),
('KWK1019', 19,   6, 12, 'completed',   600.00, 'upi',  'Gaya',     NOW()-INTERVAL 10 DAY, NOW()-INTERVAL 240 HOUR, NOW()-INTERVAL 10 DAY),
('KWK1020', 20,  10, 9,  'completed',   800.00, 'cash', 'Delhi',    NOW()-INTERVAL 10 DAY, NOW()-INTERVAL 241 HOUR, NOW()-INTERVAL 10 DAY),
('KWK1021', 1,    1, 2,  'completed',   800.00, 'upi',  'Patna',    NOW()-INTERVAL 11 DAY, NOW()-INTERVAL 264 HOUR, NOW()-INTERVAL 11 DAY),
('KWK1022', 2,    3, 10, 'completed',  1500.00, 'upi',  'Delhi',    NOW()-INTERVAL 11 DAY, NOW()-INTERVAL 265 HOUR, NOW()-INTERVAL 11 DAY),
('KWK1023', 3,    2, 5,  'pending',     600.00, 'cash', 'Kolkata',  NOW()+INTERVAL 5 HOUR,  NULL,                    NOW()),
('KWK1024', 4,    5, 13, 'completed',   700.00, 'upi',  'Ranchi',   NOW()-INTERVAL 12 DAY, NOW()-INTERVAL 288 HOUR, NOW()-INTERVAL 12 DAY),
('KWK1025', 5,    4, 8,  'cancelled',  2000.00, 'card', 'Lucknow',  NOW()-INTERVAL 12 DAY,  NULL,                    NOW()-INTERVAL 12 DAY),
('KWK1026', 6,    7, 1,  'completed',  1500.00, 'upi',  'Patna',    NOW()-INTERVAL 13 DAY, NOW()-INTERVAL 312 HOUR, NOW()-INTERVAL 13 DAY),
('KWK1027', 7,    8, 4,  'completed',  1200.00, 'cash', 'Delhi',    NOW()-INTERVAL 13 DAY, NOW()-INTERVAL 313 HOUR, NOW()-INTERVAL 13 DAY),
('KWK1028', 8,    9, 6,  'completed',   700.00, 'upi',  'Varanasi', NOW()-INTERVAL 14 DAY, NOW()-INTERVAL 336 HOUR, NOW()-INTERVAL 14 DAY),
('KWK1029', 9,    6, 12, 'pending',     600.00, 'cash', 'Gaya',     NOW()+INTERVAL 6 HOUR,  NULL,                    NOW()),
('KWK1030', 10,   1, 3,  'completed',  1200.00, 'upi',  'Kolkata',  NOW()-INTERVAL 14 DAY, NOW()-INTERVAL 337 HOUR, NOW()-INTERVAL 14 DAY),
('KWK1031', 11,   2, 11, 'completed',  1000.00, 'card', 'Ranchi',   NOW()-INTERVAL 15 DAY, NOW()-INTERVAL 360 HOUR, NOW()-INTERVAL 15 DAY),
('KWK1032', 12,   3, 7,  'completed',   900.00, 'upi',  'Patna',    NOW()-INTERVAL 15 DAY, NOW()-INTERVAL 361 HOUR, NOW()-INTERVAL 15 DAY),
('KWK1033', 13,   4, 9,  'cancelled',   800.00, 'cash', 'Lucknow',  NOW()-INTERVAL 16 DAY,  NULL,                    NOW()-INTERVAL 16 DAY),
('KWK1034', 14,   5, 1,  'completed',  1500.00, 'upi',  'Delhi',    NOW()-INTERVAL 16 DAY, NOW()-INTERVAL 384 HOUR, NOW()-INTERVAL 16 DAY),
('KWK1035', 15,   6, 5,  'completed',   600.00, 'upi',  'Kolkata',  NOW()-INTERVAL 17 DAY, NOW()-INTERVAL 408 HOUR, NOW()-INTERVAL 17 DAY),
('KWK1036', 16,   7, 13, 'completed',   700.00, 'cash', 'Patna',    NOW()-INTERVAL 17 DAY, NOW()-INTERVAL 409 HOUR, NOW()-INTERVAL 17 DAY),
('KWK1037', 17,   8, 10, 'completed',  1500.00, 'upi',  'Ranchi',   NOW()-INTERVAL 18 DAY, NOW()-INTERVAL 432 HOUR, NOW()-INTERVAL 18 DAY),
('KWK1038', 18,   9, 4,  'pending',    1200.00, 'upi',  'Varanasi', NOW()+INTERVAL 7 HOUR,  NULL,                    NOW()),
('KWK1039', 19,  10, 7,  'completed',   900.00, 'card', 'Gaya',     NOW()-INTERVAL 18 DAY, NOW()-INTERVAL 433 HOUR, NOW()-INTERVAL 18 DAY),
('KWK1040', 20,   1, 2,  'completed',   800.00, 'upi',  'Delhi',    NOW()-INTERVAL 19 DAY, NOW()-INTERVAL 456 HOUR, NOW()-INTERVAL 19 DAY),
('KWK1041', 1,    2, 11, 'completed',  1000.00, 'cash', 'Patna',    NOW()-INTERVAL 19 DAY, NOW()-INTERVAL 457 HOUR, NOW()-INTERVAL 19 DAY),
('KWK1042', 2,    3, 6,  'completed',   700.00, 'upi',  'Delhi',    NOW()-INTERVAL 20 DAY, NOW()-INTERVAL 480 HOUR, NOW()-INTERVAL 20 DAY),
('KWK1043', 3,    4, 8,  'cancelled',  2000.00, 'card', 'Kolkata',  NOW()-INTERVAL 20 DAY,  NULL,                    NOW()-INTERVAL 20 DAY),
('KWK1044', 4,    5, 3,  'completed',  1200.00, 'upi',  'Ranchi',   NOW()-INTERVAL 21 DAY, NOW()-INTERVAL 504 HOUR, NOW()-INTERVAL 21 DAY),
('KWK1045', 5,    6, 12, 'completed',   600.00, 'cash', 'Lucknow',  NOW()-INTERVAL 21 DAY, NOW()-INTERVAL 505 HOUR, NOW()-INTERVAL 21 DAY),
('KWK1046', 6,    7, 1,  'completed',  1500.00, 'upi',  'Patna',    NOW()-INTERVAL 22 DAY, NOW()-INTERVAL 528 HOUR, NOW()-INTERVAL 22 DAY),
('KWK1047', 7,    8, 9,  'pending',     800.00, 'cash', 'Delhi',    NOW()+INTERVAL 8 HOUR,  NULL,                    NOW()),
('KWK1048', 8,    9, 5,  'completed',   600.00, 'upi',  'Varanasi', NOW()-INTERVAL 22 DAY, NOW()-INTERVAL 529 HOUR, NOW()-INTERVAL 22 DAY),
('KWK1049', 9,   10, 4,  'completed',  1200.00, 'card', 'Gaya',     NOW()-INTERVAL 23 DAY, NOW()-INTERVAL 552 HOUR, NOW()-INTERVAL 23 DAY),
('KWK1050', 10,   1, 7,  'completed',   900.00, 'upi',  'Kolkata',  NOW()-INTERVAL 23 DAY, NOW()-INTERVAL 553 HOUR, NOW()-INTERVAL 23 DAY);

-- earnings  (auto-populate from completed bookings)
INSERT INTO earnings (booking_id, total_amount, platform_fee, technician_payout, payment_mode)
SELECT b.id,
       b.amount,
       ROUND(b.amount * 0.15, 2),
       ROUND(b.amount * 0.85, 2),
       b.payment_mode
FROM bookings b
WHERE b.status = 'completed';

-- reviews  (selected completed bookings)
INSERT INTO reviews (booking_id, seeker_id, technician_id, rating, comment) VALUES
(1,  1,  1, 5, 'Excellent service! Very professional and on time.'),
(4,  4,  2, 4, 'Good work, completed within the scheduled time.'),
(6,  6,  1, 5, 'Very satisfied with the deep cleaning service.'),
(7,  7,  4, 4, 'Professional technician, fixed the issue quickly.'),
(9,  9,  6, 5, 'Great service, highly recommended!'),
(10, 10, 3, 4, 'Good job overall, minor delay but no complaints.'),
(11, 11, 2, 5, 'Excellent work, very thorough.'),
(12, 12, 1, 3, 'Service was okay, took a bit longer than expected.'),
(13, 13, 5, 5, 'Perfect installation, works like a charm!'),
(15, 15, 7, 4, 'Good technician, knows his work well.');

-- coupons
INSERT INTO coupons (code, discount_type, discount_value, min_order_value, max_uses, used_count, expiry_date) VALUES
('KWIK10',   'percentage', 10.00,  500.00, 100,  23, '2026-12-31'),
('FIRST50',  'fixed',      50.00,  200.00, 500, 156, '2026-12-31'),
('SUMMER20', 'percentage', 20.00,  800.00, 200,  45, '2026-06-30'),
('SAVE100',  'fixed',      100.00, 1000.00,150,  67, '2026-09-30');

-- ============================================================
-- TABLE: booking_timeline  (Phase 1.1)
-- One row per status change — powers the Track Booking stepper
-- ============================================================
CREATE TABLE IF NOT EXISTS booking_timeline (
    id                  INT UNSIGNED    AUTO_INCREMENT PRIMARY KEY,
    booking_id          INT UNSIGNED    NOT NULL,
    status              ENUM('pending','in_progress','completed','cancelled') NOT NULL,
    note                TEXT            DEFAULT NULL,
    changed_by_user_id  INT UNSIGNED    DEFAULT NULL,
    created_at          TIMESTAMP       DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (booking_id)          REFERENCES bookings(id) ON DELETE CASCADE,
    FOREIGN KEY (changed_by_user_id)  REFERENCES users(id)    ON DELETE SET NULL
) ENGINE=InnoDB;

-- ============================================================
-- TABLE: notifications  (Phase 1.1)
-- Push-style alerts for seekers and technicians
-- ============================================================
CREATE TABLE IF NOT EXISTS notifications (
    id           INT UNSIGNED    AUTO_INCREMENT PRIMARY KEY,
    user_id      INT UNSIGNED    NOT NULL,
    title        VARCHAR(150)    NOT NULL,
    body         TEXT            DEFAULT NULL,
    type         ENUM('booking','payment','system','review') DEFAULT 'booking',
    reference_id INT UNSIGNED    DEFAULT NULL,
    is_read      TINYINT(1)      DEFAULT 0,
    created_at   TIMESTAMP       DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB;

-- Seed initial booking_timeline rows from existing completed bookings
INSERT INTO booking_timeline (booking_id, status, changed_by_user_id, created_at)
SELECT id, 'pending', NULL, created_at FROM bookings;

INSERT INTO booking_timeline (booking_id, status, changed_by_user_id, created_at)
SELECT id, 'completed', NULL, completed_at FROM bookings WHERE status = 'completed' AND completed_at IS NOT NULL;

INSERT INTO booking_timeline (booking_id, status, changed_by_user_id, created_at)
SELECT id, 'cancelled', NULL, updated_at FROM bookings WHERE status = 'cancelled';

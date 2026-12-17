-- =====================================================================
-- QueueLess - Smart Canteen Pre-Order & Queue Management System
-- Database : queueless_db
-- Engine   : MySQL 8+ (XAMPP / phpMyAdmin), InnoDB, utf8mb4
-- Save as  : database/queueless.sql
--
-- NOTE: This file DROPS and recreates all QueueLess tables so it can be
-- re-imported during development. Remove the DROP section before using
-- it against a database that holds real data.
--
-- BUSINESS MODEL
--  * Free for every student. There is NO subscription / membership system.
--  * Remote (online) orders are limited per student per canteen-local
--    calendar day: canteen_settings.default_daily_remote_order_limit
--    (seeded to 2, editable by the admin - never hardcoded in PHP/SQL).
--  * Counter orders created by authorized staff are NEVER limited.
--  * Remote orders ALSO need OTP/QR presence verification. The daily
--    limit and the OTP check are two separate checks; both must pass.
--
-- LOCAL DATE / TIME ZONE
--  * canteen_settings.timezone (IANA name, default Asia/Kolkata) defines
--    the canteen "local calendar date".
--  * PHP computes the local date in that zone and passes it as a query
--    parameter for daily_order_usage.usage_date, orders.token_date and
--    orders.usage_date. Do NOT use MySQL CURDATE() in application code:
--    it follows the MySQL server time zone, which may differ.
--  * The limit "resets" automatically: a new local date simply means a
--    new (user_id, usage_date) row starting at 0. No manual reset job.
--
-- DESIGN SUMMARY
--  * payment_status, order_status, food_release_status and
--    verification_status are independent columns. A ready order is not
--    necessarily paid; payment does not mean collected; a passed
--    deadline never auto-marks anything as collected.
--  * History is never deleted: foreign keys to orders, payments, usage,
--    policies and inventory use ON DELETE RESTRICT (or SET NULL for
--    optional staff references).
--  * No triggers / procedures / events: all business rules (limit,
--    OTP, deadline checks, release, reassignment) run in PHP transactions.
--  * Business rules that SQL cannot guarantee alone are marked
--    "PHP:" in comments.
--
-- Sign convention for inventory_movements.quantity_change:
--   sale / waste                    -> NEGATIVE
--   restock / cancellation_reversal -> POSITIVE
--   manual_adjustment               -> POSITIVE or NEGATIVE (never 0)
--
-- Queue priority policy (enforced in PHP queries, supported by indexes):
--   effective queue time = COALESCE(orders.requeued_at, orders.created_at)
--   Display order = effective queue time ASC, then orders.id ASC.
--
-- Pickup timing (PHP computes, columns store the result):
--   orders.pickup_deadline = end of the displayed pickup window.
--   Order may be marked 'missed' only after
--     pickup_deadline + orders.pickup_grace_minutes
--   (grace is copied from canteen_settings when the order is created).
-- =====================================================================

CREATE DATABASE IF NOT EXISTS queueless_db
  CHARACTER SET utf8mb4
  COLLATE utf8mb4_unicode_ci;

USE queueless_db;

SET NAMES utf8mb4;

-- ---------------------------------------------------------------------
-- Reset section (development only)
-- ---------------------------------------------------------------------
SET FOREIGN_KEY_CHECKS = 0;

DROP VIEW  IF EXISTS v_queue_board;
DROP TABLE IF EXISTS recommendation_events;
DROP TABLE IF EXISTS order_reassignments;
DROP TABLE IF EXISTS display_token_announcements;
DROP TABLE IF EXISTS order_status_history;
DROP TABLE IF EXISTS offers;
DROP TABLE IF EXISTS inventory_movements;
DROP TABLE IF EXISTS otp_challenges;
DROP TABLE IF EXISTS canteen_display_codes;
DROP TABLE IF EXISTS payments;
DROP TABLE IF EXISTS order_policy_acceptances;
DROP TABLE IF EXISTS order_items;
DROP TABLE IF EXISTS orders;
DROP TABLE IF EXISTS daily_order_usage;
DROP TABLE IF EXISTS token_sequences;
DROP TABLE IF EXISTS pickup_slots;
DROP TABLE IF EXISTS menu_items;
DROP TABLE IF EXISTS canteen_settings;
DROP TABLE IF EXISTS policy_versions;
DROP TABLE IF EXISTS users;

-- Legacy cleanup only: removes tables from the earlier subscription-based
-- design if that version was imported before. Nothing below recreates them.
DROP TABLE IF EXISTS subscription_policy_acceptances;
DROP TABLE IF EXISTS subscription_payments;
DROP TABLE IF EXISTS student_subscriptions;
DROP TABLE IF EXISTS subscription_plans;

SET FOREIGN_KEY_CHECKS = 1;

-- =====================================================================
-- 1. users
-- =====================================================================
CREATE TABLE users (
  id            INT UNSIGNED NOT NULL AUTO_INCREMENT,
  name          VARCHAR(100) NOT NULL,
  email         VARCHAR(150) NOT NULL,
  password_hash VARCHAR(255) NOT NULL,   -- PHP password_hash() output only
  role          ENUM('student','staff','admin') NOT NULL DEFAULT 'student',
  is_active     TINYINT(1) NOT NULL DEFAULT 1,
  created_at    DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at    DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_users_email (email),
  KEY idx_users_role_active (role, is_active),
  CONSTRAINT chk_users_name_not_empty CHECK (CHAR_LENGTH(TRIM(name)) > 0),
  CONSTRAINT chk_users_is_active CHECK (is_active IN (0,1))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- =====================================================================
-- 2. policy_versions
-- Full policy text lives in the DB so PHP shows the real text to the student
-- BEFORE the order is placed (acceptance is stored in order_policy_acceptances). Old versions are kept (set is_active = 0, never delete).
-- active_policy_key is a generated column: its UNIQUE key allows at most
-- ONE active version per policy_key.
-- =====================================================================
CREATE TABLE policy_versions (
  id              INT UNSIGNED NOT NULL AUTO_INCREMENT,
  policy_key      VARCHAR(60) NOT NULL,
  policy_name     VARCHAR(150) NOT NULL,
  version_number  VARCHAR(20) NOT NULL,
  policy_text     MEDIUMTEXT NOT NULL,
  effective_date  DATE NOT NULL,
  is_active       TINYINT(1) NOT NULL DEFAULT 0,
  created_at      DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at      DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  active_policy_key VARCHAR(60) GENERATED ALWAYS AS (
                      CASE WHEN is_active = 1 THEN policy_key ELSE NULL END
                    ) STORED,
  PRIMARY KEY (id),
  UNIQUE KEY uq_policy_key_version (policy_key, version_number),
  UNIQUE KEY uq_policy_one_active_per_key (active_policy_key),
  KEY idx_policy_active_effective (is_active, effective_date),
  CONSTRAINT chk_policy_active CHECK (is_active IN (0,1)),
  CONSTRAINT chk_policy_text CHECK (CHAR_LENGTH(policy_text) > 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- =====================================================================
-- 3. canteen_settings (single-row table, id is always 1)
-- =====================================================================
CREATE TABLE canteen_settings (
  id                                  TINYINT UNSIGNED NOT NULL DEFAULT 1,
  canteen_name                        VARCHAR(120) NOT NULL,
  opening_time                        TIME NOT NULL,
  closing_time                        TIME NOT NULL,
  is_open                             TINYINT(1) NOT NULL DEFAULT 1,   -- manual open/close override
  preorders_enabled                   TINYINT(1) NOT NULL DEFAULT 1,
  closure_message                     VARCHAR(255) NULL,
  timezone                            VARCHAR(64) NOT NULL DEFAULT 'Asia/Kolkata',   -- defines the canteen local calendar date (see header)
  low_crowd_threshold                 SMALLINT UNSIGNED NOT NULL DEFAULT 10,   -- active orders below => low
  medium_crowd_threshold              SMALLINT UNSIGNED NOT NULL DEFAULT 25,   -- below => medium, else high
  default_low_stock_threshold         SMALLINT UNSIGNED NOT NULL DEFAULT 10,   -- default for new menu items
  default_preparation_time_minutes    SMALLINT UNSIGNED NOT NULL DEFAULT 10,
  preparation_buffer_minutes          SMALLINT UNSIGNED NOT NULL DEFAULT 2,    -- added to wait estimates
  parallel_preparation_capacity       SMALLINT UNSIGNED NOT NULL DEFAULT 3,    -- orders cooked at once
  pickup_window_minutes               SMALLINT UNSIGNED NOT NULL DEFAULT 15,   -- window after ready
  pickup_grace_period_minutes         SMALLINT UNSIGNED NOT NULL DEFAULT 10,   -- extra time after deadline
  otp_validity_seconds                SMALLINT UNSIGNED NOT NULL DEFAULT 30,
  otp_max_attempts                    TINYINT UNSIGNED NOT NULL DEFAULT 3,
  otp_requests_per_hour               SMALLINT UNSIGNED NOT NULL DEFAULT 10,   -- rate limit per student
  onsite_verification_valid_minutes   SMALLINT UNSIGNED NOT NULL DEFAULT 30,   -- how long a verified OTP/QR allows ordering
  max_active_orders_per_student       TINYINT UNSIGNED NOT NULL DEFAULT 3,
  default_daily_remote_order_limit    SMALLINT UNSIGNED NOT NULL DEFAULT 2,   -- legacy setting; OTP orders are not daily-limited
  cancelled_orders_consume_allowance  TINYINT(1) NOT NULL DEFAULT 1,          -- 1 = a cancelled remote order still uses today's allowance (default rule)
  required_policy_key                 VARCHAR(60) NOT NULL DEFAULT 'missed_pickup_policy',
  updated_by_user_id                  INT UNSIGNED NULL,
  updated_at                          DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_settings_updated_by (updated_by_user_id),
  CONSTRAINT fk_settings_updated_by FOREIGN KEY (updated_by_user_id)
    REFERENCES users (id) ON DELETE SET NULL ON UPDATE CASCADE,
  CONSTRAINT chk_settings_single_row CHECK (id = 1),
  CONSTRAINT chk_settings_is_open CHECK (is_open IN (0,1)),
  CONSTRAINT chk_settings_preorders_enabled CHECK (preorders_enabled IN (0,1)),
  CONSTRAINT chk_settings_hours CHECK (opening_time <> closing_time),
  CONSTRAINT chk_settings_crowd CHECK (low_crowd_threshold > 0 AND medium_crowd_threshold > low_crowd_threshold),
  CONSTRAINT chk_settings_prep CHECK (default_preparation_time_minutes > 0 AND parallel_preparation_capacity > 0),
  CONSTRAINT chk_settings_pickup CHECK (pickup_window_minutes > 0),
  CONSTRAINT chk_settings_otp CHECK (otp_validity_seconds BETWEEN 10 AND 300 AND otp_max_attempts BETWEEN 1 AND 10 AND otp_requests_per_hour > 0),
  CONSTRAINT chk_settings_limits CHECK (onsite_verification_valid_minutes > 0 AND max_active_orders_per_student > 0),
  CONSTRAINT chk_settings_daily_limit CHECK (default_daily_remote_order_limit <= 1000 AND cancelled_orders_consume_allowance IN (0,1))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- =====================================================================
-- 4. menu_items
-- =====================================================================
CREATE TABLE menu_items (
  id                       INT UNSIGNED NOT NULL AUTO_INCREMENT,
  name                     VARCHAR(120) NOT NULL,
  description              TEXT NULL,
  category                 VARCHAR(50) NOT NULL,
  image_path               VARCHAR(255) NULL,
  price                    DECIMAL(10,2) NOT NULL,
  unit_cost                DECIMAL(10,2) NULL DEFAULT NULL,
  stock_quantity           INT NOT NULL DEFAULT 0,
  low_stock_threshold      INT NOT NULL DEFAULT 10,
  preparation_time_minutes SMALLINT UNSIGNED NOT NULL DEFAULT 10,
  is_available             TINYINT(1) NOT NULL DEFAULT 1,
  is_vegetarian            TINYINT(1) NOT NULL DEFAULT 1,
  created_at               DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at               DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_menu_items_name (name),
  KEY idx_menu_available_category (is_available, category),
  KEY idx_menu_stock (stock_quantity, low_stock_threshold),
  CONSTRAINT chk_menu_price CHECK (price >= 0),
  CONSTRAINT chk_menu_unit_cost CHECK (unit_cost IS NULL OR unit_cost >= 0),
  CONSTRAINT chk_menu_stock CHECK (stock_quantity >= 0),
  CONSTRAINT chk_menu_low_stock CHECK (low_stock_threshold >= 0),
  CONSTRAINT chk_menu_prep CHECK (preparation_time_minutes > 0),
  CONSTRAINT chk_menu_flags CHECK (is_available IN (0,1) AND is_vegetarian IN (0,1))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- =====================================================================
-- 5. pickup_slots
-- (Booked count is NOT stored; PHP counts active orders per slot inside
--  the order transaction so there is no driftable counter column.)
-- =====================================================================
CREATE TABLE pickup_slots (
  id            INT UNSIGNED NOT NULL AUTO_INCREMENT,
  slot_name     VARCHAR(60) NOT NULL,
  slot_date     DATE NOT NULL,
  start_time    TIME NOT NULL,
  end_time      TIME NOT NULL,
  max_capacity  SMALLINT UNSIGNED NOT NULL DEFAULT 50,
  is_active     TINYINT(1) NOT NULL DEFAULT 1,
  created_at    DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_slot_date_time (slot_date, start_time, end_time),
  KEY idx_slot_availability (slot_date, is_active, start_time),
  CONSTRAINT chk_slot_time CHECK (end_time > start_time),
  CONSTRAINT chk_slot_capacity CHECK (max_capacity > 0),
  CONSTRAINT chk_slot_active CHECK (is_active IN (0,1))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- =====================================================================
-- 6. token_sequences
-- PHP: START TRANSACTION; INSERT ... ON DUPLICATE KEY UPDATE (ensure row);
-- SELECT ... FOR UPDATE; last_number + 1; insert order; COMMIT.
-- Never derive a token from COUNT(*) of orders.
-- =====================================================================
CREATE TABLE token_sequences (
  id          INT UNSIGNED NOT NULL AUTO_INCREMENT,
  token_date  DATE NOT NULL,
  last_number INT UNSIGNED NOT NULL DEFAULT 0,
  updated_at  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_token_sequences_date (token_date)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- =====================================================================
-- 7. daily_order_usage  (remote-order allowance per student per local day)
--
-- COUNTING RULE: a remote order that was SUCCESSFULLY CREATED consumes one
-- allowance, even if the student cancels it later (while
-- canteen_settings.cancelled_orders_consume_allowance = 1). Abandoned
-- carts, failed validations and failed OTP checks never touch this table's
-- counter. Counter (staff) orders are never counted.
--
-- remote_orders_count : orders counted for usage_date.
-- daily_limit_snapshot: the limit PHP enforced at the most recent
--                       successful reservation (audit of what applied then;
--                       later admin changes do not rewrite history).
-- Rows are kept forever for auditing (one row per student per day).
--
-- PHP TRANSACTION (single transaction, ONE consistent lock order):
--   1) START TRANSACTION.
--   2) $today = local date in canteen_settings.timezone (computed in PHP).
--      Initialize the row safely:
--        INSERT INTO daily_order_usage (user_id, usage_date, remote_orders_count, daily_limit_snapshot)
--        VALUES (?, ?, 0, ?) ON DUPLICATE KEY UPDATE id = id;
--      Then LOCK it:  SELECT ... FROM daily_order_usage
--        WHERE user_id = ? AND usage_date = ? FOR UPDATE;      <-- lock #1
--   3) Read the CURRENT limit with a locking read so it is not stale:
--        SELECT default_daily_remote_order_limit, ... FROM canteen_settings
--        WHERE id = 1 FOR SHARE;                                <-- lock #2
--   4) If remote_orders_count >= limit: ROLLBACK and tell the student the
--      daily limit is reached and to visit the physical canteen counter.
--   5) Validate OTP/QR: SELECT ... FROM otp_challenges WHERE challenge_id = ?
--      AND user_id = <session user> FOR UPDATE;                 <-- lock #3
--      (verified, unused, unexpired, session hash matches).
--   6) Validate availability and stock: SELECT ... FROM menu_items
--      WHERE id IN (...) ORDER BY id FOR UPDATE;                <-- lock #4
--   7) Allocate the token: ensure the token_sequences row exists, then
--      SELECT ... FOR UPDATE; last_number + 1;                  <-- lock #5
--   8) INSERT orders (ordering_channel='remote_web', usage_date = $today),
--      order_items, order_status_history, inventory_movements (sale) and
--      deduct stock with a conditional UPDATE; mark the OTP challenge used
--      (used_at, order_id); INSERT order_policy_acceptances.
--   9) Only now: UPDATE daily_order_usage SET remote_orders_count =
--      remote_orders_count + 1, daily_limit_snapshot = <limit used>
--      WHERE id = ?;
--  10) COMMIT. On ANY failure: ROLLBACK (nothing is counted or deducted).
-- Always acquire locks in this order (usage -> settings -> otp -> menu_items
-- by ascending id -> token_sequences -> orders) to minimize deadlocks. Use
-- locking reads (FOR UPDATE / FOR SHARE) for these lookups, not plain
-- SELECTs, so REPEATABLE READ snapshots cannot show stale data.
-- Because the usage row is locked first, two simultaneous requests from the
-- same student are serialized and cannot exceed the limit. The limit is per
-- user account (user_id), never per browser session or device.
-- =====================================================================
CREATE TABLE daily_order_usage (
  id                    BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  user_id               INT UNSIGNED NOT NULL,
  usage_date            DATE NOT NULL,
  remote_orders_count   SMALLINT UNSIGNED NOT NULL DEFAULT 0,
  daily_limit_snapshot  SMALLINT UNSIGNED NOT NULL,
  last_remote_order_at  DATETIME NULL,
  created_at            DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at            DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_usage_user_date (user_id, usage_date),
  KEY idx_usage_date (usage_date),
  KEY idx_usage_date_count (usage_date, remote_orders_count),
  CONSTRAINT fk_usage_user FOREIGN KEY (user_id)
    REFERENCES users (id) ON DELETE RESTRICT ON UPDATE CASCADE,
  CONSTRAINT chk_usage_count CHECK (remote_orders_count >= 0),
  CONSTRAINT chk_usage_limit CHECK (daily_limit_snapshot >= 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- =====================================================================
-- 8. canteen_display_codes
-- The code shown on the canteen display is generated by PHP every 30s.
-- Only a keyed hash (e.g. HMAC-SHA256 with a server secret kept in PHP
-- config, NOT in the DB) is stored here (the QR variant stores the hash of
-- the signed token instead); the plaintext code exists only
-- in the display response. A public code can be photographed, so this
-- reduces misuse but does not absolutely prove physical presence.
-- =====================================================================
CREATE TABLE canteen_display_codes (
  id           BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  code_hash    CHAR(64) NOT NULL,
  valid_from   DATETIME NOT NULL,
  valid_until  DATETIME NOT NULL,
  created_at   DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_display_codes_window (valid_from, valid_until),
  KEY idx_display_codes_expiry (valid_until),
  CONSTRAINT chk_display_codes_window CHECK (valid_until > valid_from)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- =====================================================================
-- 9. orders  (ONE shared queue for online + counter orders)
-- Foreign keys use RESTRICT so orders are never cascaded away.
-- reassignment_id gets its foreign key via ALTER TABLE further below
-- (order_reassignments references orders, so it is created later).
-- =====================================================================
CREATE TABLE orders (
  id                       BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  token_number             INT UNSIGNED NOT NULL,
  token_date               DATE NOT NULL,
  user_id                  INT UNSIGNED NULL,          -- NULL for walk-in counter orders
  created_by_staff_id      INT UNSIGNED NULL,
  order_type               ENUM('online','counter') NOT NULL DEFAULT 'online',
  ordering_channel         ENUM('remote_web','counter','preorder') NOT NULL,   -- OTP order, counter, or off-site preorder
  verification_method      ENUM('otp','qr','staff_verification','not_applicable') NOT NULL DEFAULT 'not_applicable',
  verification_status      ENUM('not_required','pending','verified','failed','expired','locked') NOT NULL DEFAULT 'pending',
  verified_at              DATETIME NULL,
  verification_expires_at  DATETIME NULL,
  policy_version_id        INT UNSIGNED NULL,          -- missed-pickup policy version shown/applicable at order time (acceptance: order_policy_acceptances)
  usage_date               DATE NULL,                  -- remote orders: canteen-local date counted in daily_order_usage
  pickup_slot_id           INT UNSIGNED NULL,
  subtotal                 DECIMAL(10,2) NOT NULL DEFAULT 0.00,
  discount_amount          DECIMAL(10,2) NOT NULL DEFAULT 0.00,
  service_fee              DECIMAL(10,2) NOT NULL DEFAULT 0.00,
  total_amount             DECIMAL(10,2) NOT NULL DEFAULT 0.00,
  payment_method           ENUM('online_gateway','cash','upi','demo') NOT NULL,
  payment_status           ENUM('pending','paid','failed','refunded','demo_paid') NOT NULL DEFAULT 'pending',
  order_status             ENUM('pending','accepted','preparing','ready','collected','delayed','missed','cancelled') NOT NULL DEFAULT 'pending',
  pickup_deadline          DATETIME NULL,
  pickup_grace_minutes     SMALLINT UNSIGNED NULL,     -- snapshot of canteen_settings at order time
  missed_at                DATETIME NULL,
  food_release_status      ENUM('not_released','available_for_reassignment','reassigned','discarded') NOT NULL DEFAULT 'not_released',
  food_released_at         DATETIME NULL,
  released_by_staff_id     INT UNSIGNED NULL,
  reassignment_id          BIGINT UNSIGNED NULL,       -- latest order_reassignments row
  release_notes            VARCHAR(255) NULL,
  notes                    VARCHAR(255) NULL,
  requeued_at              DATETIME NULL,
  requeue_count            TINYINT UNSIGNED NOT NULL DEFAULT 0,
  accepted_at              DATETIME NULL,
  preparing_started_at     DATETIME NULL,
  ready_at                 DATETIME NULL,
  collected_at             DATETIME NULL,
  created_at               DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at               DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_orders_token_per_day (token_date, token_number),
  KEY idx_orders_user_created (user_id, created_at),
  KEY idx_orders_staff (created_by_staff_id),
  KEY idx_orders_status_created (order_status, created_at),
  KEY idx_orders_queue (token_date, order_status, created_at),
  KEY idx_orders_slot_status (pickup_slot_id, order_status),
  KEY idx_orders_payment_status (payment_status),
  KEY idx_orders_verification (verification_status, verification_expires_at),
  KEY idx_orders_pickup_deadline (order_status, pickup_deadline),
  KEY idx_orders_release (food_release_status, order_status),
  KEY idx_orders_user_usage (user_id, usage_date, ordering_channel),
  KEY idx_orders_policy_version (policy_version_id),
  KEY idx_orders_released_by (released_by_staff_id),
  KEY idx_orders_reassignment (reassignment_id),
  CONSTRAINT fk_orders_user FOREIGN KEY (user_id)
    REFERENCES users (id) ON DELETE RESTRICT ON UPDATE CASCADE,
  CONSTRAINT fk_orders_staff FOREIGN KEY (created_by_staff_id)
    REFERENCES users (id) ON DELETE RESTRICT ON UPDATE CASCADE,
  CONSTRAINT fk_orders_slot FOREIGN KEY (pickup_slot_id)
    REFERENCES pickup_slots (id) ON DELETE RESTRICT ON UPDATE CASCADE,
  CONSTRAINT fk_orders_policy_version FOREIGN KEY (policy_version_id)
    REFERENCES policy_versions (id) ON DELETE RESTRICT ON UPDATE CASCADE,
  CONSTRAINT fk_orders_released_by FOREIGN KEY (released_by_staff_id)
    REFERENCES users (id) ON DELETE RESTRICT ON UPDATE CASCADE,
  CONSTRAINT chk_orders_token CHECK (token_number > 0),
  CONSTRAINT chk_orders_amounts CHECK (subtotal >= 0 AND discount_amount >= 0 AND discount_amount <= subtotal),
  CONSTRAINT chk_orders_total CHECK (total_amount = subtotal - discount_amount + service_fee),
  -- order_type / channel / verification method must be a consistent combination
  CONSTRAINT chk_orders_channel CHECK (
       (order_type = 'counter' AND ordering_channel = 'counter'
          AND verification_method IN ('staff_verification','not_applicable'))
    OR (order_type = 'online' AND ordering_channel = 'remote_web'
          AND verification_method IN ('otp','qr'))
    OR (order_type = 'online' AND ordering_channel = 'preorder'
          AND verification_method = 'not_applicable')
  ),
  -- a remote order can only exist after OTP/QR verification succeeded
  CONSTRAINT chk_orders_remote_verified CHECK (
       ordering_channel <> 'remote_web'
    OR (verification_status = 'verified' AND verified_at IS NOT NULL AND usage_date IS NOT NULL)
  ),
  CONSTRAINT chk_orders_verified_at CHECK (verification_status <> 'verified' OR verified_at IS NOT NULL),
  -- food can only be released/reassigned/discarded for an order that is 'missed'
  CONSTRAINT chk_orders_release CHECK (food_release_status = 'not_released' OR order_status = 'missed'),
  CONSTRAINT chk_orders_missed_at CHECK (order_status <> 'missed' OR missed_at IS NOT NULL),
  CONSTRAINT chk_orders_collected_at CHECK (order_status <> 'collected' OR collected_at IS NOT NULL)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Admin/staff-initiated token calls are broadcast to the public TV board.
CREATE TABLE display_token_announcements (
  id                  BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  order_id            BIGINT UNSIGNED NOT NULL,
  token_date          DATE NOT NULL,
  token_number        INT UNSIGNED NOT NULL,
  announced_by_user_id INT UNSIGNED NULL,
  created_at          DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_display_calls_date_id (token_date, id),
  KEY idx_display_calls_order (order_id),
  CONSTRAINT fk_display_calls_order FOREIGN KEY (order_id)
    REFERENCES orders (id) ON DELETE RESTRICT ON UPDATE CASCADE,
  CONSTRAINT fk_display_calls_user FOREIGN KEY (announced_by_user_id)
    REFERENCES users (id) ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- =====================================================================
-- 10. order_items  (name + price snapshots survive menu changes)
-- =====================================================================
CREATE TABLE order_items (
  id                  BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  order_id            BIGINT UNSIGNED NOT NULL,
  menu_item_id        INT UNSIGNED NOT NULL,
  item_name_snapshot  VARCHAR(120) NOT NULL,
  unit_price          DECIMAL(10,2) NOT NULL,
  unit_cost_at_order  DECIMAL(10,2) NULL,
  quantity            SMALLINT UNSIGNED NOT NULL,
  discount_amount     DECIMAL(10,2) NOT NULL DEFAULT 0.00,
  line_total          DECIMAL(10,2) NOT NULL,
  created_at          DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at          DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_order_items_order_menu (order_id, menu_item_id),
  KEY idx_order_items_menu (menu_item_id),
  CONSTRAINT fk_order_items_order FOREIGN KEY (order_id)
    REFERENCES orders (id) ON DELETE RESTRICT ON UPDATE CASCADE,
  CONSTRAINT fk_order_items_menu FOREIGN KEY (menu_item_id)
    REFERENCES menu_items (id) ON DELETE RESTRICT ON UPDATE CASCADE,
  CONSTRAINT chk_order_items_price CHECK (unit_price >= 0),
  CONSTRAINT chk_order_items_unit_cost CHECK (unit_cost_at_order IS NULL OR unit_cost_at_order >= 0),
  CONSTRAINT chk_order_items_qty CHECK (quantity > 0),
  CONSTRAINT chk_order_items_discount CHECK (discount_amount >= 0 AND discount_amount <= unit_price * quantity),
  CONSTRAINT chk_order_items_total CHECK (line_total = unit_price * quantity - discount_amount)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- =====================================================================
-- 11. order_policy_acceptances  (append-only audit record)
-- The student is shown policy_versions.policy_text BEFORE placing a remote
-- order; PHP inserts the acceptance in the same transaction as the order
-- (order_id set once the order row exists). Never UPDATE or DELETE rows;
-- old policy versions and acceptances are preserved. order_id is nullable
-- for acceptances recorded outside an order. audit_metadata: minimal JSON
-- (e.g. user-agent); avoid unnecessary personal data.
-- =====================================================================
CREATE TABLE order_policy_acceptances (
  id                       BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  user_id                  INT UNSIGNED NOT NULL,
  order_id                 BIGINT UNSIGNED NULL,
  policy_version_id        INT UNSIGNED NOT NULL,
  accepted_policy_version  VARCHAR(20) NOT NULL,   -- snapshot of version_number
  accepted_at              DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  acceptance_source        ENUM('web_form','mobile_web','staff_assisted') NOT NULL DEFAULT 'web_form',
  audit_metadata           JSON NULL,
  PRIMARY KEY (id),
  UNIQUE KEY uq_opa_order_policy (order_id, policy_version_id),
  KEY idx_opa_user_policy (user_id, policy_version_id),
  KEY idx_opa_policy (policy_version_id),
  CONSTRAINT fk_opa_user FOREIGN KEY (user_id)
    REFERENCES users (id) ON DELETE RESTRICT ON UPDATE CASCADE,
  CONSTRAINT fk_opa_order FOREIGN KEY (order_id)
    REFERENCES orders (id) ON DELETE RESTRICT ON UPDATE CASCADE,
  CONSTRAINT fk_opa_policy FOREIGN KEY (policy_version_id)
    REFERENCES policy_versions (id) ON DELETE RESTRICT ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- =====================================================================
-- 12. payments  (FOOD ORDER payments only)
-- * Many attempts per order are allowed (retries).
-- * transaction_reference is UNIQUE (multiple NULLs allowed).
-- * successful_order_id (generated) + UNIQUE => at most ONE successful
--   payment per order.
-- Payments are kept even if an order is missed; refunds follow policy.
-- =====================================================================
CREATE TABLE payments (
  id                     BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  order_id               BIGINT UNSIGNED NOT NULL,
  payment_method         ENUM('online_gateway','cash','upi','demo') NOT NULL,
  amount                 DECIMAL(10,2) NOT NULL,
  transaction_reference  VARCHAR(100) NULL,
  payment_status         ENUM('pending','paid','failed','refunded','demo_paid') NOT NULL DEFAULT 'pending',
  paid_at                DATETIME NULL,
  created_at             DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at             DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  successful_order_id    BIGINT UNSIGNED GENERATED ALWAYS AS (
                           CASE WHEN payment_status IN ('paid','demo_paid') THEN order_id ELSE NULL END
                         ) STORED,
  PRIMARY KEY (id),
  UNIQUE KEY uq_payments_transaction_ref (transaction_reference),
  UNIQUE KEY uq_payments_one_success_per_order (successful_order_id),
  KEY idx_payments_order_status (order_id, payment_status),
  KEY idx_payments_status_created (payment_status, created_at),
  CONSTRAINT fk_payments_order FOREIGN KEY (order_id)
    REFERENCES orders (id) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT chk_payments_amount CHECK (amount >= 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- =====================================================================
-- 13. otp_challenges  (per-student verification attempt, 30s validity)
-- Remote orders require this check IN ADDITION to the daily limit.
-- PHP flow:
--   start : student (authenticated) asks to verify. PHP inserts a row:
--           challenge_id = random public id, challenge_hash = keyed hash
--           (HMAC-SHA256, secret in PHP config) of the code/QR token
--           expected for this challenge (taken from the active
--           canteen_display_codes window), ordering_session_hash =
--           SHA-256 of the PHP session id (never the raw id),
--           expires_at = NOW() + otp_validity_seconds (30).
--   check : in a transaction, SELECT ... WHERE challenge_id = ? AND
--           user_id = <session user> AND ordering_session_hash = ?
--           FOR UPDATE. Reject if used_at IS NOT NULL, expired, locked,
--           or attempts >= max_attempts. Increment attempts, compare with
--           hash_equals(). On success set verification_status='verified',
--           verified_at. On max attempts set 'locked' and locked_until.
--   use   : when the order is created, set used_at and order_id in the SAME
--           transaction (single use; a consumed challenge is rejected).
-- Only hashes are stored - never plaintext OTPs. Rows are kept for audit
-- (clean up only old expired rows if you must). Rate limiting: count
-- recent rows per user_id / request_ip_hash against
-- canteen_settings.otp_requests_per_hour.
-- A displayed OTP/QR can be shared or photographed; short expiry and
-- one-time use reduce misuse but do not guarantee physical presence.
-- =====================================================================
CREATE TABLE otp_challenges (
  id                      BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  challenge_id            VARCHAR(64) NOT NULL,
  challenge_hash          VARCHAR(255) NOT NULL,
  user_id                 INT UNSIGNED NOT NULL,
  ordering_session_hash   CHAR(64) NOT NULL,
  order_id                BIGINT UNSIGNED NULL,
  purpose                 ENUM('remote_order_presence','pickup_verification') NOT NULL DEFAULT 'remote_order_presence',
  challenge_method        ENUM('otp','qr') NOT NULL DEFAULT 'otp',
  verification_status     ENUM('pending','verified','failed','expired','locked') NOT NULL DEFAULT 'pending',
  expires_at              DATETIME NOT NULL,
  used_at                 DATETIME NULL,
  verified_at             DATETIME NULL,
  attempts                TINYINT UNSIGNED NOT NULL DEFAULT 0,
  max_attempts            TINYINT UNSIGNED NOT NULL DEFAULT 3,
  last_attempt_at         DATETIME NULL,
  locked_until            DATETIME NULL,
  request_ip_hash         CHAR(64) NULL,
  created_at              DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_otp_challenge_id (challenge_id),
  UNIQUE KEY uq_otp_order_purpose (order_id, purpose),
  KEY idx_otp_user_created (user_id, created_at),
  KEY idx_otp_user_expires (user_id, expires_at),
  KEY idx_otp_session (ordering_session_hash),
  KEY idx_otp_expires_cleanup (expires_at),
  KEY idx_otp_status (verification_status, expires_at),
  KEY idx_otp_ip_created (request_ip_hash, created_at),
  CONSTRAINT fk_otp_user FOREIGN KEY (user_id)
    REFERENCES users (id) ON DELETE RESTRICT ON UPDATE CASCADE,
  CONSTRAINT fk_otp_order FOREIGN KEY (order_id)
    REFERENCES orders (id) ON DELETE RESTRICT ON UPDATE CASCADE,
  CONSTRAINT chk_otp_attempts CHECK (max_attempts BETWEEN 1 AND 10 AND attempts <= max_attempts),
  CONSTRAINT chk_otp_used CHECK (used_at IS NULL OR verification_status = 'verified')
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- =====================================================================
-- 14. inventory_movements  (append-only audit trail)
-- =====================================================================
CREATE TABLE inventory_movements (
  id                  BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  menu_item_id        INT UNSIGNED NOT NULL,
  order_id            BIGINT UNSIGNED NULL,
  changed_by_user_id  INT UNSIGNED NULL,
  movement_type       ENUM('sale','restock','manual_adjustment','cancellation_reversal','waste') NOT NULL,
  quantity_change     INT NOT NULL,
  quantity_after      INT NOT NULL,
  reason              VARCHAR(255) NULL,
  created_at          DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_inv_item_created (menu_item_id, created_at),
  KEY idx_inv_order (order_id),
  KEY idx_inv_user (changed_by_user_id),
  KEY idx_inv_type_created (movement_type, created_at),
  CONSTRAINT fk_inv_menu FOREIGN KEY (menu_item_id)
    REFERENCES menu_items (id) ON DELETE RESTRICT ON UPDATE CASCADE,
  CONSTRAINT fk_inv_order FOREIGN KEY (order_id)
    REFERENCES orders (id) ON DELETE RESTRICT ON UPDATE CASCADE,
  CONSTRAINT fk_inv_user FOREIGN KEY (changed_by_user_id)
    REFERENCES users (id) ON DELETE SET NULL ON UPDATE CASCADE,
  CONSTRAINT chk_inv_after CHECK (quantity_after >= 0),
  CONSTRAINT chk_inv_sign CHECK (
       (movement_type IN ('sale','waste') AND quantity_change < 0)
    OR (movement_type IN ('restock','cancellation_reversal') AND quantity_change > 0)
    OR (movement_type = 'manual_adjustment' AND quantity_change <> 0)
  )
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- =====================================================================
-- 15. offers
-- Targets one menu item OR a whole category (at least one is required).
-- offer_type 'slow_selling' marks clearance discounts for slow movers;
-- min_stock_required lets the offer apply only while stock is high.
-- PHP: active offer = is_active = 1 AND NOW() BETWEEN start_at AND end_at.
-- =====================================================================
CREATE TABLE offers (
  id                      INT UNSIGNED NOT NULL AUTO_INCREMENT,
  menu_item_id            INT UNSIGNED NULL,
  category                VARCHAR(50) NULL,
  title                   VARCHAR(120) NOT NULL,
  description             VARCHAR(255) NULL,
  offer_type              ENUM('general','slow_selling','time_limited') NOT NULL DEFAULT 'general',
  discount_type           ENUM('percentage','fixed_amount') NOT NULL DEFAULT 'percentage',
  discount_value          DECIMAL(10,2) NOT NULL,
  min_quantity            SMALLINT UNSIGNED NOT NULL DEFAULT 1,
  max_quantity_per_order  SMALLINT UNSIGNED NULL,
  min_stock_required      INT UNSIGNED NULL,
  start_at                DATETIME NOT NULL,
  end_at                  DATETIME NOT NULL,
  is_active               TINYINT(1) NOT NULL DEFAULT 1,
  created_by_user_id      INT UNSIGNED NULL,
  created_at              DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at              DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_offers_item_window (menu_item_id, is_active, start_at, end_at),
  KEY idx_offers_category_window (category, is_active, start_at, end_at),
  KEY idx_offers_window (is_active, start_at, end_at),
  KEY idx_offers_type (offer_type, is_active),
  KEY idx_offers_creator (created_by_user_id),
  CONSTRAINT fk_offers_menu FOREIGN KEY (menu_item_id)
    REFERENCES menu_items (id) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT fk_offers_creator FOREIGN KEY (created_by_user_id)
    REFERENCES users (id) ON DELETE SET NULL ON UPDATE CASCADE,
  CONSTRAINT chk_offers_target CHECK (menu_item_id IS NOT NULL OR category IS NOT NULL),
  CONSTRAINT chk_offers_value CHECK (
       discount_value >= 0
   AND (discount_type <> 'percentage' OR discount_value <= 100)
  ),
  CONSTRAINT chk_offers_window CHECK (end_at > start_at),
  CONSTRAINT chk_offers_qty CHECK (min_quantity > 0 AND (max_quantity_per_order IS NULL OR max_quantity_per_order >= min_quantity)),
  CONSTRAINT chk_offers_active CHECK (is_active IN (0,1))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- =====================================================================
-- 16. order_status_history  (append-only; every transition is logged)
-- =====================================================================
CREATE TABLE order_status_history (
  id                  BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  order_id            BIGINT UNSIGNED NOT NULL,
  changed_by_user_id  INT UNSIGNED NULL,
  previous_status     ENUM('pending','accepted','preparing','ready','collected','delayed','missed','cancelled') NULL,
  new_status          ENUM('pending','accepted','preparing','ready','collected','delayed','missed','cancelled') NOT NULL,
  reason              VARCHAR(255) NULL,
  created_at          DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_osh_order_created (order_id, created_at),
  KEY idx_osh_user (changed_by_user_id),
  KEY idx_osh_status_created (new_status, created_at),
  CONSTRAINT fk_osh_order FOREIGN KEY (order_id)
    REFERENCES orders (id) ON DELETE RESTRICT ON UPDATE CASCADE,
  CONSTRAINT fk_osh_user FOREIGN KEY (changed_by_user_id)
    REFERENCES users (id) ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- =====================================================================
-- 17. order_reassignments  (audit trail for missed-food release)
-- One row per release / reassignment / discard action. The ORIGINAL order,
-- its owner, its payment and its history are never changed or deleted.
-- new_order_id points to the OTHER customer's own order that receives the
-- food; PHP must not create a duplicate paid order for the same food.
-- STOCK/INVENTORY: the food was already deducted when the original order was
-- created, so release/reassign does NOT change stock again. If staff discard
-- the food, PHP inserts a 'waste' inventory_movements row in the same
-- transaction and stores its id in inventory_movement_id.
-- =====================================================================
CREATE TABLE order_reassignments (
  id                      BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  original_order_id       BIGINT UNSIGNED NOT NULL,
  original_order_item_id  BIGINT UNSIGNED NULL,
  new_order_id            BIGINT UNSIGNED NULL,
  menu_item_id            INT UNSIGNED NOT NULL,
  quantity                SMALLINT UNSIGNED NOT NULL,
  action_type             ENUM('released','reassigned','discarded') NOT NULL,
  authorized_by_staff_id  INT UNSIGNED NOT NULL,
  reason                  VARCHAR(255) NULL,
  audit_notes             VARCHAR(255) NULL,
  inventory_movement_id   BIGINT UNSIGNED NULL,
  action_at               DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  created_at              DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_reassign_original (original_order_id),
  KEY idx_reassign_original_item (original_order_item_id),
  KEY idx_reassign_new (new_order_id),
  KEY idx_reassign_menu (menu_item_id),
  KEY idx_reassign_staff (authorized_by_staff_id),
  KEY idx_reassign_action_at (action_at),
  KEY idx_reassign_inventory (inventory_movement_id),
  CONSTRAINT fk_reassign_original FOREIGN KEY (original_order_id)
    REFERENCES orders (id) ON DELETE RESTRICT ON UPDATE CASCADE,
  CONSTRAINT fk_reassign_original_item FOREIGN KEY (original_order_item_id)
    REFERENCES order_items (id) ON DELETE RESTRICT ON UPDATE CASCADE,
  CONSTRAINT fk_reassign_new FOREIGN KEY (new_order_id)
    REFERENCES orders (id) ON DELETE RESTRICT ON UPDATE CASCADE,
  CONSTRAINT fk_reassign_menu FOREIGN KEY (menu_item_id)
    REFERENCES menu_items (id) ON DELETE RESTRICT ON UPDATE CASCADE,
  CONSTRAINT fk_reassign_staff FOREIGN KEY (authorized_by_staff_id)
    REFERENCES users (id) ON DELETE RESTRICT ON UPDATE CASCADE,
  CONSTRAINT fk_reassign_inventory FOREIGN KEY (inventory_movement_id)
    REFERENCES inventory_movements (id) ON DELETE RESTRICT ON UPDATE CASCADE,
  CONSTRAINT chk_reassign_qty CHECK (quantity > 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Now that order_reassignments exists, link orders.reassignment_id to it.
ALTER TABLE orders
  ADD CONSTRAINT fk_orders_reassignment FOREIGN KEY (reassignment_id)
    REFERENCES order_reassignments (id) ON DELETE RESTRICT ON UPDATE CASCADE;

-- =====================================================================
-- 18. recommendation_events  (no sensitive data stored)
-- =====================================================================
CREATE TABLE recommendation_events (
  id                     BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  user_id                INT UNSIGNED NULL,
  menu_item_id           INT UNSIGNED NOT NULL,
  event_type             ENUM('shown','clicked','added_to_cart','ordered') NOT NULL DEFAULT 'shown',
  recommendation_reason  VARCHAR(255) NOT NULL,
  created_at             DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_reco_user_created (user_id, created_at),
  KEY idx_reco_item_created (menu_item_id, created_at),
  KEY idx_reco_event_created (event_type, created_at),
  CONSTRAINT fk_reco_user FOREIGN KEY (user_id)
    REFERENCES users (id) ON DELETE SET NULL ON UPDATE CASCADE,
  CONSTRAINT fk_reco_menu FOREIGN KEY (menu_item_id)
    REFERENCES menu_items (id) ON DELETE RESTRICT ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- =====================================================================
-- Queue display view (no personal data - safe for a public token board).
-- PHP examples:
--   preparing : WHERE token_date = CURDATE() AND order_status = 'preparing'
--   ready     : WHERE token_date = CURDATE() AND order_status = 'ready'
--   waiting   : WHERE token_date = CURDATE() AND order_status IN ('pending','accepted','delayed')
--   ORDER BY queue_at, order_id
-- Online orders should also require payment_status IN ('paid','demo_paid')
-- (or an accepted pay-at-counter flow) before being shown as confirmed.
-- =====================================================================
CREATE OR REPLACE VIEW v_queue_board AS
SELECT
  o.id                                   AS order_id,
  o.token_date                           AS token_date,
  o.token_number                         AS token_number,
  o.order_type                           AS order_type,
  o.ordering_channel                     AS ordering_channel,
  o.order_status                         AS order_status,
  o.payment_status                       AS payment_status,
  o.pickup_slot_id                       AS pickup_slot_id,
  o.pickup_deadline                      AS pickup_deadline,
  o.requeue_count                        AS requeue_count,
  COALESCE(o.requeued_at, o.created_at)  AS queue_at
FROM orders o
WHERE o.order_status IN ('pending','accepted','preparing','ready','delayed');

-- =====================================================================
-- SAMPLE DATA
-- =====================================================================

-- Placeholder users. password_hash values are NOT real hashes, so nobody
-- can log in. They are inactive (is_active = 0) until you replace each
-- hash with the output of PHP password_hash() and set is_active = 1.
-- The synthetic call-test orders below are anonymous; no usage rows or
-- policy acceptances are seeded.
INSERT INTO users (name, email, password_hash, role, is_active) VALUES
  ('Demo Admin',   'admin@queueless.local',   'PLACEHOLDER_REPLACE_WITH_PHP_password_hash_OUTPUT', 'admin',   0),
  ('Demo Staff',   'staff@queueless.local',   'PLACEHOLDER_REPLACE_WITH_PHP_password_hash_OUTPUT', 'staff',   0),
  ('Demo Student', 'student@queueless.local', 'PLACEHOLDER_REPLACE_WITH_PHP_password_hash_OUTPUT', 'student', 0);

-- Current missed-pickup policy (versioned). Text is demo wording for the
-- prototype; have it reviewed against local consumer law before real use.
INSERT INTO policy_versions (policy_key, policy_name, version_number, policy_text, effective_date, is_active) VALUES
('missed_pickup_policy',
 'Missed Pickup Policy',
 '1.0',
 'MISSED PICKUP POLICY (Version 1.0 - demo text for the prototype)

1. Pickup window. You should collect your order within the pickup window and before the pickup deadline displayed with your token.

2. Missed pickup. If the pickup deadline (plus any configured grace period) passes and the order has not been collected, authorized canteen staff may mark the order as missed and release the eligible prepared food to another customer to reduce food waste. An order is never marked as collected automatically.

3. Records are preserved. Your original order, its payment record and its status history are kept for auditing. Releasing food to another customer is recorded separately and does not change your order record.

4. Refunds and exceptions. Refunds, exceptions and complaints are handled according to this disclosed policy, the canteen configured rules and applicable law, including any mandatory consumer rights. Please contact canteen staff promptly if you have a problem with an order.

5. Acceptance. You are shown this policy before placing an order. Your acceptance of this version, with the date and time, is stored with the order. If the policy changes, you will be shown the new version.',
 CURDATE(), 1);

-- Default canteen settings (single row). Daily remote-order limit = 2
-- (admin can change it later; PHP reads it on every request).
INSERT INTO canteen_settings
  (id, canteen_name, opening_time, closing_time, is_open, preorders_enabled, closure_message, timezone,
   low_crowd_threshold, medium_crowd_threshold, default_low_stock_threshold,
   default_preparation_time_minutes, preparation_buffer_minutes, parallel_preparation_capacity,
   pickup_window_minutes, pickup_grace_period_minutes,
   otp_validity_seconds, otp_max_attempts, otp_requests_per_hour,
   onsite_verification_valid_minutes, max_active_orders_per_student,
   default_daily_remote_order_limit, cancelled_orders_consume_allowance,
   required_policy_key, updated_by_user_id)
SELECT 1, 'College Canteen', '08:00:00', '17:00:00', 1, 1, NULL, 'Asia/Kolkata',
       10, 25, 10,
       10, 2, 3,
       15, 10,
       30, 3, 10,
       30, 3,
       2, 1,
       'missed_pickup_policy', u.id
FROM users u WHERE u.email = 'admin@queueless.local';

-- Menu items (prices in INR)
INSERT INTO menu_items
  (name, description, category, image_path, price, stock_quantity, low_stock_threshold, preparation_time_minutes, is_available, is_vegetarian)
VALUES
  ('Idli',        'Steamed idli (2 pcs) with sambar and chutney',         'Breakfast', 'assets/images/menu/idli.jpg',       30.00, 100, 15,  5, 1, 1),
  ('Dosa',        'Crispy plain dosa with sambar and chutney',            'Breakfast', 'assets/images/menu/dosa.jpg',       45.00,  80, 12, 10, 1, 1),
  ('Poori',       'Poori (2 pcs) with potato masala',                     'Breakfast', 'assets/images/menu/poori.jpg',      50.00,  60, 10, 12, 1, 1),
  ('Vada',        'Crispy medu vada (2 pcs) with sambar and chutney',      'Breakfast', 'assets/images/menu/vada.jpg',       35.00,  80, 12,  8, 1, 1),
  ('Veg Meals',   'Rice, sambar, rasam, two kootu/poriyal, curd, papad',  'Meals',     'assets/images/menu/veg-meals.jpg',  80.00,  70, 10, 10, 1, 1),
  ('Fried Rice',  'Vegetable fried rice with gravy',                      'Meals',     'assets/images/menu/fried-rice.jpg', 70.00,  50,  8, 12, 1, 1),
  ('Chicken Biryani', 'Fragrant chicken biryani with raita',              'Meals',     'assets/images/menu/chicken-biryani.jpg', 140.00, 50, 8, 18, 1, 0),
  ('Chicken Noodles', 'Wok-tossed chicken noodles with vegetables',        'Meals',     'assets/images/menu/chicken-noodles.jpg', 120.00, 50, 8, 15, 1, 0),
  ('Chicken Rice', 'Spiced chicken rice with onion raita',                'Meals',     'assets/images/menu/chicken-rice.jpg', 110.00, 50, 8, 15, 1, 0),
  ('Sandwich',    'Grilled vegetable sandwich',                           'Snacks',    'assets/images/menu/sandwich.jpg',   40.00,  60, 10,  8, 1, 1),
  ('Samosa',      'Crispy samosa with mint chutney',                      'Snacks',    'assets/images/menu/samosa.jpg',     15.00, 150, 20,  3, 1, 1),
  ('Tea',         'Hot masala tea',                                       'Beverages', 'assets/images/menu/tea.jpg',        10.00, 200, 30,  3, 1, 1),
  ('Coffee',      'Hot filter coffee',                                    'Beverages', 'assets/images/menu/coffee.jpg',     15.00, 200, 30,  3, 1, 1),
  ('Fresh Juice', 'Seasonal fresh fruit juice',                           'Beverages', 'assets/images/menu/juice.jpg',      40.00,  60, 10,  6, 1, 1);

-- Two sample pickup slots are published at a time.
INSERT INTO pickup_slots (slot_name, slot_date, start_time, end_time, max_capacity, is_active) VALUES
  ('Lunch 1',        CURDATE() + INTERVAL 1 DAY, '12:00:00', '12:15:00', 30, 1),
  ('Lunch 2',        CURDATE() + INTERVAL 1 DAY, '12:15:00', '12:30:00', 30, 1);

-- Token sequence row for the sample date (PHP creates rows for later dates)
INSERT INTO token_sequences (token_date, last_number) VALUES (CURDATE(), 11);

-- Zero-value ready tokens for manually testing the admin call/display flow.
-- These are clearly marked, use no stock and are excluded from sales reports.
INSERT INTO orders
  (token_number, token_date, order_type, ordering_channel, verification_method, verification_status,
   subtotal, discount_amount, service_fee, total_amount, payment_method, payment_status,
   order_status, pickup_grace_minutes, notes, accepted_at, ready_at)
VALUES
  (2, CURDATE(), 'counter', 'counter', 'staff_verification', 'not_required', 0, 0, 0, 0, 'cash', 'pending', 'ready', 10, 'TEST TOKEN CALL 1', NOW(), NOW()),
  (3, CURDATE(), 'counter', 'counter', 'staff_verification', 'not_required', 0, 0, 0, 0, 'cash', 'pending', 'ready', 10, 'TEST TOKEN CALL 2', NOW(), NOW()),
  (4, CURDATE(), 'counter', 'counter', 'staff_verification', 'not_required', 0, 0, 0, 0, 'cash', 'pending', 'ready', 10, 'TEST TOKEN CALL 3', NOW(), NOW()),
  (5, CURDATE(), 'counter', 'counter', 'staff_verification', 'not_required', 0, 0, 0, 0, 'cash', 'pending', 'ready', 10, 'TEST TOKEN CALL 4', NOW(), NOW()),
  (6, CURDATE(), 'counter', 'counter', 'staff_verification', 'not_required', 0, 0, 0, 0, 'cash', 'pending', 'ready', 10, 'TEST TOKEN CALL 5', NOW(), NOW()),
  (7, CURDATE(), 'counter', 'counter', 'staff_verification', 'not_required', 0, 0, 0, 0, 'cash', 'pending', 'ready', 10, 'TEST TOKEN CALL 6', NOW(), NOW()),
  (8, CURDATE(), 'counter', 'counter', 'staff_verification', 'not_required', 0, 0, 0, 0, 'cash', 'pending', 'ready', 10, 'TEST TOKEN CALL 7', NOW(), NOW()),
  (9, CURDATE(), 'counter', 'counter', 'staff_verification', 'not_required', 0, 0, 0, 0, 'cash', 'pending', 'ready', 10, 'TEST TOKEN CALL 8', NOW(), NOW()),
  (10, CURDATE(), 'counter', 'counter', 'staff_verification', 'not_required', 0, 0, 0, 0, 'cash', 'pending', 'ready', 10, 'TEST TOKEN CALL 9', NOW(), NOW()),
  (11, CURDATE(), 'counter', 'counter', 'staff_verification', 'not_required', 0, 0, 0, 0, 'cash', 'pending', 'ready', 10, 'TEST TOKEN CALL 10', NOW(), NOW());

INSERT INTO order_items
  (order_id, menu_item_id, item_name_snapshot, unit_price, unit_cost_at_order, quantity, discount_amount, line_total)
SELECT o.id, m.id, o.notes, 0.00, NULL, 1, 0.00, 0.00
FROM orders o
JOIN menu_items m ON m.name = 'Idli'
WHERE o.token_date = CURDATE() AND o.notes LIKE 'TEST TOKEN CALL%';

-- Offers with valid time windows (relative to import time)
INSERT INTO offers
  (menu_item_id, category, title, description, offer_type, discount_type, discount_value,
   min_quantity, max_quantity_per_order, min_stock_required, start_at, end_at, is_active, created_by_user_id)
SELECT m.id, NULL, 'Samosa Snack Deal', '10% off samosas this month', 'general', 'percentage', 10.00,
       1, 10, NULL, NOW(), NOW() + INTERVAL 30 DAY, 1, u.id
FROM menu_items m JOIN users u ON u.email = 'admin@queueless.local'
WHERE m.name = 'Samosa';

INSERT INTO offers
  (menu_item_id, category, title, description, offer_type, discount_type, discount_value,
   min_quantity, max_quantity_per_order, min_stock_required, start_at, end_at, is_active, created_by_user_id)
SELECT m.id, NULL, 'Coffee Break Offer', '15% off filter coffee for a week', 'time_limited', 'percentage', 15.00,
       1, 5, NULL, NOW(), NOW() + INTERVAL 7 DAY, 1, u.id
FROM menu_items m JOIN users u ON u.email = 'admin@queueless.local'
WHERE m.name = 'Coffee';

-- Slow-selling clearance: applies only while stock is still high
INSERT INTO offers
  (menu_item_id, category, title, description, offer_type, discount_type, discount_value,
   min_quantity, max_quantity_per_order, min_stock_required, start_at, end_at, is_active, created_by_user_id)
SELECT m.id, NULL, 'Sandwich Clearance', '25% off sandwiches while stock lasts (slow-selling item)', 'slow_selling', 'percentage', 25.00,
       1, 4, 30, NOW(), NOW() + INTERVAL 14 DAY, 1, u.id
FROM menu_items m JOIN users u ON u.email = 'admin@queueless.local'
WHERE m.name = 'Sandwich';

INSERT INTO offers
  (menu_item_id, category, title, description, offer_type, discount_type, discount_value,
   min_quantity, max_quantity_per_order, min_stock_required, start_at, end_at, is_active, created_by_user_id)
SELECT m.id, NULL, 'Fresh Juice Special', '20% off fresh juice for two weeks', 'slow_selling', 'percentage', 20.00,
       1, 3, 20, NOW(), NOW() + INTERVAL 14 DAY, 1, u.id
FROM menu_items m JOIN users u ON u.email = 'admin@queueless.local'
WHERE m.name = 'Fresh Juice';

-- Category-level offer: Rs 5 off per beverage in the evening-slump window
INSERT INTO offers
  (menu_item_id, category, title, description, offer_type, discount_type, discount_value,
   min_quantity, max_quantity_per_order, min_stock_required, start_at, end_at, is_active, created_by_user_id)
SELECT NULL, 'Beverages', 'Beverage Combo Saver', 'Rs 5 off each beverage when you buy 2 or more', 'general', 'fixed_amount', 5.00,
       2, 6, NULL, NOW(), NOW() + INTERVAL 21 DAY, 1, u.id
FROM users u
WHERE u.email = 'admin@queueless.local';

-- Opening stock is recorded in the audit trail as a restock movement.
INSERT INTO inventory_movements
  (menu_item_id, order_id, changed_by_user_id, movement_type, quantity_change, quantity_after, reason)
SELECT m.id, NULL, u.id, 'restock', m.stock_quantity, m.stock_quantity, 'Opening stock (seed data)'
FROM menu_items m JOIN users u ON u.email = 'admin@queueless.local'
WHERE m.stock_quantity > 0;

-- End of file

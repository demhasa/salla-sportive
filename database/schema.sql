-- =====================================================================
--  Salla Sportive - database schema
--  Author: Elvion Hakaj
--
--  MySQL 8+ or MariaDB 10.4+. Run `php bin/setup.php`, which imports this
--  file and creates the first administrator, or import it by hand (for
--  example in phpMyAdmin). It does not contain any user account.
--
--  Six business tables: users, trainers, membership_plans, memberships,
--  payments, attendance. Two technical tables: login_attempts (throttling)
--  and sessions (sign-in sessions, because serverless has no disk).
-- =====================================================================

SET NAMES utf8mb4;

CREATE TABLE IF NOT EXISTS users (
  id          INT UNSIGNED NOT NULL AUTO_INCREMENT,
  name        VARCHAR(120) NOT NULL,
  email       VARCHAR(190) NULL COMMENT 'Always set for clients; may be NULL for an admin who signs in by username',
  username    VARCHAR(60)  NULL COMMENT 'Optional sign-in name for staff; never contains @',
  phone       VARCHAR(30)  NOT NULL DEFAULT '',
  password    VARCHAR(255) NULL COMMENT 'password_hash() value; NULL = member without portal access',
  role        ENUM('admin','client') NOT NULL DEFAULT 'client',
  created_at  DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_users_email (email),
  UNIQUE KEY uq_users_username (username),
  KEY ix_users_role_name (role, name)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS trainers (
  id              INT UNSIGNED NOT NULL AUTO_INCREMENT,
  name            VARCHAR(120) NOT NULL,
  email           VARCHAR(190) NULL,
  phone           VARCHAR(30)  NOT NULL DEFAULT '',
  specialization  VARCHAR(120) NOT NULL DEFAULT '',
  description     VARCHAR(1000) NOT NULL DEFAULT '',
  created_at      DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_trainers_email (email),
  KEY ix_trainers_name (name)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS membership_plans (
  id               INT UNSIGNED NOT NULL AUTO_INCREMENT,
  name             VARCHAR(80)  NOT NULL,
  duration_months  TINYINT UNSIGNED NOT NULL,
  price            DECIMAL(10,2) NOT NULL,
  description      VARCHAR(255) NOT NULL DEFAULT '',
  PRIMARY KEY (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- One row per client: the current membership. Payments extend it, and the
-- payments table keeps the history of every period that was paid for.
CREATE TABLE IF NOT EXISTS memberships (
  id          INT UNSIGNED NOT NULL AUTO_INCREMENT,
  user_id     INT UNSIGNED NOT NULL,
  plan_id     INT UNSIGNED NULL,
  trainer_id  INT UNSIGNED NULL,
  start_date  DATE NULL,
  end_date    DATE NULL COMMENT 'Last day on which entry is allowed (inclusive)',
  status      ENUM('pending','active','expired') NOT NULL DEFAULT 'pending' COMMENT 'pending = no payment yet. Entry checks always use end_date, never this column alone',
  created_at  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_memberships_user (user_id),
  KEY ix_memberships_plan (plan_id),
  KEY ix_memberships_trainer (trainer_id),
  KEY ix_memberships_status_end (status, end_date),
  KEY ix_memberships_end (end_date),
  CONSTRAINT fk_memberships_user    FOREIGN KEY (user_id)    REFERENCES users (id)            ON DELETE CASCADE,
  CONSTRAINT fk_memberships_plan    FOREIGN KEY (plan_id)    REFERENCES membership_plans (id) ON DELETE RESTRICT,
  CONSTRAINT fk_memberships_trainer FOREIGN KEY (trainer_id) REFERENCES trainers (id)         ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- user_id becomes NULL when a member is deleted, so revenue stays correct
-- without keeping the person's data.
CREATE TABLE IF NOT EXISTS payments (
  id              INT UNSIGNED NOT NULL AUTO_INCREMENT,
  user_id         INT UNSIGNED NULL,
  membership_id   INT UNSIGNED NULL,
  plan_id         INT UNSIGNED NOT NULL,
  amount          DECIMAL(10,2) NOT NULL,
  payment_method  ENUM('cash','bank_transfer','card') NOT NULL,
  payment_date    DATE NOT NULL,
  period_start    DATE NULL COMMENT 'Period this payment added to the membership',
  period_end      DATE NULL,
  previous_start  DATE NULL COMMENT 'Membership dates before the payment, used when a payment is cancelled',
  previous_end    DATE NULL,
  request_id      CHAR(36) NULL COMMENT 'Idempotency key: the same form can never be charged twice',
  created_at      DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_payments_request (request_id),
  KEY ix_payments_user_date (user_id, payment_date),
  KEY ix_payments_date (payment_date),
  KEY ix_payments_membership (membership_id),
  KEY ix_payments_plan (plan_id),
  CONSTRAINT fk_payments_user       FOREIGN KEY (user_id)       REFERENCES users (id)            ON DELETE SET NULL,
  CONSTRAINT fk_payments_membership FOREIGN KEY (membership_id) REFERENCES memberships (id)      ON DELETE SET NULL,
  CONSTRAINT fk_payments_plan       FOREIGN KEY (plan_id)       REFERENCES membership_plans (id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS attendance (
  id             INT UNSIGNED NOT NULL AUTO_INCREMENT,
  user_id        INT UNSIGNED NOT NULL,
  membership_id  INT UNSIGNED NULL,
  entry_time     DATETIME NOT NULL,
  exit_time      DATETIME NULL,
  created_at     DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY ix_attendance_user_entry (user_id, entry_time),
  KEY ix_attendance_entry (entry_time),
  KEY ix_attendance_membership (membership_id),
  CONSTRAINT fk_attendance_user       FOREIGN KEY (user_id)       REFERENCES users (id)       ON DELETE CASCADE,
  CONSTRAINT fk_attendance_membership FOREIGN KEY (membership_id) REFERENCES memberships (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS login_attempts (
  id            BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  bucket        CHAR(64) NOT NULL COMMENT 'Keyed hash of action + IP/identifier; no raw IP is stored',
  attempted_at  INT UNSIGNED NOT NULL COMMENT 'Unix time',
  PRIMARY KEY (id),
  KEY ix_attempts_bucket (bucket, attempted_at),
  KEY ix_attempts_time (attempted_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS sessions (
  id             CHAR(64) NOT NULL COMMENT 'Keyed hash of the session id',
  data           TEXT NOT NULL,
  last_activity  INT UNSIGNED NOT NULL COMMENT 'Unix time',
  PRIMARY KEY (id),
  KEY ix_sessions_activity (last_activity)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Default plans. Prices are starting values: change them in the admin panel
-- (Planet) at any time. Past payments keep the amount that was really paid.
INSERT INTO membership_plans (id, name, duration_months, price, description) VALUES
  (1, 'Mujor',     1,  25.00,  'Qasje e plotë në sallë për 1 muaj'),
  (2, 'Tremujor',  3,  65.00,  'Qasje e plotë në sallë për 3 muaj'),
  (3, 'Vjetor',    12, 220.00, 'Qasje e plotë në sallë për 12 muaj')
ON DUPLICATE KEY UPDATE id = VALUES(id);

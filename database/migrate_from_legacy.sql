-- =====================================================================
--  OPTIONAL - only for an installation that already uses the first version
--  of Salla Sportive (tables: admins, anetaret, planet, trajneret, pagesat,
--  ardhjet). New installations do not need this file.
--
--  1. Export a backup of the database in phpMyAdmin.
--  2. Import database/schema.sql into the SAME database.
--  3. Import this file once, before anybody uses the new version.
--
--  The old tables are only read. They are not changed (except for adding the
--  `dalja` column if it is missing) and not deleted. Passwords keep working.
--  If any step fails because of a duplicate, the new tables were not empty.
-- =====================================================================

SET NAMES utf8mb4;

ALTER TABLE ardhjet ADD COLUMN IF NOT EXISTS dalja DATETIME NULL;

START TRANSACTION;

-- The gym's real plans and prices replace the three defaults.
DELETE FROM membership_plans;
INSERT INTO membership_plans (id, name, duration_months, price, description)
SELECT id, emri, GREATEST(1, ROUND(ditet / 30.4375)), cmimi, '' FROM planet;

INSERT INTO trainers (id, name, phone, specialization)
SELECT id, TRIM(CONCAT(emri, ' ', mbiemri)), COALESCE(telefoni, ''), COALESCE(specialiteti, '') FROM trajneret;

-- Members keep their id.
INSERT INTO users (id, name, email, phone, password, role, created_at)
SELECT id, TRIM(CONCAT(emri, ' ', mbiemri)), LOWER(TRIM(email)), COALESCE(telefoni, ''), fjalekalimi, 'client', data_regjistrimit
FROM anetaret;

-- Old admin names become usernames (or e-mails, if they look like one).
INSERT INTO users (name, email, username, password, role)
SELECT username,
       IF(username LIKE '%@%', LOWER(username), NULL),
       IF(username LIKE '%@%', NULL, username),
       fjalekalimi, 'admin'
FROM admins;

-- The old version marked unpaid registrations with an end date before the
-- registration date. They become "pending".
INSERT INTO memberships (user_id, plan_id, trainer_id, start_date, end_date, status, created_at)
SELECT a.id, a.plan_id, a.trajner_id,
       IF(a.data_skadimit < a.data_regjistrimit, NULL, a.data_regjistrimit),
       IF(a.data_skadimit < a.data_regjistrimit, NULL, a.data_skadimit),
       CASE WHEN a.data_skadimit < a.data_regjistrimit THEN 'pending'
            WHEN a.data_skadimit < CURDATE() THEN 'expired' ELSE 'active' END,
       a.data_regjistrimit
FROM anetaret a;

-- The old version did not store the plan of a payment; the member's plan is used.
INSERT INTO payments (id, user_id, membership_id, plan_id, amount, payment_method, payment_date, created_at)
SELECT p.id, p.anetar_id, m.id, m.plan_id, p.shuma,
       CASE WHEN p.metoda LIKE 'Kart%' THEN 'card'
            WHEN p.metoda LIKE '%bank%' OR p.metoda LIKE 'Transfer%' THEN 'bank_transfer'
            ELSE 'cash' END,
       p.data_pageses, p.data_pageses
FROM pagesat p JOIN memberships m ON m.user_id = p.anetar_id;

INSERT INTO attendance (id, user_id, membership_id, entry_time, exit_time, created_at)
SELECT c.id, c.anetar_id, m.id, c.koha, c.dalja, c.koha
FROM ardhjet c JOIN memberships m ON m.user_id = c.anetar_id;

COMMIT;

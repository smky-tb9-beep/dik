SET NAMES utf8mb4;

CREATE TABLE IF NOT EXISTS users (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  name VARCHAR(100) NOT NULL,
  email VARCHAR(190) NOT NULL UNIQUE,
  password_hash VARCHAR(255) NOT NULL,
  area VARCHAR(100) NOT NULL,
  is_admin TINYINT NOT NULL DEFAULT 0,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS businesses (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  name VARCHAR(200) NOT NULL,
  category VARCHAR(50) NOT NULL,
  area VARCHAR(100) NULL,
  phone VARCHAR(30) NULL,
  phone_norm VARCHAR(15) NULL,
  address VARCHAR(255) NULL,
  lat DECIMAL(9,6) NULL,
  lng DECIMAL(9,6) NULL,
  hours VARCHAR(255) NULL,
  description TEXT NULL,
  owner_id INT UNSIGNED NULL,
  status ENUM('pending','approved','rejected') NOT NULL DEFAULT 'pending',
  source ENUM('osm','owner','admin') NOT NULL,
  osm_id VARCHAR(30) NULL UNIQUE,
  proof_photo VARCHAR(100) NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  INDEX (phone_norm), INDEX (status, category),
  FOREIGN KEY (owner_id) REFERENCES users(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS claims (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  business_id INT UNSIGNED NOT NULL,
  user_id INT UNSIGNED NOT NULL,
  note TEXT NOT NULL,
  status ENUM('pending','approved','rejected') NOT NULL DEFAULT 'pending',
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE (business_id, user_id),
  FOREIGN KEY (business_id) REFERENCES businesses(id),
  FOREIGN KEY (user_id) REFERENCES users(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS notices (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  user_id INT UNSIGNED NOT NULL,
  title VARCHAR(150) NOT NULL,
  body TEXT NOT NULL,
  status ENUM('pending','approved','rejected') NOT NULL DEFAULT 'pending',
  expires_at DATE NOT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (user_id) REFERENCES users(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS password_resets (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  user_id INT UNSIGNED NOT NULL,
  token_hash CHAR(64) NOT NULL UNIQUE,
  expires_at DATETIME NOT NULL,
  used_at DATETIME NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  INDEX (user_id, created_at),
  FOREIGN KEY (user_id) REFERENCES users(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS jobs (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  user_id INT UNSIGNED NOT NULL,
  title VARCHAR(150) NOT NULL,
  employer VARCHAR(150) NOT NULL,
  area VARCHAR(100) NOT NULL,
  description TEXT NOT NULL,
  contact VARCHAR(150) NOT NULL,
  expires_at DATE NOT NULL,
  status ENUM('pending','approved','rejected') NOT NULL DEFAULT 'pending',
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  INDEX (status, expires_at),
  FOREIGN KEY (user_id) REFERENCES users(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS donors (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  user_id INT UNSIGNED NOT NULL UNIQUE,
  blood_group ENUM('A+','A-','B+','B-','AB+','AB-','O+','O-') NOT NULL,
  area VARCHAR(100) NOT NULL,
  phone VARCHAR(30) NOT NULL,
  available TINYINT NOT NULL DEFAULT 1,
  last_donated DATE NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  INDEX (blood_group, available),
  FOREIGN KEY (user_id) REFERENCES users(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS mandi_items (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  name_en VARCHAR(60) NOT NULL UNIQUE,
  name_ur VARCHAR(60) NOT NULL,
  unit_en VARCHAR(20) NOT NULL,
  unit_ur VARCHAR(20) NOT NULL,
  sort SMALLINT NOT NULL DEFAULT 0
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Fixed ids: an item the admin renamed must not come back when this file runs again
INSERT IGNORE INTO mandi_items (id, name_en, name_ur, unit_en, unit_ur, sort) VALUES
 (1,'Tomato','ٹماٹر','kg','کلو',10),
 (2,'Onion','پیاز','kg','کلو',20),
 (3,'Potato','آلو','kg','کلو',30),
 (4,'Wheat flour','آٹا','20 kg','20 کلو',40),
 (5,'Sugar','چینی','kg','کلو',50),
 (6,'Ghee','گھی','kg','کلو',60),
 (7,'Rice','چاول','kg','کلو',70),
 (8,'Dal chana','دال چنا','kg','کلو',80),
 (9,'Chicken','مرغی','kg','کلو',90),
 (10,'Beef','گائے کا گوشت','kg','کلو',100),
 (11,'Mutton','بکرے کا گوشت','kg','کلو',110),
 (12,'Milk','دودھ','litre','لیٹر',120),
 (13,'Eggs','انڈے','dozen','درجن',130),
 (14,'Apples','سیب','kg','کلو',140),
 (15,'Bananas','کیلے','dozen','درجن',150);

CREATE TABLE IF NOT EXISTS mandi_rates (
  item_id INT UNSIGNED NOT NULL,
  rate_date DATE NOT NULL,
  price_min DECIMAL(8,2) NULL,
  price_max DECIMAL(8,2) NULL,
  PRIMARY KEY (item_id, rate_date),
  INDEX (rate_date),
  FOREIGN KEY (item_id) REFERENCES mandi_items(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS assistant_hits (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  key_hash CHAR(64) NOT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  INDEX (key_hash, created_at),
  INDEX (created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS assistant_log (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  question VARCHAR(300) NOT NULL,
  intent VARCHAR(20) NOT NULL,
  understood TINYINT NOT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  INDEX (understood, created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- AI fallback: saved answers keyed by a hash of the normalized question (no question text kept)
CREATE TABLE IF NOT EXISTS ai_answers (
  q_hash CHAR(64) PRIMARY KEY,
  answer TEXT NOT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  INDEX (created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- AI fallback: requests sent to Cloudflare and saved answers reused, per UTC day (Cloudflare resets at 00:00 UTC)
CREATE TABLE IF NOT EXISTS ai_usage (
  day DATE PRIMARY KEY,
  calls INT UNSIGNED NOT NULL DEFAULT 0,
  reused INT UNSIGNED NOT NULL DEFAULT 0
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Admin manage pages (2026-12-13). Re-runnable on an existing database (MariaDB syntax).
ALTER TABLE businesses ADD COLUMN IF NOT EXISTS verified_at DATETIME NULL;
ALTER TABLE donors ADD COLUMN IF NOT EXISTS hidden TINYINT NOT NULL DEFAULT 0;
ALTER TABLE assistant_log ADD COLUMN IF NOT EXISTS ai TINYINT NOT NULL DEFAULT 0;
ALTER TABLE ai_answers ADD COLUMN IF NOT EXISTS question VARCHAR(300) NULL;
ALTER TABLE ai_answers ADD COLUMN IF NOT EXISTS pinned TINYINT NOT NULL DEFAULT 0;

-- Visitor corrections to a listing; nothing changes until the admin applies one. No IP or user kept.
CREATE TABLE IF NOT EXISTS suggestions (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  business_id INT UNSIGNED NOT NULL,
  phone VARCHAR(30) NULL,
  hours VARCHAR(255) NULL,
  address VARCHAR(255) NULL,
  closed TINYINT NOT NULL DEFAULT 0,
  note VARCHAR(500) NULL,
  status ENUM('pending','applied','dismissed') NOT NULL DEFAULT 'pending',
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  INDEX (status),
  FOREIGN KEY (business_id) REFERENCES businesses(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Admin settings (Hijri day offset, prayer minute adjustments). Key/value strings.
CREATE TABLE IF NOT EXISTS settings (
  k VARCHAR(64) NOT NULL PRIMARY KEY,
  v VARCHAR(255) NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Overture Maps places import (bin/import_overture.php). Re-runs update by overture_id.
ALTER TABLE businesses MODIFY source ENUM('osm','owner','admin','overture') NOT NULL;
ALTER TABLE businesses ADD COLUMN IF NOT EXISTS overture_id VARCHAR(40) NULL UNIQUE;

-- Admin-managed business categories (seeded automatically from defaults if empty).
CREATE TABLE IF NOT EXISTS categories (
  slug VARCHAR(50) NOT NULL PRIMARY KEY,
  name_en VARCHAR(100) NOT NULL,
  name_ur VARCHAR(100) NOT NULL DEFAULT '',
  icon VARCHAR(40) NOT NULL DEFAULT 'store',
  sort SMALLINT NOT NULL DEFAULT 100
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Online Reinforcement Learning: explicit thumbs up/down feedback + implicit listing click rewards.
CREATE TABLE IF NOT EXISTS assistant_feedback (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  q_hash CHAR(64) NOT NULL,
  question VARCHAR(300) NOT NULL,
  intent VARCHAR(30) NOT NULL,
  source ENUM('local','ai') NOT NULL DEFAULT 'local',
  reward TINYINT NOT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  INDEX (q_hash),
  INDEX (reward, created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS listing_rewards (
  business_id INT UNSIGNED NOT NULL PRIMARY KEY,
  impressions INT UNSIGNED NOT NULL DEFAULT 0,
  clicks INT UNSIGNED NOT NULL DEFAULT 0,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  FOREIGN KEY (business_id) REFERENCES businesses(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Per month and listing: taps on Call / WhatsApp / Directions, and answers in which Lehar showed it. No visitor data.
CREATE TABLE IF NOT EXISTS listing_stats (
  business_id INT UNSIGNED NOT NULL,
  month DATE NOT NULL,
  taps INT UNSIGNED NOT NULL DEFAULT 0,
  shown INT UNSIGNED NOT NULL DEFAULT 0,
  PRIMARY KEY (business_id, month),
  FOREIGN KEY (business_id) REFERENCES businesses(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Paid extras (src/paid.php): each runs through its last day. facts = the owner's details that Lehar may answer from.
ALTER TABLE businesses ADD COLUMN IF NOT EXISTS featured_until DATE NULL;
ALTER TABLE businesses ADD COLUMN IF NOT EXISTS sponsor_until DATE NULL;
ALTER TABLE businesses ADD COLUMN IF NOT EXISTS lehar_until DATE NULL;
ALTER TABLE businesses ADD COLUMN IF NOT EXISTS other_names VARCHAR(200) NULL;
ALTER TABLE businesses ADD COLUMN IF NOT EXISTS facts TEXT NULL;
ALTER TABLE jobs ADD COLUMN IF NOT EXISTS promoted_until DATE NULL;
ALTER TABLE notices ADD COLUMN IF NOT EXISTS promoted_until DATE NULL;
CREATE TABLE IF NOT EXISTS business_photos (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  business_id INT UNSIGNED NOT NULL,
  file VARCHAR(100) NOT NULL UNIQUE,
  FOREIGN KEY (business_id) REFERENCES businesses(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Mobile API Bearer tokens (hashed SHA-256; pw_version invalidates tokens on password change).
CREATE TABLE IF NOT EXISTS api_tokens (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  user_id INT UNSIGNED NOT NULL,
  token_hash CHAR(64) NOT NULL UNIQUE,
  pw_version CHAR(16) NOT NULL,
  device_name VARCHAR(100) NOT NULL DEFAULT '',
  last_used_at DATETIME NULL,
  expires_at DATETIME NOT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  INDEX (user_id, expires_at),
  FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Mobile FCM push tokens and notification topic preferences.
CREATE TABLE IF NOT EXISTS device_push_tokens (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  user_id INT UNSIGNED NULL,
  fcm_token VARCHAR(255) NOT NULL UNIQUE,
  platform ENUM('android','ios') NOT NULL DEFAULT 'android',
  lang ENUM('en','ur') NOT NULL DEFAULT 'en',
  area VARCHAR(100) NULL,
  topics VARCHAR(255) NOT NULL DEFAULT 'mandi,blood,jobs,notices',
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  INDEX (user_id),
  FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Accounts and roles (2026-12-26). uses = what the person ticked; an approved business or donor entry is the proof.
ALTER TABLE users ADD COLUMN IF NOT EXISTS phone VARCHAR(30) NULL;
ALTER TABLE users ADD COLUMN IF NOT EXISTS uses SET('business','donor','hire','look') NOT NULL DEFAULT '';
-- Donors listed before approval existed become approved when the column is added; the second line makes new ones wait.
ALTER TABLE donors ADD COLUMN IF NOT EXISTS status ENUM('pending','approved','rejected') NOT NULL DEFAULT 'approved';
ALTER TABLE donors ALTER COLUMN status SET DEFAULT 'pending';
ALTER TABLE donors ADD COLUMN IF NOT EXISTS reject_reason VARCHAR(300) NULL;
ALTER TABLE businesses ADD COLUMN IF NOT EXISTS reject_reason VARCHAR(300) NULL;
ALTER TABLE claims ADD COLUMN IF NOT EXISTS reject_reason VARCHAR(300) NULL;
ALTER TABLE jobs ADD COLUMN IF NOT EXISTS reject_reason VARCHAR(300) NULL;
ALTER TABLE notices ADD COLUMN IF NOT EXISTS reject_reason VARCHAR(300) NULL;
-- removed = taken down by the person who posted it; rejected = by an admin
ALTER TABLE jobs MODIFY status ENUM('pending','approved','rejected','removed','filled') NOT NULL DEFAULT 'pending';
ALTER TABLE notices MODIFY status ENUM('pending','approved','rejected','removed','solved') NOT NULL DEFAULT 'pending';

-- Jobs as advertisements (2026-12-26): one advertisement, one or many posts, up to 3 pictures.
ALTER TABLE jobs ADD COLUMN IF NOT EXISTS kind ENUM('shop','private','government') NOT NULL DEFAULT 'private';
ALTER TABLE jobs ADD COLUMN IF NOT EXISTS business_id INT UNSIGNED NULL; -- the poster's shop; its label is checked again on every page
ALTER TABLE jobs ADD COLUMN IF NOT EXISTS job_time ENUM('full','part','daily','intern') NULL;
ALTER TABLE jobs ADD COLUMN IF NOT EXISTS open_to ENUM('any','men','women') NOT NULL DEFAULT 'any';
ALTER TABLE jobs ADD COLUMN IF NOT EXISTS phone VARCHAR(30) NULL;
ALTER TABLE jobs ADD COLUMN IF NOT EXISTS whatsapp VARCHAR(30) NULL;
ALTER TABLE jobs ADD COLUMN IF NOT EXISTS address VARCHAR(200) NULL;
ALTER TABLE jobs ADD COLUMN IF NOT EXISTS website VARCHAR(255) NULL;
ALTER TABLE jobs ADD COLUMN IF NOT EXISTS source VARCHAR(150) NULL;
CREATE TABLE IF NOT EXISTS job_posts (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  job_id INT UNSIGNED NOT NULL,
  name VARCHAR(150) NOT NULL,
  type VARCHAR(20) NOT NULL DEFAULT 'other',
  seats SMALLINT UNSIGNED NOT NULL DEFAULT 1,
  education VARCHAR(20) NOT NULL DEFAULT 'any',
  needs VARCHAR(200) NULL,
  pay VARCHAR(60) NULL,
  FOREIGN KEY (job_id) REFERENCES jobs(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE IF NOT EXISTS job_photos (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  job_id INT UNSIGNED NOT NULL,
  file VARCHAR(40) NOT NULL UNIQUE,
  FOREIGN KEY (job_id) REFERENCES jobs(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
-- Jobs from before this become advertisements with one post.
INSERT INTO job_posts (job_id, name) SELECT j.id, j.title FROM jobs j WHERE NOT EXISTS (SELECT 1 FROM job_posts p WHERE p.job_id = j.id);

-- Notices with a type, a place and a time, pictures, and the admin's two ticks (2026-12-26).
ALTER TABLE notices ADD COLUMN IF NOT EXISTS type VARCHAR(20) NOT NULL DEFAULT 'other';
ALTER TABLE notices ADD COLUMN IF NOT EXISTS lost ENUM('lost','found') NULL;
ALTER TABLE notices ADD COLUMN IF NOT EXISTS area VARCHAR(100) NULL;
ALTER TABLE notices ADD COLUMN IF NOT EXISTS place VARCHAR(150) NULL;
ALTER TABLE notices ADD COLUMN IF NOT EXISTS starts_at DATETIME NULL;
ALTER TABLE notices ADD COLUMN IF NOT EXISTS ends_at DATETIME NULL; -- when set, the notice ends at this minute; expires_at is its day
ALTER TABLE notices ADD COLUMN IF NOT EXISTS phone VARCHAR(30) NULL;
ALTER TABLE notices ADD COLUMN IF NOT EXISTS whatsapp VARCHAR(30) NULL;
ALTER TABLE notices ADD COLUMN IF NOT EXISTS source VARCHAR(150) NULL;
ALTER TABLE notices ADD COLUMN IF NOT EXISTS official TINYINT(1) NOT NULL DEFAULT 0;
ALTER TABLE notices ADD COLUMN IF NOT EXISTS important TINYINT(1) NOT NULL DEFAULT 0;
CREATE TABLE IF NOT EXISTS notice_photos (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  notice_id INT UNSIGNED NOT NULL,
  file VARCHAR(40) NOT NULL UNIQUE,
  FOREIGN KEY (notice_id) REFERENCES notices(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Donors who can really give, numbers opened one at a time, reports, and requests for blood (2026-12-26).
-- confirmed_at: donors listed before this count as confirmed on the day the column is added.
ALTER TABLE donors ADD COLUMN IF NOT EXISTS whatsapp VARCHAR(30) NULL;
ALTER TABLE donors ADD COLUMN IF NOT EXISTS best_time ENUM('any','day','evening') NOT NULL DEFAULT 'any';
ALTER TABLE donors ADD COLUMN IF NOT EXISTS confirmed_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP;
ALTER TABLE donors ADD COLUMN IF NOT EXISTS agreed_at DATETIME NULL;
ALTER TABLE users ADD COLUMN IF NOT EXISTS numbers_stopped TINYINT(1) NOT NULL DEFAULT 0;
CREATE TABLE IF NOT EXISTS donor_opens (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  donor_id INT UNSIGNED NOT NULL,
  user_id INT UNSIGNED NOT NULL,
  opened_on DATE NOT NULL,
  UNIQUE KEY one_a_day (user_id, opened_on, donor_id),
  INDEX (donor_id, opened_on),
  INDEX (opened_on),
  FOREIGN KEY (donor_id) REFERENCES donors(id) ON DELETE CASCADE,
  FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE IF NOT EXISTS donor_reports (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  kind ENUM('donor','caller') NOT NULL,
  donor_id INT UNSIGNED NOT NULL,
  user_id INT UNSIGNED NOT NULL,
  phone VARCHAR(30) NULL,
  reason VARCHAR(20) NOT NULL,
  note VARCHAR(300) NULL,
  status ENUM('pending','done') NOT NULL DEFAULT 'pending',
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  INDEX (status, created_at),
  FOREIGN KEY (donor_id) REFERENCES donors(id) ON DELETE CASCADE,
  FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE IF NOT EXISTS blood_requests (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  user_id INT UNSIGNED NOT NULL,
  blood_group ENUM('A+','A-','B+','B-','AB+','AB-','O+','O-') NOT NULL,
  bags TINYINT UNSIGNED NOT NULL DEFAULT 1,
  hospital VARCHAR(150) NOT NULL,
  area VARCHAR(100) NOT NULL,
  needed_at DATETIME NOT NULL,
  contact_name VARCHAR(100) NOT NULL,
  phone VARCHAR(30) NOT NULL,
  whatsapp VARCHAR(30) NULL,
  note VARCHAR(300) NULL,
  status ENUM('pending','approved','rejected','removed','found') NOT NULL DEFAULT 'pending',
  reject_reason VARCHAR(300) NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  INDEX (status, needed_at),
  FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- AI answers saved before the 2026-12-26 accuracy fixes may be wrong; they are only a 7-day cache. Pinned answers stay.
DELETE FROM ai_answers WHERE pinned = 0 AND created_at < '2026-12-27 12:00:00';

-- Listings imported under the wrong category, moved once each. Skipped when the id, name or old category no longer matches;
-- imports leave the category of a listed business alone. To undo:
--   UPDATE businesses b JOIN listing_moves m ON m.business_id = b.id SET b.category = m.old_category WHERE b.category = m.new_category;
CREATE TABLE IF NOT EXISTS listing_moves (
  business_id INT UNSIGNED PRIMARY KEY,
  old_category VARCHAR(50) NOT NULL,
  new_category VARCHAR(50) NOT NULL,
  applied TINYINT(1) NOT NULL DEFAULT 0,
  FOREIGN KEY (business_id) REFERENCES businesses(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
INSERT IGNORE INTO listing_moves (business_id, old_category, new_category)
SELECT b.id, b.category, m.to_cat FROM businesses b JOIN (
  SELECT 347 AS id, 'Galaxy Marriage Hall D' AS name, 'doctor' AS from_cat, 'other' AS to_cat
  UNION ALL SELECT 137, 'Global FM91 (DIKhan)', 'hotel', 'other'
  UNION ALL SELECT 276, 'خانقاہ حنفیہ ڈیرہ اسماعیل خان', 'hotel', 'other'
  UNION ALL SELECT 162, 'Madni Jewellers', 'clothing', 'other'
  UNION ALL SELECT 274, 'Ahmed jewellers', 'clothing', 'other'
  UNION ALL SELECT 172, 'Iqbal optical', 'clothing', 'other'
  UNION ALL SELECT 231, 'Gomal Medical College Literary Society', 'college', 'other'
  UNION ALL SELECT 248, 'Qurtaba College Students Life Ruiner', 'college', 'other'
  UNION ALL SELECT 253, 'Syed enterprises', 'government', 'other'
  UNION ALL SELECT 285, 'Lashkarzai Photo state', 'government', 'other'
  UNION ALL SELECT 318, 'Gul Composing Center', 'government', 'other'
  UNION ALL SELECT 390, 'Baloch Photo Studio', 'government', 'other'
  UNION ALL SELECT 181, 'Zaffar Abad Colony', 'government', 'other'
  UNION ALL SELECT 330, 'Kurai, Khyber Pakhtunkhwa', 'government', 'other'
  UNION ALL SELECT 163, 'Sarim Gift Centre', 'hardware', 'other'
  UNION ALL SELECT 359, 'Aitemaad Carpet Master Molty Fome D I khan', 'hardware', 'other'
  UNION ALL SELECT 41, 'Christian Church', 'mosque', 'other'
  UNION ALL SELECT 364, 'Cool Work Agency', 'school', 'other'
  UNION ALL SELECT 93, 'Dera Ismail Khan Cantt', 'school', 'other'
  UNION ALL SELECT 220, 'Jawad Institute of Nursing & Allied Health Sciences', 'doctor', 'college'
  UNION ALL SELECT 177, 'DDCL  GCPS Faculty of Pharmacy GU', 'other', 'college'
  UNION ALL SELECT 280, 'Fatimia Girls College Dikhan', 'school', 'college'
  UNION ALL SELECT 298, 'City Campus Gomal University', 'school', 'college'
  UNION ALL SELECT 346, 'Qurtuba University Faculty of Engineering', 'school', 'college'
  UNION ALL SELECT 192, 'Faculty of Engineering, QUSIT, D.I.Khan', 'school', 'college'
  UNION ALL SELECT 186, 'Gomal Welfare Institute of Medical Sciences Dera Ismail Khan Kpk', 'school', 'college'
  UNION ALL SELECT 321, 'Aqsa Institute Of Medical Sciences Dera Ismail Khan', 'school', 'college'
  UNION ALL SELECT 52, 'GPO', 'other', 'government'
  UNION ALL SELECT 46, 'Central Jail', 'other', 'government'
  UNION ALL SELECT 308, 'High Court D-I-Khan ڈیرہ ہائی کورٹ', 'other', 'government'
  UNION ALL SELECT 123, 'DEO Male DIKhan', 'school', 'government'
  UNION ALL SELECT 272, 'ZamZam Resturant', 'grocery', 'restaurant'
  UNION ALL SELECT 90, 'STAG Continental & Chinese Restaurant', 'other', 'restaurant'
  UNION ALL SELECT 152, 'Gosht Pulao and Chicken Barost', 'other', 'restaurant'
  UNION ALL SELECT 187, 'Hearing Care Services Di khan آلہ سماعت مرکز', 'college', 'doctor'
  UNION ALL SELECT 304, 'Dr. Rizwan Skin Laser and Maternity Clinic', 'beauty', 'doctor'
  UNION ALL SELECT 212, 'MZ Fabrics Dikhan', 'restaurant', 'clothing'
  UNION ALL SELECT 275, 'Khan Saheb Fabrics', 'other', 'clothing'
  UNION ALL SELECT 313, 'American Appliance Repair', 'hardware', 'electronics'
  UNION ALL SELECT 278, 'Amjad Electronics', 'other', 'electronics'
  UNION ALL SELECT 16, 'boys school no 4', 'other', 'school'
  UNION ALL SELECT 324, 'GPS No. 2, Haji Mora', 'other', 'school'
  UNION ALL SELECT 237, 'Al Hafiz Mobile & Computers', 'other', 'mobile'
  UNION ALL SELECT 358, 'bolan mobiles', 'other', 'mobile'
  UNION ALL SELECT 144, 'Bakhtawar Pvc Palling Ceiling Hardware Store', 'other', 'hardware'
  UNION ALL SELECT 385, 'Al Madina Mega Mart', 'other', 'grocery'
  UNION ALL SELECT 382, 'Pak China Club and Guest House', 'restaurant', 'hotel'
  UNION ALL SELECT 379, 'Gomal Inside', 'college', 'other'
  UNION ALL SELECT 264, 'AFAQ DIKhan', 'college', 'other'
  UNION ALL SELECT 55, 'Gulshan Bakery', 'other', 'restaurant'
  UNION ALL SELECT 368, 'Deawoo Dera Ismail Khan', 'other', 'transport'
  UNION ALL SELECT 89, 'Super Market and Food Way', 'restaurant', 'grocery'
) m ON m.id = b.id AND b.name = m.name COLLATE utf8mb4_unicode_ci AND b.category = m.from_cat COLLATE utf8mb4_unicode_ci;
UPDATE businesses b JOIN listing_moves m ON m.business_id = b.id AND m.applied = 0
SET b.category = m.new_category, b.updated_at = b.updated_at, m.applied = 1;

-- Mandi rates: shop and wholesale prices, helpers, photos of the official list (2026-12-26). Rates saved before this are shop prices.
-- grp and whole_unit_en are NULL only until the updates below fill them; '' means "not on that list".
ALTER TABLE mandi_items MODIFY unit_en VARCHAR(20) NOT NULL DEFAULT '', MODIFY unit_ur VARCHAR(20) NOT NULL DEFAULT '';
ALTER TABLE mandi_items ADD COLUMN IF NOT EXISTS grp ENUM('veg','fruit','grocery','meat') NULL;
ALTER TABLE mandi_items ADD COLUMN IF NOT EXISTS whole_unit_en VARCHAR(20) NULL;
ALTER TABLE mandi_items ADD COLUMN IF NOT EXISTS whole_unit_ur VARCHAR(20) NULL;
ALTER TABLE mandi_items ADD COLUMN IF NOT EXISTS hidden TINYINT(1) NOT NULL DEFAULT 0;
INSERT IGNORE INTO mandi_items (id, name_en, name_ur, unit_en, unit_ur, sort) VALUES
 (16,'Garlic','لہسن','kg','کلو',31), (17,'Ginger','ادرک','kg','کلو',32), (18,'Green chilli','ہری مرچ','kg','کلو',33),
 (19,'Lemon','لیموں','kg','کلو',34), (20,'Okra','بھنڈی','kg','کلو',35), (21,'Cauliflower','پھول گوبھی','kg','کلو',36),
 (22,'Carrot','گاجر','kg','کلو',37), (23,'Oranges','کینو','dozen','درجن',151), (24,'Dhakki dates','ڈھکی کھجور','kg','کلو',152),
 (25,'Cooking oil','کوکنگ آئل','litre','لیٹر',61);
UPDATE mandi_items SET grp = CASE WHEN id IN (1,2,3) OR id BETWEEN 16 AND 22 THEN 'veg' WHEN id IN (14,15,23,24) THEN 'fruit' WHEN id BETWEEN 9 AND 13 THEN 'meat' ELSE 'grocery' END WHERE grp IS NULL;
-- First guesses: someone who knows the Sabzi Mandi should check them
UPDATE mandi_items SET
  whole_unit_ur = CASE WHEN id = 1 THEN '10 کلو کریٹ' WHEN id IN (2,3,14,24) OR id BETWEEN 16 AND 22 THEN '40 کلو' WHEN id IN (15,23) THEN 'درجن' ELSE '' END,
  whole_unit_en = CASE WHEN id = 1 THEN '10 kg crate' WHEN id IN (2,3,14,24) OR id BETWEEN 16 AND 22 THEN '40 kg' WHEN id IN (15,23) THEN 'dozen' ELSE '' END
  WHERE whole_unit_en IS NULL;
ALTER TABLE mandi_rates ADD COLUMN IF NOT EXISTS list ENUM('shop','whole') NOT NULL DEFAULT 'shop';
ALTER TABLE mandi_rates ADD COLUMN IF NOT EXISTS saved_by INT UNSIGNED NULL;
ALTER TABLE mandi_rates ADD COLUMN IF NOT EXISTS saved_at DATETIME NULL;
ALTER TABLE mandi_rates DROP PRIMARY KEY, ADD PRIMARY KEY (item_id, list, rate_date);
ALTER TABLE mandi_rates ADD CONSTRAINT mandi_rates_by FOREIGN KEY IF NOT EXISTS (saved_by) REFERENCES users(id) ON DELETE SET NULL;
ALTER TABLE users ADD COLUMN IF NOT EXISTS rates_helper TINYINT(1) NOT NULL DEFAULT 0;
CREATE TABLE IF NOT EXISTS mandi_photos (
  rate_date DATE PRIMARY KEY,
  file VARCHAR(40) NOT NULL UNIQUE,
  saved_by INT UNSIGNED NULL,
  FOREIGN KEY (saved_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Six new categories; 59 listings leave "Other" (2026-12-27), once each like the moves above.
INSERT IGNORE INTO categories (slug, name_en, name_ur, icon, sort)
SELECT n.* FROM (SELECT 'hall' AS slug, 'Marriage Halls' AS en, 'شادی ہال' AS ur, 'party-popper' AS icon, 180 AS sort
  UNION ALL SELECT 'vehicle', 'Vehicles & Spare Parts', 'گاڑیاں اور اسپیئر پارٹس', 'car', 190
  UNION ALL SELECT 'property', 'Property & Construction', 'پراپرٹی اور تعمیرات', 'house', 200
  UNION ALL SELECT 'printing', 'Printing & Photos', 'پرنٹنگ اور فوٹو', 'printer', 210
  UNION ALL SELECT 'solar', 'Solar', 'سولر', 'solar-panel', 220
  UNION ALL SELECT 'fitness', 'Gyms, Sports & Parks', 'جم، کھیل اور پارک', 'dumbbell', 230) n
-- an empty table gets the whole default list from the site; one the admin deleted after its moves does not come back
WHERE EXISTS (SELECT 1 FROM categories) AND NOT EXISTS (SELECT 1 FROM listing_moves m WHERE m.new_category = n.slug COLLATE utf8mb4_unicode_ci);
UPDATE categories SET name_en = 'Transport, Travel & Fuel', name_ur = 'ٹرانسپورٹ، سفر اور پٹرول' WHERE slug = 'transport' AND name_en = 'Transport & Fuel';
INSERT INTO listing_moves (business_id, old_category, new_category)
SELECT b.id, b.category, m.to_cat FROM businesses b JOIN (
  SELECT 241 AS id, 'Al-Rahmat Marriage Hall' AS name, 'hall' AS to_cat
  UNION ALL SELECT 345, 'Bandhan Marriage Hall', 'hall'
  UNION ALL SELECT 287, 'Dastoor Marriage', 'hall'
  UNION ALL SELECT 375, 'Deewan-e-Khas Marquee D.I.Khan', 'hall'
  UNION ALL SELECT 347, 'Galaxy Marriage Hall D', 'hall'
  UNION ALL SELECT 344, 'Margalla Marquee - Event Lawn Dera Ismail Khan', 'hall'
  UNION ALL SELECT 290, 'Riwaj Marque', 'hall'
  UNION ALL SELECT 286, 'Royal Marquee', 'hall'
  UNION ALL SELECT 133, 'Global Tyre Spot', 'vehicle'
  UNION ALL SELECT 369, 'Khalil Tip Top Auto Decoration', 'vehicle'
  UNION ALL SELECT 341, 'Kharoti Motors', 'vehicle'
  UNION ALL SELECT 288, 'Mahmood Honda Center', 'vehicle'
  UNION ALL SELECT 339, 'Super Baloch Motors', 'vehicle'
  UNION ALL SELECT 282, 'Suzuki Frontier Motors', 'vehicle'
  UNION ALL SELECT 239, 'Usmanautodiagnostic', 'vehicle'
  UNION ALL SELECT 210, 'Zahoor Yamaha Dealer', 'vehicle'
  UNION ALL SELECT 240, 'Zam Zam Auto Spare Parts', 'vehicle'
  UNION ALL SELECT 294, 'Afham Civil and Architecture', 'property'
  UNION ALL SELECT 229, 'C.A property Center', 'property'
  UNION ALL SELECT 247, 'GS Property Advisor', 'property'
  UNION ALL SELECT 381, 'Haji Raees Khan and Sons Construction Company Head Office', 'property'
  UNION ALL SELECT 108, 'IdeaL Designing And Construction Services', 'property'
  UNION ALL SELECT 333, 'Jaiedad', 'property'
  UNION ALL SELECT 236, 'Kundi Development Corporation - Pvt Ltd.', 'property'
  UNION ALL SELECT 291, 'Malik Builders and Tuff Tiles Factory', 'property'
  UNION ALL SELECT 384, 'Pak Khyber Property Advisers', 'property'
  UNION ALL SELECT 267, 'Saama Architects & Constructors', 'property'
  UNION ALL SELECT 211, 'Star Property Advisor\'s', 'property'
  UNION ALL SELECT 332, 'Zakori Property Advisor', 'property'
  UNION ALL SELECT 230, 'Al Quresh Flex & 3D Wallpaper', 'printing'
  UNION ALL SELECT 390, 'Baloch Photo Studio', 'printing'
  UNION ALL SELECT 73, 'Capture Club', 'printing'
  UNION ALL SELECT 360, 'Decent card center', 'printing'
  UNION ALL SELECT 318, 'Gul Composing Center', 'printing'
  UNION ALL SELECT 250, 'Kaif Graphics', 'printing'
  UNION ALL SELECT 114, 'Karlu Photo Studio and Lab', 'printing'
  UNION ALL SELECT 285, 'Lashkarzai Photo state', 'printing'
  UNION ALL SELECT 120, 'New Al Madina Printers', 'printing'
  UNION ALL SELECT 206, 'Shadab Composing & Graphics', 'printing'
  UNION ALL SELECT 209, 'ریحان سولر سسٹم ٹانک اڈہ ڈیرہ اسماعیل خان Rehan Solar System', 'solar'
  UNION ALL SELECT 176, 'Solar Run Pakistan', 'solar'
  UNION ALL SELECT 234, 'Solar System Pakistan D.I.Khan', 'solar'
  UNION ALL SELECT 141, 'Techwem Solar Energy', 'solar'
  UNION ALL SELECT 149, 'Waheed Brother Solar Company', 'solar'
  UNION ALL SELECT 216, 'Apna Fun City Park', 'fitness'
  UNION ALL SELECT 244, 'Apna FunCity', 'fitness'
  UNION ALL SELECT 91, 'Dera Cricket Coaching Academy', 'fitness'
  UNION ALL SELECT 386, 'Dera Cricket Stadium', 'fitness'
  UNION ALL SELECT 342, 'Gym Vibes', 'fitness'
  UNION ALL SELECT 98, 'Haq Nawaz Park', 'fitness'
  UNION ALL SELECT 228, 'Hk fitness freak', 'fitness'
  UNION ALL SELECT 238, 'K Fitness Gym', 'fitness'
  UNION ALL SELECT 147, 'Khurram Fitness Gym', 'fitness'
  UNION ALL SELECT 174, 'Qaumi Sports', 'fitness'
  UNION ALL SELECT 97, 'Rata Kulachi Stadium', 'fitness'
  UNION ALL SELECT 259, 'Super Gold Gym', 'fitness'
  UNION ALL SELECT 370, 'Danish Air Services Travels and Tours', 'transport'
  UNION ALL SELECT 129, 'Shah Travel Services', 'transport'
  UNION ALL SELECT 270, 'Travel & Tour Services Dera Ismail Khan', 'transport'
) m ON m.id = b.id AND b.name = m.name COLLATE utf8mb4_unicode_ci AND b.category = 'other'
-- a listing moved to "Other" before moves on from there; one the admin put back in "Other" stays
ON DUPLICATE KEY UPDATE applied = IF(listing_moves.new_category = 'other', 0, applied), new_category = IF(listing_moves.new_category = 'other', VALUES(new_category), listing_moves.new_category);
UPDATE businesses b JOIN listing_moves m ON m.business_id = b.id AND m.applied = 0
SET b.category = m.new_category, b.updated_at = b.updated_at, m.applied = 1;

-- A few checked details for each type of business (src/details.php), and helpers who phone or visit (2026-12-27).
CREATE TABLE IF NOT EXISTS business_details (
  business_id INT UNSIGNED NOT NULL,
  field VARCHAR(20) NOT NULL,
  value VARCHAR(100) NOT NULL,
  PRIMARY KEY (business_id, field, value),
  INDEX (field, value),
  FOREIGN KEY (business_id) REFERENCES businesses(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
ALTER TABLE businesses ADD COLUMN IF NOT EXISTS checked_at DATETIME NULL;
ALTER TABLE businesses ADD COLUMN IF NOT EXISTS checked_how ENUM('phone','visit','owner') NULL;
ALTER TABLE businesses ADD COLUMN IF NOT EXISTS checked_by INT UNSIGNED NULL;
ALTER TABLE businesses ADD COLUMN IF NOT EXISTS later_until DATE NULL; -- "No answer, later": at the end of the helpers' list until this day
ALTER TABLE businesses ADD CONSTRAINT businesses_checked_by FOREIGN KEY IF NOT EXISTS (checked_by) REFERENCES users(id) ON DELETE SET NULL;
ALTER TABLE users ADD COLUMN IF NOT EXISTS listings_helper TINYINT(1) NOT NULL DEFAULT 0;
ALTER TABLE suggestions ADD COLUMN IF NOT EXISTS user_id INT UNSIGNED NULL; -- the helper who sent it; NULL for visitors
ALTER TABLE suggestions ADD CONSTRAINT suggestions_user FOREIGN KEY IF NOT EXISTS (user_id) REFERENCES users(id) ON DELETE SET NULL;

-- Calendar (2026-12-28): Islamic months as announced by Ruet-e-Hilal (src/hijri.php), and public holidays (src/calendar.php).
CREATE TABLE IF NOT EXISTS hijri_months (
  hy SMALLINT UNSIGNED NOT NULL,
  hm TINYINT UNSIGNED NOT NULL,
  starts_on DATE NOT NULL UNIQUE,
  PRIMARY KEY (hy, hm)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE IF NOT EXISTS public_holidays (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  name_en VARCHAR(80) NOT NULL,
  name_ur VARCHAR(80) NOT NULL,
  starts_on DATE NOT NULL,
  ends_on DATE NOT NULL,
  INDEX (starts_on)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

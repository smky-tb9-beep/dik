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

INSERT IGNORE INTO mandi_items (name_en, name_ur, unit_en, unit_ur, sort) VALUES
 ('Tomato','ٹماٹر','kg','کلو',10), ('Onion','پیاز','kg','کلو',20), ('Potato','آلو','kg','کلو',30),
 ('Wheat flour','آٹا','20 kg','20 کلو',40), ('Sugar','چینی','kg','کلو',50), ('Ghee','گھی','kg','کلو',60),
 ('Rice','چاول','kg','کلو',70), ('Dal chana','دال چنا','kg','کلو',80), ('Chicken','مرغی','kg','کلو',90),
 ('Beef','گائے کا گوشت','kg','کلو',100), ('Mutton','بکرے کا گوشت','kg','کلو',110), ('Milk','دودھ','litre','لیٹر',120),
 ('Eggs','انڈے','dozen','درجن',130), ('Apples','سیب','kg','کلو',140), ('Bananas','کیلے','dozen','درجن',150);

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

-- AI answers saved before the 2026-12-26 accuracy fixes may be wrong; they are only a 7-day cache. Pinned answers stay.
DELETE FROM ai_answers WHERE pinned = 0 AND created_at < '2026-12-27 12:00:00';

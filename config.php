<?php
date_default_timezone_set('Asia/Karachi');

define('DB_HOST', getenv('DB_HOST') ?: '127.0.0.1');
define('DB_PORT', getenv('DB_PORT') ?: '3307'); // project-only MariaDB, see start-db.bat
define('DB_NAME', getenv('DB_NAME') ?: 'dis');
define('DB_USER', getenv('DB_USER') ?: 'root');
define('DB_PASS', getenv('DB_PASS') ?: '');

// Public base URL, used in emails. Mail: set MAIL_HOST etc. to send via SMTP; otherwise mail goes to storage/mail.log.
define('APP_URL', rtrim(getenv('APP_URL') ?: 'http://localhost/DIS/public', '/'));
define('MAIL_HOST', getenv('MAIL_HOST') ?: '');
define('MAIL_PORT', (int)(getenv('MAIL_PORT') ?: 587));
define('MAIL_USER', getenv('MAIL_USER') ?: '');
define('MAIL_PASS', getenv('MAIL_PASS') ?: '');
define('MAIL_FROM', getenv('MAIL_FROM') ?: (MAIL_USER ?: 'no-reply@example.com')); // most SMTP hosts require From = the login
// Shown on the privacy page for data questions. Leave empty to hide it; set it before launch.
define('CONTACT_EMAIL', getenv('CONTACT_EMAIL') ?: '');
defined('MAIL_LOG') || define('MAIL_LOG', __DIR__ . '/storage/mail.log');
// Secret used to hash visitor IPs/sessions for rate limits. Set APP_SECRET on the real server.
define('APP_SECRET', getenv('APP_SECRET') ?: 'dev-only-change-me');
// Optional AI fallback (Cloudflare Workers AI). Off while AI_TOKEN is empty. Put the token in env or in
// storage/secrets.php (git-ignored, outside public/), never in this file.
if (!defined('AI_TOKEN') && is_file(__DIR__ . '/storage/secrets.php')) require_once __DIR__ . '/storage/secrets.php';
defined('AI_ACCOUNT') || define('AI_ACCOUNT', getenv('AI_ACCOUNT') ?: '');
defined('AI_TOKEN') || define('AI_TOKEN', getenv('AI_TOKEN') ?: '');
// Best of the free-plan models tested 2026-12-13 for Urdu / Roman Urdu: correct facts, same script, ~2s.
defined('AI_MODEL') || define('AI_MODEL', getenv('AI_MODEL') ?: '@cf/meta/llama-3.3-70b-instruct-fp8-fast');
// Free plan = 10,000 neurons/day; one AI answer is ~20-30, so 250 requests leave room for voice.
defined('AI_DAILY_CAP') || define('AI_DAILY_CAP', (int)(getenv('AI_DAILY_CAP') ?: 250));
define('AI_CACHE_DAYS', (int)(getenv('AI_CACHE_DAYS') ?: 7));
// Optional Azure Neural TTS for natural Pakistani Urdu (ur-PK-UzmaNeural) & English on all browsers.
defined('TTS_KEY') || define('TTS_KEY', getenv('TTS_KEY') ?: '');
defined('TTS_REGION') || define('TTS_REGION', getenv('TTS_REGION') ?: 'eastus');
define('SITE_NAME', 'Apna Dera');
define('DIK_LAT', 31.8313);
define('DIK_LNG', 70.9017);
define('OSM_BBOX', '31.75,70.80,31.92,71.00'); // south,west,north,east

defined('CACHE_DIR') || define('CACHE_DIR', __DIR__ . '/storage/cache');
defined('PROOF_DIR') || define('PROOF_DIR', __DIR__ . '/storage/proofs');
defined('PHOTO_DIR') || define('PHOTO_DIR', __DIR__ . '/storage/photos'); // public listing photos, served by photo.php
defined('UPLOAD_TEST_MODE') || define('UPLOAD_TEST_MODE', false);

define('CATEGORIES', [
    'doctor' => 'Doctors & Clinics', 'hospital' => 'Hospitals', 'pharmacy' => 'Pharmacies',
    'school' => 'Schools', 'college' => 'Colleges & Universities', 'bank' => 'Banks',
    'restaurant' => 'Restaurants & Cafes', 'grocery' => 'Grocery & General Stores',
    'clothing' => 'Clothing & Tailors', 'mobile' => 'Mobile Shops', 'electronics' => 'Electronics',
    'hardware' => 'Hardware', 'beauty' => 'Beauty & Salons', 'mosque' => 'Mosques',
    'government' => 'Government Offices', 'transport' => 'Transport, Travel & Fuel', 'hotel' => 'Hotels',
    'hall' => 'Marriage Halls', 'vehicle' => 'Vehicles & Spare Parts', 'property' => 'Property & Construction',
    'printing' => 'Printing & Photos', 'solar' => 'Solar', 'fitness' => 'Gyms, Sports & Parks',
    'other' => 'Other',
]);

if (session_status() === PHP_SESSION_NONE && PHP_SAPI !== 'cli') {
    $isHttps = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') || (($_SERVER['SERVER_PORT'] ?? '') == 443);
    session_start(['cookie_httponly' => true, 'cookie_samesite' => 'Lax', 'cookie_secure' => $isHttps]);
}

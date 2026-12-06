<?php
/**
 * KisaanSetu Application Configuration (Example)
 * Copy to config.php and fill in MySQL credentials, or open setup.php on first run.
 */

if (realpath((string)($_SERVER['SCRIPT_FILENAME'] ?? '')) === __FILE__) {
    http_response_code(403);
    exit;
}

date_default_timezone_set('Asia/Kolkata');

define('APP_NAME', 'KisaanSetu');
define('APP_TAGLINE', 'Direct Farm-to-Buyer Agricultural Marketplace');

// Database Driver: 'mysql', 'sqlite', or 'auto' (uses MySQL when DB_NAME & DB_USER are set, else SQLite)
define('DB_DRIVER', 'auto');

// MySQL Configuration
define('DB_HOST', 'localhost');
define('DB_PORT', '3306');
define('DB_NAME', '');
define('DB_USER', '');
define('DB_PASS', '');

// SQLite Fallback Path
define('SQLITE_PATH', __DIR__ . '/data/kisaansetu.sqlite');

// Upload settings
define('UPLOAD_DIR', __DIR__ . '/uploads');
define('MAX_UPLOAD_BYTES', 3 * 1024 * 1024); // 3 MB

if (session_status() === PHP_SESSION_NONE) {
    ini_set('session.cookie_httponly', '1');
    ini_set('session.use_strict_mode', '1');
    session_start();
}

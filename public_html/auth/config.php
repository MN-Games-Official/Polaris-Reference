<?php
// Database and encryption configuration
// Update these values for your environment.

define('DB_HOST', 'localhost');
define('DB_PORT', '3306');
define('DB_NAME', 'NolanI_appcenter');
define('DB_USER', 'NolanI_appuser');
define('DB_PASS', 'PolarONE4030#');

// MASTER_KEY used for encrypting sensitive fields (must be 32 bytes, hex encoded).
// Generate with (cli): php -r "echo bin2hex(random_bytes(32));"
// Example: define('MASTER_KEY_HEX', 'd0a1...');
// WARNING: Keep this key secret and consistent across deployments.
define('MASTER_KEY_HEX', '80c4a703bcd6e5a0be49378b7913734d9f9d4977ec251eaa13259d4e55a36673');

// Application settings
define('APP_NAME', 'PolarisONE');
define('APP_HOST', $_SERVER['HTTP_HOST'] ?? 'localhost');
define('BASE_URL', (isset($_SERVER['REQUEST_SCHEME']) ? $_SERVER['REQUEST_SCHEME'] : 'https') . '://' . APP_HOST);

// Token expiry windows
define('VERIFY_CODE_EXPIRY', 60 * 60); // seconds (1 hour)
define('RESET_TOKEN_EXPIRY', 60 * 60); // seconds (1 hour)
define('API_KEY_LENGTH_BYTES', 128); // 128 bytes -> 256 hex chars

// Validate MASTER_KEY length
if (!defined('MASTER_KEY_HEX') || strlen(MASTER_KEY_HEX) !== 64) {
    // For safety: we don't die here, but log a warning.
    error_log('MASTER_KEY_HEX is not set or invalid length (expected 64 hex chars). Please set a 32-byte key in config.php');
}

// CSRF token name
define('CSRF_SESSION_KEY', 'csrf_token');

// Start session if not already
if (session_status() !== PHP_SESSION_ACTIVE) {
    session_start();
}
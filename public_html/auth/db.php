<?php
require_once __DIR__ . '/config.php';
// Helpers for debug logging
@require_once __DIR__ . '/../../private/src/Helpers.php';

// Extra debug helper to avoid failing if debug_log isn't present
if (!function_exists('dbg')) {
    function dbg($tag, $data = null) {
        if (function_exists('debug_log')) {
            debug_log('[db.php] ' . $tag, $data);
        } else {
            error_log('[db.php] ' . $tag . ' ' . (is_scalar($data) ? $data : json_encode($data)));
        }
    }
}

function get_pdo() {
    static $pdo = null;
    if ($pdo) return $pdo;
    $dsn = "mysql:host=" . DB_HOST . ";port=" . DB_PORT . ";dbname=" . DB_NAME . ";charset=utf8mb4";
    $options = [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false,
    ];

    // Extensive debug: log connection attempt details (mask password)
    $dbgDsn = $dsn;
    $dbgCfg = ['host' => DB_HOST, 'port' => DB_PORT, 'db' => DB_NAME, 'user' => DB_USER, 'pass' => '***REDACTED***'];
    dbg('get_pdo.attempt', ['dsn' => $dbgDsn, 'opts' => $options, 'cfg' => $dbgCfg, 'trace' => debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS, 5)]);

    // Attempt to (re)create PDO and verify the connection is alive.
    try {
        $pdo = new PDO($dsn, DB_USER, DB_PASS, $options);
        // quick ping
        $start = microtime(true);
        $pdo->query('SELECT 1');
        $elapsed = round((microtime(true) - $start) * 1000, 2);
        dbg('get_pdo.connected', ['elapsed_ms' => $elapsed]);
        return $pdo;
    } catch (PDOException $e) {
        dbg('get_pdo.failed1', ['message' => $e->getMessage(), 'code' => $e->getCode(), 'trace' => $e->getTraceAsString()]);
        // Try one more time before failing
        try {
            dbg('get_pdo.retrying', ['attempt' => 2]);
            $pdo = new PDO($dsn, DB_USER, DB_PASS, $options);
            $pdo->query('SELECT 1');
            dbg('get_pdo.connected_on_retry', []);
            return $pdo;
        } catch (PDOException $e2) {
            dbg('get_pdo.failed2', ['message' => $e2->getMessage(), 'code' => $e2->getCode(), 'trace' => $e2->getTraceAsString()]);
            // Rethrow so callers handle the fatal error as before
            throw $e2;
        }
    }
}
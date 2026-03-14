<?php
// Helpers.php - central, safe helper functions used across the app.
// Functions are declared only if they do not already exist to avoid redeclare errors.
// This file includes CORS helpers, JSON helpers, safe file JSON persistence, and logging.
//
// NOTE: Keep this as the canonical helper file and remove duplicate helpers elsewhere.

if (!function_exists('generateId')) {
    /**
     * Generate a unique ID (32 hex chars)
     *
     * @return string
     */
    function generateId(): string
    {
        try {
            return bin2hex(random_bytes(16));
        } catch (Throwable $e) {
            // Fallback to less-ideal but deterministic id if random_bytes fails
            return bin2hex(sha1(uniqid((string)mt_rand(), true)));
        }
    }
}

if (!function_exists('rank_getRolesMap')) {
    /**
     * Wrapper to retrieve roles map using a raw Roblox API key.
     * Returns an associative map of rank => roleId or empty array on failure.
     */
    function rank_getRolesMap(string $apiKey, int $groupId): array
    {
        try {
            require_once __DIR__ . '/PromotionService.php';
            $svc = new \PromotionService($apiKey);
            return $svc->getRolesMap($groupId) ?: [];
        } catch (Throwable $e) {
            app_log('rank_getRolesMap failed: ' . $e->getMessage());
            return [];
        }
    }
}

if (!function_exists('promoteUserWithKey')) {
    /**
     * Promote a user using a raw Roblox API key.
     * Returns the PromotionService result array or ['success'=>false,'message'=>...] on error.
     */
    function promoteUserWithKey(string $apiKey, int $groupId, int $userId, $targetRank): array
    {
        try {
            require_once __DIR__ . '/PromotionService.php';
            $svc = new \PromotionService($apiKey);
            return $svc->promoteUser($groupId, $userId, $targetRank);
        } catch (Throwable $e) {
            app_log('promoteUserWithKey failed: ' . $e->getMessage());
            return ['success' => false, 'message' => 'Promotion error: ' . $e->getMessage()];
        }
    }
}

if (!function_exists('sanitize')) {
    /**
     * Sanitize input string for safe HTML output / basic input trimming.
     *
     * @param mixed $input
     * @return mixed If input is array, recursively sanitize; otherwise sanitized string
     */
    function sanitize($input)
    {
        if (is_array($input)) {
            $out = [];
            foreach ($input as $k => $v) {
                $out[$k] = sanitize($v);
            }
            return $out;
        }
        if ($input === null) return '';
        return htmlspecialchars(trim((string)$input), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }
}

if (!function_exists('app_log')) {
    /**
     * app_log - best-effort application logging to public_html/logs/app_errors.log
     * Always non-fatal.
     *
     * @param string $message
     * @param string|null $context
     * @return void
     */
    function app_log(string $message, string $context = null): void
    {
        $basePublic = __DIR__ . '/../../public_html';
        $logDir = $basePublic . '/logs';
        if (!is_dir($logDir)) {
            @mkdir($logDir, 0750, true);
        }
        $file = $logDir . '/app_errors.log';
        $line = '[' . date('c') . '] ' . $message;
        if ($context) $line .= ' | ' . $context;
        @file_put_contents($file, $line . PHP_EOL, FILE_APPEND | LOCK_EX);
        // Also write to PHP error log
        error_log($line);
    }
}

if (!function_exists('debug_log')) {
    /**
     * Write detailed debug messages to `public_html/auth/rank_debug.log` for troubleshooting.
     * Non-fatal and best-effort; falls back to `app_log` and `error_log` if necessary.
     *
     * @param string $message
     * @param mixed $context
     * @return void
     */
    function debug_log(string $message, $context = null): void
    {
        $basePublic = __DIR__ . '/../../public_html';
        $logDir = $basePublic . '/auth';
        if (!is_dir($logDir)) {
            @mkdir($logDir, 0750, true);
        }
        $file = $logDir . '/rank_debug.log';
        $line = '[' . date('c') . '] ' . $message;
        if ($context !== null) {
            $ctx = is_string($context) ? $context : @json_encode($context, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            $line .= ' | ' . $ctx;
        }
        @file_put_contents($file, $line . PHP_EOL, FILE_APPEND | LOCK_EX);
        // Also mirror to the general app log and php error log for visibility
        app_log($message, is_string($context) ? $context : (is_scalar($context) ? (string)$context : json_encode($context, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)));
        error_log($line);
    }
}

if (!function_exists('jsonResponse')) {
    /**
     * Return JSON response and exit.
     *
     * @param mixed $data
     * @param int $status
     * @return void (exits)
     */
    function jsonResponse($data, int $status = 200): void
    {
        if (!headers_sent()) {
            http_response_code($status);
            header('Content-Type: application/json; charset=utf-8');
        }
        $pretty = (bool) (getenv('APP_DEBUG') ?: getenv('DEBUG') ?: false);
        $jsonFlags = JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE;
        if ($pretty) $jsonFlags |= JSON_PRETTY_PRINT;

        try {
            // JSON_THROW_ON_ERROR available on newer PHP; suppress if not defined
            if (defined('JSON_THROW_ON_ERROR')) {
                echo json_encode($data, $jsonFlags | JSON_THROW_ON_ERROR);
            } else {
                echo json_encode($data, $jsonFlags);
            }
        } catch (Throwable $e) {
            app_log("jsonResponse: json_encode failed: " . $e->getMessage(), json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
            echo json_encode(['error' => 'Internal server error'], JSON_UNESCAPED_SLASHES);
        }
        exit(0);
    }
}

if (!function_exists('jsonError')) {
    /**
     * Convenience error response and exit.
     *
     * @param string $message
     * @param int $status
     * @return void
     */
    function jsonError(string $message, int $status = 400): void
    {
        jsonResponse(['error' => $message], $status);
    }
}

if (!function_exists('loadJson')) {
    /**
     * Load JSON file from disk, return decoded data or null on failure.
     *
     * @param string $path
     * @return mixed|null
     */
    function loadJson(string $path)
    {
        if (!file_exists($path)) {
            return null;
        }
        $content = @file_get_contents($path);
        if ($content === false) return null;
        $decoded = json_decode($content, true);
        if (json_last_error() !== JSON_ERROR_NONE) {
            app_log("loadJson: json_decode error for {$path}: " . json_last_error_msg());
            return null;
        }
        return $decoded;
    }
}

if (!function_exists('saveJson')) {
    /**
     * Save JSON to disk atomically. Returns true on success.
     *
     * @param string $path
     * @param mixed $data
     * @return bool
     */
    function saveJson(string $path, $data): bool
    {
        $dir = dirname($path);
        if (!is_dir($dir)) {
            if (!@mkdir($dir, 0755, true)) {
                app_log("saveJson: failed to create directory {$dir}");
                return false;
            }
        }
        $json = json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT);
        if ($json === false) {
            app_log("saveJson: json_encode failed for path {$path}");
            return false;
        }
        $tmp = $path . '.tmp.' . generateId();
        $ok = @file_put_contents($tmp, $json, LOCK_EX) !== false;
        if ($ok) {
            $ok = @rename($tmp, $path);
            if (!$ok) {
                @unlink($tmp);
                app_log("saveJson: rename failed from {$tmp} to {$path}");
            }
        } else {
            @unlink($tmp);
            app_log("saveJson: write to temp file failed: {$tmp}");
        }
        return (bool)$ok;
    }
}

if (!function_exists('validateRequired')) {
    /**
     * Validate required fields are present and non-empty.
     *
     * @param array $params
     * @param array $required
     * @return true|string True if valid, otherwise error message string
     */
    function validateRequired(array $params, array $required)
    {
        foreach ($required as $field) {
            if (!array_key_exists($field, $params)) {
                return "Missing required field: {$field}";
            }
            $value = $params[$field];
            if (is_array($value)) {
                if (empty($value)) {
                    return "Missing required field: {$field}";
                }
            } else {
                if ($value === null) return "Missing required field: {$field}";
                if (is_string($value) && trim($value) === '') return "Missing required field: {$field}";
            }
        }
        return true;
    }
}

if (!function_exists('setCorsHeaders')) {
    /**
     * Set CORS headers used by the app (lightweight).
     * Use CORS_ALLOWED_ORIGIN in env to lock origin; if '*' is used, credentials header is not sent.
     *
     * @return void
     */
    function setCorsHeaders(): void
    {
        // Determine allowed origin (env override recommended)
        $allowed = getenv('CORS_ALLOWED_ORIGIN') ?: (isset($_SERVER['HTTP_ORIGIN']) ? $_SERVER['HTTP_ORIGIN'] : '*');

        if ($allowed === '*') {
            header('Access-Control-Allow-Origin: *');
        } else {
            header('Access-Control-Allow-Origin: ' . $allowed);
            header('Access-Control-Allow-Credentials: true');
        }

        header('Access-Control-Allow-Methods: GET, POST, OPTIONS');
        header('Access-Control-Allow-Headers: Content-Type, X-Requested-With, X-Api-Key, Authorization');
        header('Access-Control-Expose-Headers: Content-Length, X-Request-Id');

        if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
            http_response_code(204);
            exit(0);
        }
    }
}


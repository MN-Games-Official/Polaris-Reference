<?php
declare(strict_types=1);
// estimate.php
// Always-DEBUG version: logs detailed diagnostic info to estimate_debug.log
// Redacts ABACUS_AI_API_KEY and truncates image data when logging.
error_reporting(E_ALL);
// Display all errors on the web page
ini_set('display_errors', '1');
ini_set('display_startup_errors', '1');

header('Content-Type: application/json; charset=utf-8');
// ---------- Configuration ----------
const LOG_FILE = __DIR__ . '/estimate_debug.log';
const LOG_MAX_SNIPPET = 200; // characters to keep from data URL for logs
// -----------------------------------

$jobDir = __DIR__ . '/jobs/';
if (!is_dir($jobDir)) {
    mkdir($jobDir, 0755, true);
}

if (isset($_GET['job_id'])) {
    $jobId = $_GET['job_id'];
    $jobFile = $jobDir . $jobId . '.json';
    if (!file_exists($jobFile)) {
        http_response_code(404);
        echo json_encode(['error' => 'Job not found']);
        exit;
    }
    $jobData = json_decode(file_get_contents($jobFile), true);
    if (!$jobData) {
        http_response_code(500);
        echo json_encode(['error' => 'Invalid job data']);
        exit;
    }
    // If delete requested, remove temp files and job file
    if (isset($_GET['delete']) && ($_GET['delete'] == '1' || $_GET['delete'] === 'true')) {
        $deleted = [];
        $errors = [];
        if (!empty($jobData['temp_files']) && is_array($jobData['temp_files'])) {
            foreach ($jobData['temp_files'] as $tf) {
                if ($tf && file_exists($tf)) {
                    if (@unlink($tf)) {
                        $deleted[] = $tf;
                    } else {
                        $errors[] = $tf;
                    }
                }
            }
        }
        // remove job file
        $ok = @unlink($jobFile);
        echo json_encode(['deleted' => $deleted, 'errors' => $errors, 'job_removed' => $ok]);
        exit;
    }
    echo json_encode($jobData);
    exit;
}

function safe_getenv(string $name): ?string {
    $v = getenv($name);
    return ($v === false) ? null : $v;
}

// Fallback for getallheaders() on non-Apache
function get_request_headers(): array {
    if (function_exists('getallheaders')) {
        return getallheaders();
    }
    $headers = [];
    foreach ($_SERVER as $name => $value) {
        if (substr($name, 0, 5) === 'HTTP_') {
            $h = str_replace(' ', '-', ucwords(strtolower(str_replace('_', ' ', substr($name, 5)))));
            $headers[$h] = $value;
        }
    }
    return $headers;
}

function redact_api_key_in_string(string $s, ?string $apiKey): string {
    if (!$apiKey) return $s;
    $safe = str_replace($apiKey, str_repeat('*', max(4, strlen($apiKey))), $s);
    $safe = str_replace('Bearer ' . $apiKey, 'Bearer ' . str_repeat('*', max(4, strlen($apiKey))), $safe);
    return $safe;
}

function truncate_image_data_url(string $dataUrl): string {
    // keep prefix and a snippet, do not store full base64
    if (strpos($dataUrl, 'data:') !== 0) {
        return substr($dataUrl, 0, LOG_MAX_SNIPPET) . (strlen($dataUrl) > LOG_MAX_SNIPPET ? '...[truncated]' : '');
    }
    $commaPos = strpos($dataUrl, ',');
    $prefix = $commaPos !== false ? substr($dataUrl, 0, $commaPos + 1) : '';
    $remainLen = strlen($dataUrl) - strlen($prefix);
    $snippet = substr($dataUrl, 0, min(strlen($dataUrl), LOG_MAX_SNIPPET));
    return $prefix . substr($dataUrl, $commaPos + 1, 50) . '...[base64 len=' . $remainLen . ']';
}

function append_log(array $entry): void {
    $encoded = json_encode($entry, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
    if ($encoded === false) {
        // fallback: write a minimal message
        $encoded = json_encode(['ts' => date('c'), 'message' => 'log json_encode failed']);
    }
    // Write atomically with lock
    @file_put_contents(LOG_FILE, $encoded . PHP_EOL . str_repeat('-', 80) . PHP_EOL, FILE_APPEND | LOCK_EX);
}

// ----------------- Start processing -----------------
$ts = date('c');
$clientIp = $_SERVER['REMOTE_ADDR'] ?? 'unknown';
$uri = $_SERVER['REQUEST_URI'] ?? '';
$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
$headers = get_request_headers();
$phpVersion = phpversion();
$sapi = php_sapi_name();
// removed api key fallback

// Always collect debug info (user explicitly wanted that)
$logEntry = [
    'ts' => $ts,
    'client_ip' => $clientIp,
    'uri' => $uri,
    'method' => $method,
    'php_version' => $phpVersion,
    'sapi' => $sapi,
    'headers' => $headers,
    'server' => [
        'host' => $_SERVER['HTTP_HOST'] ?? null,
        'origin' => $_SERVER['HTTP_ORIGIN'] ?? null,
        'user_agent' => $_SERVER['HTTP_USER_AGENT'] ?? null,
        'remote_addr' => $_SERVER['REMOTE_ADDR'] ?? null,
    ],
];

// Read body
$raw = file_get_contents('php://input');
$logEntry['raw_body_length'] = is_string($raw) ? strlen($raw) : 0;

// Try to decode JSON request (it's expected)
$input = null;
if ($raw) {
    $input = json_decode($raw, true);
    $logEntry['json_parse_error'] = (json_last_error() === JSON_ERROR_NONE) ? null : json_last_error_msg();
} else {
    $logEntry['note'] = 'empty request body';
}

// Sanitize and attach a safe copy of the input for debugging
$sanitizedInput = null;
if (is_array($input)) {
    $sanitizedInput = $input;
    // truncate any image data URLs for logs
    if (isset($sanitizedInput['image']) && is_string($sanitizedInput['image'])) {
        $sanitizedInput['image'] = truncate_image_data_url($sanitizedInput['image']);
    }
    if (isset($sanitizedInput['images']) && is_array($sanitizedInput['images'])) {
        $sanitizedInput['images'] = array_map(function($it) {
            return is_string($it) ? truncate_image_data_url($it) : $it;
        }, $sanitizedInput['images']);
    }
    if (isset($sanitizedInput['api_key'])) {
        $sanitizedInput['api_key'] = '***REDACTED***';
    }
} elseif ($raw) {
    $sanitizedInput = ['raw' => substr($raw, 0, 200) . (strlen($raw) > 200 ? '...[truncated]' : '')];
}
$logEntry['request_input'] = $sanitizedInput;

// Get API key early for logging
$apiKey = safe_getenv('ABACUS_AI_API_KEY') ?? "s2_1f4ddd8d932e4f26adbc3d4741cc0e96";

// Redact sensitive strings inside headers for logging
$redactedHeaders = [];
foreach ($headers as $k => $v) {
    $redactedHeaders[$k] = redact_api_key_in_string((string)$v, $apiKey);
}
$logEntry['redacted_headers'] = $redactedHeaders;

// Prepare to proceed and validate: accept either single image or array of images
if (!is_array($input) || (!isset($input['image']) && !isset($input['images']))) {
    $logEntry['error'] = 'Missing image(s) in JSON body';
    append_log($logEntry);
    http_response_code(400);
    echo json_encode(['error' => 'Missing "image" or "images" field in JSON body', 'logged' => true]);
    exit;
}

$images = [];
if (isset($input['image']) && is_string($input['image'])) {
    $images[] = $input['image'];
}
if (isset($input['images']) && is_array($input['images'])) {
    foreach ($input['images'] as $it) {
        if (is_string($it)) $images[] = $it;
    }
}

if (count($images) === 0) {
    $logEntry['error'] = 'No valid image data found';
    append_log($logEntry);
    http_response_code(400);
    echo json_encode(['error' => 'No valid image data found', 'logged' => true]);
    exit;
}

if (!$apiKey) {
    $logEntry['error'] = 'ABACUS_AI_API_KEY not configured';
    append_log($logEntry);
    http_response_code(500);
    echo json_encode(['error' => 'Server misconfiguration: ABACUS_AI_API_KEY not set', 'logged' => true]);
    exit;
}

// Save image to server and get URL
// Save all images and collect URLs
$tempDir = __DIR__ . '/temp_images/';
if (!is_dir($tempDir)) {
    mkdir($tempDir, 0755, true);
}
$tempFiles = [];
foreach ($images as $imageData) {
    if (strpos($imageData, 'data:image') !== 0) {
        $logEntry['error'] = 'image field not a data URL';
        $logEntry['image_prefix'] = substr($imageData, 0, 200);
        append_log($logEntry);
        http_response_code(400);
        echo json_encode(['error' => 'image must be a data URL (data:image/...)', 'logged' => true]);
        exit;
    }
    $parts = explode(',', $imageData, 2);
    if (count($parts) !== 2) {
        $logEntry['error'] = 'Invalid data URL format';
        append_log($logEntry);
        http_response_code(400);
        echo json_encode(['error' => 'Invalid image data URL', 'logged' => true]);
        exit;
    }
    $mime = substr($parts[0], 5);
    $base64 = $parts[1];
    $data = base64_decode($base64, true);
    if ($data === false) {
        $logEntry['error'] = 'Invalid base64 in data URL';
        append_log($logEntry);
        http_response_code(400);
        echo json_encode(['error' => 'Invalid image data', 'logged' => true]);
        exit;
    }
    // Determine extension
    $ext = 'png';
    if (strpos($mime, 'jpeg') !== false || strpos($mime, 'jpg') !== false) {
        $ext = 'jpg';
    } elseif (strpos($mime, 'png') !== false) {
        $ext = 'png';
    } elseif (strpos($mime, 'gif') !== false) {
        $ext = 'gif';
    } elseif (strpos($mime, 'webp') !== false) {
        $ext = 'webp';
    }
    $filename = uniqid('img_', true) . '.' . $ext;
    $filepath = $tempDir . $filename;
    if (file_put_contents($filepath, $data) === false) {
        $logEntry['error'] = 'Failed to save image file';
        append_log($logEntry);
        http_response_code(500);
        echo json_encode(['error' => 'Failed to process image', 'logged' => true]);
        exit;
    }
    $tempFiles[] = $filepath;
}
// Fixed base URL for temp images — accessible by the external AI API
$imageBaseUrl = 'http://astroyds.com:3012/temp_images/';
// Build public image URLs from temp file basenames
$imageUrls = array_map(fn($p) => $imageBaseUrl . basename($p), $tempFiles);
// Create job and start background processing
$jobId = uniqid('job_', true);
$jobData = [
    'job_id' => $jobId,
    'status' => 'processing',
    'api_key' => $apiKey,
    'image_base_url' => $imageBaseUrl,
    'image_urls' => $imageUrls,
    'temp_files' => $tempFiles,
    'created_at' => date('c')
];
$jobFile = $jobDir . $jobId . '.json';
file_put_contents($jobFile, json_encode($jobData));
// Start background process using local PHP server address
$localPort = $_SERVER['SERVER_PORT'] ?? '3005';
$ch = curl_init('http://127.0.0.1:' . $localPort . '/process_estimate.php');
curl_setopt($ch, CURLOPT_POST, true);
curl_setopt($ch, CURLOPT_POSTFIELDS, ['job_id' => $jobId]);
curl_setopt($ch, CURLOPT_TIMEOUT, 1);
curl_setopt($ch, CURLOPT_RETURNTRANSFER, false);
curl_exec($ch);
curl_close($ch);
// Return job id
echo json_encode(['job_id' => $jobId, 'status' => 'processing']);
exit;
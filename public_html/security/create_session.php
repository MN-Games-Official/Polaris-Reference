<?php
declare(strict_types=1);
// create_session.php
// Creates a verification session with complex ID and 15-minute expiry

header('Content-Type: application/json');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: POST');
header('Access-Control-Allow-Headers: Content-Type');

// Enable error reporting for debugging
error_reporting(E_ALL);
ini_set('display_errors', 1);
ini_set('log_errors', 1);
ini_set('error_log', __DIR__ . '/debug.log');

// Debug logging function
function debug_log($message, $data = null) {
    $timestamp = date('Y-m-d H:i:s');
    $logMessage = "[$timestamp] $message";
    if ($data !== null) {
        $logMessage .= " - " . json_encode($data);
    }
    error_log($logMessage);
    file_put_contents(__DIR__ . '/session_debug.log', $logMessage . "\n", FILE_APPEND);
}

debug_log("=== SESSION CREATION STARTED ===");
debug_log("Request method", $_SERVER['REQUEST_METHOD']);
debug_log("Raw input", file_get_contents('php://input'));

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    debug_log("ERROR: Method not allowed", $_SERVER['REQUEST_METHOD']);
    http_response_code(405);
    echo json_encode(['error' => 'Method not allowed']);
    exit;
}

$input = json_decode(file_get_contents('php://input'), true);
debug_log("Decoded input", $input);

if (!$input || !isset($input['identifier'])) {
    debug_log("ERROR: Invalid input", $input);
    http_response_code(400);
    echo json_encode(['error' => 'Invalid input']);
    exit;
}

$identifier = trim($input['identifier']);
debug_log("Identifier after trim", $identifier);

if (empty($identifier) || strlen($identifier) > 100) {
    debug_log("ERROR: Invalid identifier", ['identifier' => $identifier, 'length' => strlen($identifier)]);
    http_response_code(400);
    echo json_encode(['error' => 'Invalid identifier']);
    exit;
}

// Generate complex 164-character verification ID
function generateComplexId(): string {
    $chars = 'ABCDEFGHIJKLMNOPQRSTUVWXYZabcdefghijklmnopqrstuvwxyz0123456789!@#$%^&*()_+-=[]{}|;:,.<>?';
    $id = '';
    for ($i = 0; $i < 164; $i++) {
        $id .= $chars[random_int(0, strlen($chars) - 1)];
    }
    return $id;
}

// Generate additional security parameters
function generateSecurityParams(): array {
    return [
        'ts' => time(), // timestamp
        'nonce' => bin2hex(random_bytes(16)), // 32-char hex
        'hash' => bin2hex(random_bytes(20)), // 40-char hex
        'sig' => bin2hex(random_bytes(12)), // 24-char hex
        'token' => bin2hex(random_bytes(8)), // 16-char hex
        'seq' => random_int(100000, 999999), // 6-digit number
        'ver' => 'v' . random_int(1, 9) . '.' . random_int(0, 9) . '.' . random_int(0, 9)
    ];
}

$verificationId = generateComplexId();
$sessionToken = bin2hex(random_bytes(16)); // 32-character token for URL
$securityParams = generateSecurityParams();

debug_log("Generated verification ID", substr($verificationId, 0, 50) . "...");
debug_log("Generated session token", $sessionToken);
debug_log("Generated security params", $securityParams);

// Create session data
$sessionData = [
    'id' => $verificationId,
    'token' => $sessionToken,
    'identifier' => $identifier,
    'created_at' => time(),
    'expires_at' => time() + (15 * 60), // 15 minutes
    'security' => $securityParams,
    'status' => 'active',
    'used' => false
];

debug_log("Created session data", $sessionData);

// Build short verification URL with just the token
$verificationUrl = "token=" . urlencode($sessionToken);

debug_log("Generated verification URL", $verificationUrl);

// Path to sessions.json file
$sessionsFile = __DIR__ . '/sessions.json';
debug_log("Sessions file path", $sessionsFile);
debug_log("Sessions file exists", file_exists($sessionsFile));
debug_log("Sessions file writable", is_writable($sessionsFile));
debug_log("Directory writable", is_writable(__DIR__));

// Load existing sessions or create empty array
$sessions = [];
if (file_exists($sessionsFile)) {
    $existingContent = file_get_contents($sessionsFile);
    debug_log("Existing file content length", strlen($existingContent));
    $sessions = json_decode($existingContent, true) ?? [];
    debug_log("Loaded existing sessions count", count($sessions));
} else {
    debug_log("Creating new sessions file");
}

// Add new session
$sessions[$verificationId] = $sessionData;
debug_log("Added session to array, total sessions", count($sessions));

// Save sessions back to file
debug_log("Attempting to save sessions.json");
$result = file_put_contents($sessionsFile, json_encode($sessions, JSON_PRETTY_PRINT));
debug_log("file_put_contents result", $result);

if ($result === false) {
    $error = error_get_last();
    debug_log("ERROR: Failed to write sessions.json", $error);
    error_log("Failed to write sessions.json: " . $error['message']);
    http_response_code(500);
    echo json_encode(['error' => 'Failed to save session', 'debug' => $error]);
    exit;
}

debug_log("Successfully wrote sessions.json, bytes written", $result);

// Verify the file was written correctly
$writtenData = file_get_contents($sessionsFile);
debug_log("Verification: read back file, length", strlen($writtenData));

$decodedData = json_decode($writtenData, true);
debug_log("Verification: JSON decode result", $decodedData !== null ? "success" : "failed");

if ($decodedData === null || !isset($decodedData[$verificationId])) {
    debug_log("ERROR: Session verification failed", [
        'json_error' => json_last_error_msg(),
        'has_session' => isset($decodedData[$verificationId])
    ]);
    error_log("Session verification failed after write");
    http_response_code(500);
    echo json_encode(['error' => 'Failed to save session', 'debug' => 'verification failed']);
    exit;
}

debug_log("Session verification successful");
$response = [
    'success' => true,
    'verification_id' => $verificationId,
    'verification_url' => $verificationUrl,
    'expires_in' => 15 * 60,
    'message' => 'Verification session created successfully'
];

debug_log("Sending success response");
echo json_encode($response);

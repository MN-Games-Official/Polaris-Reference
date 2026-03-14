<?php
declare(strict_types=1);
// validate_session.php
// Validates a verification session

header('Content-Type: application/json');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: POST');
header('Access-Control-Allow-Headers: Content-Type');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['error' => 'Method not allowed']);
    exit;
}

$sessionsFile = __DIR__ . '/sessions.json';

// Load sessions from file
if (!file_exists($sessionsFile)) {
    echo json_encode([
        'valid' => false,
        'error' => 'No sessions file found'
    ]);
    exit;
}

$sessions = json_decode(file_get_contents($sessionsFile), true);
if ($sessions === null) {
    error_log("Failed to decode sessions.json");
    echo json_encode([
        'valid' => false,
        'error' => 'Invalid sessions data'
    ]);
    exit;
}

$input = json_decode(file_get_contents('php://input'), true);
if (!$input || (!isset($input['token']) && !isset($input['vid']))) {
    http_response_code(400);
    echo json_encode(['error' => 'Invalid input']);
    exit;
}

// Check if using token or legacy vid approach
$sessionKey = null;
if (isset($input['token'])) {
    // New token-based approach
    $token = $input['token'];
    // Find session by token
    foreach ($sessions as $vid => $session) {
        if (isset($session['token']) && $session['token'] === $token) {
            $sessionKey = $vid;
            break;
        }
    }
    if (!$sessionKey) {
        echo json_encode([
            'valid' => false,
            'error' => 'Session not found'
        ]);
        exit;
    }
} else {
    // Legacy vid approach
    $vid = $input['vid'];
    $sessionKey = $vid;
}

if (!isset($sessions[$sessionKey])) {
    echo json_encode([
        'valid' => false,
        'error' => 'Session not found'
    ]);
    exit;
}

$session = $sessions[$sessionKey];

// Check if session is expired
$currentTime = time();
if ($currentTime > $session['expires_at']) {
    // Remove expired session
    unset($sessions[$sessionKey]);
    file_put_contents($sessionsFile, json_encode($sessions, JSON_PRETTY_PRINT));
    echo json_encode([
        'valid' => false,
        'error' => 'Session expired'
    ]);
    exit;
}

// Check if session is already used
if ($session['used']) {
    echo json_encode([
        'valid' => false,
        'error' => 'Session already used'
    ]);
    exit;
}

// Validate security parameters if provided (legacy support)
if (isset($input['ts']) && isset($input['nonce']) && isset($input['hash'])) {
    if ($input['ts'] !== $session['security']['ts'] ||
        $input['nonce'] !== $session['security']['nonce'] ||
        $input['hash'] !== $session['security']['hash']) {
        echo json_encode([
            'valid' => false,
            'error' => 'Invalid security parameters'
        ]);
        exit;
    }
}

// Session is valid
echo json_encode([
    'valid' => true,
    'session' => $session
]);
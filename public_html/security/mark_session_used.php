<?php
declare(strict_types=1);
// mark_session_used.php
// Marks a verification session as used

header('Content-Type: application/json');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: POST');
header('Access-Control-Allow-Headers: Content-Type');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['error' => 'Method not allowed']);
    exit;
}

$input = json_decode(file_get_contents('php://input'), true);
if (!$input || !isset($input['session_id'])) {
    http_response_code(400);
    echo json_encode(['error' => 'Invalid input']);
    exit;
}

$sessionId = $input['session_id'];
$sessionsFile = __DIR__ . '/sessions.json';

// Load sessions from file
if (!file_exists($sessionsFile)) {
    http_response_code(404);
    echo json_encode(['error' => 'Sessions file not found']);
    exit;
}

$sessions = json_decode(file_get_contents($sessionsFile), true);
if ($sessions === null) {
    error_log("Failed to decode sessions.json in mark_session_used.php");
    http_response_code(500);
    echo json_encode(['error' => 'Invalid sessions data']);
    exit;
}

if (!isset($sessions[$sessionId])) {
    http_response_code(404);
    echo json_encode(['error' => 'Session not found']);
    exit;
}

// Mark as used
$sessions[$sessionId]['used'] = true;
$sessions[$sessionId]['used_at'] = time();

// Save updated sessions back to file
if (file_put_contents($sessionsFile, json_encode($sessions, JSON_PRETTY_PRINT)) === false) {
    error_log("Failed to write sessions.json in mark_session_used.php");
    http_response_code(500);
    echo json_encode(['error' => 'Failed to update session']);
    exit;
}

echo json_encode([
    'success' => true,
    'message' => 'Session marked as used'
]);
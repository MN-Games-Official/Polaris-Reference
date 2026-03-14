<?php
declare(strict_types=1);
// verify_auth_code.php - Verify authentication code from external application

header('Content-Type: application/json; charset=utf-8');

$authCodesFile = __DIR__ . '/auth_codes.json';

if ($_SERVER['REQUEST_METHOD'] === 'POST' || $_SERVER['REQUEST_METHOD'] === 'GET') {
    // Support both POST and GET for flexibility
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        $input = json_decode(file_get_contents('php://input'), true);
        $code = $input['code'] ?? '';
    } else {
        $code = $_GET['code'] ?? '';
    }
    
    if (!$code) {
        http_response_code(400);
        echo json_encode(['success' => false, 'error' => 'Missing code parameter']);
        exit;
    }
    
    // Read auth codes
    if (!file_exists($authCodesFile)) {
        echo json_encode(['success' => false, 'error' => 'Auth codes file not found']);
        exit;
    }
    
    $data = json_decode(file_get_contents($authCodesFile), true);
    
    if (!isset($data['codes'][$code])) {
        echo json_encode(['success' => false, 'error' => 'Invalid or expired code']);
        exit;
    }
    
    $codeData = $data['codes'][$code];
    
    // Check if code has expired (5 minutes)
    if ($codeData['expires_at'] < time()) {
        echo json_encode(['success' => false, 'error' => 'Code has expired']);
        exit;
    }
    
    // Check if code has already been used
    if ($codeData['used']) {
        echo json_encode(['success' => false, 'error' => 'Code has already been used']);
        exit;
    }
    
    // Mark code as used
    $data['codes'][$code]['used'] = true;
    $data['codes'][$code]['used_at'] = time();
    file_put_contents($authCodesFile, json_encode($data, JSON_PRETTY_PRINT));
    
    // Return success with user info
    echo json_encode([
        'success' => true,
        'verified' => true,
        'username' => $codeData['username'],
        'client_id' => $codeData['client_id'],
        'created_at' => $codeData['created_at'],
        'age_verified' => true
    ]);
} else {
    http_response_code(405);
    echo json_encode(['error' => 'Method not allowed. Use POST or GET.']);
}
?>

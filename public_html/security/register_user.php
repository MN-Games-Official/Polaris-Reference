<?php
declare(strict_types=1);
// register_user.php - Register new user after age verification

header('Content-Type: application/json; charset=utf-8');

$usersFile = __DIR__ . '/user_credentials.json';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $input = json_decode(file_get_contents('php://input'), true);
    
    if (!$input || !isset($input['username']) || !isset($input['password']) || !isset($input['client_id'])) {
        http_response_code(400);
        echo json_encode(['success' => false, 'error' => 'Missing required fields']);
        exit;
    }
    
    $username = $input['username'];
    $password = $input['password'];
    $clientId = $input['client_id'];
    
    // Validate username
    if (strlen($username) < 3 || strlen($username) > 30) {
        echo json_encode(['success' => false, 'error' => 'Username must be between 3 and 30 characters']);
        exit;
    }
    
    // Validate password
    if (strlen($password) < 6) {
        echo json_encode(['success' => false, 'error' => 'Password must be at least 6 characters']);
        exit;
    }
    
    // Read existing users
    if (!file_exists($usersFile)) {
        $users = ['users' => []];
    } else {
        $users = json_decode(file_get_contents($usersFile), true);
        if (!isset($users['users'])) {
            $users['users'] = [];
        }
    }
    
    // Create user key (client_id + username)
    $userKey = $clientId . '_' . $username;
    
    // Check if user already exists for this client
    if (isset($users['users'][$userKey])) {
        echo json_encode(['success' => false, 'error' => 'Username already exists']);
        exit;
    }
    
    // Hash password and store user
    $passwordHash = password_hash($password, PASSWORD_BCRYPT);
    
    $users['users'][$userKey] = [
        'username' => $username,
        'password_hash' => $passwordHash,
        'client_id' => $clientId,
        'created_at' => time(),
        'age_verified' => true
    ];
    
    // Save to file
    if (file_put_contents($usersFile, json_encode($users, JSON_PRETTY_PRINT))) {
        echo json_encode([
            'success' => true,
            'message' => 'User registered successfully'
        ]);
    } else {
        http_response_code(500);
        echo json_encode(['success' => false, 'error' => 'Failed to save user credentials']);
    }
} else {
    http_response_code(405);
    echo json_encode(['error' => 'Method not allowed']);
}
?>

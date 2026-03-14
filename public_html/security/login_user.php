<?php
declare(strict_types=1);
// login_user.php - Authenticate user credentials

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
    
    // Read user credentials
    if (!file_exists($usersFile)) {
        echo json_encode(['success' => false, 'error' => 'User credentials file not found']);
        exit;
    }
    
    $users = json_decode(file_get_contents($usersFile), true);
    
    // Create user key (client_id + username)
    $userKey = $clientId . '_' . $username;
    
    if (isset($users['users'][$userKey])) {
        $user = $users['users'][$userKey];
        
        // Verify password
        if (password_verify($password, $user['password_hash'])) {
            echo json_encode([
                'success' => true,
                'username' => $username
            ]);
        } else {
            echo json_encode(['success' => false, 'error' => 'Invalid username or password']);
        }
    } else {
        echo json_encode(['success' => false, 'error' => 'Invalid username or password']);
    }
} else {
    http_response_code(405);
    echo json_encode(['error' => 'Method not allowed']);
}
?>

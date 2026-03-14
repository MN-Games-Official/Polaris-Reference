<?php
declare(strict_types=1);
// check_client.php - Validate client credentials

header('Content-Type: application/json; charset=utf-8');

$clientsFile = __DIR__ . '/client_credentials.json';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $input = json_decode(file_get_contents('php://input'), true);
    
    if (!$input || !isset($input['client_id']) || !isset($input['redirect_url'])) {
        http_response_code(400);
        echo json_encode(['success' => false, 'error' => 'Missing client_id or redirect_url']);
        exit;
    }
    
    $clientId = $input['client_id'];
    $redirectUrl = $input['redirect_url'];
    
    // Read client credentials
    if (!file_exists($clientsFile)) {
        echo json_encode(['success' => false, 'error' => 'Client credentials file not found']);
        exit;
    }
    
    $clients = json_decode(file_get_contents($clientsFile), true);
    
    // Find client by inner client_id field and verify redirect URL
    $found = false;
    foreach ($clients as $key => $client) {
        if (!is_array($client)) continue;
        if (isset($client['client_id']) && $client['client_id'] === $clientId) {
            $found = true;
            if (isset($client['redirect_url']) && $client['redirect_url'] === $redirectUrl && !empty($client['enabled'])) {
                echo json_encode([
                    'success' => true,
                    'client' => [
                        'client_id' => $clientId,
                        'homepage' => $client['homepage'] ?? ['title' => 'Age Verification Portal', 'subtitle' => 'Secure age verification']
                    ]
                ]);
            } else {
                echo json_encode(['success' => false, 'error' => 'Invalid redirect URL or client disabled']);
            }
            break;
        }
    }

    if (!$found) {
        echo json_encode(['success' => false, 'error' => 'Client not found']);
    }
} else {
    http_response_code(405);
    echo json_encode(['error' => 'Method not allowed']);
}
?>

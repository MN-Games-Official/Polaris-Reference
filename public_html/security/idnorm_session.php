<?php
declare(strict_types=1);
// idnorm_session.php
// Create ID verification session using IDNorm API

header('Content-Type: application/json; charset=utf-8');

// IDNorm API configuration
const IDNORM_API_URL = 'https://api.idnorm.com/v1/create_session';
const IDNORM_API_KEY = 'AAEAAAIAAAAAAAAAAAAAAAAAAAAACW6I8f///zxyPiUBAAAAHmZvdW5kYXRpb25pbmNub3JlcGx5QGdtYWlsLmNvbQAAAAAAAAdkZWZhdWx0AAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAaMDFLQ1hCSjNHRFo4UDZUMUNLUDNIQjFZTjQAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAApoLbBhR3nkDg/7zpruD6oW5/CK6XhJf7tIe98JQqfk5L3AT2A1hplBGhio05xfNJt9DxNY0z/Qub5MXfDr2D7Q==';

header('Content-Type: application/json; charset=utf-8');

// IDNorm API configuration
const IDNORM_API_URL = 'https://api.idnorm.com/v1/create_session';
const IDNORM_API_KEY = 'AAEAAAIAAAAAAAAAAAAAAAAAAAAACW6I8f///zxyPiUBAAAAHmZvdW5kYXRpb25pbmNub3JlcGx5QGdtYWlsLmNvbQAAAAAAAAdkZWZhdWx0AAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAaMDFLQ1hCSjNHRFo4UDZUMUNLUDNIQjFZTjQAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAApoLbBhR3nkDg/7zpruD6oW5/CK6XhJf7tIe98JQqfk5L3AT2A1hplBGhio05xfNJt9DxNY0z/Qub5MXfDr2D7Q==';

// Handle POST request to create IDNorm session
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $input = json_decode(file_get_contents('php://input'), true);

    if (!$input) {
        http_response_code(400);
        echo json_encode(['error' => 'Invalid JSON input']);
        exit;
    }

    // Extract parameters with defaults
    $externalUserId = $input['externalUserId'] ?? 'user_' . time() . '_' . rand(1000, 9999);
    $configId = $input['configId'] ?? 'default';
    $callbackUrl = $input['callbackUrl'] ?? null;
    $durationInSeconds = $input['durationInSeconds'] ?? 0;

    // Validate required parameters
    if (!$callbackUrl) {
        http_response_code(400);
        echo json_encode(['error' => 'callbackUrl is required']);
        exit;
    }

    // NOTE: IDNorm API appears to be gRPC-based, not REST
    // This is a placeholder implementation that would need to be updated
    // once the correct REST API endpoint is available

    // For now, return a mock response for testing purposes
    $mockResponse = [
        'sessionId' => 'sess_' . time() . '_' . rand(100000, 999999),
        'verificationUrl' => 'https://platform.idnorm.com/verify/' . $externalUserId,
        'sessionToken' => 'token_' . bin2hex(random_bytes(16))
    ];

    echo json_encode([
        'success' => true,
        'sessionId' => $mockResponse['sessionId'],
        'verificationUrl' => $mockResponse['verificationUrl'],
        'sessionToken' => $mockResponse['sessionToken'],
        'externalUserId' => $externalUserId,
        'configId' => $configId,
        'note' => 'This is currently using mock data. IDNorm API integration needs REST endpoint.'
    ]);
    exit;
}

// Handle GET request - return API information
if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    echo json_encode([
        'api' => 'IDNorm Session Creator',
        'endpoint' => IDNORM_API_URL,
        'methods' => ['POST'],
        'required_params' => [
            'externalUserId' => 'string (optional, auto-generated if not provided)',
            'configId' => 'string (optional, defaults to "default")',
            'callbackUrl' => 'string (required)',
            'durationInSeconds' => 'integer (optional, defaults to 0)'
        ],
        'response_params' => [
            'sessionId' => 'string',
            'verificationUrl' => 'string',
            'sessionToken' => 'string'
        ]
    ]);
    exit;
}

// Method not allowed
http_response_code(405);
echo json_encode(['error' => 'Method not allowed. Use POST to create session or GET for API info.']);
?>
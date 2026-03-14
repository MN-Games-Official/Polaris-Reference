<?php
declare(strict_types=1);
// idnorm_callback.php
// Handle callbacks from IDNorm API after ID verification

header('Content-Type: application/json; charset=utf-8');

// Log the callback for debugging
$logFile = __DIR__ . '/idnorm_callback.log';
$logEntry = date('Y-m-d H:i:s') . " - Callback received\n";
$logEntry .= "Method: " . $_SERVER['REQUEST_METHOD'] . "\n";
$logEntry .= "Headers: " . json_encode(getallheaders(), JSON_PRETTY_PRINT) . "\n";
$logEntry .= "Body: " . file_get_contents('php://input') . "\n";
$logEntry .= "Raw POST: " . json_encode($_POST, JSON_PRETTY_PRINT) . "\n";
$logEntry .= str_repeat("-", 80) . "\n";

file_put_contents($logFile, $logEntry, FILE_APPEND);

// Handle the callback data
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $input = json_decode(file_get_contents('php://input'), true);

    if (!$input) {
        // Try form data if JSON fails
        $input = $_POST;
    }

    if ($input) {
        // Process the verification result
        $sessionId = $input['sessionId'] ?? null;
        $status = $input['status'] ?? null;
        $externalUserId = $input['externalUserId'] ?? null;

        // Log the verification result
        $resultLog = __DIR__ . '/idnorm_results.log';
        $resultEntry = date('Y-m-d H:i:s') . " - Verification Result\n";
        $resultEntry .= "Session ID: " . ($sessionId ?? 'N/A') . "\n";
        $resultEntry .= "Status: " . ($status ?? 'N/A') . "\n";
        $resultEntry .= "External User ID: " . ($externalUserId ?? 'N/A') . "\n";
        $resultEntry .= "Full Data: " . json_encode($input, JSON_PRETTY_PRINT) . "\n";
        $resultEntry .= str_repeat("-", 80) . "\n";

        file_put_contents($resultLog, $resultEntry, FILE_APPEND);

        // Here you could:
        // 1. Update user verification status in database
        // 2. Send notification emails
        // 3. Update session records
        // 4. Trigger additional verification steps

        echo json_encode([
            'received' => true,
            'sessionId' => $sessionId,
            'status' => $status,
            'timestamp' => date('c')
        ]);
        exit;
    }
}

// Invalid request
http_response_code(400);
echo json_encode([
    'error' => 'Invalid callback data',
    'timestamp' => date('c')
]);
?>
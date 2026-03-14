<?php
// test_idnorm.php - Test script for IDNorm session creation

// Example usage of idnorm_session.php

echo "Testing IDNorm Session Creation\n";
echo "===============================\n\n";

// Test data
$testData = [
    'externalUserId' => 'test_user_' . time(),
    'configId' => 'default',
    'callbackUrl' => 'https://polarisone.astroyds.com/security/idnorm_callback.php',
    'durationInSeconds' => 3600 // 1 hour
];

echo "Sending request with data:\n";
echo json_encode($testData, JSON_PRETTY_PRINT) . "\n\n";

// Make request to our IDNorm session creator
$ch = curl_init('https://polarisone.astroyds.com/security/idnorm_session.php');
curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
curl_setopt($ch, CURLOPT_POST, true);
curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($testData));
curl_setopt($ch, CURLOPT_HTTPHEADER, [
    'Content-Type: application/json'
]);

$response = curl_exec($ch);
$httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
curl_close($ch);

echo "Response (HTTP $httpCode):\n";
echo $response . "\n\n";

if ($httpCode === 200) {
    $result = json_decode($response, true);
    if ($result && isset($result['verificationUrl'])) {
        echo "✅ Success! Verification URL: " . $result['verificationUrl'] . "\n";
        echo "📋 Session ID: " . ($result['sessionId'] ?? 'N/A') . "\n";
        echo "🔑 Session Token: " . ($result['sessionToken'] ?? 'N/A') . "\n";
    }
} else {
    echo "❌ Error occurred\n";
}
?>
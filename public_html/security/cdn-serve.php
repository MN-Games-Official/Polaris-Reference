<?php
// Breach CDN File Server - No Cache Headers
// This file serves the Breach launcher files with proper no-cache headers

header('Cache-Control: no-cache, no-store, must-revalidate, max-age=0');
header('Pragma: no-cache');
header('Expires: 0');
header('X-Content-Type-Options: nosniff');
header('X-Frame-Options: ALLOWALL');

// Get the requested file
$requestedFile = isset($_GET['file']) ? sanitizeFilename($_GET['file']) : null;

if (!$requestedFile) {
    http_response_code(404);
    die('File not found');
}

$filePath = __DIR__ . '/cdn-files/' . $requestedFile;

// Verify the file exists and is in the cdn-files directory
if (!file_exists($filePath) || !is_file($filePath)) {
    http_response_code(404);
    die('File not found');
}

// Set appropriate content type
$fileExtension = pathinfo($filePath, PATHINFO_EXTENSION);
$contentType = getContentType($fileExtension);

header('Content-Type: ' . $contentType);
header('Content-Length: ' . filesize($filePath));

// Output the file
readfile($filePath);
exit;

// Helper functions
function sanitizeFilename($filename) {
    // Only allow alphanumeric, dash, underscore, and dot
    return preg_replace('/[^a-zA-Z0-9._-]/', '', $filename);
}

function getContentType($extension) {
    $types = [
        'html' => 'text/html; charset=utf-8',
        'css' => 'text/css; charset=utf-8',
        'js' => 'application/javascript; charset=utf-8',
        'json' => 'application/json; charset=utf-8',
        'svg' => 'image/svg+xml',
        'png' => 'image/png',
        'jpg' => 'image/jpeg',
        'jpeg' => 'image/jpeg',
        'gif' => 'image/gif',
        'webp' => 'image/webp',
    ];
    
    return $types[strtolower($extension)] ?? 'application/octet-stream';
}
?>

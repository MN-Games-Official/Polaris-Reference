<?php
// Simple index.php that serves the age verification portal

// Get the request path
$path = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
$query = parse_url($_SERVER['REQUEST_URI'], PHP_URL_QUERY);

// Serve favicon
if ($path === '/favicon.ico') {
    header('Content-Type: image/x-icon');
    header('Cache-Control: public, max-age=3600');
    // Return a minimal favicon (1x1 transparent PNG)
    echo base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==');
    exit;
}

// Serve static files through PHP built-in server
if (file_exists(__DIR__ . $path) && !is_dir(__DIR__ . $path)) {
    return false; // Let PHP's built-in server serve the file
}

// Handle CSS paths - rewrite ../css to local css
if (strpos($path, '/../css/') !== false || strpos($path, '../css/') !== false) {
    $css_file = str_replace(['/../css/', '../css/'], '/css/', $path);
    if (file_exists(__DIR__ . $css_file)) {
        header('Content-Type: text/css; charset=utf-8');
        readfile(__DIR__ . $css_file);
        exit;
    }
}

// Handle API routes
if (strpos($path, '/api/') === 0) {
    $endpoint = str_replace('/api/', '', $path);
    $endpoint = strtok($endpoint, '?');
    
    // Route to appropriate PHP file
    $api_file = __DIR__ . '/' . $endpoint . '.php';
    if (file_exists($api_file)) {
        include $api_file;
        exit;
    }
    
    http_response_code(404);
    header('Content-Type: application/json');
    echo json_encode(['error' => 'Endpoint not found']);
    exit;
}

// Serve index.html for root and HTML requests
if (in_array($path, ['/', '/index.html'])) {
    if (file_exists(__DIR__ . '/index.html')) {
        header('Content-Type: text/html; charset=utf-8');
        readfile(__DIR__ . '/index.html');
        exit;
    }
}

// Serve other HTML pages
if (file_exists(__DIR__ . $path) && strpos($path, '.html') !== false) {
    header('Content-Type: text/html; charset=utf-8');
    readfile(__DIR__ . $path);
    exit;
}

// 404
http_response_code(404);
echo "<h1>404 - File Not Found</h1>";
echo "<p>Path: $path</p>";
?>

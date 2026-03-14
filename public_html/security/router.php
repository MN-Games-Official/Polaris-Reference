<?php
// router.php for PHP built-in server
// Run from /security directory:
// php -S 0.0.0.0:3012 router.php

$uri = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
$uri = urldecode($uri);

// Optional: block sensitive extensions (edit if needed)
$blockedExt = ['log', 'md'];
$ext = strtolower(pathinfo($uri, PATHINFO_EXTENSION));
if ($ext && in_array($ext, $blockedExt, true)) {
    http_response_code(404);
    echo "Not found";
    return true;
}

// Serve existing files directly
$path = __DIR__ . $uri;
if ($uri !== '/' && file_exists($path) && is_file($path)) {
    return false;
}

// If directory, try index.php then index.html
if (is_dir(__DIR__ . $uri)) {
    if (file_exists(__DIR__ . $uri . '/index.php')) {
        require __DIR__ . $uri . '/index.php';
        return true;
    }
    if (file_exists(__DIR__ . $uri . '/index.html')) {
        readfile(__DIR__ . $uri . '/index.html');
        return true;
    }
}

// Fallback
if (file_exists(__DIR__ . '/index.php')) {
    require __DIR__ . '/index.php';
    return true;
}

readfile(__DIR__ . '/index.html');
return true;

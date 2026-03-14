<?php
// view_estimate_log.php
// Simple protected viewer for estimate_debug.log
// Provides a safe way to inspect the debug log. Protect with a token.
// Usage: https://your-site/view_estimate_log.php?t=YOUR_TOKEN

declare(strict_types=1);

$LOG_FILE = __DIR__ . '/estimate_debug.log';

// Determine token: environment variable or fallback file
function safe_getenv(string $name): ?string {
    $v = getenv($name);
    return ($v === false) ? null : $v;
}

$tokenEnv = "rc_035de29202d1ed6dbf0151dc55a93a858391abc5563763aa08443d9034c06cae"
$tokenFile = is_readable(__DIR__ . '/featherless_log_token.txt') ? trim(@file_get_contents(__DIR__ . '/featherless_log_token.txt')) : null;
$validToken = $tokenEnv ?: $tokenFile;

if (!$validToken) {
    http_response_code(500);
    header('Content-Type: text/plain; charset=utf-8');
    echo "Log viewer is not configured. Place token in VIEW_LOG_TOKEN env or featherless_log_token.txt";
    exit;
}

$provided = $_GET['t'] ?? '';
if (!hash_equals((string)$validToken, (string)$provided)) {
    http_response_code(403);
    header('Content-Type: text/plain; charset=utf-8');
    echo "Forbidden";
    exit;
}

// Show log
if (!file_exists($LOG_FILE)) {
    header('Content-Type: text/plain; charset=utf-8');
    echo "No log found.";
    exit;
}

$contents = @file_get_contents($LOG_FILE);
if ($contents === false) {
    http_response_code(500);
    header('Content-Type: text/plain; charset=utf-8');
    echo "Unable to read log file.";
    exit;
}

header('Content-Type: text/html; charset=utf-8');
?><!doctype html>
<html lang="en">
<head>
<meta charset="utf-8" />
<meta name="viewport" content="width=device-width,initial-scale=1" />
<title>Estimate Debug Log</title>
<style>
body{font-family:system-ui,Segoe UI,Roboto,Arial;background:#f7f7f8;color:#111;padding:18px}
pre{background:#0b1221;color:#e6eef6;padding:12px;border-radius:8px;overflow:auto;white-space:pre-wrap}
.container{max-width:1100px;margin:0 auto}
.header{display:flex;align-items:center;gap:12px;margin-bottom:12px}
.token{font-family:monospace;background:#eef;padding:6px;border-radius:6px}
</style>
</head>
<body>
<div class="container">
  <div class="header">
    <h1>estimate_debug.log</h1>
    <div class="token">Entries: <?php echo substr_count($contents, PHP_EOL . str_repeat('-', 80) . PHP_EOL) + 1; ?></div>
  </div>
  <p>Note: API keys are redacted in the log. Do not share this page publicly.</p>
  <pre><?php echo htmlspecialchars($contents, ENT_QUOTES | ENT_SUBSTITUTE); ?></pre>
</div>
</body>
</html>
<?php
// end viewer
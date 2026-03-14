<?php
declare(strict_types=1);
// redirect_handler.php - Handle post-authentication redirect with PM2 tunnel detection

header('Content-Type: text/html; charset=utf-8');
header('bypass-tunnel-reminder: true');

$authCodesFile = __DIR__ . '/auth_codes.json';

// Get auth type and username
$authType = $_GET['auth_type'] ?? '';
$username = $_GET['username'] ?? '';
$clientId = $_GET['client_id'] ?? '';

// Function to get tunnel password (server's public IP)
function getTunnelPassword() {
    if (!function_exists('shell_exec')) {
        return null;
    }
    
    // Try to get the password from localtunnel
    // First attempt: Use the mytunnelpassword endpoint
    $cmd = 'curl -s --max-time 5 https://loca.lt/mytunnelpassword 2>&1';
    $ip = @shell_exec($cmd);
    
    if ($ip && preg_match('/^\d+\.\d+\.\d+\.\d+$/', trim($ip))) {
        return trim($ip);
    }
    
    // Fallback: Try alternative IP detection methods
    $fallbackMethods = [
        'curl -s --max-time 3 https://api.ipify.org 2>&1',
        'curl -s --max-time 3 https://ifconfig.me 2>&1',
        'wget -q -O - --timeout=3 https://api.ipify.org 2>&1'
    ];
    
    foreach ($fallbackMethods as $method) {
        $result = @shell_exec($method);
        if ($result && preg_match('/^\d+\.\d+\.\d+\.\d+$/', trim($result))) {
            return trim($result);
        }
    }
    
    return null;
}

// Static devtunnel URL
function getDevTunnelUrl() {
    return 'https://23fy8ni4wi.serveousercontent.com';
}

// Helper function to check if tunnel is alive
function isTunnelAlive($url) {
    $ch = curl_init();
    curl_setopt($ch, CURLOPT_URL, $url);
    curl_setopt($ch, CURLOPT_TIMEOUT, 3);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_NOBODY, true);
    curl_setopt($ch, CURLOPT_FOLLOWLOCATION, true);
    curl_exec($ch);
    $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    
    return $httpCode > 0 && $httpCode < 500;
}

// Function to check PM2 process status
function checkPM2Status() {
    try {
        if (!function_exists('shell_exec')) {
            return ['tunnel' => false];
        }
        
        $pm2Path = '/root/.local/share/pnpm/pm2';
        
        $cmd = 'HOME=/root ' . escapeshellarg($pm2Path) . ' list --no-color 2>&1';
        $output = @shell_exec($cmd);
        
        $hasTunnel = stripos($output, 'tunnel') !== false;
        
        return ['tunnel' => $hasTunnel];
    } catch (Exception $e) {
        return ['tunnel' => false];
    }
}

// Function to start tunnel via SSH user
function startTunnel() {
    if (!function_exists('shell_exec')) {
        return false;
    }
    
    $sshUser = '5b57763319e7260f1d178481';
    $sshPassword = '3k7H8QuJUK9DtW/A6MopuiqkkfbVUXo50Jo/RDhrEGtX9cRSG/3TroViYtX/uCyqcNles7UOldLBvw==';
    $appDir = '/home/NolanI/web/fhweuhf.prod.astroyds.com/public_html/Interstellar-Astro';
    $pm2Path = '/root/.local/share/pnpm/pm2';
    
    try {
        // Execute via SSH with sudo - just start with port, let localtunnel generate subdomain
        $sshCmd = "cd " . escapeshellarg($appDir) . " && sudo " . escapeshellarg($pm2Path) . " start \"lt --port 3003\" --name tunnel --update-env";
        $cmd = "echo " . escapeshellarg($sshPassword) . " | sshpass -p - ssh -o StrictHostKeyChecking=no " . escapeshellarg($sshUser) . "@localhost '" . str_replace("'", "'\\''", $sshCmd) . "' 2>&1";
        $result = @shell_exec($cmd);
        
        return true;
    } catch (Exception $e) {
        return false;
    }
}

// Generate 10-digit auth code
function generateAuthCode() {
    return str_pad((string)random_int(1000000000, 9999999999), 10, '0', STR_PAD_LEFT);
}

// Save auth code to file
function saveAuthCode($code, $username, $clientId) {
    global $authCodesFile;
    
    // Read existing codes
    if (file_exists($authCodesFile)) {
        $data = json_decode(file_get_contents($authCodesFile), true);
    } else {
        $data = ['codes' => []];
    }
    
    // Add new code
    $data['codes'][$code] = [
        'username' => $username,
        'client_id' => $clientId,
        'created_at' => time(),
        'expires_at' => time() + 300, // 5 minutes expiry
        'used' => false
    ];
    
    // Clean up expired codes (older than 10 minutes)
    foreach ($data['codes'] as $key => $value) {
        if ($value['created_at'] < (time() - 600)) {
            unset($data['codes'][$key]);
        }
    }
    
    file_put_contents($authCodesFile, json_encode($data, JSON_PRETTY_PRINT));
}

// Try to get devtunnel
$devTunnelUrl = getDevTunnelUrl();
$debugLog = __DIR__ . '/tunnel_debug.log';

// Check if tunnel is alive
if (!isTunnelAlive($devTunnelUrl)) {
    @file_put_contents($debugLog, "[" . date('Y-m-d H:i:s') . "] Tunnel not responding at $devTunnelUrl\n", FILE_APPEND);
} else {
    @file_put_contents($debugLog, "[" . date('Y-m-d H:i:s') . "] Tunnel is responding\n", FILE_APPEND);
}

// Generate auth code
$authCode = generateAuthCode();
saveAuthCode($authCode, $username, $clientId);

// Get tunnel password
$tunnelPassword = getTunnelPassword();

// Construct redirect URL
$redirectUrl = $devTunnelUrl;

?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Redirecting...</title>
    <link rel="stylesheet" href="../css/styles.css">
    <style>
        body {
            font-family: var(--font-body);
            background: var(--color-paper);
            min-height: 100vh;
            display: flex;
            align-items: center;
            justify-content: center;
        }
        
        .redirect-container {
            text-align: center;
            padding: var(--space-8);
            background: var(--color-paper);
            border: 1px solid var(--color-sepia-light);
            border-radius: 12px;
            box-shadow: var(--shadow-xl);
            max-width: 500px;
        }
        
        .redirect-title {
            font-family: var(--font-headline);
            font-size: var(--text-3xl);
            color: var(--color-charcoal);
            margin-bottom: var(--space-4);
        }
        
        .redirect-message {
            font-size: var(--text-lg);
            color: var(--color-charcoal-light);
            margin-bottom: var(--space-6);
        }
        
        .spinner {
            width: 50px;
            height: 50px;
            border: 4px solid var(--color-sepia-light);
            border-top-color: var(--color-accent);
            border-radius: 50%;
            animation: spin 1s linear infinite;
            margin: 0 auto var(--space-4);
        }
        
        @keyframes spin {
            to { transform: rotate(360deg); }
        }
        
        .debug-info {
            margin-top: var(--space-6);
            padding: var(--space-4);
            background: var(--color-paper-dark);
            border-radius: 8px;
            font-size: var(--text-sm);
            color: var(--color-charcoal-light);
            text-align: left;
        }
        
        .debug-info strong {
            color: var(--color-charcoal);
        }
    </style>
    <script>
        // Open the application in a fullscreen iframe on an about:blank page.
        // If a tunnel password exists, we auto-submit a POST form inside the new window.
        function openFullscreenRedirect() {
            const tunnelPassword = "<?php echo $tunnelPassword ? htmlspecialchars($tunnelPassword) : ''; ?>";
            const targetUrl = "<?php echo htmlspecialchars($redirectUrl); ?>";

            const newWindow = window.open('about:blank', '_blank');
            if (!newWindow) {
                // Fallback: if popup blocked, navigate current window (preserve behavior)
                if (tunnelPassword) {
                    const f = document.createElement('form');
                    f.method = 'POST';
                    f.action = targetUrl;
                    f.style.display = 'none';
                    const i = document.createElement('input');
                    i.type = 'hidden'; i.name = 'password'; i.value = tunnelPassword;
                    f.appendChild(i);
                    document.body.appendChild(f);
                    f.submit();
                } else {
                    window.location.href = targetUrl;
                }
                return;
            }

            if (tunnelPassword) {
                // Write an HTML document into the new window that contains an auto-submitting POST form
                const html = `<!doctype html><html><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"></head><body><form id="pwform" method="POST" action="${targetUrl}"><input type="hidden" name="password" value="${tunnelPassword}" /></form><script>document.getElementById('pwform').submit();</script></body></html>`;
                newWindow.document.open();
                newWindow.document.write(html);
                newWindow.document.close();
            } else {
                // Write an HTML document into the new window that shows the target in a full-viewport iframe
                const html = `<!doctype html><html><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><style>html,body{height:100%;margin:0}iframe{width:100%;height:100%;border:0;display:block}</style></head><body><iframe src="${targetUrl}" allowfullscreen></iframe></body></html>`;
                newWindow.document.open();
                newWindow.document.write(html);
                newWindow.document.close();
            }
        }

        if (document.readyState === 'loading') {
            document.addEventListener('DOMContentLoaded', openFullscreenRedirect);
        } else {
            openFullscreenRedirect();
        }
    </script>
</head>
<body>
    <div class="redirect-container">
        <div class="spinner"></div>
        <h1 class="redirect-title">Redirecting...</h1>
        <p class="redirect-message">
            You've been authenticated successfully. Redirecting you to the application...
        </p>
        
        <?php if ($devTunnelUrl): ?>
        <div class="debug-info">
            <strong>Status:</strong> <?php echo isTunnelAlive($devTunnelUrl) ? '✓ Online' : '⏳ Starting'; ?><br>
            <strong>Auth Code:</strong> <?php echo htmlspecialchars($authCode); ?>
            <?php if ($tunnelPassword): ?>
            <br><strong>Access:</strong> Auto-connecting...
            <?php endif; ?>
        </div>
        <?php else: ?>
        <div class="debug-info" style="border: 2px solid #f59e0b;">
            <strong>Warning:</strong> Tunnel not accessible.
        </div>
        <?php endif; ?>
        
        <p style="margin-top: var(--space-4); font-size: var(--text-sm); color: var(--color-charcoal-light);">
            If you're not redirected automatically, please wait a moment...
        </p>
    </div>
</body>
</html>

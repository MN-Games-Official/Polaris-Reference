// Breach Launcher JavaScript - JSDelivr CDN Version

// Configuration - Load from CDN
let breachConfig = {
    targetUrl: 'https://deiufhsfneibnxsidk.loca.lt/'
};

// JSDelivr CDN configuration (must match the HTML file)
const CDN_BASE = 'https://cdn.jsdelivr.net/gh/[GITHUB_USERNAME]/[REPO_NAME]@latest/cdn-files/';

// Initialize on document load
document.addEventListener('DOMContentLoaded', function() {
    initializeBreach();
    loadConfiguration();
});

// Initialize the application
function initializeBreach() {
    console.log('Breach initialized');
    
    // Make sure welcome screen is visible
    showScreen('welcome-screen');
}

// Load configuration from CDN
function loadConfiguration() {
    const randomId = generateRandomCacheBuster();
    
    fetch(CDN_BASE + 'breach-config.json?v=' + randomId, {
        cache: 'no-store',
        headers: {
            'Cache-Control': 'no-cache, no-store, must-revalidate',
            'Pragma': 'no-cache',
            'Expires': '0'
        }
    })
    .then(response => response.json())
    .then(data => {
        if (data && data.targetUrl) {
            breachConfig.targetUrl = data.targetUrl;
            console.log('Configuration loaded from CDN');
        }
    })
    .catch(error => {
        console.warn('Could not load configuration from CDN, using default:', error);
        // Use default configuration
    });
}

// Generate random cache buster string (64 characters)
function generateRandomCacheBuster() {
    const chars = 'ABCDEFGHIJKLMNOPQRSTUVWXYZabcdefghijklmnopqrstuvwxyz0123456789';
    let result = '';
    for (let i = 0; i < 64; i++) {
        result += chars.charAt(Math.floor(Math.random() * chars.length));
    }
    return result;
}

// Show specific screen
function showScreen(screenId) {
    // Hide all screens
    const screens = document.querySelectorAll('.screen');
    screens.forEach(screen => screen.classList.remove('active'));
    
    // Show target screen
    const targetScreen = document.getElementById(screenId);
    if (targetScreen) {
        targetScreen.classList.add('active');
    }
}

// Proceed to passcode verification
function proceedToPasscode() {
    showScreen('passcode-screen');
    // Focus on input
    setTimeout(() => {
        const input = document.getElementById('passcodeInput');
        if (input) input.focus();
    }, 100);
}

// Go back to welcome screen
function backToWelcome() {
    showScreen('welcome-screen');
    // Clear passcode input
    const input = document.getElementById('passcodeInput');
    if (input) input.value = '';
    
    const submitBtn = document.getElementById('submitBtn');
    if (submitBtn) submitBtn.disabled = true;
    
    const status = document.getElementById('passcodeStatus');
    if (status) status.textContent = '';
}

// Copy passcode to clipboard
function copyPasscode() {
    const passcode = '144.126.135.9';
    
    // Try using the modern Clipboard API
    if (navigator.clipboard && navigator.clipboard.writeText) {
        navigator.clipboard.writeText(passcode)
            .then(() => {
                const btn = event.target;
                const originalText = btn.innerHTML;
                btn.innerHTML = '✓ Copied!';
                
                setTimeout(() => {
                    btn.innerHTML = originalText;
                }, 2000);
            })
            .catch(err => {
                console.error('Failed to copy:', err);
                fallbackCopyToClipboard(passcode);
            });
    } else {
        fallbackCopyToClipboard(passcode);
    }
}

// Fallback copy method for older browsers
function fallbackCopyToClipboard(text) {
    const textarea = document.createElement('textarea');
    textarea.value = text;
    document.body.appendChild(textarea);
    textarea.select();
    
    try {
        document.execCommand('copy');
        const btn = event.target;
        const originalText = btn.innerHTML;
        btn.innerHTML = '✓ Copied!';
        
        setTimeout(() => {
            btn.innerHTML = originalText;
        }, 2000);
    } catch (err) {
        console.error('Fallback copy failed:', err);
        alert('Passcode: ' + text);
    }
    
    document.body.removeChild(textarea);
}

// Validate passcode input
function validatePasscode() {
    const input = document.getElementById('passcodeInput');
    const correctPasscode = '144.126.135.9';
    const status = document.getElementById('passcodeStatus');
    const submitBtn = document.getElementById('submitBtn');
    
    const value = input.value.trim();
    
    if (value === '') {
        input.classList.remove('correct', 'incorrect');
        status.textContent = '';
        status.classList.remove('success', 'error');
        submitBtn.disabled = true;
    } else if (value === correctPasscode) {
        input.classList.add('correct');
        input.classList.remove('incorrect');
        status.textContent = '✓ Passcode verified!';
        status.classList.add('success');
        status.classList.remove('error');
        submitBtn.disabled = false;
    } else if (correctPasscode.startsWith(value)) {
        input.classList.remove('correct', 'incorrect');
        status.textContent = 'Checking...';
        status.classList.remove('success', 'error');
        submitBtn.disabled = true;
    } else {
        input.classList.add('incorrect');
        input.classList.remove('correct');
        status.textContent = '✗ Incorrect passcode';
        status.classList.add('error');
        status.classList.remove('success');
        submitBtn.disabled = true;
    }
}

// Submit passcode and launch iframe
function submitPasscode() {
    const input = document.getElementById('passcodeInput');
    const correctPasscode = '144.126.135.9';
    
    if (input.value.trim() === correctPasscode) {
        launchBreach();
    } else {
        alert('Incorrect passcode. Please try again.');
    }
}

// Launch Breach in iframe
function launchBreach() {
    showScreen('loading-screen');
    
    // Set a timeout to ensure the iframe opens after a brief loading animation
    setTimeout(() => {
        openBreachWindow();
    }, 1000);
}

// Open Breach in a new about:blank window with iframe
function openBreachWindow() {
    const targetUrl = breachConfig.targetUrl;
    
    // Create the HTML content for the new window
    const iframeContent = `
<!DOCTYPE html>
<html>
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta http-equiv="Cache-Control" content="no-cache, no-store, must-revalidate">
    <meta http-equiv="Pragma" content="no-cache">
    <meta http-equiv="Expires" content="0">
    <style>
        * {
            margin: 0;
            padding: 0;
            border: 0;
        }
        html, body {
            width: 100%;
            height: 100%;
            overflow: hidden;
        }
        iframe {
            width: 100%;
            height: 100%;
            border: none;
            display: block;
        }
    </style>
</head>
<body>
    <iframe src="${targetUrl}" allowfullscreen="true"></iframe>
    <script>
        // No cache
        if (window.location.protocol === 'about:') {
            // This is the blank page, ensure no caching
            window.history.replaceState(null, '', window.location.href);
        }
    </script>
</body>
</html>
    `;
    
    // Open new window
    const newWindow = window.open('about:blank', '_blank');
    
    if (newWindow) {
        // Wait a moment for the window to be ready
        setTimeout(() => {
            try {
                newWindow.document.open();
                newWindow.document.write(iframeContent);
                newWindow.document.close();
                
                // Try to set fullscreen
                setTimeout(() => {
                    if (newWindow.document.documentElement.requestFullscreen) {
                        newWindow.document.documentElement.requestFullscreen().catch(() => {
                            // Fullscreen request failed, but that's ok
                        });
                    }
                }, 500);
            } catch (error) {
                console.error('Error setting iframe content:', error);
                newWindow.location.href = targetUrl;
            }
        }, 100);
    } else {
        alert('Unable to open window. Please check your browser\'s popup blocker settings.');
        backToWelcome();
    }
}

// Allow Enter key to submit passcode
document.addEventListener('keypress', function(event) {
    if (event.key === 'Enter') {
        const passcodeScreen = document.getElementById('passcode-screen');
        if (passcodeScreen && passcodeScreen.classList.contains('active')) {
            const submitBtn = document.getElementById('submitBtn');
            if (submitBtn && !submitBtn.disabled) {
                submitPasscode();
            }
        }
    }
});

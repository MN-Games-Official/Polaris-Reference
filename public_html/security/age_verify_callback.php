<?php
declare(strict_types=1);
// age_verify_callback.php - Handle successful age verification and show registration form

header('Content-Type: text/html; charset=utf-8');

$mode = $_GET['mode'] ?? 'new'; // new, reset
$clientId = $_GET['client_id'] ?? '';
$ageVerified = $_GET['age_verified'] ?? 'false';
$ageRange = $_GET['age_range'] ?? '';

// Check if age verification was successful
if ($ageVerified !== 'true') {
    // Age verification failed
    ?>
    <!DOCTYPE html>
    <html lang="en">
    <head>
        <meta charset="UTF-8">
        <meta name="viewport" content="width=device-width, initial-scale=1.0">
        <title>Age Verification Failed</title>
        <link rel="stylesheet" href="../css/styles.css">
        <style>
            body {
                font-family: var(--font-body);
                background: var(--color-paper);
                min-height: 100vh;
                display: flex;
                align-items: center;
                justify-content: center;
                padding: var(--space-8);
            }
            
            .error-container {
                text-align: center;
                padding: var(--space-8);
                background: var(--color-paper);
                border: 2px solid #ef4444;
                border-radius: 12px;
                box-shadow: var(--shadow-xl);
                max-width: 500px;
            }
            
            .error-icon {
                font-size: 60px;
                color: #ef4444;
                margin-bottom: var(--space-4);
            }
            
            .error-title {
                font-family: var(--font-headline);
                font-size: var(--text-2xl);
                color: var(--color-charcoal);
                margin-bottom: var(--space-4);
            }
            
            .error-message {
                font-size: var(--text-base);
                color: var(--color-charcoal-light);
                margin-bottom: var(--space-6);
                line-height: 1.6;
            }
            
            .contact-info {
                background: var(--color-paper-dark);
                padding: var(--space-4);
                border-radius: 8px;
                margin-top: var(--space-4);
            }
        </style>
    </head>
    <body>
        <div class="error-container">
            <div class="error-icon">
                <i class="fas fa-times-circle"></i>
            </div>
            <h1 class="error-title">Age Verification Failed</h1>
            <p class="error-message">
                Unfortunately, you did not meet the age requirements to access this service.
            </p>
            <div class="contact-info">
                <strong>Need help?</strong><br>
                Please contact Nolan for assistance at:<br>
                <a href="mailto:support@polarisone.astroyds.com" style="color: var(--color-accent);">support@polarisone.astroyds.com</a>
            </div>
        </div>
    </body>
    </html>
    <?php
    exit;
}

// Age verification successful - show registration form
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Create Account</title>
    <link rel="stylesheet" href="../css/styles.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">
    <style>
        body {
            font-family: var(--font-body);
            background: var(--color-paper);
            min-height: 100vh;
            display: flex;
            align-items: center;
            justify-content: center;
            padding: var(--space-8);
        }
        
        .registration-container {
            width: 100%;
            max-width: 500px;
            background: var(--color-paper);
            border: 1px solid var(--color-sepia-light);
            border-radius: 12px;
            box-shadow: var(--shadow-xl);
            overflow: hidden;
        }
        
        .registration-header {
            background: linear-gradient(135deg, #22c55e 0%, #16a34a 100%);
            padding: var(--space-8);
            text-align: center;
        }
        
        .registration-title {
            font-family: var(--font-headline);
            font-size: var(--text-2xl);
            color: white;
            margin-bottom: var(--space-2);
        }
        
        .registration-subtitle {
            font-size: var(--text-base);
            color: rgba(255, 255, 255, 0.9);
        }
        
        .registration-form {
            padding: var(--space-8);
        }
        
        .form-group {
            margin-bottom: var(--space-6);
        }
        
        .form-label {
            font-family: var(--font-headline);
            font-size: var(--text-sm);
            font-weight: 600;
            color: var(--color-charcoal);
            margin-bottom: var(--space-2);
            display: block;
            text-transform: uppercase;
            letter-spacing: 0.05em;
        }
        
        .form-input {
            width: 100%;
            padding: var(--space-4) var(--space-5);
            border: 2px solid var(--color-sepia-light);
            border-radius: 8px;
            font-family: var(--font-body);
            font-size: var(--text-base);
            color: var(--color-charcoal);
            background: var(--color-paper);
            transition: all var(--transition-fast);
            box-sizing: border-box;
        }
        
        .form-input:focus {
            outline: none;
            border-color: var(--color-accent);
            box-shadow: 0 0 0 3px rgba(0, 212, 255, 0.1);
        }
        
        .form-help {
            font-size: var(--text-sm);
            color: var(--color-charcoal-light);
            margin-top: var(--space-2);
        }
        
        .btn-primary {
            width: 100%;
            padding: var(--space-4) var(--space-6);
            background: linear-gradient(135deg, var(--color-accent) 0%, var(--color-accent-dark) 100%);
            border: none;
            border-radius: 8px;
            font-family: var(--font-headline);
            font-size: var(--text-lg);
            font-weight: 600;
            color: white;
            cursor: pointer;
            transition: all var(--transition-fast);
            text-transform: uppercase;
            letter-spacing: 0.05em;
        }
        
        .btn-primary:hover {
            transform: translateY(-2px);
            box-shadow: var(--shadow-glow);
        }
        
        .btn-primary:disabled {
            opacity: 0.6;
            cursor: not-allowed;
            transform: none;
        }
        
        .message {
            margin-top: var(--space-4);
            padding: var(--space-4);
            border-radius: 8px;
            font-size: var(--text-sm);
            text-align: center;
        }
        
        .error-message {
            background: rgba(239, 68, 68, 0.1);
            border: 1px solid rgba(239, 68, 68, 0.2);
            color: #dc2626;
        }
        
        .success-badge {
            background: rgba(34, 197, 94, 0.1);
            border: 1px solid rgba(34, 197, 94, 0.3);
            padding: var(--space-3);
            border-radius: 8px;
            margin-bottom: var(--space-6);
            text-align: center;
        }
        
        .success-badge i {
            color: #22c55e;
            margin-right: var(--space-2);
        }
        
        .loading-spinner {
            display: inline-block;
            width: 16px;
            height: 16px;
            border: 2px solid rgba(255, 255, 255, 0.3);
            border-radius: 50%;
            border-top-color: white;
            animation: spin 1s ease-in-out infinite;
            margin-right: var(--space-2);
        }
        
        @keyframes spin {
            to { transform: rotate(360deg); }
        }
        
        .hidden {
            display: none;
        }
    </style>
</head>
<body>
    <div class="registration-container">
        <div class="registration-header">
            <div style="font-size: 50px; margin-bottom: var(--space-4);">
                <i class="fas fa-check-circle"></i>
            </div>
            <h1 class="registration-title">Age Verified!</h1>
            <p class="registration-subtitle">
                <?php echo $mode === 'reset' ? 'Reset your credentials' : 'Create your account'; ?>
            </p>
        </div>
        
        <div class="registration-form">
            <div class="success-badge">
                <i class="fas fa-shield-alt"></i>
                <strong>Verified Age Range:</strong> <?php echo htmlspecialchars($ageRange ?: '18+'); ?>
            </div>
            
            <form id="registrationForm">
                <div class="form-group">
                    <label for="username" class="form-label">Choose a Username</label>
                    <input
                        type="text"
                        id="username"
                        name="username"
                        class="form-input"
                        placeholder="Enter a unique username"
                        required
                        minlength="3"
                        maxlength="30"
                    />
                    <p class="form-help">3-30 characters, alphanumeric and underscores only</p>
                </div>
                
                <div class="form-group">
                    <label for="password" class="form-label">Create a Password</label>
                    <input
                        type="password"
                        id="password"
                        name="password"
                        class="form-input"
                        placeholder="Enter a secure password"
                        required
                        minlength="6"
                    />
                    <p class="form-help">Minimum 6 characters</p>
                </div>
                
                <div class="form-group">
                    <label for="confirmPassword" class="form-label">Confirm Password</label>
                    <input
                        type="password"
                        id="confirmPassword"
                        name="confirmPassword"
                        class="form-input"
                        placeholder="Re-enter your password"
                        required
                        minlength="6"
                    />
                </div>
                
                <button type="submit" class="btn-primary" id="registerBtn">
                    <span id="registerBtnText">
                        <i class="fas fa-user-plus"></i> <?php echo $mode === 'reset' ? 'Reset Credentials' : 'Create Account'; ?>
                    </span>
                </button>
                
                <div id="message" class="message hidden"></div>
            </form>
        </div>
    </div>
    
    <script>
        const clientId = '<?php echo htmlspecialchars($clientId); ?>';
        const mode = '<?php echo htmlspecialchars($mode); ?>';
        
        document.getElementById('registrationForm').addEventListener('submit', async function(e) {
            e.preventDefault();
            
            const username = document.getElementById('username').value.trim();
            const password = document.getElementById('password').value;
            const confirmPassword = document.getElementById('confirmPassword').value;
            
            // Validate passwords match
            if (password !== confirmPassword) {
                showMessage('Passwords do not match', 'error');
                return;
            }
            
            // Validate username format
            if (!/^[a-zA-Z0-9_]+$/.test(username)) {
                showMessage('Username can only contain letters, numbers, and underscores', 'error');
                return;
            }
            
            const btn = document.getElementById('registerBtn');
            const btnText = document.getElementById('registerBtnText');
            
            btn.disabled = true;
            btnText.innerHTML = '<span class="loading-spinner"></span>Creating account...';
            hideMessage();
            
            try {
                const response = await fetch('register_user.php', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json' },
                    body: JSON.stringify({
                        username: username,
                        password: password,
                        client_id: clientId
                    })
                });
                
                const data = await response.json();
                
                if (data.success) {
                    showMessage('Account created successfully! Redirecting...', 'success');
                    setTimeout(() => {
                        window.location.href = 'redirect_handler.php?auth_type=registration&username=' + encodeURIComponent(username) + '&client_id=' + encodeURIComponent(clientId);
                    }, 1500);
                } else {
                    showMessage(data.error || 'Failed to create account', 'error');
                    btn.disabled = false;
                    btnText.innerHTML = '<i class="fas fa-user-plus"></i> ' + (mode === 'reset' ? 'Reset Credentials' : 'Create Account');
                }
            } catch (error) {
                console.error('Registration error:', error);
                showMessage('An error occurred. Please try again.', 'error');
                btn.disabled = false;
                btnText.innerHTML = '<i class="fas fa-user-plus"></i> ' + (mode === 'reset' ? 'Reset Credentials' : 'Create Account');
            }
        });
        
        function showMessage(text, type) {
            const message = document.getElementById('message');
            message.textContent = text;
            message.className = 'message ' + type + '-message';
        }
        
        function hideMessage() {
            const message = document.getElementById('message');
            message.className = 'message hidden';
        }
    </script>
</body>
</html>

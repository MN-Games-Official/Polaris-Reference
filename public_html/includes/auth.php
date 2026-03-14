<?php
declare(strict_types=1);

require_once __DIR__ . '/db.php';
require_once __DIR__ . '/../auth/crypto.php';
start_secure_session();

/* Register user - returns inserted user id */
function register_user(PDO $pdo, string $email, string $password, string $displayName = null): int {
    $pwHash = password_hash($password, PASSWORD_ARGON2ID);
    $code = generate_memorable_code();
    $expires = (new DateTime('+30 minutes'))->format('Y-m-d H:i:s');

    $stmt = $pdo->prepare("INSERT INTO users (email, password_hash, display_name, verification_code, verification_expires) VALUES (:email, :pw, :display, :code, :expires)");
    $stmt->execute([
        ':email' => $email,
        ':pw' => $pwHash,
        ':display' => $displayName,
        ':code' => $code,
        ':expires' => $expires
    ]);
    return (int)$pdo->lastInsertId();
}

function find_user_by_email(PDO $pdo, string $email) {
    $stmt = $pdo->prepare("SELECT * FROM users WHERE email = :email LIMIT 1");
    $stmt->execute([':email' => $email]);
    return $stmt->fetch();
}

function verify_user_code(PDO $pdo, int $userId, string $code): bool {
    $stmt = $pdo->prepare("SELECT verification_code, verification_expires FROM users WHERE id = :id LIMIT 1");
    $stmt->execute([':id' => $userId]);
    $row = $stmt->fetch();
    if (!$row) return false;
    if ($row['verification_code'] !== $code) return false;
    if (new DateTime($row['verification_expires']) < new DateTime()) return false;
    $u = $pdo->prepare("UPDATE users SET is_verified = 1, verification_code = NULL, verification_expires = NULL WHERE id = :id");
    $u->execute([':id' => $userId]);
    return true;
}

/* Login: returns user array if valid */
function attempt_login(PDO $pdo, string $email, string $password) {
    $user = find_user_by_email($pdo, $email);
    if (!$user) return null;
    if (!password_verify($password, $user['password_hash'])) return null;
    // If using Argon2, you may want to rehash when needed
    if (password_needs_rehash($user['password_hash'], PASSWORD_ARGON2ID)) {
        $stmt = $pdo->prepare("UPDATE users SET password_hash = :pw WHERE id = :id");
        $stmt->execute([':pw' => password_hash($password, PASSWORD_ARGON2ID), ':id' => $user['id']]);
    }
    return $user;
}

function require_login() {
    if (empty($_SESSION['user_id'])) {
        header('Location: /auth/login.php');
        exit;
    }
}

/* Password reset token creation */
function create_password_reset(PDO $pdo, int $userId): string {
    $token = bin2hex(random_bytes(32));
    $expires = (new DateTime('+1 hour'))->format('Y-m-d H:i:s');
    $stmt = $pdo->prepare("INSERT INTO password_resets (user_id, token, expires_at) VALUES (:uid, :t, :e)");
    $stmt->execute([':uid' => $userId, ':t' => $token, ':e' => $expires]);
    return $token;
}

/* Validate password reset token and return user id or null */
function validate_password_reset(PDO $pdo, string $token): ?int {
    $stmt = $pdo->prepare("SELECT user_id, expires_at, used FROM password_resets WHERE token = :t LIMIT 1");
    $stmt->execute([':t' => $token]);
    $row = $stmt->fetch();
    if (!$row) return null;
    if ($row['used']) return null;
    if (new DateTime($row['expires_at']) < new DateTime()) return null;
    return (int)$row['user_id'];
}

function mark_reset_used(PDO $pdo, string $token) {
    $stmt = $pdo->prepare("UPDATE password_resets SET used = 1 WHERE token = :t");
    $stmt->execute([':t' => $token]);
}

/* Roblox API key storage (encrypted) */
function store_roblox_key(PDO $pdo, int $userId, string $rawKey): void {
    $enc = encrypt_data($rawKey);
    $stmt = $pdo->prepare("UPDATE users SET roblox_api_encrypted = :enc WHERE id = :uid");
    $stmt->execute([':uid' => $userId, ':enc' => $enc]);
}

function delete_roblox_key(PDO $pdo, int $userId): void {
    $stmt = $pdo->prepare("UPDATE users SET roblox_api_encrypted = NULL WHERE id = :uid");
    $stmt->execute([':uid' => $userId]);
}

function get_roblox_key(PDO $pdo, int $userId): ?string {
    $stmt = $pdo->prepare("SELECT roblox_api_encrypted FROM users WHERE id = :uid LIMIT 1");
    $stmt->execute([':uid' => $userId]);
    $row = $stmt->fetch();
    if (!$row || !$row['roblox_api_encrypted']) return null;
    return decrypt_data($row['roblox_api_encrypted']);
}

/* Generate and store a platform API key (256 hex chars min) - returns raw key for display once */
function generate_and_store_api_key(PDO $pdo, int $userId, ?string $name = null): string {
    // Generate 128 bytes -> 256 hex characters (safe, random)
    $raw = bin2hex(random_bytes(128));
    $hash = hash_api_key($raw);

    $stmt = $pdo->prepare("INSERT INTO api_keys (user_id, name, key_hash) VALUES (:uid, :name, :kh)");
    $stmt->execute([':uid' => $userId, ':name' => $name, ':kh' => $hash]);
    return $raw;
}

/* Validate an incoming API key (for API endpoints) */
function validate_api_key(PDO $pdo, string $provided): ?array {
    $h = hash_api_key($provided);
    $stmt = $pdo->prepare("SELECT * FROM api_keys WHERE key_hash = :kh AND revoked = 0 LIMIT 1");
    $stmt->execute([':kh' => $h]);
    $row = $stmt->fetch();
    return $row ?: null;
}

/* Get current user from session */
function current_user(): ?array {
    if (empty($_SESSION['user_id'])) {
        return null;
    }

    static $user = null;
    if ($user !== null) {
        return $user;
    }

    $pdo = get_pdo();
    $stmt = $pdo->prepare("SELECT id, email, username, is_verified, created_at FROM users WHERE id = :id LIMIT 1");
    $stmt->execute([':id' => $_SESSION['user_id']]);
    $user = $stmt->fetch();

    return $user ?: null;
}

/* Start secure session */
function start_secure_session(): void {
    if (session_status() !== PHP_SESSION_ACTIVE) {
        // Set secure session parameters
        ini_set('session.cookie_httponly', '1');
        ini_set('session.cookie_secure', '1');
        ini_set('session.use_only_cookies', '1');
        session_start();
    }
}
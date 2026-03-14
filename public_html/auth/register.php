<?php
require_once __DIR__ . '/db.php';
require_once __DIR__ . '/crypto.php';
require_once __DIR__ . '/../mailer.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: /signup.php');
    exit;
}
session_start();

// CSRF
if (empty($_POST['csrf']) || empty($_SESSION[CSRF_SESSION_KEY]) || !hash_equals($_SESSION[CSRF_SESSION_KEY], $_POST['csrf'])) {
    die('Invalid CSRF token');
}

$email = filter_var($_POST['email'] ?? '', FILTER_VALIDATE_EMAIL);
$username = preg_replace('/[^a-zA-Z0-9_\-\.]/', '', $_POST['username'] ?? '');
$password = $_POST['password'] ?? '';

if (!$email || !$username || strlen($password) < 8) {
    die('Invalid input. Make sure email, username and password are valid.');
}

$pdo = get_pdo();
// Ensure user doesn't exist
$stmt = $pdo->prepare("SELECT id FROM users WHERE email = :e OR username = :u LIMIT 1");
$stmt->execute([':e' => $email, ':u' => $username]);
if ($stmt->fetch()) {
    die('Account with that email or username already exists.');
}

// Hash password
$algo = PASSWORD_ARGON2ID;
if (!defined('PASSWORD_ARGON2ID')) $algo = PASSWORD_DEFAULT;
$pwd_hash = password_hash($password, $algo);

// Generate memorable code and email verify
$code = generate_memorable_code(); // e.g., CatTop
$code_hash = password_hash($code, PASSWORD_DEFAULT);
$expires = date('Y-m-d H:i:s', time() + VERIFY_CODE_EXPIRY);

$insert = $pdo->prepare("INSERT INTO users (email, username, password_hash, verify_code_hash, verify_code_expires) VALUES (:email, :username, :pwd, :vhash, :vexp)");
$insert->execute([
    ':email' => $email,
    ':username' => $username,
    ':pwd' => $pwd_hash,
    ':vhash' => $code_hash,
    ':vexp' => $expires
]);

$userId = $pdo->lastInsertId();

// Send verification email
$subject = APP_NAME . " — Verify your account";
$verifyBody = "<p>Hello " . htmlspecialchars($username) . ",</p>";
$verifyBody .= "<p>Welcome! Use the code <strong>{$code}</strong> to verify your account on " . APP_NAME . ".</p>";
$verifyBody .= "<p>Or click the link: <a href=\"" . BASE_URL . "/auth/verify.php?uid={$userId}\">Verify account</a></p>";
$verifyBody .= "<p>This code expires in 60 minutes.</p>";
send_mail($email, $username, $subject, $verifyBody);

// Redirect to verify page
header('Location: /auth/verify.php?uid=' . urlencode($userId));
exit;
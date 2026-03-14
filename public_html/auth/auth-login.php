<?php
ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);
require_once __DIR__ . '/db.php';

// Ensure a session is available (safe-guard if not started elsewhere)
if (session_status() !== PHP_SESSION_ACTIVE) {
    session_start();
}

// POST only
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: /auth/login.php');
    exit;
}
// CSRF
if (empty($_POST['csrf']) || empty($_SESSION[CSRF_SESSION_KEY]) || !hash_equals($_SESSION[CSRF_SESSION_KEY], $_POST['csrf'])) {
    die('Invalid CSRF token');
}

$identifier = trim($_POST['identifier'] ?? '');
$password = $_POST['password'] ?? '';

if (!$identifier || !$password) die('Missing credentials.');

$pdo = get_pdo();
$stmt = $pdo->prepare("SELECT id, password_hash, is_verified FROM users WHERE email = :id OR username = :id2 LIMIT 1");
$stmt->execute([':id' => $identifier, ':id2' => $identifier]);
$user = $stmt->fetch();
if (!$user) { die('Invalid credentials'); }

if (!password_verify($password, $user['password_hash'])) {
    die('Invalid credentials');
}

if (!$user['is_verified']) {
    // redirect to verify page
    header('Location: /auth/verify.php?uid=' . urlencode($user['id']));
    exit;
}

// login success
$_SESSION['user_id'] = $user['id'];
session_regenerate_id(true);
header('Location: /auth/dashboard.php');
exit;
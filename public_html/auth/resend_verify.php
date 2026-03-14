<?php
require_once __DIR__ . '/db.php';
require_once __DIR__ . '/crypto.php';
require_once __DIR__ . '/../mailer.php';
session_start();

header('Content-Type: application/json');

$uid = (int)($_GET['uid'] ?? 0);
if (!$uid) { echo json_encode(['ok'=>false,'message'=>'Missing uid']); exit; }

$pdo = get_pdo();
$stmt = $pdo->prepare("SELECT id, email, username FROM users WHERE id = :id LIMIT 1");
$stmt->execute([':id'=>$uid]);
$user = $stmt->fetch();
if (!$user) { echo json_encode(['ok'=>false,'message'=>'User not found']); exit; }

// generate new code, store hashed
$code = generate_memorable_code();
$code_hash = password_hash($code, PASSWORD_DEFAULT);
$expires = date('Y-m-d H:i:s', time() + VERIFY_CODE_EXPIRY);
$upd = $pdo->prepare("UPDATE users SET verify_code_hash = :h, verify_code_expires = :e WHERE id = :id");
$upd->execute([':h'=>$code_hash, ':e'=>$expires, ':id'=>$uid]);

$subject = APP_NAME . " — Verification code";
$body = "<p>Hello " . htmlspecialchars($user['username']) . ",</p>";
$body .= "<p>Your new verification code is <strong>{$code}</strong> (expires in 60 minutes).</p>";
send_mail($user['email'], $user['username'], $subject, $body);

echo json_encode(['ok'=>true,'message'=>'Verification email sent']);
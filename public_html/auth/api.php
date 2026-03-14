<?php
require_once __DIR__ . '/db.php';
require_once __DIR__ . '/crypto.php';
session_start();
header('Content-Type: application/json');

if (empty($_SESSION['user_id'])) {
    echo json_encode(['ok'=>false,'error'=>'Not authenticated']);
    exit;
}

// Basic CSRF check: token may come in header or body
$rawInput = json_decode(file_get_contents('php://input'), true);
$csrfToken = $_SERVER['HTTP_X_CSRF_TOKEN'] ?? $rawInput['csrf'] ?? $_POST['csrf'] ?? '';
if (empty($_SESSION[CSRF_SESSION_KEY]) || !hash_equals($_SESSION[CSRF_SESSION_KEY], (string)$csrfToken)) {
    echo json_encode(['ok'=>false,'error'=>'Invalid CSRF token']);
    exit;
}

$uid = (int)$_SESSION['user_id'];
$pdo = get_pdo();
$body = is_array($rawInput) ? $rawInput : $_POST;

$action = $body['action'] ?? '';

try {
    if ($action === 'generate_key') {
        $name = trim($body['name'] ?? '');
        if (!$name) { echo json_encode(['ok'=>false,'error'=>'Name required']); exit; }
        if (mb_strlen($name) > 120) $name = mb_substr($name,0,120);

        $raw = generate_api_key_hex(API_KEY_LENGTH_BYTES); // hex, length 256
        $key_hash = hash('sha512', $raw);
        $enc = encrypt_data($raw);
        $stmt = $pdo->prepare("INSERT INTO api_keys (user_id, name, key_hash, encrypted_key) VALUES (:uid, :name, :kh, :enc)");
        $stmt->execute([':uid'=>$uid, ':name'=>$name, ':kh'=>$key_hash, ':enc'=>$enc]);

        // Return the plain key once (show in UI modal)
        echo json_encode(['ok'=>true, 'plain_key'=>$raw, 'id'=>$pdo->lastInsertId()]);
        exit;
    } elseif ($action === 'revoke_key') {
        $id = (int)($body['id'] ?? 0);
        if (!$id) { echo json_encode(['ok'=>false,'error'=>'Invalid id']); exit; }
        $stmt = $pdo->prepare("UPDATE api_keys SET revoked = 1 WHERE id = :id AND user_id = :uid");
        $stmt->execute([':id'=>$id, ':uid'=>$uid]);
        echo json_encode(['ok'=>true]);
        exit;
    } elseif ($action === 'rotate_key') {
        // Rotate an existing key: replace stored encrypted_key and hash, return the new raw key (once)
        $id = (int)($body['id'] ?? 0);
        if (!$id) { echo json_encode(['ok'=>false,'error'=>'Invalid id']); exit; }
        // Verify ownership & not revoked
        $stmt = $pdo->prepare("SELECT id, revoked FROM api_keys WHERE id = :id AND user_id = :uid LIMIT 1");
        $stmt->execute([':id'=>$id, ':uid'=>$uid]);
        $row = $stmt->fetch();
        if (!$row) { echo json_encode(['ok'=>false,'error'=>'Key not found']); exit; }
        if ((int)$row['revoked'] === 1) { echo json_encode(['ok'=>false,'error'=>'Key revoked']); exit; }

        $raw = generate_api_key_hex(API_KEY_LENGTH_BYTES);
        $key_hash = hash('sha512', $raw);
        $enc = encrypt_data($raw);
        $upd = $pdo->prepare("UPDATE api_keys SET key_hash = :kh, encrypted_key = :enc, last_used_at = NULL WHERE id = :id AND user_id = :uid");
        $upd->execute([':kh'=>$key_hash, ':enc'=>$enc, ':id'=>$id, ':uid'=>$uid]);

        echo json_encode(['ok'=>true, 'plain_key'=>$raw]);
        exit;
    } elseif ($action === 'save_roblox') {
        $key = trim($body['key'] ?? '');
        if (!$key) { echo json_encode(['ok'=>false,'error'=>'Key required']); exit; }
        $enc = encrypt_data($key);
        $stmt = $pdo->prepare("UPDATE users SET roblox_api_encrypted = :enc WHERE id = :id");
        $stmt->execute([':enc'=>$enc, ':id'=>$uid]);
        echo json_encode(['ok'=>true]);
        exit;
    } elseif ($action === 'delete_roblox') {
        $stmt = $pdo->prepare("UPDATE users SET roblox_api_encrypted = NULL WHERE id = :id");
        $stmt->execute([':id'=>$uid]);
        echo json_encode(['ok'=>true]);
        exit;
    } elseif ($action === 'reveal_key_once') {
        // reveal raw key once for a particular api_key id (if you stored encrypted raw)
        $id = (int)($body['id'] ?? 0);
        if (!$id) { echo json_encode(['ok'=>false,'error'=>'Invalid id']); exit; }
        $stmt = $pdo->prepare("SELECT encrypted_key, revoked FROM api_keys WHERE id = :id AND user_id = :uid LIMIT 1");
        $stmt->execute([':id'=>$id, ':uid'=>$uid]);
        $row = $stmt->fetch();
        if (!$row) { echo json_encode(['ok'=>false,'error'=>'Key not found']); exit; }
        if ((int)$row['revoked'] === 1) { echo json_encode(['ok'=>false,'error'=>'Key revoked']); exit; }
        $raw = decrypt_data($row['encrypted_key']);
        // Note: because encrypted_key stores the raw, we can return it. The UI must warn this is only once.
        echo json_encode(['ok'=>true,'plain_key'=>$raw]);
        exit;
    } else {
        echo json_encode(['ok'=>false,'error'=>'Unknown action']);
        exit;
    }
} catch (Throwable $e) {
    http_response_code(500);
    error_log("API error: " . $e->getMessage());
    echo json_encode(['ok'=>false,'error'=>'Server error']);
    exit;
}
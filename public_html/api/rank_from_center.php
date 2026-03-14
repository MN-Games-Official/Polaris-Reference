<?php
// public_html/api/rank_from_center.php
// Rank user from rank center (called from Roblox)

require_once __DIR__ . '/../../private/src/RnkParser.php';
require_once __DIR__ . '/../../private/src/PromotionService.php';
require_once __DIR__ . '/../../private/src/Env.php';
require_once __DIR__ . '/../crypto.php';
require_once __DIR__ . '/../db.php';

Env::load(__DIR__ . '/../../private/.env');

header('Content-Type: application/json; charset=utf-8');

// Debug: log incoming request headers and body
require_once __DIR__ . '/../../private/src/logger.php';
promotion_debug_log('rank_from_center.incoming', ['headers'=>getallheaders(), 'body_raw'=>file_get_contents('php://input'), 'post'=>$_POST]);

$input = json_decode(file_get_contents('php://input'), true) ?? $_POST;

$rank_center_id = $input['rank_center_id'] ?? null;
$user_id = (int)($input['user_id'] ?? 0);
$gamepass_id = (int)($input['gamepass_id'] ?? 0);

if (!$rank_center_id || !$user_id || !$gamepass_id) {
    echo json_encode(['ok' => false, 'error' => 'Missing parameters']);
    exit;
}

// Load rank center
$file_path = __DIR__ . '/../../private/storage/rank-centers/' . $rank_center_id;
if (!file_exists($file_path)) {
    echo json_encode(['ok' => false, 'error' => 'Rank center not found']);
    exit;
}

$content = file_get_contents($file_path);
$parser = new RnkParser();
$config = $parser->parse($content);

if (!$config) {
    echo json_encode(['ok' => false, 'error' => 'Invalid rank center']);
    exit;
}

$creator_id = $config['creator_id'];
$group_id = $config['group_id'];

// Find rank
$rank_id = null;
foreach ($config['ranks'] as $rank) {
    if ((int)$rank['gamepass_id'] === $gamepass_id) {
        $rank_id = (int)$rank['rank_id'];
        break;
    }
}

if ($rank_id === null) {
    echo json_encode(['ok' => false, 'error' => 'Gamepass not found in rank center']);
    exit;
}

// Get Roblox API key
$pdo = get_pdo();
$stmt = pdoPrepare($pdo, "SELECT roblox_api_encrypted FROM users WHERE id = :id LIMIT 1");
$stmt->execute([':id' => $creator_id]);
$ur = $stmt->fetch(PDO::FETCH_ASSOC);
if (!$ur || empty($ur['roblox_api_encrypted'])) {
    echo json_encode(['ok' => false, 'error' => 'No Roblox API key for creator']);
    exit;
}
try {
    $robloxApiKey = decrypt_data($ur['roblox_api_encrypted']);
} catch (Throwable $e) {
    echo json_encode(['ok' => false, 'error' => 'API key decryption failed']);
    exit;
}

// Log partial info about decrypted key (masked)
promotion_debug_log('rank_from_center.roblox_key_decrypted', ['creator_id'=>$creator_id,'decrypted_preview'=>substr($robloxApiKey,0,8).'...'.substr($robloxApiKey,-8),'len'=>strlen($robloxApiKey)]);

// Promote
$ps = new PromotionService($robloxApiKey);
promotion_debug_log('rank_from_center.promotion_call', ['group_id'=>$group_id,'user_id'=>$user_id,'rank_id'=>$rank_id]);
$result = $ps->promoteUser($group_id, $user_id, $rank_id);
promotion_debug_log('rank_from_center.promotion_result', ['group_id'=>$group_id,'user_id'=>$user_id,'rank_id'=>$rank_id,'result'=>$result]);

echo json_encode(['ok' => $result['success'], 'message' => $result['message']]);
?>
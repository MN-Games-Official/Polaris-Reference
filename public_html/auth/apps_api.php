<?php
// apps_api.php
// JSON API to manage applications owned by authenticated users.
// Actions: list, get, create, update, delete
require_once __DIR__ . '/db.php';
require_once __DIR__ . '/crypto.php';
session_start();
header('Content-Type: application/json');

if (empty($_SESSION['user_id'])) {
    http_response_code(401);
    echo json_encode(['ok'=>false,'error'=>'Not authenticated']);
    exit;
}
$uid = (int)$_SESSION['user_id'];
$pdo = get_pdo();

// Accept input as JSON or form
$input = json_decode(file_get_contents('php://input'), true) ?? $_POST;
$action = $input['action'] ?? '';

try {
    if ($action === 'list') {
        // Return apps owned by user
        $stmt = $pdo->prepare("SELECT id, name, description, group_id, target_role, pass_score, created_at, updated_at FROM applications WHERE user_id = :uid ORDER BY updated_at DESC");
        $stmt->execute([':uid'=>$uid]);
        $rows = $stmt->fetchAll();
        echo json_encode(['ok'=>true,'apps'=>$rows]);
        exit;
    }

    if ($action === 'get') {
        $id = (int)($input['id'] ?? 0);
        if (!$id) { echo json_encode(['ok'=>false,'error'=>'Missing id']); exit; }
        $stmt = $pdo->prepare("SELECT * FROM applications WHERE id = :id AND user_id = :uid LIMIT 1");
        $stmt->execute([':id'=>$id,':uid'=>$uid]);
        $app = $stmt->fetch();
        if (!$app) { echo json_encode(['ok'=>false,'error'=>'Application not found or access denied']); exit; }
        echo json_encode(['ok'=>true,'app'=>$app]);
        exit;
    }

    if ($action === 'create') {
        $name = trim($input['name'] ?? '');
        $group_id = (int)($input['group_id'] ?? 0);
        $target_role = (int)($input['target_role'] ?? 0);
        $pass_score = (int)($input['pass_score'] ?? 70);
        $description = trim($input['description'] ?? '');
        $styling = isset($input['styling']) ? json_encode($input['styling']) : null;
        $questions = isset($input['questions']) ? json_encode($input['questions']) : null;

        if (!$name || !$group_id || !$target_role) {
            echo json_encode(['ok'=>false,'error'=>'Missing required fields']); exit;
        }

        $ins = $pdo->prepare("INSERT INTO applications (user_id, name, description, group_id, target_role, pass_score, styling, questions) VALUES (:uid,:name,:desc,:gid,:tr,:ps,:sty,:q)");
        $ins->execute([
            ':uid'=>$uid, ':name'=>$name, ':desc'=>$description, ':gid'=>$group_id,
            ':tr'=>$target_role, ':ps'=>$pass_score, ':sty'=>$styling, ':q'=>$questions
        ]);
        $id = $pdo->lastInsertId();
        echo json_encode(['ok'=>true,'id'=>$id]);
        exit;
    }

    if ($action === 'update') {
        $id = (int)($input['id'] ?? 0);
        if (!$id) { echo json_encode(['ok'=>false,'error'=>'Missing id']); exit; }
        // verify ownership
        $stmt = $pdo->prepare("SELECT id FROM applications WHERE id = :id AND user_id = :uid LIMIT 1");
        $stmt->execute([':id'=>$id,':uid'=>$uid]);
        if (!$stmt->fetch()) { echo json_encode(['ok'=>false,'error'=>'Not found or access denied']); exit; }

        $name = trim($input['name'] ?? '');
        $group_id = (int)($input['group_id'] ?? 0);
        $target_role = (int)($input['target_role'] ?? 0);
        $pass_score = (int)($input['pass_score'] ?? 70);
        $description = trim($input['description'] ?? '');
        $styling = isset($input['styling']) ? json_encode($input['styling']) : null;
        $questions = isset($input['questions']) ? json_encode($input['questions']) : null;

        $upd = $pdo->prepare("UPDATE applications SET name=:name, description=:desc, group_id=:gid, target_role=:tr, pass_score=:ps, styling=:sty, questions=:q WHERE id=:id AND user_id=:uid");
        $upd->execute([
            ':name'=>$name, ':desc'=>$description, ':gid'=>$group_id, ':tr'=>$target_role, ':ps'=>$pass_score,
            ':sty'=>$styling, ':q'=>$questions, ':id'=>$id, ':uid'=>$uid
        ]);
        echo json_encode(['ok'=>true]);
        exit;
    }

    if ($action === 'delete') {
        $id = (int)($input['id'] ?? 0);
        if (!$id) { echo json_encode(['ok'=>false,'error'=>'Missing id']); exit; }
        $stmt = $pdo->prepare("DELETE FROM applications WHERE id = :id AND user_id = :uid");
        $stmt->execute([':id'=>$id,':uid'=>$uid]);
        echo json_encode(['ok'=>true]);
        exit;
    }

    echo json_encode(['ok'=>false,'error'=>'Unknown action']);
    exit;
} catch (Throwable $e) {
    http_response_code(500);
    error_log("apps_api error: " . $e->getMessage());
    echo json_encode(['ok'=>false,'error'=>'Server error']);
    exit;
}
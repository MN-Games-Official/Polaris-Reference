<?php
// public_html/auth/rank.php
// Rank endpoint — grades a submission (supports batch short-answer grading) and promotes applicant
// using the application's owner's stored Roblox API key (encrypted in users.roblox_api_encrypted).
//
// Authentication:
// - Session-based: $_SESSION['user_id']
// - API key header: X-API-Key or X-Polaris-API-Key => decrypt api_keys.encrypted_key and compare
//
// Input JSON:
// {
//   "action": "grade_and_promote",            // supported action
//   "app_id": "<app id>",
//   "applicant_id": 12345,                    // Roblox user id
//   "membership_id": 98765,                   // optional
//   "answers": { "q1": "...", "q2": "...", ... }
// }
//
// Response:
// { ok:true, passed: bool, total_score: n, max_score: n, breakdown: {...}, promotion: {...} }
// or { ok:false, error: "..." }

require_once __DIR__ . '/db.php';
require_once __DIR__ . '/crypto.php';
require_once __DIR__ . '/../../private/src/Env.php';
require_once __DIR__ . '/../../private/src/FeatherlessGrader.php';
require_once __DIR__ . '/../../private/src/AstParser.php';
require_once __DIR__ . '/../../private/src/Helpers.php';

// PromotionService is provided as a standalone class in private/src/PromotionService.php
// rank.php will retrieve the per-account Roblox API key and pass it securely into PromotionService
require_once __DIR__ . '/../../private/src/PromotionService.php';

// Load environment variables for this script (project private .env)
Env::load(__DIR__ . '/../../private/.env');

if (function_exists('session_status') && session_status() === PHP_SESSION_NONE) {
    // Start session only when none is active to avoid warnings when called from other includes
    session_start();
}
header('Content-Type: application/json; charset=utf-8');

// Global error/exception handlers to ensure all failures are logged to rank_debug.log
if (!function_exists('rank_global_error_handlers_installed')) {
    function rank_log_error_detail($tag, $data) {
        if (function_exists('debug_log')) debug_log($tag, $data);
        // also ensure PHP error_log receives it
        error_log("[rank] {$tag} " . json_encode($data));
    }

    set_error_handler(function($errno, $errstr, $errfile, $errline) {
        $data = ['errno'=>$errno,'message'=>$errstr,'file'=>$errfile,'line'=>$errline];
        rank_log_error_detail('php_error', $data);
        // do not execute PHP internal handler
        return true;
    });

    set_exception_handler(function($e) {
        $data = ['message'=>$e->getMessage(),'code'=>$e->getCode(),'file'=>$e->getFile(),'line'=>$e->getLine(),'trace'=>substr($e->getTraceAsString(),0,2000)];
        rank_log_error_detail('uncaught_exception', $data);
        http_response_code(500);
        echo json_encode(['ok'=>false,'error'=>'Internal server error']);
        exit;
    });

    register_shutdown_function(function() {
        $err = error_get_last();
        if ($err) {
            rank_log_error_detail('shutdown_error', $err);
        }
    });
    define('rank_global_error_handlers_installed', true);
}

$pdo = get_pdo();
// Helper to prepare a statement with automatic reconnect on MySQL 'server has gone away'
function pdoPrepare(&$pdo, $sql) {
    // If $pdo is not a valid PDO (null or other), create a fresh one now
    if (!$pdo || !($pdo instanceof PDO)) {
        $pdo = get_pdo();
    }
    try {
        return $pdo->prepare($sql);
    } catch (PDOException $e) {
        $msg = $e->getMessage();
        if (stripos($msg, 'server has gone away') !== false || stripos($msg, 'MySQL server has gone away') !== false) {
            if (function_exists('debug_log')) debug_log('[rank] pdoPrepare: reconnecting after gone away', ['err' => $msg]);
            // attempt to recreate pdo and retry once
            $pdo = get_pdo();
            return $pdo->prepare($sql);
        }
        throw $e;
    }
}
$input = json_decode(file_get_contents('php://input'), true) ?? $_POST;

// Authenticate: prefer session, otherwise API key header lookup
$uid = null;
$auth_method = null;
if (!empty($_SESSION['user_id'])) {
    $uid = (int)$_SESSION['user_id'];
    $auth_method = 'session';
} else {
    $headers = function_exists('getallheaders') ? getallheaders() : [];
    $apiKey = $headers['X-API-Key'] ?? $headers['X-Polaris-API-Key'] ?? ($_SERVER['HTTP_X_API_KEY'] ?? $_SERVER['HTTP_X_POLARIS_API_KEY'] ?? null);
    if ($apiKey) {
        // Fetch all active api_keys, decrypt encrypted_key, and compare to $apiKey
        $stmt = pdoPrepare($pdo, "SELECT * FROM api_keys WHERE (revoked = 0 OR revoked IS NULL)");
        $stmt->execute();
        $keys = $stmt->fetchAll(PDO::FETCH_ASSOC);
        foreach ($keys as $row) {
            if (!empty($row['encrypted_key'])) {
                try {
                    $decrypted = decrypt_data($row['encrypted_key']);
                    if ($decrypted === $apiKey) {
                        $uid = (int)$row['user_id'];
                        $auth_method = 'api_key';
                        break;
                    }
                } catch (Throwable $e) {
                    // Skip invalid encrypted_key
                    continue;
                }
            }
        }
        if ($uid === null) {
            http_response_code(401);
            echo json_encode(['ok' => false, 'error' => 'Invalid API key']);
            exit;
        }
    }
}
if (function_exists('debug_log')) debug_log('[rank] Authenticated', ['uid'=>$uid,'method'=>$auth_method]);

if ((isset($input['action']) && $input['action'] === 'set_rank') || (!isset($input['action']) && !empty($input['group_id']))) {
    // Handle set_rank action: authenticate with Polaris API key, retrieve Roblox key, then promote user
    $api_key = $input['api_key'] ?? null;
    if (!$api_key) {
        echo json_encode(['ok' => false, 'error' => 'Missing api_key']);
        exit;
    }

    // Authenticate using Polaris API key
    $stmt = pdoPrepare($pdo, "SELECT * FROM api_keys WHERE (revoked = 0 OR revoked IS NULL)");
    $stmt->execute();
    $keys = $stmt->fetchAll(PDO::FETCH_ASSOC);
    $uid = null;
    foreach ($keys as $row) {
        if (!empty($row['encrypted_key'])) {
            try {
                $decrypted = decrypt_data($row['encrypted_key']);
                if ($decrypted === $api_key) {
                    $uid = (int)$row['user_id'];
                    break;
                }
            } catch (Throwable $e) {
                continue;
            }
        }
    }
    if ($uid === null) {
        echo json_encode(['ok' => false, 'error' => 'Invalid API key']);
        exit;
    }

    // Retrieve owner's Roblox API key
    $stmt2 = pdoPrepare($pdo, "SELECT roblox_api_encrypted FROM users WHERE id = :id LIMIT 1");
    $stmt2->execute([':id' => $uid]);
    $ur = $stmt2->fetch(PDO::FETCH_ASSOC);
    if (!$ur || empty($ur['roblox_api_encrypted'])) {
        echo json_encode(['ok' => false, 'error' => 'No Roblox API key stored for account']);
        exit;
    }
    try {
        $robloxApiKey = decrypt_data($ur['roblox_api_encrypted']);
    } catch (Throwable $e) {
        echo json_encode(['ok' => false, 'error' => 'Roblox API key decryption failed']);
        exit;
    }

    // Validate other params
    $group_id = $input['group_id'] ?? null;
    $rank_id = $input['rank_id'] ?? null;
    $user_id = $input['user_id'] ?? null;
    if (!$group_id || !$rank_id || !$user_id) {
        echo json_encode(['ok' => false, 'error' => 'Missing group_id, rank_id, or user_id']);
        exit;
    }

    try {
        $ps = new PromotionService($robloxApiKey);
        $result = $ps->promoteUser($group_id, $user_id, $rank_id);
        echo json_encode(['ok' => true, 'result' => $result]);
    } catch (Throwable $e) {
        echo json_encode(['ok' => false, 'error' => 'Promotion failed: ' . $e->getMessage()]);
    }
    exit;
}

if ($uid === null) {
    http_response_code(401);
    echo json_encode(['ok' => false, 'error' => 'Not authenticated']);
    exit;
}

// Check action
$action = $input['action'] ?? ($input['group_id'] ? 'set_rank' : 'grade_and_promote');
if ($action !== 'grade_and_promote' && $action !== 'promote' && $action !== 'set_rank') {
    echo json_encode(['ok' => false, 'error' => 'Unsupported action']);
    exit;
}

// Validate params
$app_id_raw = $input['app_id'] ?? $input['appId'] ?? null;
$applicant_id = isset($input['applicant_id']) ? (int)$input['applicant_id'] : (isset($input['target_roblox_id']) ? (int)$input['target_roblox_id'] : 0);
$membership_id = $input['membership_id'] ?? $input['membershipId'] ?? null;
$answers = $input['answers'] ?? [];

// Helper: return raw answer value (could be string or array) and stringified form
function getAnswerRaw(array $answers, $qid) {
    if (!array_key_exists($qid, $answers)) return '';
    $v = $answers[$qid];
    if (is_array($v) && array_key_exists('answer', $v)) return $v['answer'];
    return $v;
}

function getAnswerString(array $answers, $qid) {
    $raw = getAnswerRaw($answers, $qid);
    if (is_array($raw)) {
        // If numeric-indexed array, join; otherwise JSON-encode
        $keys = array_keys($raw);
        $allNumeric = count($keys) > 0 && array_reduce($keys, fn($c,$k)=> $c && is_int($k), true);
        if ($allNumeric) return implode(', ', $raw);
        return json_encode($raw, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }
    return (string)$raw;
}

// Only require app_id/applicant_id for grading actions
if ($action === 'grade_and_promote' || $action === 'promote') {
    if (!$app_id_raw || !$applicant_id) {
        echo json_encode(['ok' => false, 'error' => 'Missing app_id or applicant_id']);
        exit;
    }
}

$app_id = is_numeric($app_id_raw) ? (int)$app_id_raw : $app_id_raw;

// Fetch application record (from DB if present)
$stmt = pdoPrepare($pdo, "SELECT * FROM applications WHERE id = :id LIMIT 1");
$stmt->execute([':id' => $app_id]);
$appRow = $stmt->fetch(PDO::FETCH_ASSOC);

$appConfig = null;
if ($appRow) {
    // attempt to build config from DB fields if present
    $appConfig = [
        'app' => [
            'id' => $appRow['id'],
            'name' => $appRow['name'] ?? '',
            'description' => $appRow['description'] ?? '',
            'group_id' => $appRow['group_id'] ?? null,
            'target_role' => $appRow['target_role'] ?? null,
            'pass_score' => $appRow['pass_score'] ?? null,
            'creator_id' => $appRow['user_id'] ?? null
        ],
        'style' => null,
        'questions' => null
    ];
    if (!empty($appRow['questions'])) {
        $maybe = json_decode($appRow['questions'], true);
        if (is_array($maybe)) $appConfig['questions'] = $maybe;
    }
    if (!empty($appRow['styling'])) {
        $maybe = json_decode($appRow['styling'], true);
        if (is_array($maybe)) $appConfig['style'] = $maybe;
    }
}

// Fallback: try to load .astappcnt file if DB row not present or incomplete
if (!$appConfig || empty($appConfig['questions'])) {
    // Correct path: two levels up from public_html/auth -> private/storage/apps
    $astFile = __DIR__ . '/../../private/storage/apps/' . basename($app_id) . '.astappcnt';
    if (function_exists('debug_log')) debug_log('[rank] Trying ast file', $astFile);
    if (file_exists($astFile)) {
        try {
            $parser = new AstParser();
            $content = @file_get_contents($astFile);
            if ($content === false) {
                if (function_exists('debug_log')) debug_log('[rank] Ast file found but could not be read', $astFile);
            } else {
                $parsed = $parser->parse($content);
                if ($parsed) {
                    $appConfig = $parsed;
                } else {
                    if (function_exists('debug_log')) debug_log('[rank] Ast parser returned no config', $astFile);
                }
            }
        } catch (Throwable $e) {
            if (function_exists('debug_log')) debug_log('[rank] Ast parse error', ['file'=>$astFile,'err'=>$e->getMessage()]);
            // Ignore parse errors, continue without config
        }
    } else {
        if (function_exists('debug_log')) debug_log('[rank] Ast file not found', $astFile);
    }
}

if (function_exists('debug_log')) debug_log('[rank] appConfig present', isset($appConfig) ? (is_array($appConfig) ? 'yes' : 'no') : 'no');

if (!$appConfig) {
    echo json_encode(['ok' => false, 'error' => 'Application configuration not found']);
    exit;
}

// Wrap the remainder of the request processing in a try/catch so any throwable is logged
try {
    // Extra verbose debug dump at the top of the processing block to trace full request state
    if (function_exists('debug_log')) {
        $reqBody = @file_get_contents('php://input');
        $hdrs = function_exists('getallheaders') ? getallheaders() : [];
        debug_log('[rank] processing_start', [
            'timestamp' => date('c'),
            'uid' => $uid,
            'auth_method' => $auth_method,
            'action' => $action,
            'app_id_raw' => $app_id_raw,
            'applicant_id' => $applicant_id,
            'membership_id' => $membership_id,
            'headers' => $hdrs,
            'server' => [
                'REQUEST_METHOD'=>$_SERVER['REQUEST_METHOD'] ?? null,
                'REMOTE_ADDR'=>$_SERVER['REMOTE_ADDR'] ?? null,
                'HTTP_USER_AGENT'=>$_SERVER['HTTP_USER_AGENT'] ?? null
            ],
            'raw_body' => $reqBody,
            'decoded_input' => $input,
            'backtrace' => debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS, 10)
        ]);
    }

    // continue to grading (single canonical implementation follows)

// Verify requester is owner of app (only owners may call this endpoint)
$appOwnerId = isset($appConfig['app']['creator_id']) ? (int)$appConfig['app']['creator_id'] : (isset($appRow['user_id']) ? (int)$appRow['user_id'] : null);
if ($appOwnerId !== $uid) {
    echo json_encode(['ok' => false, 'error' => 'Not authorized to act on this application (must be app owner)']);
    exit;
}

// Build question map
$qmap = [];
foreach ($appConfig['questions'] ?? [] as $q) {
    if (!empty($q['id'])) $qmap[$q['id']] = $q;
}

// Short-answer ids
$shortIds = [];
foreach ($qmap as $qid => $q) {
    if (($q['type'] ?? '') === 'short_answer') $shortIds[] = $qid;
}

if (function_exists('debug_log')) debug_log('[rank] Question map built', ['count' => count($qmap), 'short_answers' => count($shortIds)]);

// Close DB connection before performing potentially long external calls (grading)
// This avoids MySQL closing idle connections due to low `wait_timeout` during long external requests.
if (isset($pdo) && ($pdo instanceof PDO)) {
    if (function_exists('debug_log')) debug_log('[rank] closing_db_connection_before_grading', ['reason' => 'prevent wait_timeout during long external calls']);
    $pdo = null;
}

$batchResults = [];
if (count($shortIds) > 1) {
    $pairs = [];
    foreach ($shortIds as $qid) {
        $q = $qmap[$qid];
        $pairs[] = [
            'id' => $qid,
            'question' => $q['text'] ?? ($q['prompt'] ?? ''),
            'answer' => getAnswerString($answers, $qid),
            'criteria' => $q['grading_criteria'] ?? '',
            'max_score' => isset($q['points']) ? floatval($q['points']) : 0.0
        ];
    }
    debug_log('[rank] batch_grading_pairs_prepared', ['count' => count($pairs), 'pairs' => array_map(function($p) { return ['id'=>$p['id'], 'answer'=>$p['answer']]; }, $pairs)]);
    try {
        debug_log('[rank] batch_grading_start', ['count'=>count($pairs)]);
        $grader = new FeatherlessGrader();
        $batchResults = $grader->gradeShortAnswersBatch($pairs);
        debug_log('[rank] batch_grading_success', ['results_count' => count($batchResults), 'results' => $batchResults]);
    } catch (Throwable $e) {
        // fallback: mark each with zero / provisional
        debug_log('[rank] batch_grading_exception', ['error' => $e->getMessage(), 'code' => $e->getCode()]);
        foreach ($pairs as $p) $batchResults[$p['id']] = ['score' => 0.0, 'feedback' => 'Grading service error'];
    }
} else {
    debug_log('[rank] batch_grading_skipped', ['short_answer_count' => count($shortIds)]);
}

// Grade all questions
debug_log('[rank] grading_all_questions_start', ['question_count' => count($qmap), 'batch_results_count' => count($batchResults)]);
$total = 0.0;
$maxTotal = 0.0;
$breakdown = [];

foreach ($qmap as $qid => $q) {
    debug_log('[rank] grading_question_start', ['qid' => $qid, 'type' => $q['type'] ?? 'unknown', 'points' => $q['points'] ?? 0]);
    $type = $q['type'] ?? '';
    $points = isset($q['points']) ? floatval($q['points']) : 0.0;

    if ($type === 'multiple_choice') {
        $maxTotal += $points;
        $selected = getAnswerRaw($answers, $qid) ?? null;
        $correct = null;
        foreach ($q['options'] ?? [] as $opt) if (!empty($opt['correct'])) $correct = $opt['id'] ?? $correct;
        $earned = ($selected !== null && $selected === $correct) ? $points : 0.0;
        $total += $earned;
        $breakdown[$qid] = ['type'=>'multiple_choice','earned'=>$earned,'max'=>$points,'selected'=>$selected,'correct'=>$correct];
        debug_log('[rank] grading_question_result', ['qid' => $qid, 'type' => 'multiple_choice', 'earned' => $earned, 'max' => $points, 'selected' => $selected, 'correct' => $correct]);
    } elseif ($type === 'checkboxes') {
        $maxScore = isset($q['max_score']) ? floatval($q['max_score']) : $points;
        $maxTotal += $maxScore;
        $sc = $q['scoring'] ?? ['points_per_correct'=>1,'penalty_per_incorrect'=>0];
        $per = floatval($sc['points_per_correct'] ?? 1);
        $penalty = floatval($sc['penalty_per_incorrect'] ?? 0);
        $selected = getAnswerRaw($answers, $qid) ?? [];
        $earned = 0.0;
        foreach ($q['options'] ?? [] as $opt) {
            $optId = $opt['id'] ?? null;
            $isCorrect = !empty($opt['correct']);
            $isSelected = $optId !== null && is_array($selected) ? in_array($optId, $selected, true) : false;
            if ($isSelected && $isCorrect) $earned += $per;
            if ($isSelected && !$isCorrect) $earned -= $penalty;
        }
        if ($earned < 0) $earned = 0;
        if ($earned > $maxScore) $earned = $maxScore;
        $total += $earned;
        $breakdown[$qid] = ['type'=>'checkboxes','earned'=>$earned,'max'=>$maxScore,'selected'=>$selected];
        debug_log('[rank] grading_question_result', ['qid' => $qid, 'type' => 'checkboxes', 'earned' => $earned, 'max' => $maxScore, 'selected' => $selected, 'scoring' => $sc]);
    } elseif ($type === 'short_answer') {
        $maxTotal += $points;
        $textRaw = getAnswerRaw($answers, $qid);
        $text = is_array($textRaw) ? (is_string($textRaw[0] ?? null) ? trim((string)($textRaw[0] ?? '')) : trim(getAnswerString($answers, $qid))) : trim((string)$textRaw);
        debug_log('[rank] grading_short_answer_text', ['qid' => $qid, 'text_length' => mb_strlen($text), 'text' => $text]);
        if (isset($q['max_length']) && mb_strlen($text) > (int)$q['max_length']) {
            $earned = 0.0;
            $feedback = 'Answer too long';
            debug_log('[rank] grading_short_answer_too_long', ['qid' => $qid, 'max_length' => $q['max_length'], 'actual_length' => mb_strlen($text)]);
        } else {
            if (isset($batchResults[$qid])) {
                $r = $batchResults[$qid];
                $earned = max(0, min($points, floatval($r['score'] ?? 0.0)));
                $feedback = $r['feedback'] ?? '';
                debug_log('[rank] grading_short_answer_batch_result', ['qid' => $qid, 'earned' => $earned, 'max' => $points, 'feedback' => $feedback]);
            } else {
                try {
                    debug_log('[rank] grading_single_start', ['qid'=>$qid,'text'=>$text,'max'=>$points]);
                    $grader = new FeatherlessGrader();
                    $g = $grader->gradeShortAnswer($q['text'] ?? '', $text, $q['grading_criteria'] ?? '', $points);
                    debug_log('[rank] grading_single_result', ['qid'=>$qid,'result'=>$g]);
                    $earned = floatval($g['score'] ?? 0.0);
                    $feedback = $g['feedback'] ?? '';
                } catch (Throwable $e) {
                    debug_log('[rank] grading_single_exception', ['qid'=>$qid,'error'=>$e->getMessage()]);
                    $earned = round($points/2,2);
                    $feedback = 'Grading error; provisional';
                }
            }
        }
        $total += $earned;
        $breakdown[$qid] = ['type'=>'short_answer','earned'=>$earned,'max'=>$points,'feedback'=>$feedback,'answer_preview'=>mb_substr($text, 0, 50)];
        debug_log('[rank] grading_question_result', ['qid' => $qid, 'type' => 'short_answer', 'earned' => $earned, 'max' => $points, 'feedback' => $feedback]);
    } else {
        if (isset($q['points'])) $maxTotal += floatval($q['points']);
        $breakdown[$qid] = ['type'=>$type,'earned'=>0,'max'=>$points];
        debug_log('[rank] grading_question_result', ['qid' => $qid, 'type' => $type, 'earned' => 0, 'max' => $points, 'note' => 'unknown type']);
    }
}

$percent = $maxTotal > 0 ? ($total / $maxTotal) * 100.0 : 0.0;
$passScore = floatval($appConfig['app']['pass_score'] ?? 0.0);
$passed = $percent >= $passScore;
if (function_exists('debug_log')) debug_log('[rank] Grading complete', ['total_score' => $total, 'max_score' => $maxTotal, 'percent' => round($percent, 2), 'pass_score' => $passScore, 'passed' => $passed, 'breakdown' => $breakdown]);

// Persist submission to DB (submissions table)
// Ensure we have a live PDO before touching DB (we may have closed it earlier to avoid wait_timeout)
if (!$pdo || !($pdo instanceof PDO)) {
    $pdo = get_pdo();
}
debug_log('[rank] submission_persist_start', ['app_id' => $app_id, 'applicant_id' => $applicant_id, 'total' => $total, 'maxTotal' => $maxTotal, 'passed' => $passed]);
try {
    debug_log('[rank] submission_persist_creating_table');
    // Use driver-specific CREATE TABLE to avoid syntax errors between sqlite/mysql
    $driver = $pdo->getAttribute(PDO::ATTR_DRIVER_NAME);
    if ($driver === 'mysql') {
        // Use BIGINT for Roblox user ids which can exceed signed 32-bit range
        $createSql = "CREATE TABLE IF NOT EXISTS submissions (
            id BIGINT AUTO_INCREMENT PRIMARY KEY,
            app_id TEXT,
            applicant_id BIGINT UNSIGNED,
            membership_id BIGINT UNSIGNED,
            total_score DOUBLE,
            max_score DOUBLE,
            passed TINYINT(1),
            breakdown LONGTEXT,
            created_at DATETIME
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4";
    } elseif ($driver === 'sqlite') {
        $createSql = "CREATE TABLE IF NOT EXISTS submissions (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            app_id TEXT,
            applicant_id INTEGER,
            membership_id INTEGER,
            total_score REAL,
            max_score REAL,
            passed INTEGER,
            breakdown TEXT,
            created_at TEXT
        )";
    } else {
        // Fallback: try generic SQL that works on many engines
        $createSql = "CREATE TABLE IF NOT EXISTS submissions (
            id INTEGER PRIMARY KEY,
            app_id TEXT,
            applicant_id INTEGER,
            membership_id INTEGER,
            total_score REAL,
            max_score REAL,
            passed INTEGER,
            breakdown TEXT,
            created_at TEXT
        )";
    }
    try {
        $pdo->exec($createSql);
    } catch (Throwable $e) {
        // If MySQL server has gone away, try a single reconnect then retry once
        if (stripos($e->getMessage(), 'server has gone away') !== false) {
            debug_log('[rank] submission_persist_mysql_gone_away', ['error'=>$e->getMessage()]);
            // attempt reconnect by creating a fresh PDO instance via get_pdo() (auth/db.php provides get_pdo())
            try {
                $pdo = get_pdo();
                $pdo->exec($createSql);
            } catch (Throwable $e2) {
                throw $e2;
            }
        } else {
            throw $e;
        }
    }
    debug_log('[rank] submission_persist_table_created');
    debug_log('[rank] submission_persist_preparing_insert', ['breakdown_json' => json_encode($breakdown)]);
    $ins = pdoPrepare($pdo, "INSERT INTO submissions (app_id, applicant_id, membership_id, total_score, max_score, passed, breakdown, created_at) VALUES (:app,:applicant,:membership,:total,:max,:passed,:break,:created)");
    debug_log('[rank] submission_persist_executing_insert', ['params' => [
        ':app' => $app_id,
        ':applicant' => $applicant_id,
        ':membership' => $membership_id,
        ':total' => $total,
        ':max' => $maxTotal,
        ':passed' => $passed ? 1 : 0,
        ':break' => json_encode($breakdown),
        ':created' => date('c'),
    ]]);
    $ins->execute([
        ':app' => $app_id,
        ':applicant' => $applicant_id,
        ':membership' => $membership_id,
        ':total' => $total,
        ':max' => $maxTotal,
        ':passed' => $passed ? 1 : 0,
        ':break' => json_encode($breakdown),
        ':created' => date('c'),
    ]);
    debug_log('[rank] submission_persist_success');
} catch (Throwable $e) {
    // continue, don't block promotion
    debug_log('[rank] submission_persist_error', ['error' => $e->getMessage(), 'code' => $e->getCode(), 'trace' => $e->getTraceAsString()]);
}

$promotionResult = null;
if ($passed) {
    debug_log('[rank] promotion_check_passed', ['passed' => $passed, 'total_score' => $total, 'max_score' => $maxTotal, 'percent' => round($percent, 2)]);
    $groupId = $appConfig['app']['group_id'];
    $targetRank = $appConfig['app']['target_role'] ?? 218;
    debug_log('[rank] promotion_config_loaded', ['group_id' => $groupId, 'target_rank' => $targetRank, 'app_config_app_keys' => array_keys($appConfig['app'] ?? [])]);

    debug_log('[rank] promotion_starting_retrieve_key', ['uid' => $uid, 'query' => 'SELECT roblox_api_encrypted FROM users WHERE id = :id LIMIT 1']);

    // Retrieve owner's Roblox API key
    $stmt2 = pdoPrepare($pdo, "SELECT roblox_api_encrypted FROM users WHERE id = :id LIMIT 1");
    $stmt2->execute([':id' => $uid]);
    $ur = $stmt2->fetch(PDO::FETCH_ASSOC);
    debug_log('[rank] promotion_key_query_result', ['query_executed' => true, 'user_row_found' => !empty($ur), 'has_encrypted_key' => !empty($ur['roblox_api_encrypted']), 'encrypted_key_length' => strlen($ur['roblox_api_encrypted'] ?? '')]);

    if (!$ur || empty($ur['roblox_api_encrypted'])) {
        $promotionResult = ['success' => false, 'message' => 'No Roblox API key stored for account'];
        debug_log('[rank] promotion_failed_no_key', ['uid' => $uid, 'reason' => 'roblox_api_encrypted not found or empty', 'user_row' => $ur]);
    } else {
        debug_log('[rank] promotion_key_found', ['uid' => $uid, 'encrypted_key_length' => strlen($ur['roblox_api_encrypted']), 'key_starts_with' => substr($ur['roblox_api_encrypted'], 0, 10) . '...']);
        try {
            $robloxApiKey = decrypt_data($ur['roblox_api_encrypted']);
            // Mask key in logs but include prefix/length for debugging
            $masked = substr($robloxApiKey, 0, 8) . '...' . substr($robloxApiKey, -8);
            debug_log('[rank] promotion_key_decrypted', ['uid' => $uid, 'decrypted_key_length' => strlen($robloxApiKey), 'key_preview' => $masked, 'decryption_success' => !empty($robloxApiKey)]);

            debug_log('[rank] promotion_service_instantiation', ['group_id' => $groupId, 'applicant_id' => $applicant_id, 'target_rank' => $targetRank, 'api_key_provided' => !empty($robloxApiKey)]);
            try {
                debug_log('[rank] promotion_call_promote_user_function', ['calling_promoteUser' => true, 'params' => ['groupId' => $groupId, 'userId' => $applicant_id, 'targetRank' => $targetRank]]);
                // Extra debug: log roles endpoint call/response via helper
                $beforeRoles = rank_getRolesMap($robloxApiKey, $groupId);
                debug_log('[rank] promotion_roles_before_call', ['roles_map_sample' => array_slice($beforeRoles,0,10)]);
                $promotionResult = promoteUserWithKey($robloxApiKey, $groupId, $applicant_id, $targetRank);
                debug_log('[rank] promotion_promote_user_returned', ['result' => $promotionResult, 'success' => $promotionResult['success'] ?? false]);
                // Always attach raw_response preview if present
                if (is_array($promotionResult) && !empty($promotionResult['raw_response'])) {
                    debug_log('[rank] promotion_raw_response_preview', ['len' => strlen($promotionResult['raw_response']), 'preview' => substr($promotionResult['raw_response'],0,400)]);
                }
            } catch (Throwable $e) {
                $promotionResult = ['success' => false, 'message' => 'Promotion error: ' . $e->getMessage()];
                debug_log('[rank] promotion_exception', ['error' => $e->getMessage(), 'code' => $e->getCode(), 'trace' => substr($e->getTraceAsString(), 0, 500) . '...']);
            }
        } catch (Throwable $e) {
            $promotionResult = ['success' => false, 'message' => 'Roblox API key decryption failed: ' . $e->getMessage()];
            debug_log('[rank] promotion_decryption_failed', ['uid' => $uid, 'error' => $e->getMessage()]);
        }
    }
    debug_log('[rank] promotion_final_result', ['promotion_attempted' => true, 'result' => $promotionResult, 'passed' => $passed]);
} else {
    debug_log('[rank] promotion_skipped_not_passed', ['passed' => $passed, 'total_score' => $total, 'max_score' => $maxTotal, 'percent' => round($percent, 2), 'pass_score' => $passScore]);
}

} catch (Throwable $e) {
    if (function_exists('debug_log')) debug_log('[rank] main_exception', ['error' => $e->getMessage(), 'trace' => substr($e->getTraceAsString(),0,2000)]);
    error_log('[rank] main_exception: ' . $e->getMessage());
    http_response_code(500);
    echo json_encode(['ok'=>false,'error'=>'Internal server error']);
    exit;
}

if (function_exists('debug_log')) debug_log('[rank] Request complete', ['passed' => $passed, 'total_score' => $total, 'promotion' => $promotionResult ? 'attempted' : 'skipped']);

$response = [
    'ok' => true,
    'passed' => $passed,
    'total_score' => $total,
    'max_score' => $maxTotal,
    'percent' => round($percent, 2),
    'breakdown' => $breakdown,
    'promotion' => $promotionResult ?? null
];
debug_log('[rank] response_payload', $response);

echo json_encode($response);
exit;
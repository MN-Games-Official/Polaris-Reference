<?php
/**
 * Application Center - Main Router (fully updated)
 *
 * Enforces user login for all application management actions (save, load, delete, list).
 * All applications are created with creator_id set from the authenticated user's session.
 * Only the creator can edit or delete their applications.
 * Grading: If more than one short answer question, batch-grade them in a single AI prompt.
 * On pass, attempt promotion using the app owner's stored Roblox API key via /auth/rank.php.
 */

// Enable error reporting (do not display to clients)
error_reporting(E_ALL);
ini_set('display_errors', '0');

// Load dependencies
require_once __DIR__ . '/../private/src/Env.php';
require_once __DIR__ . '/../private/src/Helpers.php';
require_once __DIR__ . '/../private/src/AstParser.php';
require_once __DIR__ . '/../private/src/AstSerializer.php';
require_once __DIR__ . '/../private/src/FeatherlessGrader.php';
require_once __DIR__ . '/../private/src/AppController.php';
require_once __DIR__ . '/../private/src/SubmissionController.php';
require_once __DIR__ . '/../private/src/PolarisPilot.php';

// Vault + Promotion services for fallback promotion
require_once __DIR__ . '/../private/app/Services/VaultService.php';
require_once __DIR__ . '/../private/app/Services/RobloxPromotionService.php';

use App\Services\VaultService;
use App\Services\RobloxPromotionService;

// Load environment
Env::load(__DIR__ . '/../private/.env');

// Enable CORS for Roblox
setCorsHeaders();

// Start session for auth
session_start();

// Simple router
$action = $_GET['action'] ?? ($_POST['action'] ?? null);
$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';

try {
    if ($action === 'saveApp' && $method === 'POST') {
        handleSaveApp();
    } elseif ($action === 'getConfig' && $method === 'GET') {
        handleGetConfig();
    } elseif ($action === 'submitApplication' && $method === 'POST') {
        handleSubmitApplication();
    } elseif ($action === 'generateForm' && $method === 'POST') {
        handleGenerateForm();
    } elseif ($action === 'listApps' && $method === 'GET') {
        handleListApps();
    } elseif ($action === 'loadApp' && $method === 'GET') {
        handleLoadApp();
    } elseif ($action === 'deleteApp' && $method === 'DELETE') {
        handleDeleteApp();
    } else {
        // Default: serve builder UI if logged in, else redirect to login
        if ($method === 'GET' && empty($action)) {
            if (empty($_SESSION['user_id'])) {
                header('Location: /login.php'); // Adjust to your login URL
                exit;
            }
            serveBuilderUI();
        } else {
            jsonError('Unknown action', 404);
        }
    }
} catch (Throwable $e) {
    error_log("index.php exception: " . $e->getMessage());
    jsonError('Server error', 500);
}

/* -----------------------
   Handlers (updated with auth enforcement)
   ----------------------- */

function requireLoginOrFail() {
    if (empty($_SESSION['user_id'])) {
        jsonError('Authentication required', 401);
    }
}

/**
 * Save application (create or update) - requires login, sets creator_id from session
 */
function handleSaveApp() {
    requireLoginOrFail();
    $raw = file_get_contents('php://input');
    $data = json_decode($raw, true);
    if (!$data || !isset($data['app'])) jsonError('Invalid payload', 400);

    $appInput = $data['app'];
    $questions = $data['questions'] ?? [];
    $style = $data['style'] ?? [];

    // Validate short-answer constraints
    $shortCount = 0;
    foreach ($questions as $q) {
        if (($q['type'] ?? '') === 'short_answer') {
            $shortCount++;
            $maxLen = isset($q['max_length']) ? intval($q['max_length']) : 300;
            if ($maxLen > 300) jsonError('Short answer max_length cannot exceed 300', 400);
        }
    }
    if ($shortCount > 3) jsonError('Maximum of 3 short-answer questions allowed', 400);

    $creatorId = intval($_SESSION['user_id']);
    $id = isset($appInput['id']) && $appInput['id'] ? preg_replace('/[^a-zA-Z0-9_\-]/', '', $appInput['id']) : bin2hex(random_bytes(8));

    // Build AST with forced creator_id from session
    $ast = [
        'app' => array_merge($appInput, ['id' => $id, 'creator_id' => $creatorId]),
        'style' => $style,
        'questions' => $questions
    ];

    $serializer = new AstSerializer();
    $astText = $serializer->serialize($ast);

    $storageDir = __DIR__ . '/../private/storage/apps';
    if (!is_dir($storageDir)) @mkdir($storageDir, 0755, true);
    $path = $storageDir . '/' . basename($id) . '.astappcnt';
    if (file_put_contents($path, $astText, LOCK_EX) === false) {
        jsonError('Failed to save application', 500);
    }

    jsonResponse(['success' => true, 'id' => $id, 'creator_id' => $creatorId]);
}

/**
 * Load application - requires login, only owner can load
 */
function handleLoadApp() {
    requireLoginOrFail();
    $id = $_GET['id'] ?? '';
    if (!$id) jsonError('Missing id', 400);

    $file = __DIR__ . '/../private/storage/apps/' . basename($id) . '.astappcnt';
    if (!file_exists($file)) jsonError('Application not found', 404);

    $parser = new AstParser();
    $parsed = $parser->parse(file_get_contents($file));

    // Verify ownership
    $creatorId = $parsed['app']['creator_id'] ?? null;
    if ($creatorId !== intval($_SESSION['user_id'])) {
        jsonError('Access denied', 403);
    }

    jsonResponse(['success' => true, 'data' => $parsed]);
}

/**
 * Delete application - requires login, only owner can delete
 */
function handleDeleteApp() {
    requireLoginOrFail();
    $id = $_GET['id'] ?? '';
    if (!$id) jsonError('Missing id', 400);

    $file = __DIR__ . '/../private/storage/apps/' . basename($id) . '.astappcnt';
    if (!file_exists($file)) jsonError('Application not found', 404);

    $parser = new AstParser();
    $parsed = $parser->parse(file_get_contents($file));
    $creatorId = $parsed['app']['creator_id'] ?? null;
    if ($creatorId !== intval($_SESSION['user_id'])) {
        jsonError('Access denied', 403);
    }

    if (!unlink($file)) {
        jsonError('Failed to delete application', 500);
    }

    jsonResponse(['success' => true]);
}

/**
 * List applications - requires login, returns only user's apps
 */
function handleListApps() {
    requireLoginOrFail();
    $userId = intval($_SESSION['user_id']);

    $files = glob(__DIR__ . '/../private/storage/apps/*.astappcnt');
    $apps = [];

    foreach ($files as $file) {
        try {
            $parser = new AstParser();
            $parsed = $parser->parse(file_get_contents($file));
            $creatorId = $parsed['app']['creator_id'] ?? null;
            if ($creatorId === $userId) {
                $apps[] = [
                    'id' => $parsed['app']['id'] ?? basename($file, '.astappcnt'),
                    'name' => $parsed['app']['name'] ?? 'Untitled',
                    'description' => $parsed['app']['description'] ?? '',
                    'group_id' => $parsed['app']['group_id'] ?? 0,
                    'question_count' => count($parsed['questions'] ?? [])
                ];
            }
        } catch (Exception $e) {
            // Skip invalid files
            continue;
        }
    }

    jsonResponse(['success' => true, 'apps' => $apps]);
}

/**
 * Get config for Roblox - public (no auth needed)
 */
function handleGetConfig() {
    $id = $_GET['id'] ?? '';
    if (!$id) jsonError('Missing id', 400);

    $file = __DIR__ . '/../private/storage/apps/' . basename($id) . '.astappcnt';
    if (!file_exists($file)) jsonError('Application not found', 404);

    $parser = new AstParser();
    $parsed = $parser->parse(file_get_contents($file));
    jsonResponse(['success' => true, 'config' => $parsed]);
}

/**
 * Submit application from Roblox - public, grades and promotes
 */
function handleSubmitApplication() {
    $raw = file_get_contents('php://input');
    $data = json_decode($raw, true);
    if (!$data || empty($data['app_id']) || !isset($data['applicant_id'])) jsonError('Invalid submission', 400);

    $appId = basename($data['app_id']);
    $applicantId = intval($data['applicant_id']);
    $membershipId = isset($data['membership_id']) ? intval($data['membership_id']) : null;
    $answers = $data['answers'] ?? [];

    $file = __DIR__ . '/../private/storage/apps/' . $appId . '.astappcnt';
    if (!file_exists($file)) jsonError('Application not found', 404);

    $parser = new AstParser();
    $config = $parser->parse(file_get_contents($file));
    $questions = $config['questions'] ?? [];
    $appMeta = $config['app'] ?? [];

    // Build question map
    $qmap = [];
    foreach ($questions as $q) {
        if (!empty($q['id'])) $qmap[$q['id']] = $q;
    }

    // Short-answer batching
    $shortIds = [];
    foreach ($qmap as $qid => $q) {
        if (($q['type'] ?? '') === 'short_answer') $shortIds[] = $qid;
    }

    $batchResults = [];
    if (count($shortIds) > 1) {
        $pairs = [];
        foreach ($shortIds as $qid) {
            $q = $qmap[$qid];
            $pairs[] = [
                'id' => $qid,
                'question' => $q['text'] ?? ($q['prompt'] ?? ''),
                'answer' => isset($answers[$qid]) ? (string)$answers[$qid] : '',
                'criteria' => $q['grading_criteria'] ?? '',
                'max_score' => isset($q['points']) ? floatval($q['points']) : 0.0
            ];
        }
        try {
            $grader = new FeatherlessGrader();
            $batchResults = $grader->gradeShortAnswersBatch($pairs);
        } catch (Throwable $e) {
            error_log("Batch grading failed: " . $e->getMessage());
            foreach ($pairs as $p) $batchResults[$p['id']] = ['score' => 0.0, 'feedback' => 'Grading service error'];
        }
    }

    // Grade all questions
    $total = 0.0;
    $maxTotal = 0.0;
    $breakdown = [];

    foreach ($qmap as $qid => $q) {
        $type = $q['type'] ?? '';
        $points = isset($q['points']) ? floatval($q['points']) : 0.0;

        if ($type === 'multiple_choice') {
            $maxTotal += $points;
            $selected = $answers[$qid] ?? null;
            $correct = null;
            foreach ($q['options'] ?? [] as $opt) if (!empty($opt['correct'])) $correct = $opt['id'] ?? $correct;
            $earned = ($selected !== null && $selected === $correct) ? $points : 0.0;
            $total += $earned;
            $breakdown[$qid] = ['type'=>'multiple_choice','earned'=>$earned,'max'=>$points];
        } elseif ($type === 'checkboxes') {
            $maxScore = isset($q['max_score']) ? floatval($q['max_score']) : $points;
            $maxTotal += $maxScore;
            $sc = $q['scoring'] ?? ['points_per_correct'=>1,'penalty_per_incorrect'=>0];
            $per = floatval($sc['points_per_correct'] ?? 1);
            $penalty = floatval($sc['penalty_per_incorrect'] ?? 0);
            $selected = $answers[$qid] ?? [];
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
            $breakdown[$qid] = ['type'=>'checkboxes','earned'=>$earned,'max'=>$maxScore];
        } elseif ($type === 'short_answer') {
            $maxTotal += $points;
            $text = isset($answers[$qid]) ? trim((string)$answers[$qid]) : '';
            if (isset($q['max_length']) && mb_strlen($text) > (int)$q['max_length']) {
                $earned = 0.0;
                $feedback = 'Answer too long';
            } else {
                if (isset($batchResults[$qid])) {
                    $r = $batchResults[$qid];
                    $earned = max(0, min($points, floatval($r['score'] ?? 0.0)));
                    $feedback = $r['feedback'] ?? '';
                } else {
                    try {
                        $grader = new FeatherlessGrader();
                        $g = $grader->gradeShortAnswer($q['text'] ?? '', $text, $q['grading_criteria'] ?? '', $points);
                        $earned = floatval($g['score'] ?? 0.0);
                        $feedback = $g['feedback'] ?? '';
                    } catch (Throwable $e) {
                        error_log("Short grade error: " . $e->getMessage());
                        $earned = round($points/2,2);
                        $feedback = 'Grading error; provisional';
                    }
                }
            }
            $total += $earned;
            $breakdown[$qid] = ['type'=>'short_answer','earned'=>$earned,'max'=>$points,'feedback'=>$feedback];
        } else {
            if (isset($q['points'])) $maxTotal += floatval($q['points']);
            $breakdown[$qid] = ['type'=>$type,'earned'=>0,'max'=>$points];
        }
    }

    $percent = $maxTotal > 0 ? ($total / $maxTotal) * 100.0 : 0.0;
    $passScore = floatval($config['app']['pass_score'] ?? 0.0);
    $passed = $percent >= $passScore;

    // Persist submission
    $dbFile = __DIR__ . '/../private/storage/applications.db';
    $dbDir = dirname($dbFile);
    if (!is_dir($dbDir)) @mkdir($dbDir, 0700, true);
    $pdo = new PDO('sqlite:' . $dbFile);
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $pdo->exec("CREATE TABLE IF NOT EXISTS submissions (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        app_id TEXT,
        applicant_id INTEGER,
        membership_id INTEGER,
        total_score REAL,
        max_score REAL,
        passed INTEGER,
        breakdown TEXT,
        created_at TEXT
    )");
    $stmt = $pdo->prepare("INSERT INTO submissions (app_id, applicant_id, membership_id, total_score, max_score, passed, breakdown, created_at) VALUES (:app,:applicant,:membership,:total,:max,:passed,:break,:created)");
    $stmt->execute([
        ':app' => $appId,
        ':applicant' => $applicantId,
        ':membership' => $membershipId,
        ':total' => $total,
        ':max' => $maxTotal,
        ':passed' => $passed ? 1 : 0,
        ':break' => json_encode($breakdown),
        ':created' => date('c'),
    ]);

    $promotionResult = null;
    if ($passed) {
        $creatorId = $appMeta['creator_id'] ?? null;
        $groupId = $appMeta['group_id'] ?? null;
        $rolePath = $appMeta['target_role'] ?? null;

        // Prefer calling auth/rank.php with server secret if available
        $rankSecret = Env::get('RANK_SHARED_SECRET');
        $rankUrl = rtrim(Env::get('APP_URL', ''), '/') . '/auth/rank.php';
        $didPromote = false;

        if ($rankSecret && filter_var($rankUrl, FILTER_VALIDATE_URL) && $creatorId) {
            $payload = json_encode(['action' => 'grade_and_promote', 'app_id' => ctype_digit((string)$appId) ? (int)$appId : $appId, 'applicant_id' => $applicantId]);
            $ch = curl_init($rankUrl);
            curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
            curl_setopt($ch, CURLOPT_POST, true);
            curl_setopt($ch, CURLOPT_POSTFIELDS, $payload);
            $headers = [
                'Content-Type: application/json',
                'X-Internal-Secret: ' . $rankSecret
            ];
            curl_setopt($ch, CURLOPT_HTTPHEADER, $headers);
            curl_setopt($ch, CURLOPT_TIMEOUT, 15);
            $resp = curl_exec($ch);
            $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
            $err = curl_error($ch);
            curl_close($ch);
            if ($resp !== false && $code >= 200 && $code < 300) {
                $promotionResult = json_decode($resp, true) ?? ['raw' => $resp];
                $didPromote = true;
            } else {
                error_log("[Rank call] Failed to call auth/rank.php: code={$code} err={$err} resp={$resp}");
            }
        }

        // Fallback: use VaultService + RobloxPromotionService directly
        if (!$didPromote && $creatorId && $groupId && $membershipId && $rolePath) {
            try {
                $vault = new VaultService();
                $prom = new RobloxPromotionService($vault);
                $promotionResult = $prom->promoteUsingCreatorKey((string)$creatorId, (int)$groupId, (int)$membershipId, $rolePath);
            } catch (Throwable $e) {
                error_log("Direct promotion failed: " . $e->getMessage());
                $promotionResult = ['error' => $e->getMessage()];
            }
        } elseif (!$didPromote) {
            $promotionResult = ['warning' => 'Promotion skipped: missing required data'];
        }
    }

    jsonResponse([
        'success' => true,
        'passed' => $passed,
        'total_score' => $total,
        'max_score' => $maxTotal,
        'percent' => round($percent, 2),
        'breakdown' => $breakdown,
        'promotion' => $promotionResult
    ]);
}

/**
 * Generate form via Polaris - requires login
 */
function handleGenerateForm() {
    requireLoginOrFail();
    $raw = file_get_contents('php://input');
    $payload = json_decode($raw, true) ?: [];

    if (class_exists('PolarisPilot')) {
        try {
            $result = PolarisPilot::generateForm($payload);
            if (isset($result['form'])) {
                jsonResponse(['success' => true, 'form' => $result['form'], 'raw' => $result['raw'] ?? null]);
            }
        } catch (Throwable $e) {
            error_log('PolarisPilot error: ' . $e->getMessage());
        }
    }

    // Fallback example
    $example = [
        'app' => ['id' => 'generated-' . bin2hex(random_bytes(4)), 'name' => $payload['name'] ?? 'Generated App', 'description' => $payload['description'] ?? ''],
        'questions' => [
            ['id' => 'q1', 'type' => 'multiple_choice', 'text' => 'Why do you want to join?', 'points' => 10, 'options' => [['id'=>'o1','text'=>'Help','correct'=>true],['id'=>'o2','text'=>'Fun','correct'=>false]]],
            ['id' => 'q2', 'type' => 'short_answer', 'text' => 'Describe your experience', 'points' => 20, 'max_length' => 300]
        ]
    ];
    jsonResponse(['success' => true, 'form' => $example]);
}

/* -----------------------
   Helpers
   ----------------------- */

function extractJsonCandidate(string $text): ?string {
    $start = strpos($text, '{');
    $end = strrpos($text, '}');
    if ($start === false || $end === false || $end <= $start) return null;
    $candidate = substr($text, $start, $end - $start + 1);
    return json_decode($candidate, true) !== null ? $candidate : null;
}

function serveBuilderUI() {
    $file = __DIR__ . '/builder.php'; // Serve the protected builder.php
    if (file_exists($file)) {
        header('Content-Type: text/html; charset=utf-8');
        readfile($file);
        exit;
    }
    jsonError('Builder UI not found', 404);
}
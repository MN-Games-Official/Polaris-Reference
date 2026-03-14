<?php
// Simple controller for handling API Keys pages/endpoints.
// This file integrates with Env::load and assumes DB credentials available in env vars
// It also assumes session contains the current logged-in user id at $_SESSION['user_id']
// Adjust to your auth layer.

require_once __DIR__ . '/Env.php';
Env::load(__DIR__ . '/../.env');

class ApiKeysController
{
    protected PDO $pdo;
    protected \App\Services\ApiKeyService $apiKeyService;

    public function __construct()
    {
        // Build PDO from env (fallback to common names)
        $dsn = getenv('DB_DSN') ?: getenv('DATABASE_DSN') ?: 'mysql:host=127.0.0.1;dbname=app;charset=utf8mb4';
        $dbUser = getenv('DB_USER') ?: getenv('DATABASE_USER') ?: 'root';
        $dbPass = getenv('DB_PASS') ?: getenv('DATABASE_PASS') ?: '';
        $this->pdo = new PDO($dsn, $dbUser, $dbPass, [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        ]);

        $masterBase64 = getenv('SODIUM_MASTER_KEY') ?: '';
        if (!$masterBase64) {
            throw new Exception('SODIUM_MASTER_KEY missing from environment. Set it before using API Keys.');
        }
        $this->apiKeyService = new \App\Services\ApiKeyService($this->pdo, $masterBase64);
    }

    // Render dashboard page (server side)
    public function renderDashboardPage()
    {
        session_start();
        $userId = $_SESSION['user_id'] ?? null;
        if (!$userId) {
            header('Location: /login.php');
            exit;
        }

        $keys = $this->apiKeyService->listKeysForAccount((int)$userId);
        // Simple renderer — you may use templates in your project
        include __DIR__ . '/../views/dashboard_api_keys_view.php';
    }

    // API: create a key for current account; returns plaintext key (show once)
    public function apiCreateKey()
    {
        session_start();
        $userId = $_SESSION['user_id'] ?? null;
        if (!$userId) {
            jsonError('Not authenticated', 401);
        }
        $label = $_POST['label'] ?? 'API key';
        $type = $_POST['type'] ?? null; // e.g., 'roblox'
        $length = intval($_POST['length'] ?? 160);
        if ($length < 128) $length = 128;
        if ($length > 200) $length = 200;

        $plain = $this->apiKeyService->generateApiKey($length);
        $meta = ['label' => $label, 'type' => $type];
        $res = $this->apiKeyService->addKeyToAccount((int)$userId, $plain, $meta);

        jsonResponse(['success' => true, 'key' => $plain, 'id' => $res['id'], 'masked' => $res['masked']]);
    }

    // API: revoke key
    public function apiRevokeKey()
    {
        session_start();
        $userId = $_SESSION['user_id'] ?? null;
        if (!$userId) {
            jsonError('Not authenticated', 401);
        }
        $keyId = $_POST['key_id'] ?? '';
        if (!$keyId) jsonError('Missing key id', 400);
        $ok = $this->apiKeyService->revokeKey((int)$userId, $keyId);
        jsonResponse(['success' => $ok]);
    }
}
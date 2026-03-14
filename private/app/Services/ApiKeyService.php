<?php
namespace App\Services;

use PDO;
use Exception;

/**
 * ApiKeyService
 *
 * - Stores all API keys for a single account in one JSON column (api_keys) on the accounts/users table.
 * - Uses libsodium AEAD (xchacha20poly1305) to encrypt each key with a master key.
 * - Stores a HMAC (sha256) of each plaintext key (key_hmac) so validation is efficient without leaking secrets.
 *
 * IMPORTANT:
 *  - The master key MUST be provided via environment variable SODIUM_MASTER_KEY (base64, 32 bytes raw after base64_decode).
 *  - For production, place master key in a secure secret store (Vault/KMS/HSM). Do NOT check it in source.
 *
 * JSON storage format in `api_keys` column (JSON array):
 * [
 *   {
 *     "id":"<hex id>",
 *     "label":"Admin key (roblox)",
 *     "created_at":"2025-12-08T03:00:00Z",
 *     "encrypted":"<base64(nonce + ciphertext)>",
 *     "key_hmac":"<hex sha256 HMAC>",
 *     "type":"roblox", // optional
 *     "meta": {...}
 *   },
 *   ...
 * ]
 *
 * Note: This class expects a PDO instance. It attempts to locate a table named `accounts` or `users` with primary key `id`.
 * Adjust $this->tableName if needed.
 */
class ApiKeyService
{
    protected PDO $pdo;
    protected string $masterKey; // raw binary master key
    protected string $tableName = 'accounts'; // change to 'users' if your site uses users table

    public function __construct(PDO $pdo, string $masterKeyBase64)
    {
        $this->pdo = $pdo;
        $key = base64_decode($masterKeyBase64, true);
        if ($key === false || strlen($key) < SODIUM_CRYPTO_AEAD_XCHACHA20POLY1305_IETF_KEYBYTES) {
            throw new Exception('Invalid SODIUM_MASTER_KEY env value. It must be base64-encoded and at least ' . SODIUM_CRYPTO_AEAD_XCHACHA20POLY1305_IETF_KEYBYTES . ' bytes.');
        }
        // keep exactly the required key length
        $this->masterKey = substr($key, 0, SODIUM_CRYPTO_AEAD_XCHACHA20POLY1305_IETF_KEYBYTES);
    }

    protected function encrypt(string $plaintext): string
    {
        $nonce = random_bytes(SODIUM_CRYPTO_AEAD_XCHACHA20POLY1305_IETF_NPUBBYTES);
        $cipher = sodium_crypto_aead_xchacha20poly1305_ietf_encrypt($plaintext, '', $nonce, $this->masterKey);
        return base64_encode($nonce . $cipher);
    }

    protected function decrypt(string $b64): string
    {
        $raw = base64_decode($b64, true);
        if ($raw === false || strlen($raw) < SODIUM_CRYPTO_AEAD_XCHACHA20POLY1305_IETF_NPUBBYTES) {
            throw new Exception('Invalid encrypted data');
        }
        $nonce = substr($raw, 0, SODIUM_CRYPTO_AEAD_XCHACHA20POLY1305_IETF_NPUBBYTES);
        $cipher = substr($raw, SODIUM_CRYPTO_AEAD_XCHACHA20POLY1305_IETF_NPUBBYTES);
        $plaintext = sodium_crypto_aead_xchacha20poly1305_ietf_decrypt($cipher, '', $nonce, $this->masterKey);
        if ($plaintext === false) throw new Exception('Decryption failed');
        return $plaintext;
    }

    protected function hmac(string $plaintext): string
    {
        // Compute HMAC-SHA256 using masterKey as key (not reversible, safe to store)
        return sodium_bin2hex(hash_hmac('sha256', $plaintext, $this->masterKey, true));
    }

    protected function loadKeysForAccount(int $accountId): array
    {
        $stmt = $this->pdo->prepare("SELECT api_keys FROM {$this->tableName} WHERE id = :id LIMIT 1");
        $stmt->execute([':id' => $accountId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$row) return [];
        $json = $row['api_keys'] ?? '';
        $arr = json_decode($json, true);
        if (!is_array($arr)) return [];
        return $arr;
    }

    protected function saveKeysForAccount(int $accountId, array $keys): bool
    {
        $json = json_encode($keys, JSON_UNESCAPED_SLASHES|JSON_UNESCAPED_UNICODE);
        $stmt = $this->pdo->prepare("UPDATE {$this->tableName} SET api_keys = :json WHERE id = :id");
        return $stmt->execute([':json' => $json, ':id' => $accountId]);
    }

    /**
     * Generate a new API key string
     * length: between 128 and 200 characters (will be trimmed/padded)
     */
    public function generateApiKey(int $length = 160): string
    {
        if ($length < 128) $length = 128;
        if ($length > 200) $length = 200;
        // base64-url of random bytes then trim to length
        $raw = random_bytes(150);
        $b64 = rtrim(strtr(base64_encode($raw), '+/', '-_'), '=');
        // pad if needed
        while (strlen($b64) < $length) {
            $b64 .= rtrim(strtr(base64_encode(random_bytes(32)), '+/', '-_'), '=');
        }
        return substr($b64, 0, $length);
    }

    /**
     * Add a key to an account. $meta may contain: label, type (e.g., 'roblox'), restrictions...
     * Returns array with id and masked key (first/last).
     */
    public function addKeyToAccount(int $accountId, string $plaintextKey, array $meta = []): array
    {
        $keys = $this->loadKeysForAccount($accountId);
        $id = bin2hex(random_bytes(8));
        $entry = [
            'id' => $id,
            'label' => $meta['label'] ?? 'API key',
            'created_at' => gmdate('c'),
            'encrypted' => $this->encrypt($plaintextKey),
            'key_hmac' => $this->hmac($plaintextKey),
            'type' => $meta['type'] ?? null,
            'meta' => $meta['meta'] ?? null
        ];
        $keys[] = $entry;
        if (!$this->saveKeysForAccount($accountId, $keys)) {
            throw new Exception('Failed to save API key to DB');
        }
        $masked = substr($plaintextKey, 0, 6) . '...' . substr($plaintextKey, -6);
        return ['id' => $id, 'masked' => $masked];
    }

    /**
     * List keys metadata for an account (no plaintext)
     */
    public function listKeysForAccount(int $accountId): array
    {
        $keys = $this->loadKeysForAccount($accountId);
        $out = [];
        foreach ($keys as $k) {
            $out[] = [
                'id' => $k['id'],
                'label' => $k['label'] ?? '',
                'created_at' => $k['created_at'] ?? null,
                'type' => $k['type'] ?? null,
                'meta' => $k['meta'] ?? null,
                'masked' => isset($k['encrypted']) ? '[encrypted]' : null
            ];
        }
        return $out;
    }

    /**
     * Revoke (remove) a key by id for an account
     */
    public function revokeKey(int $accountId, string $keyId): bool
    {
        $keys = $this->loadKeysForAccount($accountId);
        $new = [];
        $removed = false;
        foreach ($keys as $k) {
            if (($k['id'] ?? '') === $keyId) {
                $removed = true;
                continue;
            }
            $new[] = $k;
        }
        if (!$removed) return false;
        return $this->saveKeysForAccount($accountId, $new);
    }

    /**
     * Get decrypted key by id for account (use carefully)
     */
    public function getPlaintextKeyForAccount(int $accountId, string $keyId): ?string
    {
        $keys = $this->loadKeysForAccount($accountId);
        foreach ($keys as $k) {
            if (($k['id'] ?? '') === $keyId) {
                return $this->decrypt($k['encrypted']);
            }
        }
        return null;
    }

    /**
     * Validate an incoming API key string.
     * Scans all accounts and returns (account_id, key_id, meta) on match.
     *
     * NOTE: This scans all accounts and decodes the json for each. For a large user base
     * this should be optimized to a separate indexed table. This implementation follows
     * your "single-field per-account" requirement.
     */
    public function validateApiKey(string $apiKey): ?array
    {
        $needle = $this->hmac($apiKey);

        // scan accounts table (id, api_keys) and look for matching hmac
        $stmt = $this->pdo->query("SELECT id, api_keys FROM {$this->tableName} WHERE api_keys IS NOT NULL");
        while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
            $id = (int)$row['id'];
            $json = $row['api_keys'] ?? '';
            if ($json === '') continue;
            $arr = json_decode($json, true);
            if (!is_array($arr)) continue;
            foreach ($arr as $entry) {
                if (!isset($entry['key_hmac'])) continue;
                if (hash_equals($entry['key_hmac'], $needle)) {
                    return [
                        'account_id' => $id,
                        'key_id' => $entry['id'] ?? null,
                        'label' => $entry['label'] ?? null,
                        'type' => $entry['type'] ?? null,
                        'meta' => $entry['meta'] ?? null
                    ];
                }
            }
        }
        return null;
    }

    /**
     * Convenience: find a stored roblox key for an account.
     * Looks for a key entry where type === 'roblox' and decrypts it.
     */
    public function findRobloxKeyForAccount(int $accountId): ?string
    {
        $keys = $this->loadKeysForAccount($accountId);
        foreach ($keys as $k) {
            if (($k['type'] ?? '') === 'roblox') {
                return $this->decrypt($k['encrypted']);
            }
        }
        return null;
    }
}
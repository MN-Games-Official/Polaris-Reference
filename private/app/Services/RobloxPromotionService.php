<?php
namespace App\Services;

use Exception;

/**
 * RobloxPromotionService — updated to use ApiKeyService for per-account keys
 *
 * Backwards-compatible:
 *  - If caller passes a raw API key string as $creatorId, the service will validate it and locate the owning account
 *  - Otherwise it will treat $creatorId as an account id and look up the roblox key associated with that account
 *
 * NOTE: This class no longer expects the Roblox key to come from env or Vault directly.
 */

class RobloxPromotionService
{
    protected ?VaultService $vault = null;            // legacy fallback (optional)
    protected ApiKeyService $apiKeyService;

    public function __construct(ApiKeyService $apiKeyService, ?VaultService $vault = null)
    {
        $this->apiKeyService = $apiKeyService;
        $this->vault = $vault;
    }

    /**
     * Promote a user in a group to the specified role string (e.g., "groups/7/roles/99513316")
     *
     * $creatorId may be:
     * - a raw API key issued by our system (we will validate and map to account)
     * - an integer account id (string or int)
     * - a "creator id" that your system maps to an account (you may adapt this mapper)
     *
     * The method will find the Roblox API key associated with the owning account (type='roblox')
     */
    public function promoteUsingCreatorKey(string $creatorIdOrApiKey, int $groupId, int $membershipId, string $rolePath): array
    {
        // If rolePath is numeric, build groups/.../roles/<id>
        if (is_numeric($rolePath)) {
            $roleId = intval($rolePath);
            $rolePath = "groups/{$groupId}/roles/{$roleId}";
        }

        // Determine account id and roblox API key to use:
        $accountId = null;
        $robloxApiKey = null;

        // If the caller passed an API key string, try to validate it & find the account owner
        if (strlen($creatorIdOrApiKey) >= 20 && preg_match('/^[A-Za-z0-9\-_]+$/', $creatorIdOrApiKey)) {
            $validated = $this->apiKeyService->validateApiKey($creatorIdOrApiKey);
            if ($validated) {
                $accountId = (int)$validated['account_id'];
                // find roblox key attached to that account
                $robloxApiKey = $this->apiKeyService->findRobloxKeyForAccount($accountId);
            }
        }

        // If not found, maybe creatorIdOrApiKey is an account id
        if (!$robloxApiKey) {
            if (is_numeric($creatorIdOrApiKey)) {
                $accountId = (int)$creatorIdOrApiKey;
                $robloxApiKey = $this->apiKeyService->findRobloxKeyForAccount($accountId);
            }
        }

        // Legacy fallback: if still not found and VaultService is available, try Vault
        if (!$robloxApiKey && $this->vault) {
            $vaultPath = 'secret/data/roblox_keys/' . preg_replace('/[^a-zA-Z0-9_\-]/', '_', $creatorIdOrApiKey);
            $secret = $this->vault->getSecret($vaultPath);
            if (!empty($secret['api_key'])) {
                $robloxApiKey = $secret['api_key'];
            }
        }

        if (empty($robloxApiKey)) {
            throw new Exception('Roblox API key for account not found. Ensure the account has a roblox API key stored under API Keys & Secrets.');
        }

        $url = "https://apis.roblox.com/cloud/v2/groups/{$groupId}/memberships/{$membershipId}";
        $payload = json_encode(['role' => $rolePath]);

        $ch = curl_init($url);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_HTTPHEADER, [
            'x-api-key: ' . $robloxApiKey,
            'Content-Type: application/json',
        ]);
        curl_setopt($ch, CURLOPT_CUSTOMREQUEST, 'PATCH');
        curl_setopt($ch, CURLOPT_POSTFIELDS, $payload);
        curl_setopt($ch, CURLOPT_TIMEOUT, intval(10));

        $resp = curl_exec($ch);
        $err = curl_error($ch);
        $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        if ($err) {
            throw new Exception("Roblox API error: " . $err);
        }
        if ($code >= 400) {
            throw new Exception("Roblox API returned HTTP {$code}: {$resp}");
        }

        $decoded = json_decode($resp, true) ?: ['raw' => $resp];
        return $decoded;
    }

    /**
     * Promote using default values when inputs are missing.
     */
    public function promoteUsingDefaultsIfPossible(string $creatorIdOrApiKey, ?int $groupId = null, ?int $membershipId = null, ?int $roleId = null): array
    {
        // Test defaults preserved (global) - keep for test/dev
        global $TEST_DEFAULT_GROUP_ID, $TEST_DEFAULT_MEMBERSHIP_ID, $TEST_DEFAULT_ROLE_ID;
        $groupId = $groupId ?? (int)($TEST_DEFAULT_GROUP_ID);
        $membershipId = $membershipId ?? (int)($TEST_DEFAULT_MEMBERSHIP_ID);
        $roleId = $roleId ?? (int)($TEST_DEFAULT_ROLE_ID);

        $rolePath = "groups/{$groupId}/roles/{$roleId}";
        return $this->promoteUsingCreatorKey($creatorIdOrApiKey, $groupId, $membershipId, $rolePath);
    }
}
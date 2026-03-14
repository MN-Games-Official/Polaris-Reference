<?php
declare(strict_types=1);

/*
 * Helpers for encryption/decryption of sensitive data using libsodium.
 * Requires PHP with ext-sodium.
 *
 * We use XChaCha20-Poly1305 AEAD for symmetric encryption.
 * The master key should be a 32-byte key stored outside the code (base64 in .env).
 */

function get_master_key(): string {
    $b64 = getenv('APP_MASTER_KEY') ?: null;
    if (!$b64) {
        throw new RuntimeException('Missing APP_MASTER_KEY environment variable.');
    }
    $key = base64_decode($b64, true);
    if ($key === false || strlen($key) !== SODIUM_CRYPTO_AEAD_XCHACHA20POLY1305_IETF_KEYBYTES) {
        throw new RuntimeException('Invalid APP_MASTER_KEY - must be base64 of 32 bytes.');
    }
    return $key;
}

function encrypt_value(string $plaintext): array {
    $key = get_master_key();
    $nonce = random_bytes(SODIUM_CRYPTO_AEAD_XCHACHA20POLY1305_IETF_NPUBBYTES);
    $cipher = sodium_crypto_aead_xchacha20poly1305_ietf_encrypt($plaintext, '', $nonce, $key);
    // Return base64 strings for storage
    return [
        'cipher' => base64_encode($cipher),
        'nonce'  => base64_encode($nonce)
    ];
}

function decrypt_value(string $b64_cipher, string $b64_nonce): string {
    $key = get_master_key();
    $cipher = base64_decode($b64_cipher, true);
    $nonce = base64_decode($b64_nonce, true);
    if ($cipher === false || $nonce === false) {
        throw new RuntimeException('Malformed cipher/nonce.');
    }
    $plain = sodium_crypto_aead_xchacha20poly1305_ietf_decrypt($cipher, '', $nonce, $key);
    if ($plain === false) {
        throw new RuntimeException('Decryption failed.');
    }
    return $plain;
}

/* Hash an API key (one-way) for storage/validation using server secret */
function hash_api_key(string $api_key): string {
    $secret = getenv('API_KEY_HASH_SECRET') ?: '';
    if (empty($secret)) {
        // Fallback: derive secret from master key (not ideal, but prevents crash)
        $secret = base64_encode(get_master_key());
    }
    // Use a keyed BLAKE2b via sodium_crypto_generichash
    $hash = sodium_crypto_generichash($api_key, $secret, 32);
    return bin2hex($hash);
}
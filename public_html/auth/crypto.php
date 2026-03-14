<?php
require_once __DIR__ . '/config.php';

/**
 * Return raw 32-byte key derived from MASTER_KEY_HEX.
 */
function master_key_raw() {
    if (!defined('MASTER_KEY_HEX') || strlen(MASTER_KEY_HEX) !== 64) {
        throw new RuntimeException('MASTER_KEY_HEX not set properly in config.php');
    }
    return hex2bin(MASTER_KEY_HEX);
}

/**
 * Encrypt plaintext with XChaCha20-Poly1305 (libsodium)
 * Returns base64: nonce + ciphertext
 */
function encrypt_data(string $plaintext): string {
    $key = master_key_raw();
    $nonce = random_bytes(SODIUM_CRYPTO_AEAD_XCHACHA20POLY1305_IETF_NPUBBYTES);
    $cipher = sodium_crypto_aead_xchacha20poly1305_ietf_encrypt($plaintext, '', $nonce, $key);
    return base64_encode($nonce . $cipher);
}

/**
 * Decrypt base64 stored ciphertext
 */
function decrypt_data(string $b64): string {
    $key = master_key_raw();
    $raw = base64_decode($b64, true);
    if ($raw === false || strlen($raw) < SODIUM_CRYPTO_AEAD_XCHACHA20POLY1305_IETF_NPUBBYTES) {
        throw new RuntimeException('Invalid ciphertext');
    }
    $nonce = substr($raw, 0, SODIUM_CRYPTO_AEAD_XCHACHA20POLY1305_IETF_NPUBBYTES);
    $cipher = substr($raw, SODIUM_CRYPTO_AEAD_XCHACHA20POLY1305_IETF_NPUBBYTES);
    $plaintext = sodium_crypto_aead_xchacha20poly1305_ietf_decrypt($cipher, '', $nonce, $key);
    if ($plaintext === false) throw new RuntimeException('Decryption failed');
    return $plaintext;
}

/**
 * Generate a very secure API key (hex) of desired byte length.
 * Returns hex string (2 * $bytes length).
 */
function generate_api_key_hex(int $bytes = API_KEY_LENGTH_BYTES): string {
    return bin2hex(random_bytes($bytes));
}

/**
 * Generate a memorable 6-character "wordlike" code, e.g., 'CatTop'.
 * Two 3-letter parts chosen from curated lists for memorability.
 */
function generate_memorable_code(): string {
    $a = ['Cat','Dog','Sky','Sun','Fox','Top','Key','Tap','Jet','Box','Arc','Zen','Fiz','Lum','Sol','Nex','Oro','Neo','Ivy','Ora'];
    $b = ['Top','Box','Jam','Sky','Pro','Key','Pop','Tap','Zen','Max','One','Orb','Lux','Vox','Nim','Rex','Tic','Kit','Moo','Pup'];
    $p = $a[array_rand($a)];
    $q = $b[array_rand($b)];
    // Ensure 6 char total: if words differ lengths, trim/pad politely
    $combined = $p . $q;
    $combined = substr($combined, 0, 6);
    return $combined;
}
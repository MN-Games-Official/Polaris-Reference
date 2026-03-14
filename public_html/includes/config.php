<?php
// includes/config.php
// NOTE: Put sensitive settings in environment variables or a file outside the webroot.
// Do NOT commit real secrets to git. Example: export APP_MASTER_KEY="base64:...."

date_default_timezone_set('UTC');

return (object)[
    // DB ENV VARS - set in your environment (or in a file outside web root)
    'db_host' => getenv('DB_HOST') ?: 'localhost',
    'db_name' => getenv('DB_NAME') ?: 'NolanI_appcenter',
    'db_user' => getenv('DB_USER') ?: 'NolanI_appuser',
    'db_pass' => getenv('DB_PASS') ?: 'PolarONE4030#',
    // Master key for encryption: must be 32 bytes raw, stored as base64 in env.
    'master_key_base64' => getenv('APP_MASTER_KEY') ?: 'jQUEOez1tWKl+ddQzR11AyenDsNEBtO4XdVmPpSvKRM=',
    // HMAC key for API key hashing (base64-encoded 32 bytes). If not provided we reuse master key.
    'hmac_key_base64' => getenv('APP_HMAC_KEY') ?: getenv('APP_MASTER_KEY') ?: '3xHkayza1up5QGXeEYRS+qB0xcSJgJ9W28lS+cw86OM=',
    'mail_from' => getenv('MAIL_FROM') ?: 'polaris.one@polarisone.astroyds.com',
    'mail_from_name' => getenv('MAIL_FROM_NAME') ?: 'PolarisONE',
];
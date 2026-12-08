<?php
// scripts/generate_production_secrets.php
// Utility to generate fresh, cryptographically secure production secrets

if (php_sapi_name() !== 'cli') {
    die("This tool can only be run via CLI for security reasons.\n");
}

echo "===============================================================\n";
echo "  BAPAS JAKARTA TIMUR/UTARA - PRODUCTION SECRETS GENERATOR     \n";
echo "===============================================================\n\n";

// 1. Generate 256-bit (32 bytes) AES Encryption Key
$encryptionKeyBytes = random_bytes(32);
$encryptionKeyBase64 = base64_encode($encryptionKeyBytes);

// 2. Generate 64-character Hex CSRF / Session Secret
$csrfSecret = bin2hex(random_bytes(32));

// 3. Generate Strong 20-character Random DB Password
$chars = 'abcdefghijklmnopqrstuvwxyzABCDEFGHIJKLMNOPQRSTUVWXYZ0123456789!@#$%^&*()-_=+';
$dbPassword = '';
for ($i = 0; $i < 20; $i++) {
    $dbPassword .= $chars[random_int(0, strlen($chars) - 1)];
}

// 4. Generate Strong 16-character Admin Password
$adminPassword = '';
for ($i = 0; $i < 16; $i++) {
    $adminPassword .= $chars[random_int(0, strlen($chars) - 1)];
}

echo "Generated Fresh Production Secrets:\n\n";
echo "1. APP_ENCRYPTION_KEY (AES-256):\n   " . $encryptionKeyBase64 . "\n\n";
echo "2. CSRF_SECRET:\n   " . $csrfSecret . "\n\n";
echo "3. SUGGESTED DB PASSWORD (Strong 20-char):\n   " . $dbPassword . "\n\n";
echo "4. SUGGESTED ADMIN PASSWORD (Strong 16-char):\n   " . $adminPassword . "\n\n";
echo "---------------------------------------------------------------\n";
echo "Copy these values into your production .env file.\n";
echo "NEVER share or commit these keys to public repositories!\n";
echo "===============================================================\n";
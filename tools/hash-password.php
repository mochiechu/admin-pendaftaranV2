<?php
// Pembuat hash password admin. Jalankan dari terminal:
//   php tools/hash-password.php "password-anda"
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}
$pw = $argv[1] ?? null;
if ($pw === null) {
    fwrite(STDOUT, 'Masukkan password admin: ');
    $pw = trim((string) fgets(STDIN));
}
if (strlen($pw) < 10) {
    fwrite(STDERR, "Password minimal 10 karakter.\n");
    exit(1);
}
echo password_hash($pw, PASSWORD_DEFAULT), PHP_EOL;

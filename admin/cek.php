<?php
header('Content-Type: text/plain');
$h = getenv('ADMIN_PASSWORD_HASH') ?: ($_SERVER['ADMIN_PASSWORD_HASH'] ?? '');
$u = getenv('ADMIN_USERNAME') ?: ($_SERVER['ADMIN_USERNAME'] ?? 'admin');
echo 'username: [', $u, '] panjang ', strlen($u), "\n";
echo 'hash panjang: ', strlen($h), " (harus 60)\n";
echo 'awal hash: ', substr($h, 0, 4), " (harus \$2y\$)\n";
echo 'cocok dengan PasswordKuat123: ', password_verify('PasswordKuat123', $h) ? 'YA' : 'TIDAK', "\n";
<?php
declare(strict_types=1);
require __DIR__ . '/bootstrap.php';
require_login();

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    redirect('users.php');
}
csrf_check();

$action = (string) ($_POST['action'] ?? '');
$username = strtolower(trim((string) ($_POST['username'] ?? '')));
if (!preg_match('/^[A-Za-z0-9._-]{3,32}$/', $username)) {
    flash('error', 'Username harus 3–32 karakter: huruf, angka, titik, garis bawah, atau tanda hubung.');
    redirect('users.php');
}

try {
    if ($action === 'create') {
        $cfg = admin_config();
        if ($cfg['user'] !== '' && strtolower($cfg['user']) === $username) {
            throw new InvalidArgumentException('Username tersebut sudah digunakan untuk akun pemulihan server.');
        }
        $password = (string) ($_POST['password'] ?? '');
        $passwordLength = function_exists('mb_strlen') ? mb_strlen($password, 'UTF-8') : strlen($password);
        if ($passwordLength < 10 || strlen($password) > 72) {
            throw new InvalidArgumentException('Password harus minimal 10 karakter dan maksimal 72 byte.');
        }
        $hash = password_hash($password, PASSWORD_DEFAULT);
        if ($hash === false) {
            throw new RuntimeException('Password tidak dapat di-hash.');
        }
        try {
            supabase_admin(
                'POST',
                [],
                ['username' => $username, 'password_hash' => $hash],
                ['return=minimal'],
                ADMIN_USERS_TABLE
            );
        } catch (Throwable $e) {
            if (strpos($e->getMessage(), '23505') !== false || stripos($e->getMessage(), 'duplicate key') !== false) {
                throw new InvalidArgumentException('Username tersebut sudah digunakan.');
            }
            throw $e;
        }
        flash('success', 'Akun login berhasil ditambahkan.');
        redirect('users.php');
    }

    if ($action === 'delete') {
        if (strtolower((string) ($_SESSION['admin_username'] ?? '')) === $username) {
            throw new InvalidArgumentException('Akun yang sedang digunakan tidak dapat dihapus.');
        }

        $existing = supabase_admin(
            'GET',
            ['select' => 'username', 'username' => 'eq.' . $username, 'limit' => 1],
            null,
            [],
            ADMIN_USERS_TABLE
        )['data'];
        if (!$existing) {
            throw new InvalidArgumentException('Akun tidak ditemukan.');
        }

        $count = supabase_admin(
            'GET',
            ['select' => 'username', 'limit' => 1],
            null,
            ['count=exact'],
            ADMIN_USERS_TABLE
        )['total'];
        $cfg = admin_config();
        $hashInfo = $cfg['hash'] !== '' ? password_get_info($cfg['hash']) : [];
        $legacyConfigured = $cfg['hash'] !== '' && ($hashInfo['algo'] ?? null) !== null;
        if ($count === null) {
            throw new RuntimeException('Jumlah akun admin tidak dapat diverifikasi.');
        }
        if ($count <= 1 && !$legacyConfigured) {
            throw new InvalidArgumentException('Akun terakhir tidak dapat dihapus. Tambahkan akun pengganti terlebih dahulu.');
        }

        supabase_admin(
            'DELETE',
            ['username' => 'eq.' . $username],
            null,
            ['return=minimal'],
            ADMIN_USERS_TABLE
        );
        flash('success', 'Akun login berhasil dihapus.');
        redirect('users.php');
    }

    throw new InvalidArgumentException('Aksi tidak dikenal.');
} catch (InvalidArgumentException $e) {
    flash('error', $e->getMessage());
} catch (Throwable $e) {
    flash('error', admin_error_hint($e));
}
redirect('users.php');

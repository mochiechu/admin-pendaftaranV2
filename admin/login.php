<?php
declare(strict_types=1);
require __DIR__ . '/bootstrap.php';
require __DIR__ . '/layout.php';

if (!empty($_SESSION['admin'])) {
    redirect('index.php');
}

const LOGIN_MAX_FAILS = 5;
const LOGIN_WINDOW = 900; // 15 menit

$cfg = admin_config();
$lockFile = sys_get_temp_dir() . '/seh_admin_' . sha1(client_ip()) . '.json';
$hashInfo = $cfg['hash'] !== '' ? password_get_info($cfg['hash']) : [];
$legacyConfigured = $cfg['hash'] !== '' && ($hashInfo['algo'] ?? null) !== null;
$databaseConfigured = $cfg['url'] !== '' && $cfg['key'] !== '';
$loginEnabled = $legacyConfigured || $databaseConfigured;

function throttle_load(string $f): array
{
    $d = is_file($f) ? json_decode((string) @file_get_contents($f), true) : null;
    $d = is_array($d) ? $d : ['n' => 0, 't' => 0];
    if (time() - (int) $d['t'] > LOGIN_WINDOW) {
        $d = ['n' => 0, 't' => 0];
    }
    return $d;
}

$error = '';
$state = throttle_load($lockFile);

if (isset($_GET['expired'])) {
    $error = 'Sesi berakhir karena tidak aktif. Silakan masuk kembali.';
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $loginEnabled) {
    csrf_check();
    if ($state['n'] >= LOGIN_MAX_FAILS) {
        $error = 'Terlalu banyak percobaan gagal. Coba lagi beberapa menit lagi.';
    } else {
        $user = trim((string) ($_POST['username'] ?? ''));
        $pass = (string) ($_POST['password'] ?? '');
        $authenticatedUsername = '';
        if ($legacyConfigured && hash_equals($cfg['user'], $user) && password_verify($pass, $cfg['hash'])) {
            $authenticatedUsername = $cfg['user'];
        } elseif ($databaseConfigured && preg_match('/^[A-Za-z0-9._-]{3,32}$/', $user)) {
            try {
                $managedUsers = supabase_admin(
                    'GET',
                    ['select' => 'username,password_hash', 'username' => 'eq.' . strtolower($user), 'limit' => 1],
                    null,
                    [],
                    ADMIN_USERS_TABLE
                )['data'];
                $managedUser = $managedUsers[0] ?? null;
                if (is_array($managedUser) && password_verify($pass, (string) $managedUser['password_hash'])) {
                    $authenticatedUsername = (string) $managedUser['username'];
                }
            } catch (Throwable $e) {
                error_log('Admin login: ' . $e->getMessage());
                $error = 'Login sedang tidak dapat diverifikasi. Periksa koneksi Supabase, lalu coba lagi.';
            }
        }
        if ($authenticatedUsername !== '') {
            @unlink($lockFile);
            session_regenerate_id(true);
            $_SESSION['admin'] = true;
            $_SESSION['admin_username'] = $authenticatedUsername;
            $_SESSION['last'] = time();
            redirect('index.php');
        }
        if ($error === '') {
            $state['n']++;
            $state['t'] = $state['t'] ?: time();
            @file_put_contents($lockFile, json_encode($state), LOCK_EX);
            usleep(400000);
            $error = 'Username atau password salah.';
        }
    }
}

layout_head('Masuk');
?>
<body class="login-body">
  <main class="login-page">
    <div class="card login-card">
      <header class="hero">
        <img class="logo" src="../public/assets/logo.jpg" alt="Logo Supporter Entrepreneur Hub">
        <p class="eyebrow">Supporter Entrepreneur Hub</p>
        <h1>Admin Panel</h1>
        <p class="muted">Masuk untuk mengelola data pendaftar.</p>
      </header>
      <form class="form-card" method="post" action="login.php" autocomplete="on">
        <?php if (!$loginEnabled): ?>
          <div class="notice error" role="alert">
            <?php if ($cfg['hash'] === ''): ?>
              ADMIN_PASSWORD_HASH belum diatur. Atur variabel server atau admin_hash di config/secrets.php; lihat ADMIN-README.md.
            <?php else: ?>
              ADMIN_PASSWORD_HASH bukan hash password yang valid. Buat hash baru mengikuti ADMIN-README.md.
            <?php endif; ?>
          </div>
        <?php elseif ($error): ?>
          <div class="notice error" role="alert"><?= h($error) ?></div>
        <?php endif; ?>
        <?= csrf_field() ?>
        <div class="field">
          <label for="username">Username</label>
          <input id="username" name="username" type="text" autocomplete="username" required autofocus>
        </div>
        <div class="field">
          <label for="password">Password</label>
          <div class="password-control">
            <input id="password" name="password" type="password" autocomplete="current-password" required>
            <button type="button" class="btn ghost password-toggle" data-password-toggle="password" aria-label="Tampilkan password" aria-pressed="false">
              <svg class="ic" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                <path d="M2 12s3.6-7 10-7 10 7 10 7-3.6 7-10 7S2 12 2 12Z"/><circle cx="12" cy="12" r="3"/>
                <path class="eye-slash" d="m3 3 18 18"/>
              </svg>
            </button>
          </div>
        </div>
        <button type="submit" class="btn block"<?= $loginEnabled ? '' : ' disabled' ?>>Masuk</button>
      </form>
    </div>
    <p class="foot">© <?= date('Y') ?> · Supporter Entrepreneur Hub</p>
  </main>
  <script src="assets/admin.js"></script>
</body>
</html>

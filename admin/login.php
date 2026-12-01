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
$configured = $cfg['hash'] !== '' && ($hashInfo['algo'] ?? null) !== null;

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

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $configured) {
    csrf_check();
    if ($state['n'] >= LOGIN_MAX_FAILS) {
        $error = 'Terlalu banyak percobaan gagal. Coba lagi beberapa menit lagi.';
    } else {
        $user = trim((string) ($_POST['username'] ?? ''));
        $pass = (string) ($_POST['password'] ?? '');
        $okUser = hash_equals($cfg['user'], $user);
        $okPass = password_verify($pass, $cfg['hash']);
        if ($okUser && $okPass) {
            @unlink($lockFile);
            session_regenerate_id(true);
            $_SESSION['admin'] = true;
            $_SESSION['last'] = time();
            redirect('index.php');
        }
        $state['n']++;
        $state['t'] = $state['t'] ?: time();
        @file_put_contents($lockFile, json_encode($state), LOCK_EX);
        usleep(400000);
        $error = 'Username atau password salah.';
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
        <?php if (!$configured): ?>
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
          <input id="password" name="password" type="password" autocomplete="current-password" required>
        </div>
        <button type="submit" class="btn block"<?= $configured ? '' : ' disabled' ?>>Masuk</button>
      </form>
    </div>
    <p class="foot">© <?= date('Y') ?> · Supporter Entrepreneur Hub</p>
  </main>
</body>
</html>

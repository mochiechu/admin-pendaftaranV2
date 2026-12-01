<?php
declare(strict_types=1);
require __DIR__ . '/bootstrap.php';
require_login();
require __DIR__ . '/layout.php';

$users = [];
$error = null;
try {
    $users = supabase_admin(
        'GET',
        ['select' => 'username,created_at', 'order' => 'created_at.asc', 'limit' => 500],
        null,
        [],
        ADMIN_USERS_TABLE
    )['data'];
} catch (Throwable $e) {
    $error = admin_error_hint($e);
}

layout_start('Akun Admin', 'admins');
?>
<div class="page-head">
  <div>
    <p class="eyebrow">Pengaturan akses</p>
    <h1>Akun Admin</h1>
  </div>
</div>

<?php if ($error): ?>
  <div class="notice error" role="alert"><?= h($error) ?></div>
<?php else: ?>
  <section class="card">
    <div class="card-h"><h2>Tambah akun login</h2></div>
    <div class="card-b">
      <p class="muted small">Akun yang dibuat di sini dapat masuk ke panel dan mengelola akun admin lainnya. Username 3–32 karakter (huruf, angka, titik, garis bawah, atau tanda hubung); password minimal 10 karakter.</p>
      <form class="form-card" method="post" action="users-actions.php">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="create">
        <div class="field">
          <label for="new-username">Username</label>
          <input id="new-username" name="username" type="text" minlength="3" maxlength="32" pattern="[A-Za-z0-9._-]{3,32}" autocomplete="off" required>
        </div>
        <div class="field">
          <label for="new-password">Password</label>
          <div class="password-control">
            <input id="new-password" name="password" type="password" minlength="10" maxlength="72" autocomplete="new-password" required>
            <button type="button" class="btn ghost password-toggle" data-password-toggle="new-password" aria-label="Tampilkan password" aria-pressed="false">
              <svg class="ic" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                <path d="M2 12s3.6-7 10-7 10 7 10 7-3.6 7-10 7S2 12 2 12Z"/><circle cx="12" cy="12" r="3"/>
                <path class="eye-slash" d="m3 3 18 18"/>
              </svg>
            </button>
          </div>
        </div>
        <button type="submit" class="btn">Tambah akun</button>
      </form>
      <p class="muted small">Akun yang diatur melalui <code>ADMIN_USERNAME</code> dan <code>ADMIN_PASSWORD_HASH</code> tetap dapat digunakan sebagai akun pemulihan dan tidak dikelola di halaman ini.</p>
    </div>
  </section>

  <section class="card">
    <div class="card-h"><h2>Akun login tambahan</h2><span class="muted small"><?= count($users) ?> akun</span></div>
    <?php if (!$users): ?>
      <p class="empty pad">Belum ada akun tambahan. Gunakan akun konfigurasi server atau tambahkan akun di atas.</p>
    <?php else: ?>
      <div class="table-wrap">
        <table class="responsive">
          <thead><tr><th>Username</th><th>Dibuat</th><th></th></tr></thead>
          <tbody>
          <?php foreach ($users as $user): ?>
            <?php $isCurrent = strtolower((string) $user['username']) === strtolower((string) ($_SESSION['admin_username'] ?? '')); ?>
            <tr>
              <td data-label="Username"><span class="cell strong"><?= h($user['username']) ?><?= $isCurrent ? ' (akun Anda)' : '' ?></span></td>
              <td data-label="Dibuat"><span class="cell"><?= h(id_date(to_wib($user['created_at']), false)) ?></span></td>
              <td class="end">
                <?php if ($isCurrent): ?>
                  <span class="muted small">Tidak dapat dihapus saat sedang digunakan</span>
                <?php else: ?>
                  <form method="post" action="users-actions.php" data-confirm="Hapus akun <?= h($user['username']) ?>? Pengguna tersebut tidak dapat login lagi.">
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="delete">
                    <input type="hidden" name="username" value="<?= h($user['username']) ?>">
                    <button type="submit" class="btn sm danger-btn">Hapus</button>
                  </form>
                <?php endif; ?>
              </td>
            </tr>
          <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    <?php endif; ?>
  </section>
<?php endif; ?>
<?php layout_end();

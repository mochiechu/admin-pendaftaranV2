<?php
declare(strict_types=1);
require __DIR__ . '/bootstrap.php';
require_login();
require __DIR__ . '/layout.php';

$id = (int) ($_GET['id'] ?? 0);
$r = null;
$error = null;
if ($id > 0) {
    try {
        $r = supabase_admin('GET', ['id' => 'eq.' . $id, 'select' => '*', 'limit' => 1])['data'][0] ?? null;
    } catch (Throwable $e) {
        $error = admin_error_hint($e);
    }
}
if (!$r && !$error) {
    http_response_code(404);
    flash('error', 'Pendaftar tidak ditemukan.');
    redirect('registrations.php');
}

layout_start($r ? $r['business_name'] : 'Detail', 'regs');
?>
<p class="crumb"><a href="registrations.php"><?= icon('back') ?>Kembali ke daftar</a></p>

<?php if ($error): ?>
  <div class="notice error" role="alert"><?= h($error) ?></div>
<?php else:
  $dt = to_wib($r['created_at']);
  $wa = wa_link((string) $r['phone']);
  $tel = preg_replace('/[^\d+]/', '', (string) $r['phone']);
  $status = in_array($r['status'] ?? '', REG_STATUSES, true) ? $r['status'] : 'Baru'; ?>
<div class="page-head">
  <div>
    <p class="eyebrow">Pendaftar #<?= (int) $r['id'] ?></p>
    <h1><?= h($r['business_name']) ?></h1>
  </div>
  <div class="head-actions"><?= status_badge($status) ?></div>
</div>

<div class="grid detail">
  <section class="card">
    <div class="card-h"><h2>Data pendaftaran</h2></div>
    <dl class="dl">
      <div><dt>Tanggal daftar</dt><dd><?= h(id_date($dt)) ?> WIB</dd></div>
      <div><dt>Nama pemilik</dt><dd><?= h($r['owner_name']) ?></dd></div>
      <div><dt>Nama usaha / brand</dt><dd><?= h($r['business_name']) ?></dd></div>
      <div><dt>Jenis usaha</dt><dd><?= h($r['business_type']) ?></dd></div>
      <div><dt>Nomor telepon</dt><dd><?= h($r['phone']) ?></dd></div>
      <div><dt>Email</dt><dd><?= $r['email'] ? h($r['email']) : '<span class="muted">Tidak diisi</span>' ?></dd></div>
      <div><dt>Sudah punya domain</dt><dd><?= h($r['has_domain']) ?></dd></div>
      <div><dt>Nama domain</dt><dd><?= !empty($r['domain_name']) ? h($r['domain_name']) : '<span class="muted">—</span>' ?></dd></div>
    </dl>
  </section>

  <div class="stack">
    <section class="card">
      <div class="card-h"><h2>Hubungi</h2></div>
      <div class="card-b btn-col">
        <?php if ($wa): ?><a class="btn" href="<?= h($wa) ?>" target="_blank" rel="noopener noreferrer">Chat WhatsApp</a><?php endif; ?>
        <?php if ($tel): ?><a class="btn ghost" href="tel:<?= h($tel) ?>">Telepon</a><?php endif; ?>
        <?php if ($r['email']): ?><a class="btn ghost" href="mailto:<?= h($r['email']) ?>">Kirim email</a><?php endif; ?>
      </div>
    </section>

    <form class="card" method="post" action="actions.php">
      <div class="card-h"><h2>Tindak lanjut</h2></div>
      <div class="card-b">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="update">
        <input type="hidden" name="id" value="<?= (int) $r['id'] ?>">
        <div class="field">
          <label for="status">Status</label>
          <select id="status" name="status">
            <?php foreach (REG_STATUSES as $s): ?><option<?= $status === $s ? ' selected' : '' ?>><?= h($s) ?></option><?php endforeach; ?>
          </select>
        </div>
        <div class="field">
          <label for="notes">Catatan internal</label>
          <textarea id="notes" name="notes" rows="5" maxlength="1000" placeholder="Mis. sudah dihubungi via WA, minta paket website toko online"><?= h($r['notes'] ?? '') ?></textarea>
        </div>
        <button type="submit" class="btn block">Simpan</button>
      </div>
    </form>

    <form class="card danger" method="post" action="actions.php" data-confirm="Hapus pendaftar ini secara permanen? Tindakan ini tidak dapat dibatalkan.">
      <div class="card-b">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="delete">
        <input type="hidden" name="id" value="<?= (int) $r['id'] ?>">
        <p class="small muted">Hapus data jika pendaftaran ganda atau spam.</p>
        <button type="submit" class="btn danger-btn block">Hapus pendaftar</button>
      </div>
    </form>
  </div>
</div>
<?php endif; ?>
<?php layout_end();

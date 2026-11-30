<?php
declare(strict_types=1);
require __DIR__ . '/bootstrap.php';
require_login();
require __DIR__ . '/layout.php';

const PER_PAGE = 15;

$f = reg_filters($_GET);
$c = $f['clean'];
$page = max(1, (int) ($_GET['page'] ?? 1));
$rows = [];
$total = 0;
$error = null;

try {
    $res = supabase_admin('GET', $f['params'] + [
        'select' => '*',
        'order'  => $f['order'],
        'limit'  => PER_PAGE,
        'offset' => ($page - 1) * PER_PAGE,
    ], null, ['count=exact']);
    $rows = $res['data'];
    $total = $res['total'] ?? count($rows);
} catch (Throwable $e) {
    $error = admin_error_hint($e);
}

$pages = max(1, (int) ceil($total / PER_PAGE));
if (!$error && !$rows && $page > 1) {
    redirect('registrations.php' . qs($c));
}
$hasFilter = $c['q'] !== '' || $c['status'] !== '' || $c['domain'] !== '' || $c['from'] !== '' || $c['to'] !== '';

layout_start('Pendaftar', 'regs');
?>
<div class="page-head">
  <div>
    <p class="eyebrow">Data masuk</p>
    <h1>Pendaftar</h1>
  </div>
  <div class="head-actions">
    <a class="btn ghost" href="export.php<?= h(qs($c)) ?>"><?= icon('dl') ?>Ekspor CSV</a>
  </div>
</div>

<form class="card filters" method="get" action="registrations.php">
  <div class="f-search">
    <label for="q">Cari</label>
    <div class="search-box"><?= icon('search') ?><input id="q" name="q" type="search" value="<?= h($c['q']) ?>" placeholder="Nama, usaha, telepon, email, domain" maxlength="80"></div>
  </div>
  <div>
    <label for="status">Status</label>
    <select id="status" name="status" data-autosubmit>
      <option value="">Semua</option>
      <?php foreach (REG_STATUSES as $s): ?><option<?= $c['status'] === $s ? ' selected' : '' ?>><?= h($s) ?></option><?php endforeach; ?>
    </select>
  </div>
  <div>
    <label for="domain">Domain</label>
    <select id="domain" name="domain" data-autosubmit>
      <option value="">Semua</option>
      <option value="Ya"<?= $c['domain'] === 'Ya' ? ' selected' : '' ?>>Sudah punya</option>
      <option value="Tidak"<?= $c['domain'] === 'Tidak' ? ' selected' : '' ?>>Belum punya</option>
    </select>
  </div>
  <div>
    <label for="from">Dari tanggal</label>
    <input id="from" name="from" type="date" value="<?= h($c['from']) ?>">
  </div>
  <div>
    <label for="to">Sampai</label>
    <input id="to" name="to" type="date" value="<?= h($c['to']) ?>">
  </div>
  <div>
    <label for="sort">Urutkan</label>
    <select id="sort" name="sort" data-autosubmit>
      <option value="newest"<?= $c['sort'] === 'newest' ? ' selected' : '' ?>>Terbaru</option>
      <option value="oldest"<?= $c['sort'] === 'oldest' ? ' selected' : '' ?>>Terlama</option>
      <option value="owner"<?= $c['sort'] === 'owner' ? ' selected' : '' ?>>Nama pemilik A–Z</option>
      <option value="business"<?= $c['sort'] === 'business' ? ' selected' : '' ?>>Nama usaha A–Z</option>
    </select>
  </div>
  <div class="f-actions">
    <button type="submit" class="btn">Terapkan</button>
    <?php if ($hasFilter): ?><a class="link" href="registrations.php">Reset</a><?php endif; ?>
  </div>
</form>

<?php if ($error): ?>
  <div class="notice error" role="alert"><?= h($error) ?></div>
<?php else: ?>
<section class="card">
  <div class="card-h">
    <h2><?= number_format($total, 0, ',', '.') ?> pendaftar</h2>
    <?php if ($total > 0): ?><span class="muted small">Halaman <?= $page ?> dari <?= $pages ?></span><?php endif; ?>
  </div>
  <?php if (!$rows): ?>
    <p class="empty pad"><?= $hasFilter ? 'Tidak ada pendaftar yang cocok dengan filter.' : 'Belum ada pendaftar.' ?></p>
  <?php else: ?>
  <div class="table-wrap">
    <table class="responsive">
      <thead><tr><th>Tanggal</th><th>Usaha</th><th>Jenis usaha</th><th>Kontak</th><th>Domain</th><th>Status</th><th></th></tr></thead>
      <tbody>
      <?php foreach ($rows as $r): $dt = to_wib($r['created_at']); $wa = wa_link((string) $r['phone']); ?>
        <tr>
          <td data-label="Tanggal"><span class="cell"><?= h(id_date($dt, false)) ?><small class="sub"><?= $dt->format('H:i') ?> WIB</small></span></td>
          <td data-label="Usaha"><span class="cell"><a class="strong" href="registration.php?id=<?= (int) $r['id'] ?>"><?= h($r['business_name']) ?></a><small class="sub"><?= h($r['owner_name']) ?></small></span></td>
          <td data-label="Jenis usaha"><span class="cell"><?= h($r['business_type']) ?></span></td>
          <td data-label="Kontak"><span class="cell">
            <span class="nw"><?= h($r['phone']) ?></span>
            <small class="sub"><?= h($r['email'] ?: '—') ?></small>
          </span></td>
          <td data-label="Domain"><span class="cell"><?= $r['has_domain'] === 'Ya' ? 'Ya' : 'Tidak' ?><?php if (!empty($r['domain_name'])): ?><small class="sub"><?= h($r['domain_name']) ?></small><?php endif; ?></span></td>
          <td data-label="Status"><span class="cell"><?= status_badge($r['status'] ?? 'Baru') ?></span></td>
          <td class="end">
            <?php if ($wa): ?><a class="btn sm ghost" href="<?= h($wa) ?>" target="_blank" rel="noopener noreferrer">WhatsApp</a><?php endif; ?>
            <a class="btn sm" href="registration.php?id=<?= (int) $r['id'] ?>">Detail</a>
          </td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
  </div>

  <?php if ($pages > 1):
      $show = array_unique(array_filter(array_merge([1, $pages], range(max(1, $page - 2), min($pages, $page + 2))), function ($p) use ($pages) {
          return $p >= 1 && $p <= $pages;
      }));
      sort($show); ?>
  <nav class="pager" aria-label="Halaman">
    <?php if ($page > 1): ?><a href="<?= h(qs($c, ['page' => $page - 1]) ?: '?') ?>" rel="prev">← Sebelumnya</a><?php endif; ?>
    <?php $prev = 0; foreach ($show as $p): ?>
      <?php if ($p - $prev > 1): ?><span class="gap">…</span><?php endif; ?>
      <?php if ($p === $page): ?><span class="cur" aria-current="page"><?= $p ?></span>
      <?php else: ?><a href="<?= h(qs($c, ['page' => $p]) ?: '?') ?>"><?= $p ?></a><?php endif; ?>
    <?php $prev = $p; endforeach; ?>
    <?php if ($page < $pages): ?><a href="<?= h(qs($c, ['page' => $page + 1])) ?>" rel="next">Berikutnya →</a><?php endif; ?>
  </nav>
  <?php endif; ?>
  <?php endif; ?>
</section>
<?php endif; ?>
<?php layout_end();

<?php
declare(strict_types=1);
require __DIR__ . '/bootstrap.php';
require_login();
require __DIR__ . '/layout.php';

const SAMPLE_LIMIT = 5000;

$error = null;
$total = 0;
$sample = [];
$latest = [];
try {
    // Satu query ringan untuk semua statistik, satu lagi untuk 6 pendaftar terbaru.
    $res = supabase_admin('GET', [
        'select' => 'created_at,business_type,has_domain,status',
        'order'  => 'created_at.desc',
        'limit'  => SAMPLE_LIMIT,
    ], null, ['count=exact']);
    $sample = $res['data'];
    $total = $res['total'] ?? count($sample);
    $latest = supabase_admin('GET', ['select' => '*', 'order' => 'created_at.desc,id.desc', 'limit' => 6])['data'];
} catch (Throwable $e) {
    $error = admin_error_hint($e);
}

$today = new DateTimeImmutable('today');
$todayKey = $today->format('Y-m-d');
$weekKey = $today->modify('-6 day')->format('Y-m-d');
$days = [];
for ($i = 13; $i >= 0; $i--) {
    $days[$today->modify("-$i day")->format('Y-m-d')] = 0;
}
$cToday = 0;
$cWeek = 0;
$types = [];
$names = [];
$dom = ['Ya' => 0, 'Tidak' => 0];
$st = array_fill_keys(REG_STATUSES, 0);

foreach ($sample as $r) {
    $d = to_wib($r['created_at'])->format('Y-m-d');
    if (isset($days[$d])) {
        $days[$d]++;
    }
    if ($d === $todayKey) {
        $cToday++;
    }
    if ($d >= $weekKey) {
        $cWeek++;
    }
    $t = trim((string) ($r['business_type'] ?? ''));
    if ($t !== '') {
        $k = lower($t);
        $types[$k] = ($types[$k] ?? 0) + 1;
        $names[$k] = $names[$k] ?? $t;
    }
    if (isset($dom[$r['has_domain'] ?? ''])) {
        $dom[$r['has_domain']]++;
    }
    $s = in_array($r['status'] ?? '', REG_STATUSES, true) ? $r['status'] : 'Baru';
    $st[$s]++;
}
arsort($types);
$types = array_slice($types, 0, 6, true);
$maxDay = max(1, max($days));
$maxType = $types ? max($types) : 1;
$sampleSize = count($sample);
$domSum = $dom['Ya'] + $dom['Tidak'];

layout_start('Dashboard', 'dash');
?>
<div class="page-head">
  <div>
    <p class="eyebrow">Ringkasan</p>
    <h1>Dashboard</h1>
  </div>
  <div class="head-actions">
    <span class="muted"><?= h(id_date(new DateTimeImmutable('now'), false)) ?></span>
    <a class="btn" href="registrations.php">Lihat semua pendaftar</a>
  </div>
</div>

<?php if ($error): ?>
  <div class="notice error" role="alert"><?= h($error) ?></div>
<?php else: ?>

<section class="stats" aria-label="Ringkasan angka">
  <div class="card stat"><p class="lbl">Total pendaftar</p><p class="num"><?= number_format($total, 0, ',', '.') ?></p></div>
  <div class="card stat"><p class="lbl">Hari ini</p><p class="num"><?= $cToday ?></p></div>
  <div class="card stat"><p class="lbl">7 hari terakhir</p><p class="num"><?= $cWeek ?></p></div>
  <a class="card stat invert" href="registrations.php?status=Baru">
    <p class="lbl">Perlu dihubungi</p><p class="num"><?= $st['Baru'] ?></p>
    <span class="stat-link">Lihat daftar →</span>
  </a>
</section>

<div class="grid two">
  <section class="card">
    <div class="card-h"><h2>Pendaftaran 14 hari terakhir</h2></div>
    <div class="card-b fill">
      <div class="chart" role="img" aria-label="Grafik batang jumlah pendaftar per hari selama 14 hari terakhir">
        <?php foreach ($days as $date => $n):
            $dt = new DateTimeImmutable($date);
            $isToday = $date === $todayKey; ?>
          <div class="bar<?= $isToday ? ' today' : '' ?>" title="<?= h(id_date($dt, false)) ?>: <?= $n ?> pendaftar">
            <div class="col"><i class="<?= $n === 0 ? 'z' : '' ?>" data-v="<?= $n ?>" style="height:<?= $n > 0 ? max(4, (int) round($n / $maxDay * 82)) : 0 ?>%"></i></div>
            <span><?= $dt->format('j/n') ?></span>
          </div>
        <?php endforeach; ?>
      </div>
    </div>
  </section>

  <section class="card">
    <div class="card-h"><h2>Status tindak lanjut</h2></div>
    <div class="card-b rows">
      <?php foreach ($st as $name => $n): ?>
        <a class="row" href="registrations.php?status=<?= h($name) ?>">
          <div class="row-top"><?= status_badge($name) ?><b><?= $n ?></b></div>
          <div class="meter" aria-hidden="true"><i style="width:<?= pct($n, $sampleSize) ?>%"></i></div>
        </a>
      <?php endforeach; ?>
    </div>
  </section>
</div>

<div class="grid two even">
  <section class="card">
    <div class="card-h"><h2>Jenis usaha teratas</h2></div>
    <div class="card-b rows">
      <?php if (!$types): ?>
        <p class="empty">Belum ada data.</p>
      <?php endif; ?>
      <?php foreach ($types as $k => $n): ?>
        <div class="row">
          <div class="row-top"><span class="trunc"><?= h($names[$k]) ?></span><b><?= $n ?></b></div>
          <div class="meter" aria-hidden="true"><i style="width:<?= pct($n, $maxType) ?>%"></i></div>
        </div>
      <?php endforeach; ?>
    </div>
  </section>

  <section class="card">
    <div class="card-h"><h2>Kepemilikan domain</h2></div>
    <div class="card-b">
      <?php if ($domSum === 0): ?>
        <p class="empty">Belum ada data.</p>
      <?php else: ?>
        <div class="seg" role="img" aria-label="<?= pct($dom['Ya'], $domSum) ?> persen sudah punya domain">
          <i class="on" style="width:<?= pct($dom['Ya'], $domSum) ?>%"></i>
        </div>
        <div class="legend">
          <div><span class="dot on"></span><b><?= $dom['Ya'] ?></b> sudah punya domain <small>(<?= pct($dom['Ya'], $domSum) ?>%)</small></div>
          <div><span class="dot"></span><b><?= $dom['Tidak'] ?></b> belum punya domain <small>(<?= pct($dom['Tidak'], $domSum) ?>%)</small></div>
        </div>
        <p class="muted small">Belum punya domain berarti peluang layanan domain &amp; hosting.</p>
      <?php endif; ?>
    </div>
  </section>
</div>

<section class="card">
  <div class="card-h"><h2>Pendaftar terbaru</h2><a class="link" href="registrations.php">Semua →</a></div>
  <?php if (!$latest): ?>
    <p class="empty pad">Belum ada pendaftar. Bagikan tautan formulir untuk mulai menerima data.</p>
  <?php else: ?>
  <div class="table-wrap">
    <table class="responsive">
      <thead><tr><th>Tanggal</th><th>Usaha</th><th>Kontak</th><th>Status</th><th></th></tr></thead>
      <tbody>
      <?php foreach ($latest as $r): $dt = to_wib($r['created_at']); ?>
        <tr>
          <td data-label="Tanggal"><span class="cell"><?= h(id_date($dt, false)) ?><small class="sub"><?= $dt->format('H:i') ?> WIB</small></span></td>
          <td data-label="Usaha"><span class="cell"><a class="strong" href="registration.php?id=<?= (int) $r['id'] ?>"><?= h($r['business_name']) ?></a><small class="sub"><?= h($r['owner_name']) ?> · <?= h($r['business_type']) ?></small></span></td>
          <td data-label="Kontak"><span class="cell"><span class="nw"><?= h($r['phone']) ?></span><small class="sub"><?= h($r['email'] ?: '—') ?></small></span></td>
          <td data-label="Status"><span class="cell"><?= status_badge($r['status'] ?? 'Baru') ?></span></td>
          <td class="end"><a class="btn sm ghost" href="registration.php?id=<?= (int) $r['id'] ?>">Detail</a></td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
  </div>
  <?php endif; ?>
</section>

<?php if ($total > $sampleSize): ?>
  <p class="muted small">Grafik, jenis usaha, domain, dan status dihitung dari <?= number_format($sampleSize, 0, ',', '.') ?> pendaftar terbaru.</p>
<?php endif; ?>
<?php endif; ?>
<?php layout_end();

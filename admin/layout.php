<?php
declare(strict_types=1);

function icon(string $n): string
{
    static $p = [
        'grid'   => '<rect x="3" y="3" width="7" height="7"/><rect x="14" y="3" width="7" height="7"/><rect x="3" y="14" width="7" height="7"/><rect x="14" y="14" width="7" height="7"/>',
        'users'  => '<path d="M17 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M23 21v-2a4 4 0 0 0-3-3.87"/><path d="M16 3.13a4 4 0 0 1 0 7.75"/>',
        'ext'    => '<path d="M18 13v6a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V8a2 2 0 0 1 2-2h6"/><path d="M15 3h6v6"/><path d="M10 14 21 3"/>',
        'out'    => '<path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4"/><path d="m16 17 5-5-5-5"/><path d="M21 12H9"/>',
        'dl'     => '<path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"/><path d="m7 10 5 5 5-5"/><path d="M12 15V3"/>',
        'search' => '<circle cx="11" cy="11" r="8"/><path d="m21 21-4.3-4.3"/>',
        'menu'   => '<path d="M3 6h18M3 12h18M3 18h18"/>',
        'back'   => '<path d="m15 18-6-6 6-6"/>',
    ];
    return '<svg class="ic" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' . ($p[$n] ?? '') . '</svg>';
}

function layout_head(string $title): void
{
    ?>
<!doctype html>
<html lang="id">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <meta name="robots" content="noindex,nofollow">
  <title><?= h($title) ?> — Admin SEH</title>
  <link rel="icon" href="../public/assets/logo.jpg">
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=Oswald:wght@500;700&family=Inter:wght@400;500;600&display=swap" rel="stylesheet">
  <link rel="stylesheet" href="assets/admin.css">
</head>
<?php
}

function layout_start(string $title, string $active): void
{
    $flash = take_flash();
    $nav = [
        'dash' => ['index.php', 'Dashboard', 'grid'],
        'regs' => ['registrations.php', 'Pendaftar', 'users'],
        'admins' => ['users.php', 'Akun Admin', 'users'],
    ];
    layout_head($title);
    ?>
<body>
  <header class="mtop">
    <button class="menu-btn" id="menu-btn" type="button" aria-controls="side" aria-expanded="false" aria-label="Buka menu"><?= icon('menu') ?></button>
    <img src="../public/assets/logo.jpg" alt="" width="32" height="32">
    <b>Admin SEH</b>
  </header>
  <div class="scrim" id="scrim" hidden></div>
  <div class="shell">
    <aside class="side" id="side">
      <div class="brand">
        <img src="../public/assets/logo.jpg" alt="Logo Supporter Entrepreneur Hub">
        <div><b>Admin Panel</b><small>Supporter Entrepreneur Hub</small></div>
      </div>
      <nav class="nav" aria-label="Menu utama">
        <?php foreach ($nav as $key => [$href, $label, $ic]): ?>
          <a href="<?= h($href) ?>"<?= $active === $key ? ' class="on" aria-current="page"' : '' ?>><?= icon($ic) . h($label) ?></a>
        <?php endforeach; ?>
        <?php $formUrl = admin_config()['form']; if (preg_match('#^https?://#i', $formUrl)): ?>
          <a href="<?= h($formUrl) ?>" target="_blank" rel="noopener noreferrer"><?= icon('ext') ?>Lihat formulir</a>
        <?php endif; ?>
      </nav>
      <form class="side-foot" method="post" action="logout.php">
        <?= csrf_field() ?>
        <button type="submit" class="nav-btn"><?= icon('out') ?>Keluar</button>
      </form>
    </aside>
    <main class="main" id="main">
      <?php if ($flash): ?>
        <div class="notice <?= $flash['type'] === 'error' ? 'error' : 'success' ?>" role="status"><?= h($flash['msg']) ?></div>
      <?php endif; ?>
<?php
}

function layout_end(): void
{
    ?>
      <footer class="foot">© <?= date('Y') ?> · Supporter Entrepreneur Hub</footer>
    </main>
  </div>
  <script src="assets/admin.js"></script>
</body>
</html>
<?php
}

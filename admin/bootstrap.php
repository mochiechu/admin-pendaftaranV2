<?php
declare(strict_types=1);

date_default_timezone_set('Asia/Jakarta');
require_once __DIR__ . '/../config/admin.php';

const ADMIN_IDLE_SECONDS = 7200; // keluar otomatis setelah 2 jam tidak aktif

$isHttps = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
    || ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https';

header('Cache-Control: no-store');
header('X-Frame-Options: DENY');
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: no-referrer');
header('X-Robots-Tag: noindex, nofollow');
header("Content-Security-Policy: default-src 'self'; style-src 'self' 'unsafe-inline' https://fonts.googleapis.com; "
    . "font-src https://fonts.gstatic.com; img-src 'self' data:; script-src 'self'; form-action 'self'; "
    . "base-uri 'none'; frame-ancestors 'none'");

session_name('seh_admin');
session_set_cookie_params([
    'lifetime' => 0, 'path' => '/', 'secure' => $isHttps, 'httponly' => true, 'samesite' => 'Lax',
]);
// Vercel: sesi tanpa server (aktif otomatis hanya di Vercel)
require_once __DIR__ . '/vercel-session.php';
vercel_session_boot();
session_start();

function h($v): string
{
    return htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
}

function redirect(string $to): void
{
    header('Location: ' . $to);
    exit;
}

function csrf_token(): string
{
    if (empty($_SESSION['csrf'])) {
        $_SESSION['csrf'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf'];
}

function csrf_field(): string
{
    return '<input type="hidden" name="csrf" value="' . h(csrf_token()) . '">';
}

function csrf_check(): void
{
    if (!hash_equals(csrf_token(), (string) ($_POST['csrf'] ?? ''))) {
        http_response_code(419);
        exit('Sesi tidak valid. Muat ulang halaman lalu coba lagi.');
    }
}

function flash(string $type, string $msg): void
{
    $_SESSION['flash'] = ['type' => $type, 'msg' => $msg];
}

function take_flash(): ?array
{
    $f = $_SESSION['flash'] ?? null;
    unset($_SESSION['flash']);
    return $f;
}

function require_login(): void
{
    if (empty($_SESSION['admin'])) {
        redirect('login.php');
    }
    if (time() - (int) ($_SESSION['last'] ?? 0) > ADMIN_IDLE_SECONDS) {
        session_unset();
        session_destroy();
        redirect('login.php?expired=1');
    }
    if (empty($_SESSION['admin_username'])) {
        $_SESSION['admin_username'] = admin_config()['user'];
    }
    $_SESSION['last'] = time();
}

function lower(string $s): string
{
    return function_exists('mb_strtolower') ? mb_strtolower($s, 'UTF-8') : strtolower($s);
}

function to_wib(string $iso): DateTimeImmutable
{
    return (new DateTimeImmutable($iso))->setTimezone(new DateTimeZone('Asia/Jakarta'));
}

function id_date(DateTimeInterface $d, bool $withTime = true): string
{
    static $mon = ['Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun', 'Jul', 'Agu', 'Sep', 'Okt', 'Nov', 'Des'];
    $s = $d->format('j') . ' ' . $mon[(int) $d->format('n') - 1] . ' ' . $d->format('Y');
    return $withTime ? $s . ', ' . $d->format('H:i') : $s;
}

function wa_link(string $phone): string
{
    $d = (string) preg_replace('/\D+/', '', $phone);
    if ($d === '') {
        return '';
    }
    if ($d[0] === '0') {
        $d = '62' . substr($d, 1);
    } elseif ($d[0] === '8') {
        $d = '62' . $d;
    }
    return 'https://wa.me/' . $d;
}

function status_badge(?string $s): string
{
    $s = in_array($s, REG_STATUSES, true) ? $s : 'Baru';
    return '<span class="badge b-' . strtolower($s) . '">' . h($s) . '</span>';
}

function pct(int $v, int $t): int
{
    return $t > 0 ? (int) round($v / $t * 100) : 0;
}

/** Query string untuk tautan: filter aktif + perubahan, tanpa nilai kosong. */
function qs(array $filters, array $over = []): string
{
    $q = array_filter(array_merge($filters, $over), function ($v) {
        return $v !== '' && $v !== null;
    });
    if (($q['sort'] ?? '') === 'newest') {
        unset($q['sort']);
    }
    if (($q['page'] ?? 1) == 1) {
        unset($q['page']);
    }
    return $q ? '?' . http_build_query($q, '', '&', PHP_QUERY_RFC3986) : '';
}

<?php
/**
 * Router tunggal untuk Vercel (semua request diarahkan ke sini lewat vercel.json).
 *  - .php di project dijalankan (include)
 *  - file statis (css, js, gambar, font) dikirim dengan MIME yang benar
 *  - berkas internal / rahasia selalu 404
 */

$root = realpath(__DIR__ . '/..');

// Halaman default untuk "/". Jika root tidak punya index, diarahkan ke panel admin.
$defaults = ['index.php', 'index.html'];
$fallbackRedirect = '/admin/';

// Berkas yang TIDAK boleh diakses langsung lewat URL (dicek terhadap path URL dan path hasil resolusi).
$deny = [
    '#^/(vercel\.json|\.vercelignore|composer\.(json|lock)|package(-lock)?\.json)$#i',
    '#^/api/(check-ssl|test-connection|test-supabase)\.php$#i',
    '#(^|/)(config|vendor|tools|node_modules|\.git|\.vercel)(/|$)#i',
    '#(^|/)(bootstrap|layout|vercel-session|secrets)\.php$#i',
    '#(^|/)\.#',
];

$mimes = [
    'html' => 'text/html; charset=utf-8',
    'htm'  => 'text/html; charset=utf-8',
    'css'  => 'text/css; charset=utf-8',
    'js'   => 'application/javascript; charset=utf-8',
    'mjs'  => 'application/javascript; charset=utf-8',
    'json' => 'application/json; charset=utf-8',
    'svg'  => 'image/svg+xml',
    'png'  => 'image/png',
    'jpg'  => 'image/jpeg',
    'jpeg' => 'image/jpeg',
    'gif'  => 'image/gif',
    'webp' => 'image/webp',
    'ico'  => 'image/x-icon',
    'woff' => 'font/woff',
    'woff2'=> 'font/woff2',
    'ttf'  => 'font/ttf',
    'txt'  => 'text/plain; charset=utf-8',
    'pdf'  => 'application/pdf',
];

function not_found(): void
{
    http_response_code(404);
    header('Content-Type: text/html; charset=utf-8');
    echo '<h1>404 - Halaman tidak ditemukan</h1>';
    exit;
}

function is_denied(string $p, array $deny): bool
{
    foreach ($deny as $re) {
        if (preg_match($re, $p)) {
            return true;
        }
    }
    return false;
}

$path = urldecode(parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/');
$path = '/' . ltrim($path, '/');
if (strpos($path, "\0") !== false || is_denied($path, $deny)) {
    not_found();
}

// Root
if ($path === '/') {
    foreach ($defaults as $d) {
        if (is_file($root . '/' . $d)) {
            $path = '/' . $d;
            break;
        }
    }
    if ($path === '/') {
        if ($fallbackRedirect !== '' && is_file($root . $fallbackRedirect . 'index.php')) {
            header('Location: ' . $fallbackRedirect, true, 302);
            exit;
        }
        not_found();
    }
}

$file = realpath($root . $path);

// Tanpa ekstensi: coba .php lalu .html (mis. /login -> login.php)
if (!$file && pathinfo($path, PATHINFO_EXTENSION) === '') {
    foreach (['.php', '.html'] as $ext) {
        $try = realpath($root . $path . $ext);
        if ($try && is_file($try)) {
            $file = $try;
            break;
        }
    }
}

if (!$file || strpos($file, $root . DIRECTORY_SEPARATOR) !== 0) {
    not_found();
}

// Folder: wajib diakhiri "/" agar link relatif (assets/..., login.php) benar, lalu cari index-nya
if (is_dir($file)) {
    if (substr($path, -1) !== '/' && substr(parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '', -1) !== '/') {
        $safe = implode('/', array_map('rawurlencode', explode('/', $path)));
        $qs = $_SERVER['QUERY_STRING'] ?? '';
        header('Location: ' . $safe . '/' . ($qs !== '' ? '?' . $qs : ''), true, 301);
        exit;
    }
    $found = null;
    foreach ($defaults as $d) {
        if (is_file($file . '/' . $d)) {
            $found = $file . '/' . $d;
            break;
        }
    }
    if ($found === null) {
        not_found();
    }
    $file = $found;
}

$rel = str_replace('\\', '/', substr($file, strlen($root)));
if (!is_file($file) || $file === __FILE__ || is_denied($rel, $deny)) {
    not_found();
}

$ext = strtolower(pathinfo($file, PATHINFO_EXTENSION));

if ($ext === 'php') {
    $_SERVER['SCRIPT_FILENAME'] = $file;
    $_SERVER['SCRIPT_NAME'] = $_SERVER['PHP_SELF'] = $rel;
    chdir(dirname($file));
    require $file;
    exit;
}

if (!isset($mimes[$ext])) {
    not_found();
}

header('Content-Type: ' . $mimes[$ext]);
header('Content-Length: ' . (string) filesize($file));
header('Cache-Control: public, max-age=3600');
readfile($file);

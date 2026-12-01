<?php
declare(strict_types=1);

/**
 * Sesi tanpa server (stateless) untuk Vercel.
 *
 * Di Vercel setiap request bisa dilayani container berbeda, sehingga sesi PHP berbasis
 * berkas (/tmp) hilang dan admin terus diminta login ulang. Solusinya: data sesi
 * dienkripsi (AES-256-GCM) lalu disimpan di cookie HttpOnly milik browser.
 *
 * Aktif otomatis hanya di Vercel; di WAMP/Apache lokal tetap memakai sesi biasa.
 * Env opsional: SESSION_SECRET (>= 32 karakter acak). Jika kosong, kunci diturunkan
 * dari SUPABASE_SERVICE_ROLE_KEY + ADMIN_PASSWORD_HASH.
 */
final class CookieSessionHandler implements SessionHandlerInterface
{
    private string $key;
    private string $cookie;
    private bool $enabled;

    public function __construct(string $secret, string $cookieName)
    {
        $this->enabled = $secret !== '';
        $this->key = hash('sha256', $secret, true);
        $this->cookie = $cookieName;
    }

    public function open(string $path, string $name): bool
    {
        return true;
    }

    public function close(): bool
    {
        return true;
    }

    public function read(string $id): string|false
    {
        $raw = $_COOKIE[$this->cookie] ?? '';
        if (!$this->enabled || !is_string($raw) || $raw === '') {
            return '';
        }
        $b64 = strtr($raw, '-_', '+/');
        $b64 .= str_repeat('=', (4 - strlen($b64) % 4) % 4);
        $bin = base64_decode($b64, true);
        if ($bin === false || strlen($bin) < 29) {
            return '';
        }
        $plain = openssl_decrypt(substr($bin, 28), 'aes-256-gcm', $this->key, OPENSSL_RAW_DATA, substr($bin, 0, 12), substr($bin, 12, 16));
        return $plain === false ? '' : $plain;
    }

    public function write(string $id, string $data): bool
    {
        if (!$this->enabled) {
            return true;
        }
        $iv = random_bytes(12);
        $tag = '';
        $ct = openssl_encrypt($data, 'aes-256-gcm', $this->key, OPENSSL_RAW_DATA, $iv, $tag);
        if ($ct === false) {
            return false;
        }
        $val = rtrim(strtr(base64_encode($iv . $tag . $ct), '+/', '-_'), '=');
        if (strlen($val) > 3800) { // batas cookie browser ~4 KB
            error_log('Sesi admin terlalu besar untuk cookie.');
            return false;
        }
        $this->send($val, 0);
        return true;
    }

    public function destroy(string $id): bool
    {
        $this->send('', time() - 3600);
        return true;
    }

    public function gc(int $max_lifetime): int|false
    {
        return 0;
    }

    private function send(string $value, int $expires): void
    {
        if (headers_sent()) {
            return;
        }
        $p = session_get_cookie_params();
        setcookie($this->cookie, $value, [
            'expires'  => $expires,
            'path'     => $p['path'] ?: '/',
            'domain'   => $p['domain'] ?? '',
            'secure'   => (bool) $p['secure'],
            'httponly' => true,
            'samesite' => $p['samesite'] ?: 'Lax',
        ]);
    }
}

/** True bila berjalan di Vercel (env VERCEL, atau header x-vercel-id), atau SESSION_DRIVER=cookie. */
function on_vercel(): bool
{
    return getenv('VERCEL') || getenv('VERCEL_ENV') || isset($_SERVER['HTTP_X_VERCEL_ID']) || getenv('SESSION_DRIVER') === 'cookie';
}

/** Baca env dengan cadangan $_SERVER/$_ENV (beberapa runtime tidak mengisi getenv). */
function vercel_env(string $k): string
{
    $v = getenv($k);
    if ($v === false || $v === '') {
        $v = $_SERVER[$k] ?? $_ENV[$k] ?? '';
    }
    return is_string($v) ? $v : '';
}

/** IP pengunjung. Di Vercel, REMOTE_ADDR adalah proxy, jadi pakai X-Forwarded-For dari edge Vercel. */
function client_ip(): string
{
    if (on_vercel()) {
        $xff = (string) ($_SERVER['HTTP_X_VERCEL_FORWARDED_FOR'] ?? $_SERVER['HTTP_X_FORWARDED_FOR'] ?? '');
        $ip = trim(explode(',', $xff)[0]);
        if ($ip !== '' && filter_var($ip, FILTER_VALIDATE_IP)) {
            return $ip;
        }
    }
    return (string) ($_SERVER['REMOTE_ADDR'] ?? 'x');
}

/** Panggil SETELAH session_name() & session_set_cookie_params(), SEBELUM session_start(). */
function vercel_session_boot(): void
{
    if (!on_vercel() || !function_exists('openssl_encrypt')) {
        return;
    }

    $secret = vercel_env('SESSION_SECRET');
    if (strlen($secret) < 32) {
        $svc = vercel_env('SUPABASE_SERVICE_ROLE_KEY');
        $hash = vercel_env('ADMIN_PASSWORD_HASH');
        $secret = ($svc !== '' && $hash !== '') ? hash('sha256', $svc . '|' . $hash) : '';
        if ($secret === '') {
            error_log('Admin: SESSION_SECRET / SUPABASE_SERVICE_ROLE_KEY / ADMIN_PASSWORD_HASH belum diatur; login tidak akan berfungsi.');
        }
    }

    // Tahan semua output sampai akhir request agar cookie sesi masih bisa dikirim saat sesi ditulis.
    ob_start();
    session_set_save_handler(new CookieSessionHandler($secret, session_name() . '_d'), false);
    register_shutdown_function(static function (): void {
        if (session_status() === PHP_SESSION_ACTIVE) {
            session_write_close();
        }
    });
}

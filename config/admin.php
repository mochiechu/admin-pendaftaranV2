<?php
declare(strict_types=1);

// Helper Supabase khusus panel admin. Dipakai HANYA di sisi server (PHP).
// Kunci service_role melewati RLS, jadi jangan pernah dikirim ke browser.

const REG_TABLE = 'umkm_registrations';
const ADMIN_USERS_TABLE = 'admin_users';
const REG_STATUSES = ['Baru', 'Dihubungi', 'Diproses', 'Selesai', 'Batal'];
const REG_SORTS = [
    'newest'   => 'created_at.desc,id.desc',
    'oldest'   => 'created_at.asc,id.asc',
    'owner'    => 'owner_name.asc,id.desc',
    'business' => 'business_name.asc,id.desc',
];

function admin_config(): array
{
    $sharedSecretsPath = __DIR__ . '/../../config/secrets.php';
    $adminSecretsPath = __DIR__ . '/secrets.php';
    $sharedSecrets = is_file($sharedSecretsPath) ? require $sharedSecretsPath : [];
    $adminSecrets = is_file($adminSecretsPath) ? require $adminSecretsPath : [];
    $secrets = array_merge(
        is_array($sharedSecrets) ? $sharedSecrets : [],
        is_array($adminSecrets) ? $adminSecrets : []
    );
    $pick = function (string $env, string $key, string $default = '') use ($secrets): string {
        $v = getenv($env);
        if ($v === false || $v === '') {
            $v = $_SERVER[$env] ?? $_ENV[$env] ?? false;
        }
        return (is_string($v) && $v !== '') ? $v : (string) ($secrets[$key] ?? $default);
    };

    return [
        'url'  => rtrim($pick('SUPABASE_URL', 'url'), '/'),
        'key'  => $pick('SUPABASE_SERVICE_ROLE_KEY', 'service_key'),
        'user' => $pick('ADMIN_USERNAME', 'admin_user', 'admin'),
        'hash' => $pick('ADMIN_PASSWORD_HASH', 'admin_hash'),
        'form' => $pick('FORM_URL', 'form_url'), // opsional: tautan "Lihat formulir"
    ];
}

/**
 * Permintaan ke tabel panel admin yang diizinkan lewat PostgREST.
 * @return array{status:int,total:?int,data:array}
 */
function supabase_admin(string $method, array $params = [], ?array $body = null, array $prefer = [], string $table = REG_TABLE): array
{
    $c = admin_config();
    if ($c['url'] === '' || $c['key'] === '') {
        throw new RuntimeException('CONFIG: SUPABASE_URL atau SUPABASE_SERVICE_ROLE_KEY belum diatur.');
    }
    if (!in_array($table, [REG_TABLE, ADMIN_USERS_TABLE], true)) {
        throw new InvalidArgumentException('Tabel Supabase tidak valid.');
    }
    if (!function_exists('curl_init')) {
        throw new RuntimeException('PHP cURL belum aktif.');
    }

    $url = $c['url'] . '/rest/v1/' . $table
        . ($params ? '?' . http_build_query($params, '', '&', PHP_QUERY_RFC3986) : '');

    $headers = ['apikey: ' . $c['key'], 'Accept: application/json', 'Content-Type: application/json'];
    // Kunci format baru (sb_secret_...) bukan JWT, jadi tidak dikirim sebagai Bearer.
    if (strpos($c['key'], 'sb_') !== 0) {
        $headers[] = 'Authorization: Bearer ' . $c['key'];
    }
    if ($prefer) {
        $headers[] = 'Prefer: ' . implode(',', $prefer);
    }

    $total = null;
    $opts = [
        CURLOPT_CUSTOMREQUEST  => $method,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_HTTPHEADER     => $headers,
        CURLOPT_CONNECTTIMEOUT => 15,
        CURLOPT_TIMEOUT        => 30,
        CURLOPT_SSL_VERIFYPEER => true,
        CURLOPT_SSL_VERIFYHOST => 2,
        CURLOPT_HEADERFUNCTION => function ($ch, string $line) use (&$total): int {
            // Content-Range: 0-14/123  atau  */0
            if (stripos($line, 'content-range:') === 0 && preg_match('#/(\d+)\s*$#', $line, $m)) {
                $total = (int) $m[1];
            }
            return strlen($line);
        },
    ];
    if ($body !== null) {
        $opts[CURLOPT_POSTFIELDS] = json_encode($body, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
    }

    $caFile = getenv('CURL_CA_BUNDLE');
    if ($caFile === false || $caFile === '') {
        $caFile = ini_get('curl.cainfo');
    }
    if (($caFile === false || $caFile === '') && getenv('SSL_CERT_FILE') !== false) {
        $caFile = getenv('SSL_CERT_FILE');
    }
    if ($caFile !== false && $caFile !== '') {
        if (!is_readable($caFile)) {
            throw new RuntimeException('File sertifikat CA tidak dapat dibaca: ' . $caFile);
        }
        $opts[CURLOPT_CAINFO] = $caFile;
    } elseif (defined('CURLSSLOPT_NATIVE_CA')) {
        $opts[CURLOPT_SSL_OPTIONS] = CURLSSLOPT_NATIVE_CA;
    }

    $ch = curl_init($url);
    curl_setopt_array($ch, $opts);
    $response = curl_exec($ch);
    $curlError = curl_error($ch);
    $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);

    if ($response === false) {
        throw new RuntimeException('cURL Error: ' . $curlError);
    }
    if ($code < 200 || $code >= 300) {
        throw new RuntimeException('Supabase HTTP ' . $code . ': ' . $response, $code);
    }

    $data = $response === '' ? [] : json_decode($response, true);
    if (!is_array($data)) {
        throw new RuntimeException('Respons Supabase tidak valid.');
    }
    return ['status' => $code, 'total' => $total, 'data' => $data];
}

/** Pesan ramah untuk ditampilkan di dashboard; detail teknis hanya masuk error_log. */
function admin_error_hint(Throwable $e): string
{
    error_log('Admin UMKM: ' . $e->getMessage());
    $m = $e->getMessage();
    if (strpos($m, 'CONFIG:') === 0) {
        return 'Konfigurasi belum lengkap: atur SUPABASE_URL dan SUPABASE_SERVICE_ROLE_KEY (lihat ADMIN-README.md).';
    }
    if (strpos($m, 'PGRST205') !== false && strpos($m, ADMIN_USERS_TABLE) !== false) {
        return 'Tabel akun admin belum tersedia. Jalankan supabase-admin.sql di Supabase SQL Editor.';
    }
    if (strpos($m, '42703') !== false) {
        return 'Kolom "status" / "notes" belum ada di tabel. Jalankan supabase-admin.sql di Supabase SQL Editor.';
    }
    if ($e->getCode() === 401) {
        return 'Supabase menolak API key. Pastikan SUPABASE_URL dan SUPABASE_SERVICE_ROLE_KEY berasal dari project yang sama dan gunakan service_role/secret key, bukan anon/publishable key.';
    }
    if ($e->getCode() === 403) {
        return 'Supabase menolak izin panel. Pastikan memakai service_role/secret key dari project yang sama, lalu jalankan supabase-admin.sql untuk memberi izin akses tabel.';
    }
    return 'Data belum dapat dimuat dari Supabase. Periksa koneksi dan konfigurasi, lalu muat ulang halaman.';
}

function valid_date(mixed $v): string
{
    $v = (string) $v;
    return (preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $v, $m) && checkdate((int) $m[2], (int) $m[3], (int) $m[1])) ? $v : '';
}

/**
 * Ubah parameter GET (q, status, domain, from, to, sort) menjadi query PostgREST.
 * @return array{params:array,clean:array,order:string}
 */
function reg_filters(array $in): array
{
    $q = trim((string) ($in['q'] ?? ''));
    $q = trim((string) preg_replace('/[,()*%"\\\\]+/u', ' ', $q)); // karakter khusus PostgREST
    $q = function_exists('mb_substr') ? mb_substr($q, 0, 80, 'UTF-8') : substr($q, 0, 80);

    $domain = in_array($in['domain'] ?? '', ['Ya', 'Tidak'], true) ? $in['domain'] : '';
    $status = in_array($in['status'] ?? '', REG_STATUSES, true) ? $in['status'] : '';
    $from = valid_date($in['from'] ?? '');
    $to = valid_date($in['to'] ?? '');
    $sort = array_key_exists($in['sort'] ?? '', REG_SORTS) ? $in['sort'] : 'newest';

    $params = [];
    if ($q !== '') {
        $term = '*' . $q . '*';
        $cols = ['owner_name', 'business_name', 'business_type', 'phone', 'email', 'domain_name'];
        $params['or'] = '(' . implode(',', array_map(function ($c) use ($term) {
            return $c . '.ilike.' . $term;
        }, $cols)) . ')';
    }
    if ($domain !== '') {
        $params['has_domain'] = 'eq.' . $domain;
    }
    if ($status !== '') {
        $params['status'] = 'eq.' . $status;
    }
    $conds = [];
    if ($from !== '') {
        $conds[] = 'created_at.gte.' . $from . 'T00:00:00+07:00'; // WIB
    }
    if ($to !== '') {
        $conds[] = 'created_at.lte.' . $to . 'T23:59:59+07:00';
    }
    if ($conds) {
        $params['and'] = '(' . implode(',', $conds) . ')';
    }

    return [
        'params' => $params,
        'clean'  => ['q' => $q, 'status' => $status, 'domain' => $domain, 'from' => $from, 'to' => $to, 'sort' => $sort],
        'order'  => REG_SORTS[$sort],
    ];
}

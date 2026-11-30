<?php
declare(strict_types=1);
require __DIR__ . '/bootstrap.php';
require_login();

$f = reg_filters($_GET);
$base = $f['params'] + ['select' => '*', 'order' => $f['order']];
$batch = 1000;
$max = 20000;

try {
    $rows = supabase_admin('GET', $base + ['limit' => $batch, 'offset' => 0])['data'];
} catch (Throwable $e) {
    flash('error', admin_error_hint($e));
    redirect('registrations.php');
}

// Cegah formula berbahaya saat CSV dibuka di Excel/Sheets.
function csv_safe($v): string
{
    $v = (string) $v;
    return preg_match('/^[=+\-@\t\r]/', $v) ? "'" . $v : $v;
}

header('Content-Type: text/csv; charset=utf-8');
header('Content-Disposition: attachment; filename="pendaftar-umkm-' . date('Ymd-His') . '.csv"');

$out = fopen('php://output', 'w');
fwrite($out, "\xEF\xBB\xBF"); // BOM agar Excel membaca UTF-8
fputcsv($out, ['ID', 'Tanggal (WIB)', 'Nama Pemilik', 'Nama Usaha', 'Jenis Usaha', 'Telepon', 'Email', 'Punya Domain', 'Nama Domain', 'Status', 'Catatan'], ',', '"', '');

$offset = 0;
while ($rows) {
    foreach ($rows as $r) {
        fputcsv($out, [
            $r['id'],
            to_wib($r['created_at'])->format('Y-m-d H:i'),
            csv_safe($r['owner_name'] ?? ''),
            csv_safe($r['business_name'] ?? ''),
            csv_safe($r['business_type'] ?? ''),
            "\t" . ($r['phone'] ?? ''), // tab agar angka 0 di depan & tanda + tidak hilang di Excel
            csv_safe($r['email'] ?? ''),
            $r['has_domain'] ?? '',
            csv_safe($r['domain_name'] ?? ''),
            $r['status'] ?? 'Baru',
            csv_safe($r['notes'] ?? ''),
        ], ',', '"', '');
    }
    $offset += $batch;
    if (count($rows) < $batch || $offset >= $max) {
        break;
    }
    try {
        $rows = supabase_admin('GET', $base + ['limit' => $batch, 'offset' => $offset])['data'];
    } catch (Throwable $e) {
        error_log('Ekspor CSV terhenti: ' . $e->getMessage());
        break;
    }
}
fclose($out);

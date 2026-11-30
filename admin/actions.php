<?php
declare(strict_types=1);
require __DIR__ . '/bootstrap.php';
require_login();

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    redirect('registrations.php');
}
csrf_check();

$id = (int) ($_POST['id'] ?? 0);
$action = (string) ($_POST['action'] ?? '');
if ($id < 1) {
    flash('error', 'Data tidak ditemukan.');
    redirect('registrations.php');
}

try {
    if ($action === 'update') {
        $status = (string) ($_POST['status'] ?? '');
        $notes = trim((string) ($_POST['notes'] ?? ''));
        if (!in_array($status, REG_STATUSES, true)) {
            throw new InvalidArgumentException('Status tidak valid.');
        }
        $len = function_exists('mb_strlen') ? mb_strlen($notes, 'UTF-8') : strlen($notes);
        if ($len > 1000) {
            throw new InvalidArgumentException('Catatan maksimal 1000 karakter.');
        }
        supabase_admin('PATCH', ['id' => 'eq.' . $id], ['status' => $status, 'notes' => $notes !== '' ? $notes : null], ['return=minimal']);
        flash('success', 'Perubahan tersimpan.');
        redirect('registration.php?id=' . $id);
    }

    if ($action === 'delete') {
        supabase_admin('DELETE', ['id' => 'eq.' . $id], null, ['return=minimal']);
        flash('success', 'Pendaftar dihapus.');
        redirect('registrations.php');
    }

    throw new InvalidArgumentException('Aksi tidak dikenal.');
} catch (InvalidArgumentException $e) {
    flash('error', $e->getMessage());
} catch (Throwable $e) {
    flash('error', admin_error_hint($e));
}
redirect('registration.php?id=' . $id);

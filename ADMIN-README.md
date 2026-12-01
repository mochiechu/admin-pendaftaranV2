# Panel Admin Pendaftaran UMKM

Dashboard admin untuk melihat dan menindaklanjuti data dari formulir pendaftaran.
Tampilan mengikuti formulir (hitam-putih SEH, Oswald + Inter) dan memakai stack yang sama: PHP + Supabase REST.

Alamat panel: `/admin/` (di Vercel: `https://admin-pendaftaran.vercel.app/admin/`; alamat `/` otomatis diarahkan ke sini).
Formulir publik berada di proyek terpisah.

## Fitur
- **Login aman**: password di-hash, token CSRF, sesi `HttpOnly`/`SameSite`, kunci 15 menit setelah 5 kali salah, keluar otomatis setelah 2 jam tidak aktif.
- **Dashboard**: total, hari ini, 7 hari terakhir, jumlah "perlu dihubungi", grafik 14 hari, status tindak lanjut, jenis usaha teratas, kepemilikan domain, 6 pendaftar terbaru.
- **Daftar pendaftar**: cari (nama, usaha, telepon, email, domain), filter status / domain / rentang tanggal, urutkan, 15 data per halaman.
- **Detail pendaftar**: tombol WhatsApp / telepon / email, ubah status (Baru, Dihubungi, Diproses, Selesai, Batal), catatan internal, hapus.
- **Ekspor CSV** sesuai filter aktif (UTF-8, siap dibuka di Excel; aman dari formula injection).
- Responsif: di ponsel menu menjadi laci geser dan tabel menjadi kartu.

## Pemasangan

### 1. Tambah kolom di Supabase
Buka **SQL Editor** lalu jalankan `admin-pendaftaran/supabase-admin.sql` (setelah `supabase.sql`).
Ini menambah kolom `status` dan `notes`, serta mengetatkan kebijakan insert formulir publik agar pengunjung tidak bisa mengisi status/catatan sendiri.

### 2. Ambil kunci server
Supabase > Project Settings > API: salin **service_role** key (atau **secret** key format baru `sb_secret_...`).

> Kunci ini melewati RLS dan hanya dipakai di sisi server PHP. Jangan dimasukkan ke JavaScript, jangan di-commit ke Git, jangan dibagikan.
> Formulir publik tetap memakai anon/publishable key seperti sebelumnya.

### 3. Buat hash password admin
```bash
php admin-pendaftaran/tools/hash-password.php "password-yang-kuat"
```
Salin hasilnya (diawali `$2y$`). Gunakan password minimal 10 karakter.

### 4. Atur environment variables
| Variabel | Isi |
|---|---|
| `SUPABASE_URL` | URL project yang sama dengan formulir |
| `SUPABASE_SERVICE_ROLE_KEY` | kunci dari langkah 2 |
| `ADMIN_USERNAME` | nama pengguna admin (default `admin`) |
| `ADMIN_PASSWORD_HASH` | hash dari langkah 3 |
| `SESSION_SECRET` | opsional, string acak >= 32 karakter (enkripsi cookie sesi di Vercel) |
| `FORM_URL` | opsional, alamat formulir publik untuk tautan "Lihat formulir" |

- **Vercel**: Project Settings > Environment Variables, lalu redeploy. Tempel hash apa adanya.
- **WAMP/Apache**: atur lewat `SetEnv` atau variabel lingkungan Windows. Jika memakai `.env`, beri tanda petik tunggal pada hash karena berisi karakter `$`.
- **Alternatif lokal**: tambahkan `service_key`, `admin_user`, dan `admin_hash` pada `config/secrets.php` di root proyek (file ini sudah di-`.gitignore`). Konfigurasi admin membaca `url` dari file yang sama dengan formulir, tetapi memerlukan `service_key` terpisah untuk membaca data secara aman. Jangan mengganti `key` formulir dengan service key.

### 5. Buka alamat panel di atas dan masuk.

## Lokasi berkas panel
```
admin-pendaftaran/admin/
  index.php          dashboard
  registrations.php  daftar, cari, filter
  registration.php   detail + tindak lanjut
  actions.php        ubah status / hapus (POST + CSRF)
  export.php         ekspor CSV
  login.php  logout.php  bootstrap.php  layout.php
  assets/admin.css  assets/admin.js
admin-pendaftaran/config/admin.php  koneksi Supabase untuk admin (server-only)
admin-pendaftaran/tools/hash-password.php
admin-pendaftaran/supabase-admin.sql
```

## Catatan keamanan
- Semua aksi tulis memakai POST + token CSRF; semua keluaran di-escape; CSP melarang skrip inline.
- Hapus `api/check-ssl.php`, `api/test-connection.php`, dan `api/test-supabase.php` dari server produksi. Berkas ini hanya untuk pengujian dan bisa dibuka publik jika ikut ter-deploy.
- Jangan membagikan `config/secrets.php` atau zip proyek yang berisi berkas itu.
- Di Vercel dengan lebih dari satu instance container, sesi disimpan di berkas lokal sehingga bisa sesekali meminta login ulang. Untuk trafik admin yang kecil ini jarang terjadi.

## Deploy di Vercel
- `vercel.json` + `api/index.php` menjalankan PHP lewat runtime `vercel-php` dan melayani semua URL (PHP + file statis). Folder `config/`, `tools/`, serta `bootstrap.php`, `layout.php`, dan `vercel-session.php` tidak bisa dibuka lewat URL.
- Di Vercel sesi disimpan terenkripsi di cookie (`admin/vercel-session.php`), bukan di berkas, sehingga login tetap awet antar-instance. Di WAMP/Apache lokal sesi PHP biasa tetap dipakai.
- Setelah mengubah Environment Variables, lakukan Redeploy.

# Panel Admin Pendaftaran UMKM

Dashboard admin untuk melihat dan menindaklanjuti data dari formulir pendaftaran.
Tampilan mengikuti formulir (hitam-putih SEH, Oswald + Inter) dan memakai stack yang sama: PHP + Supabase REST.

Alamat panel: `/admin/` (di Vercel: `https://admin-pendaftaran.vercel.app/admin/`; alamat `/` otomatis diarahkan ke sini).
Formulir publik berada di proyek terpisah. Panel dan formulir harus menggunakan **Supabase project yang sama**: data formulir masuk ke tabel `umkm_registrations`, lalu dibaca panel admin melalui kunci server.

## Fitur
- **Login aman**: password di-hash, token CSRF, sesi `HttpOnly`/`SameSite`, kunci 15 menit setelah 5 kali salah, keluar otomatis setelah 2 jam tidak aktif.
- **Akun admin**: tambah dan hapus akun login tambahan dari menu "Akun Admin"; password disimpan sebagai hash. Akun server yang diatur melalui environment tetap menjadi akses pemulihan.
- **Dashboard**: total, hari ini, 7 hari terakhir, jumlah "perlu dihubungi", grafik 14 hari, status tindak lanjut, jenis usaha teratas, kepemilikan domain, 6 pendaftar terbaru.
- **Daftar pendaftar**: cari (nama, usaha, telepon, email, domain), filter status / domain / rentang tanggal, urutkan, 15 data per halaman.
- **Detail pendaftar**: tombol WhatsApp / telepon / email, ubah status (Baru, Dihubungi, Diproses, Selesai, Batal), catatan internal, hapus.
- **Ekspor CSV** sesuai filter aktif (UTF-8, siap dibuka di Excel; aman dari formula injection).
- Responsif: di ponsel menu menjadi laci geser dan tabel menjadi kartu.

## Pemasangan

### 1. Tambah kolom di Supabase
Buka **SQL Editor** lalu jalankan `admin-pendaftaran/supabase-admin.sql` (setelah `supabase.sql`).
Ini menambah kolom `status` dan `notes`, memberi izin baca/ubah/hapus hanya kepada role server `service_role`, serta mengetatkan kebijakan insert formulir publik agar pengunjung tidak bisa mengisi status/catatan sendiri.
Skrip yang sama juga menyiapkan tabel `admin_users` untuk akun login tambahan; jalankan ulang skrip setelah mengambil versi terbaru.

### 2. Ambil kunci server
Supabase > Project Settings > API: salin **service_role** key (atau **secret** key format baru `sb_secret_...`).

> Kunci ini melewati RLS dan hanya dipakai di sisi server PHP. Jangan dimasukkan ke JavaScript, jangan di-commit ke Git, jangan dibagikan.
> Formulir publik tetap memakai anon/publishable key seperti sebelumnya.

### 3. Buat hash password admin

Password yang dimasukkan saat login adalah password asli yang Anda pilih; nilai `ADMIN_PASSWORD_HASH` harus berisi **hash**, bukan password asli. Buat hash dari terminal (jalankan dari folder proyek admin):
```bash
php tools/hash-password.php "password-yang-kuat"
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
| `FORM_URL` | alamat web/formulir utama agar panel menampilkan tautan "Lihat formulir" |

- **Vercel**: Project Settings > Environment Variables, lalu redeploy. Isi `SUPABASE_URL` dengan URL project yang sama persis seperti web utama, tempel hash apa adanya, dan isi `FORM_URL` dengan alamat web utama.
- **WAMP/Apache**: atur environment variables server lalu restart Apache. Pastikan PHP yang menjalankan Apache menerima variabel tersebut.
- **Alternatif lokal**: di `config/secrets.php` pada root proyek (file ini di-`.gitignore`), pertahankan isi yang sudah ada lalu tambahkan kunci berikut:
  ```php
  'service_key' => 'SERVICE_ROLE_ATAU_SECRET_KEY',
  'admin_user' => 'admin',
  'admin_hash' => '$2y$10$GANTI_DENGAN_HASH_DARI_LANGKAH_3',
  ```
  Panel membaca `url` dari konfigurasi web utama dan memakai `service_key` terpisah untuk membaca data secara aman. Jangan mengganti `key` formulir dengan service key. Jika panel menampilkan pesan hash tidak valid, `admin_hash` berisi password biasa/teks yang keliru—buat hash baru dan salin seluruh hasilnya.

Jika percobaan sebelumnya sudah mencapai batas, login dapat terkunci sementara selama 15 menit. Setelah konfigurasi diperbaiki, tunggu periode tersebut sebelum mencoba lagi.

### 5. Buka alamat panel di atas dan masuk.

Setelah login, menu **Akun Admin** dapat digunakan untuk membuat login tambahan dan menghapusnya. Username harus 3–32 karakter (huruf, angka, `.`, `_`, `-`) dan password minimal 10 karakter. Jangan hapus akun yang sedang digunakan; akun terakhir juga tidak dapat dihapus jika akun pemulihan server belum dikonfigurasi.

## Lokasi berkas panel
```
admin-pendaftaran/admin/
  index.php          dashboard
  registrations.php  daftar, cari, filter
  registration.php   detail + tindak lanjut
  actions.php        ubah status / hapus (POST + CSRF)
  users.php          daftar / tambah akun admin
  users-actions.php  tambah / hapus akun admin (POST + CSRF)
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

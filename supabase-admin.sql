-- Jalankan SETELAH supabase.sql, di Supabase > SQL Editor.
-- Menambah kolom tindak lanjut untuk panel admin.

alter table public.umkm_registrations
  add column if not exists status text not null default 'Baru',
  add column if not exists notes text;

do $$
begin
  if not exists (
    select 1 from pg_constraint where conname = 'umkm_registrations_status_check'
  ) then
    alter table public.umkm_registrations
      add constraint umkm_registrations_status_check
      check (status in ('Baru', 'Dihubungi', 'Diproses', 'Selesai', 'Batal'));
  end if;
end $$;

create index if not exists umkm_registrations_created_at_idx
  on public.umkm_registrations (created_at desc);

-- Pengunjung (anon) hanya boleh membuat pendaftaran baru, tidak boleh
-- menentukan status atau catatan sendiri.
drop policy if exists "public can submit registration" on public.umkm_registrations;
create policy "public can submit registration"
on public.umkm_registrations
for insert
to anon
with check (status = 'Baru' and notes is null);

-- Panel admin membaca/mengubah data lewat SUPABASE_SERVICE_ROLE_KEY di server
-- (melewati RLS). Tabel tetap tidak bisa dibaca oleh anon.
grant select, update, delete on table public.umkm_registrations to service_role;

-- Akun login tambahan untuk panel admin. Password disimpan sebagai hash
-- oleh aplikasi PHP dan tabel hanya diakses server menggunakan service_role.
create table if not exists public.admin_users (
  username text primary key check (username ~ '^[A-Za-z0-9._-]{3,32}$'),
  password_hash text not null,
  created_at timestamptz not null default now()
);

create unique index if not exists admin_users_username_lower_idx
  on public.admin_users (lower(username));

alter table public.admin_users enable row level security;
revoke all on table public.admin_users from anon, authenticated;
grant select, insert, delete on table public.admin_users to service_role;

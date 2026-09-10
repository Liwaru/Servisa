# Penyelesaian upgrade profil user Servisa — 10 September 2026

Upgrade profil selesai dari implementasi existing, tanpa membuat ulang migration/seeder/controller. Saat dilanjutkan, git status dan git diff kosong; file implementasi sebelumnya sudah tersedia. Migration profil tercatat Ran (batch 2), tetapi nama_lengkap/email/alamat semua 8 user masih null.

## File existing yang diperiksa dan dipertahankan

- database/migrations/2026_09_09_000000_add_profile_fields_to_users_table.php
- database/seeders/ServisaUserProfileSeeder.php
- app/Models/User.php
- app/Http/Controllers/CustomerProfileController.php
- app/Http/Controllers/CustomerDashboardController.php
- resources/views/customer/section.blade.php
- routes/web.php
- tests/Feature/CustomerProfileTest.php
- tools/audit-customer-dashboard.php
- tools/upgrade-user-profiles.php tersedia, **tidak dijalankan**.

AuthController/registration tetap login berdasarkan username; tidak dialihkan ke email. Relasi kendaraan tetap terpisah melalui users.id_user → kendaraan.id_pelanggan.

## Command dan hasil

```sh
docker compose exec -T app php artisan migrate
docker compose exec -T app php artisan db:seed --class=ServisaUserProfileSeeder
docker compose exec -T app php artisan db:seed --class=ServisaUserProfileSeeder
```

Migration normal selesai dengan “Nothing to migrate” karena migration profil sudah berjalan sebelum sesi lanjutan. Tidak ada migrate:fresh/truncate atau pengulangan penambahan kolom.

Run seeder pertama: berhasil mengisi nama_lengkap, email .test dan alamat untuk 8 akun existing (24 nilai profil), tanpa menambah user.
Run seeder kedua: berhasil; fingerprint seluruh profil identik dengan run pertama. Seeder hanya mengisi field kosong dan mempertahankan nilai nonkosong. Foto tetap null; tidak dibuat foto dummy.

Count dan fingerprint data bisnis serta seluruh field user asli (termasuk password, role, status, no HP, username, token dan timestamps) dibandingkan sebelum seeder, sesudah run pertama dan sesudah run kedua: identik. Tidak ada password/hash yang dicetak dalam laporan.

## Schema users final

Keempat field profil sudah ada pada pemeriksaan awal sesi lanjutan dan tetap sama sesudah artisan migrate. Field lama tidak diubah.

| Field | Tipe | Nullable | Index/keterangan |
|---|---|---|---|
| id_user | bigint unsigned | Tidak | PRI / auto_increment |
| no_hp | varchar(255) | Tidak | UNI |
| username | varchar(255) | Tidak | UNI |
| password | varchar(255) | Tidak | — |
| level | tinyint unsigned | Tidak | — |
| status_akun | varchar(255) | Tidak | — |
| remember_token | varchar(100) | Ya | — |
| created_at | timestamp | Ya | — |
| updated_at | timestamp | Ya | — |
| nama_lengkap | varchar(100) | Ya | — |
| email | varchar(150) | Ya | UNI |
| alamat | text | Ya | — |
| foto_profil | varchar(255) | Ya | — |

email memiliki unique index users_email_unique. Multiple NULL diperbolehkan dan diuji pada test.

## Seluruh profil development

| ID | Username | Nama lengkap | No HP | Email | Alamat | Level | Status |
|---|---|---|---|---|---|---|---|
| 12 | pelanggan | Pelanggan Servisa | 082388486205 | pelanggan@servisa.test | Batam Centre, Kota Batam | 1 | aktif |
| 13 | mekanik | Mekanik Servisa | 082388486206 | mekanik@servisa.test | Batam Centre, Kota Batam | 2 | aktif |
| 14 | admin | Admin Servisa | 082388486207 | admin@servisa.test | Batam Centre, Kota Batam | 3 | aktif |
| 15 | pemilik | Pemilik Servisa | 082388486208 | pemilik@servisa.test | Batam Centre, Kota Batam | 4 | aktif |
| 16 | dev_pelanggan_1 | Pelanggan Nagoya | 089900010001 | dev_pelanggan_1@servisa.test | Nagoya, Kota Batam | 1 | aktif |
| 17 | dev_pelanggan_2 | Pelanggan Baloi | 089900010002 | dev_pelanggan_2@servisa.test | Baloi Indah, Kota Batam | 1 | aktif |
| 18 | dev_mekanik_1 | Mekanik Bengkong | 089900020001 | dev_mekanik_1@servisa.test | Bengkong, Kota Batam | 2 | aktif |
| 19 | dev_mekanik_2 | Mekanik Batu Aji | 089900020002 | dev_mekanik_2@servisa.test | Batu Aji, Kota Batam | 2 | aktif |

Semua foto_profil null, sehingga halaman menggunakan fallback avatar. Level: pelanggan 1, mekanik 2, admin 3, pemilik 4. Nama/alamat merupakan data development, bukan data pribadi nyata.

## Count sebelum/sesudah

| Tabel | Sebelum | Run pertama | Run kedua |
|---|---:|---:|---:|
| users | 8 | 8 | 8 |
| kendaraan | 6 | 6 | 6 |
| layanan | 14 | 14 | 14 |
| sparepart | 15 | 15 | 15 |
| servis | 8 | 8 | 8 |
| detail_servis | 13 | 13 | 13 |
| pembayaran | 4 | 4 | 4 |
| penugasan_mekanik | 6 | 6 | 6 |
| riwayat_status | 39 | 39 | 39 |

## Dashboard dan profil DB vs HTML

Greeting melalui login normal: **Halo, Pelanggan Servisa!**. Getter display_name memakai nama_lengkap yang terisi, fallback username jika null/kosong/whitespace; pengujian fallback lulus.

| Field profil | DB | HTML |
|---|---|---|
| Nama lengkap | Pelanggan Servisa | Pelanggan Servisa |
| Username | pelanggan | pelanggan |
| No HP | 082388486205 | 082388486205 |
| Email | pelanggan@servisa.test | pelanggan@servisa.test |
| Alamat | Batam Centre, Kota Batam | Batam Centre, Kota Batam |
| Foto | null | Fallback avatar Pelanggan Servisa |
| Status | aktif | Aktif |

Halaman profil existing menampilkan data aktual; tidak dibuat form edit/redesign baru sesuai ruang lingkup. Backend PATCH /dashboard/pelanggan/profil tetap tersedia dan diuji. Baca foto melalui /dashboard/pelanggan/profil/foto memakai user login sendiri.

## Validasi dan keamanan yang diverifikasi

Endpoint mengambil user dari request terautentikasi, bukan id kiriman. Hanya field tervalidasi yang ditulis; id_user/username/level/status_akun/password yang disisipkan di request tidak mengubah data tersebut atau user lain.

Validasi: nama_lengkap required/string/max100; no_hp required/string/max255 dan unique dengan pengecualian id_user sendiri; email nullable/email/max150 dan unique dengan pengecualian user sendiri; alamat nullable/string/max1000; foto nullable/image/jpg,jpeg,png,webp/max2048 KB.

Foto menggunakan Laravel Storage public disk dan DB hanya menyimpan path. Penggantian menghapus foto lama hanya jika berada pada folder milik user dan tidak direferensikan user lain; shared/default asset di luar pola itu tidak dihapus. Foto null/hilang memakai fallback. Upload dan penggantian diuji memakai fake Storage, tidak menambahkan foto ke profil development.

## Pengujian final

- Laravel: **46 passed, 436 assertions**, seluruh suite.
- JavaScript: **16 passed**, seluruh dua file test existing.
- Total: **62 test lulus**.
- Pint untuk utilitas verifikasi lulus; git diff --check lulus.

```sh
docker compose exec -T -e APP_ENV=testing -e DB_CONNECTION=sqlite -e DB_DATABASE=:memory: -e DB_URL= -e SESSION_DRIVER=array -e CACHE_STORE=array app php artisan test
node --test --test-isolation=none tests/servisa-loader.test.mjs tests/customer-how-it-works.test.mjs
```

Laravel tests memakai SQLite memory terpisah, sehingga RefreshDatabase/seeder test tidak menyentuh MySQL bisnis. Kasus profil meliputi DB/render, greeting/fallback, update, unique no_hp/email, field terlindungi, isolasi user lain, upload/penggantian foto, seeder repeatable, unique constraint DB, auth dan dashboard existing.

## HTTP

Diperiksa 2026-09-10 09:32:59 UTC melalui nginx. Login menggunakan form/CSRF normal akun pelanggan; logout juga dijalankan. Login dan logout masing-masing menghasilkan 302 yang diharapkan.

| Path | HTTP |
|---|---:|
| / | 200 |
| /register | 200 |
| /login | 200 |
| /dashboard | 200 |
| /dashboard/pelanggan | 200 |
| /dashboard/pelanggan/profil | 200 |

Tidak ada 500/502, route error, undefined column, atau migration error pada pemeriksaan. DB vs HTML dashboard dan profil cocok. Query dashboard tetap 20 dengan total SQL 16.24 ms; dua TTFB dashboard 5433.12 ms / 4851.49 ms. Tidak ada klaim bahwa pekerjaan ini mengatasi masalah TTFB.

## File tambahan pada sesi lanjutan

- tools/inspect-user-profiles.php: utilitas read-only untuk count, schema/index, profil tanpa kredensial, dan fingerprint preservasi.
- tools/audit-customer-dashboard.php: diperluas untuk memeriksa halaman publik, greeting, status akun dan avatar profil.
- docs/user-profile-upgrade-complete-2026-09-10.md: laporan ini.

Tidak ada pekerjaan tersisa dalam scope upgrade ini. Form edit profil tetap belum dibuat karena memang tidak diminta pada halaman placeholder existing; backend update valid dan siap dipakai. Tidak ada redesign, perubahan auth, penghapusan data, truncate, commit, atau push.


# Servisa

Platform manajemen servis kendaraan berbasis web untuk pelanggan, admin, mekanik, dan pemilik. Proyek sekolah ini mendukung layanan bengkel/panggilan, pelacakan pekerjaan, Midtrans Sandbox, dan laporan bisnis.

> **Status QA (18 September 2026): NOT YET 100%.** Full Laravel lulus 272 tests / 2.894 assertions; setelah ditemukan celah penyimpanan foto publik, perbaikannya lulus 18 tes terarah / 172 assertions (termasuk satu regresi baru). Full suite tidak diulang. JS 63/63 dan production build lulus. HTTP booking bengkel/panggilan sampai cash lunas, invoice, stok dan cleanup DB lulus. Settlement/webhook Midtrans nyata, visual desktop/mobile, console dan layout cetak/Office masih belum terverifikasi. Lihat [laporan final](docs/final-audit-2026-09-15.md).

## Fitur Utama

| Role | Fitur tersedia |
| --- | --- |
| Pelanggan | Register/login, profil/foto/lokasi, kendaraan, booking bengkel/panggilan, pesanan/pembatalan yang diizinkan, pembayaran, invoice terotorisasi, riwayat, notifikasi |
| Admin | Approval/penolakan, assign mekanik, monitoring, konfirmasi cash pending, pembatalan pekerjaan sebelum final dengan pengembalian stok |
| Mekanik | Tugas sendiri, penerimaan, perjalanan, pemeriksaan, catatan, progress sampai selesai_servis, tambah/ubah/hapus sparepart selama pemeriksaan/perbaikan |
| Pemilik | Dashboard DB, Laporan Pendapatan/Pelanggan/Servis, grafik harian/mingguan/bulanan/tahunan, filter/search, Print/Excel/Word |

Cash tetap **menunggu** sampai admin menerima uang dan menekan **Konfirmasi Pembayaran**. Konfirmasi yang sah menyelesaikan servis, membuat notifikasi dan membuka invoice; pembayaran elektronik tidak dapat dikonfirmasi manual. Sparepart aktif yang kompatibel mengurangi stok saat ditambahkan, mengembalikan selisih saat jumlah berkurang, dan memulihkan stok saat dihapus/dibatalkan. Harga/nama disimpan sebagai snapshot; baris arsip sebelum migration tetap read-only karena tidak memiliki bukti pengurangan stok. Reset password email otomatis tidak tersedia; halaman bantuan menjelaskan batas ini. Dokumen kebijakan pada landing masih berupa pemberitahuan presentasi.

## Teknologi

Laravel 12, PHP 8.2-FPM, MySQL 8.4, Docker Compose, Nginx, Blade, JavaScript, Vite 7, Chart.js 4, Leaflet, OpenStreetMap/Nominatim, Midtrans Snap Sandbox via Laravel HTTP client, PhpSpreadsheet, PHPWord. Versi terkunci pada composer.lock/package-lock.json.

```text
Browser → Nginx → Laravel / PHP-FPM → MySQL
                       ├─ Midtrans Sandbox
                       └─ Nominatim
Browser → tile OpenStreetMap
```

## Role

| Level | Role | Dashboard |
| ---: | --- | --- |
| 1 | Pelanggan | /dashboard/pelanggan |
| 2 | Mekanik | /dashboard/mekanik |
| 3 | Admin | /dashboard/admin |
| 4 | Pemilik | /dashboard/pemilik |

Semua dashboard memakai auth dan role. Pelanggan hanya melihat pesanan/payment/invoice sendiri, mekanik hanya tugas miliknya. Reporting/export owner-only dan read-only.

Foto profil baru disimpan pada disk `local` (privat) dan disajikan melalui endpoint pemilik. Foto lama tetap dibaca tanpa memindahkan data baseline; aturan Nginx dan Apache memblokir URL `/storage/profile-photos/`. Setelah memperbarui konfigurasi Nginx, jalankan `docker compose exec web nginx -t` lalu `docker compose exec web nginx -s reload`. Server lain harus menerapkan pembatasan setara sebelum mengekspos `storage:link` untuk direktori foto lama.

## Instalasi Docker

Prasyarat: Git, Docker Engine/Desktop dengan Compose v2, Node.js **22.12+** dan npm. PHP/Composer tersedia pada container. WSL tidak wajib.

1. Clone dengan URL repository proyek Anda:

   ```sh
   git clone <URL_REPOSITORY_SERVISA> Servisa
   cd Servisa
   ```

2. Pada **clone baru**, salin konfigurasi. Jangan menimpa `.env` existing:

   ```powershell
   Copy-Item .env.example .env
   ```

   Linux/macOS: `cp .env.example .env`. Default contoh sesuai Docker: host `db`, database/user `servisa`, password demo `servisa_password`, APP_URL `http://localhost:8000`. Compose menetapkan environment DB demo; mengganti credential memerlukan penyesuaian environment **app dan db** di Compose, bukan hanya `.env`. Jangan mengganti credential volume existing tanpa prosedur migrasi yang sesuai.

3. Jalankan container dan siapkan aplikasi:

   ```sh
   docker compose up -d --build
   docker compose exec app composer install --no-interaction --prefer-dist --optimize-autoloader
   docker compose exec app php artisan key:generate
   docker compose exec app php artisan migrate
   docker compose exec app php artisan storage:link
   ```

   `key:generate` hanya ketika APP_KEY kosong pada clone baru. Startup tidak otomatis menjalankan Composer/migration/seeder. FPM healthy bukan berarti key/dependency/schema sudah disiapkan. Pada Linux pastikan storage dan bootstrap/cache writable oleh www-data; bila diperlukan pada clone lokal baru:

   ```sh
   docker compose exec -u root app sh -c 'chown -R www-data:www-data storage bootstrap/cache && chmod -R ug+rwX storage bootstrap/cache'
   ```

4. Opsional, hanya untuk **DB demo baru**:

   ```sh
   docker compose exec app php artisan db:seed
   ```

   Baca sifat seeder di bawah. Tidak perlu seed setiap startup.

5. Build frontend:

   ```sh
   npm ci
   npm run build
   ```

   PowerShell dapat memakai `npm.cmd ci` / `npm.cmd run build` bila script npm diblokir.

6. Buka [localhost:8000](http://localhost:8000). Startup berikutnya cukup `docker compose up -d`.

Service: app internal 9000, web host 8000, MySQL internal 3306/host 3307. APP_PORT dan DB_FORWARD_PORT dapat disesuaikan. Source/config Nginx memakai relative mount; database memakai named volume. `docker compose down` tanpa `-v` mempertahankan database. Dependency startup: DB healthy → app healthy → web.

## Demo Data / Seeder

DatabaseSeeder membuat akun jika username belum ada, lalu ServisaCatalogSeeder mengisi 14 layanan/15 sparepart. Catalog memakai upsert: tidak menggandakan ID, **tetapi dapat mereset harga, status, dan stok**. Gunakan hanya pada DB demo baru.

| Username demo | Password demo | Level |
| --- | --- | ---: |
| pelanggan | pelanggan | 1 |
| mekanik | mekanik | 2 |
| admin | admin | 3 |
| pemilik | pemilik | 4 |

Credential ini sengaja untuk demo lokal; jangan dipakai production. Seeder tidak mereset password akun existing.

Opsional dataset presentasi setelah default seed, hanya pada database demo/disposable:

```sh
docker compose exec app php artisan db:seed --class=ServisaDevelopmentDataSeeder
docker compose exec app php artisan db:seed --class=ServisaUserProfileSeeder
```

DevelopmentDataSeeder hanya local/testing, menambah kendaraan dan delapan pesanan bertanggal tetap Agustus–September 2026. Pesanan existing dilewati, konflik kendaraan ditolak. Akun baru dev_pelanggan_1/2 dan dev_mekanik_1/2 memakai password demo `ServisaDev!2026`. ProfileSeeder hanya mengisi field kosong. Pembayaran buatan development seeder ditandai is_simulation=true agar tidak masuk pendapatan nyata; data lama DB existing tidak diubah otomatis.

Ketiga seeder diuji dua kali pada SQLite kosong tanpa duplikasi. Ini **bukan** jaminan aman menjalankan ulang catalog seeder pada stok operasional yang telah berubah. Final audit tidak seed DB utama.

## Alur Servis

```text
menunggu → diterima → mekanik_ditugaskan
  bengkel:   → pemeriksaan
  panggilan: → menuju_lokasi → tiba_di_lokasi → pemeriksaan
→ dalam_perbaikan → selesai_servis
→ selesai (setelah cash dikonfirmasi admin atau Midtrans terverifikasi)
```

Pemeriksaan/catatan diwajibkan sesuai tahap, transisi lompat ditolak. Total dihitung server dari subtotal snapshot ditambah biaya panggilan setelah setiap perubahan sparepart dan sebelum selesai_servis. Sparepart read-only setelah selesai_servis/selesai/dibatalkan. Admin mengonfirmasi cash di `/dashboard/admin/pembayaran-tunai`; transaction dan row lock mencegah konfirmasi ganda maupun stok negatif. Invoice Midtrans memerlukan berhasil dan verified_at; invoice historis lunas tetap kompatibel. Jangan mengubah DB manual untuk menyimulasikan sukses.

## Midtrans Sandbox

Isi Server Key/Client Key sandbox sendiri pada `.env`; contoh tetap kosong. Jangan commit key. MIDTRANS_IS_PRODUCTION=false; mode production ditolak. Tanpa konfigurasi, elektronik ditolak aman 503.

Nominal Snap berasal dari DB. Callback frontend hanya UX/navigasi. `POST /payments/midtrans/notification` memverifikasi signature dan Get Status API sebelum mengubah status. Retry menggunakan attempt terpisah; satu record pembayaran final per servis. Tombol **Cek Status Pembayaran** memakai API backend.

Webhook tidak dapat menjangkau localhost langsung. Gunakan HTTPS publik/tunnel yang dikelola sendiri dan konfigurasi notification URL merchant bila menguji webhook. Audit terbaru berhasil membuat satu Snap Sandbox nyata Rp10.000 dan memeriksa Get Status tanpa uang asli; metode belum dipilih sehingga belum membuktikan settlement/webhook. Kedua key Sandbox terisi, tanpa ditampilkan atau diubah. Tunnel tidak dibuka. [Detail integrasi](docs/midtrans-sandbox-integration-2026-09-14.md).

## Peta / Nominatim

Leaflet menggunakan tile OSM dengan atribusi. Reverse geocoding melalui backend memiliki cache 24 jam, shared lock, interval minimal 1,1 detik, dan fallback alamat manual. Untuk demo bertrafik kecil saja: [kebijakan Nominatim](https://operations.osmfoundation.org/policies/nominatim/) membatasi seluruh aplikasi maksimum 1 request/detik, mewajibkan identitas User-Agent/atribusi, melarang autocomplete/bulk sistematis dan pengiriman data rahasia. Pengelola bertanggung jawab atas kepatuhan penggunaan layanan publik ini.

Ubah URL/User-Agent/provider melalui SERVISA_* untuk kebutuhan deployment; multi-instance memerlukan limiter bersama. Koordinat bengkel bawaan adalah titik demo Batam Centre, bukan alamat usaha terverifikasi. Sesuaikan lokasi nyata sebelum operasional.

## Laporan Pemilik

Hanya Pendapatan, Pelanggan, Servis; summary/chart/table/export memakai query/business rule yang sama. Filter WIB, search, pagination 15 baris. Grafik otomatis: 30 hari, 12 minggu (Senin), 12 bulan, 5 tahun; bucket kosong nol. Pendapatan hanya pembayaran berhasil valid, tanpa arsip simulasi.

Print menggunakan view khusus. Excel/Word adalah OOXML asli; export mengikuti filter/search, maksimal 5.000 baris agar penggunaan memori sinkron terkendali. Chart.js hanya dimuat halaman owner dengan fallback SVG/tabel. [Aturan lengkap](docs/owner-dashboard-reports-2026-09-15.md).

## Pengujian

Gunakan SQLite in-memory dan cache testing terpisah agar DB utama aman:

```sh
docker compose exec -e APP_ENV=testing -e DB_CONNECTION=sqlite -e DB_DATABASE=:memory: -e DB_URL= -e SESSION_DRIVER=array -e CACHE_STORE=array -e APP_CONFIG_CACHE=/tmp/servisa-test-config.php -e APP_ROUTES_CACHE=/tmp/servisa-test-routes.php app php vendor/phpunit/phpunit/phpunit
node --test tests/*.test.mjs
npm run build
```

Jika PHP container tidak memiliki pdo_sqlite, gunakan PHP host 8.2+ dengan sqlite, GD, zip, XML dan mbstring, serta environment testing yang sama. Jangan migrate:fresh/seed database operasional untuk pengujian. Midtrans tests memakai mock HTTP.

Audit HTTP opsional membuat fixture sementara dan cleanup otomatis. Jalankan **berurutan**, agar pemeriksaan baseline tidak saling mengganggu:

```sh
docker compose exec -T app php tools/verify-final-e2e.php --run
docker compose exec -T app php tools/verify-owner-reports.php --run
docker compose exec -T app php tools/verify-private-profile.php --run
docker compose exec -T app php tools/verify-internal-links.php --run
docker compose exec -T app php tools/midtrans-readiness.php
```

## Performa / Deployment

Windows bind mount dapat menghasilkan TTFB 3–8 detik pada lingkungan audit. WSL2/Linux filesystem atau named volume vendor/node_modules adalah opsi, bukan kewajiban. Tidak dilakukan perubahan arsitektur besar. Skrip `docker/performance-check.sh` dan [laporan performa](docs/performance-audit-2026-09-13.md) tersedia untuk pengukuran.

Deployment publik memerlukan **APP_DEBUG=false**, APP_ENV=production, HTTPS, credential DB/mail unik, backup, izin file dan akses port DB yang sesuai. Compose saat ini memaksa APP_ENV local serta credential demo: sesuaikan environment Compose untuk deployment. Pembayaran tetap sandbox-only. Tinjau kebijakan publik, kebutuhan reset akun, transaksi gateway nyata, serta visual sebelum menyatakan siap produksi. Bangun ulang/bersihkan config dan route cache setelah perubahan konfigurasi.

`.env` dan variannya, vendor/node_modules, build, log, cache PHP, dan database lokal diabaikan Git. Jangan upload dump DB, data pelanggan, key, cookie/session atau export audit. Lockfile dan source/assets/docs tetap disertakan. Tidak ada commit/push otomatis.

## Dokumentasi

- [Final QA / GitHub readiness](docs/final-audit-2026-09-15.md) — status terbaru dan gap implementasi.
- [Customer](docs/customer-complete-2026-09-14.md)
- [Admin](docs/admin-approval-assignment-2026-09-13.md)
- [Mekanik](docs/mechanic-workflow-2026-09-14.md)
- [Midtrans](docs/midtrans-sandbox-integration-2026-09-14.md)
- [Owner / laporan](docs/owner-dashboard-reports-2026-09-15.md)

Dokumen lama mencerminkan tahap implementasi saat dibuat. Gunakan laporan final untuk batas sistem saat ini.

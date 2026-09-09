# Dashboard pelanggan — database real, 9 September 2026

Dashboard pelanggan sekarang mengambil data bisnis dari MySQL, scoped terhadap id_user pelanggan yang sedang login. Tidak ada reseed, perubahan data master/schema, route, auth flow, atau commit/push. Perubahan UI dibatasi pada konten dinamis, kode pesanan/nama mekanik, penghapusan demo label, dan empty states. Perubahan sebelumnya pada modal, favicon, scrollbar, loader, dan halaman lain dipertahankan.

## Sumber data dan relasi

CustomerDashboardData menerima User dari request yang terautentikasi. Controller tetap tipis dan greeting hanya memakai username.

- getStats: count kendaraan/servis aktif milik user; jadwal terdekat >= now() dengan status selain selesai/dibatalkan; SUM pembayaran berhasil sepanjang waktu. Subtitle total tidak menyebut bulan ini.
- getActiveOrder: mendahulukan servis yang sudah berjalan, lalu tanggal_servis/created_at/id terbaru. Eager loading kendaraan, detailServis.layanan, penugasanMekanik.mekanik, dan riwayatStatus.
- getVehicles: dua kendaraan terbaru dengan tie-break id, badge merk dan icon kendaraan generik.
- getPopularServices: enam layanan aktif menurut id_layanan; katalog adalah master bersama, bukan data privat pelanggan.
- getRecentHistory: dua servis selesai terbaru beserta kendaraan, detail layanan, dan pembayaran berhasil.
- getNotifications: tiga riwayat status terbaru milik servis pelanggan digabung tiga pembayaran berhasil terbaru, kemudian diurutkan dan dibatasi tiga event. Catatan dan relative time menggunakan data aktual/Carbon locale id.
- Rupiah, tanggal Indonesia, dan jam WIB memakai formatter terpusat. Config aplikasi UTC tetap dipertahankan; tanggal database dibaca sesuai timezone aplikasi dan dikonversi ke Asia/Jakarta. Contoh jadwal Avanza 09:00 UTC tampil 16:00 WIB. Tidak ada perubahan nilai tanggal di database.
- Timeline enam langkah memakai status saat ini dan riwayat yang benar-benar ada. Langkah terdahulu tanpa riwayat tidak dibuat seolah-olah sudah dilalui, termasuk perjalanan yang tidak ada pada servis bengkel.

Ditambahkan delapan model: Kendaraan, Servis, DetailServis, Pembayaran, PenugasanMekanik, RiwayatStatus, Layanan, Sparepart. Seluruhnya menetapkan tabel dan primary key custom. Relasi belongsTo/hasMany/hasOne menentukan FK dan owner/local key secara eksplisit. User memiliki kendaraan dan servis. RiwayatStatus menonaktifkan timestamps otomatis; field waktu dan tanggal transaksi memiliki date casts.

Dummy yang dihapus: stat tetap, jadwal/harga contoh, kendaraan/plat contoh, pesanan aktif tetap, timeline tetap, layanan populer hardcoded, riwayat/notifikasi contoh, isDemo, label mode pratinjau dan klaim katalog contoh. Empty states tersedia untuk servis aktif, kendaraan, jadwal, riwayat, notifikasi, dan katalog kosong. CTA tetap memakai route internal existing yang aman; halaman fitur lanjutan tetap placeholder existing.

## Database vs HTML akun pelanggan

Audit terakhir pada 9 September 2026 sekitar 16:11 UTC / 23:11 WIB. Data view dicocokkan dengan aggregate query terpisah dan HTML Laravel; HTTP normal melalui nginx juga diperiksa.

| Informasi | Database | Dashboard |
|---|---|---|
| Kendaraan | 2 | 2 |
| Servis aktif | 1 | 1 |
| Jadwal mendatang | null | Belum Ada / Belum ada jadwal |
| Pembayaran berhasil | 460000.00 | Rp 460.000 |
| Pesanan aktif | SV-20260909-001 / menuju_lokasi | SV-20260909-001 / Mekanik Dalam Perjalanan |
| Kendaraan pesanan | Toyota Avanza, BP 1234 HH | Toyota Avanza, BP 1234 HH |
| Layanan aktif | Pemeriksaan Kelistrikan Mobil | Pemeriksaan Kelistrikan Mobil |
| Lokasi | Jl. Engku Putri, Batam Centre | Jl. Engku Putri, Batam Centre |
| Riwayat terakhir | SV-20260909-002, selesai, 4 September, 460000 | Ganti Oli Mobil, Honda Brio BP 5678 AA, 4 Sep 2026, Rp 460.000, Selesai |

Tiga notifikasi terbaru berasal dari riwayat Avanza: Mekanik sedang dalam perjalanan; Mekanik Ditugaskan; Pesanan Diterima. Subtitle masing-masing catatan database; waktu relatif saat audit sekitar 5, 6, dan 6 jam lalu. Pembayaran QRIS Brio berhasil, tetapi event-nya lebih lama sehingga tidak masuk tiga notifikasi terbaru.

Audit memastikan snapshot seluruh tabel bisnis tidak berubah. Count tetap users 8, kendaraan 6, layanan 14, sparepart 15, servis 8, detail_servis 13, pembayaran 4, penugasan_mekanik 6, riwayat_status 39.

## Query dan performa

20 SELECT untuk controller/service dan render Blade akun pelanggan, tidak termasuk query user/session HTTP middleware. SQL total 24,77 ms; controller + render CLI sekitar 3009,89 ms. Jumlah query tetap saat fixture riwayat bertambah; eager loading diuji dengan preventLazyLoading dan batas 20 query.

Audit index existing menemukan index id_pelanggan pada servis/kendaraan dan FK/unique id_servis pada tabel anak. Tidak dibuat migration/index baru karena query SQL saat ini cepat.

Smoke test HTTP memakai GET login, CSRF token, POST login, GET dashboard, lalu POST logout, semuanya melalui nginx. Login/logout 302; /dashboard dan /dashboard/pelanggan 200. Kedua HTML cocok dengan nilai database. Tidak ada 500/502 pada request yang diperiksa.

TTFB dua sampel masih tinggi: /dashboard 12005,47 ms dan /dashboard/pelanggan 6614,94 ms. Ini bukan bukti dashboard sudah cepat. Pengukuran ini belum mengisolasi filesystem/bootstrap/FPM; audit sebelumnya mencatat masalah Windows bind mount. Tidak ada delay loader tambahan, perubahan arsitektur Docker, atau klaim perbaikan TTFB. Browser runtime tidak menyediakan browser sehingga screenshot, interaksi visual, dan pemeriksaan layout langsung belum terverifikasi.

## Test

Laravel: **35 passed / 303 assertions**, termasuk 14 kasus baru. JavaScript loader/modal: **16 passed**. Total 51 test lulus.

Kasus baru mencakup isolasi antar-pelanggan (termasuk pelanggan kosong), count nyata, jadwal terdekat, pengecualian selesai/dibatalkan, total pembayaran berhasil lintas bulan, pembayaran gagal/menunggu dikecualikan, prioritas pesanan berjalan, delapan status timeline, riwayat selesai, notifikasi status/pembayaran, batas katalog/kendaraan, ringkasan multi-layanan, tanggal null, fallback workshop, empty state, penghapusan demo label, dan query count tetap. Test existing diperbarui agar mengharapkan data nyata/empty state, bukan fixture dashboard.

```sh
docker compose exec -T -e APP_ENV=testing -e DB_CONNECTION=sqlite -e DB_DATABASE=:memory: -e SESSION_DRIVER=array -e CACHE_STORE=array app php artisan test
node --test --test-isolation=none tests/servisa-loader.test.mjs tests/customer-how-it-works.test.mjs
docker compose exec -T app php tools/audit-customer-dashboard.php
# Optional normal HTTP login test for the existing demo account:
docker compose exec -T app php tools/audit-customer-dashboard.php --http
```

Test menggunakan SQLite memory, bukan MySQL bisnis. Seeder katalog pada test existing hanya berjalan di SQLite terisolasi.

## File pekerjaan ini

Diubah:
- app/Services/CustomerDashboardData.php
- app/Http/Controllers/CustomerDashboardController.php
- app/Models/User.php
- resources/views/customer/dashboard.blade.php
- resources/views/customer/section.blade.php
- resources/views/layouts/customer.blade.php
- public/css/customer-dashboard.css (hanya style empty state baru)
- tests/Feature/CustomerDashboardTest.php

Dibuat:
- app/Models/Kendaraan.php
- app/Models/Servis.php
- app/Models/DetailServis.php
- app/Models/Pembayaran.php
- app/Models/PenugasanMekanik.php
- app/Models/RiwayatStatus.php
- app/Models/Layanan.php
- app/Models/Sparepart.php
- tests/Feature/CustomerDashboardDatabaseTest.php
- tools/audit-customer-dashboard.php (CLI saja; data akun uji tidak menjadi hardcode di kode aplikasi)
- docs/customer-dashboard-database-2026-09-09.md

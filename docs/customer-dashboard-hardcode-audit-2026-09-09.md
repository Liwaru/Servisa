# Audit sisa hardcode dashboard pelanggan - 9 September 2026

## Temuan

Tidak ditemukan literal data transaksi pelanggan pada source dashboard yang diaudit. Nilai Avanza, Brio, plat BP, Rp 460.000, tanggal servis, dan layanan yang dicurigai memang berasal dari database development hasil seed. Data seed tidak dihapus atau diubah.

Pencarian mencakup source project (di luar dependencies, cache/generated files, dan asset biner), lalu pemeriksaan rinci app/Http, app/Services, Blade dashboard/layout/components, resources/js, dan public/js terkait dashboard.

Klasifikasi hasil pencarian:

- CustomerDashboardData: label status dan label enam langkah timeline merupakan mapping UI yang valid. Event/status/waktu tetap berasal dari record database.
- Angka 3 dalam limit(3)/take(3) adalah batas jumlah event terbaru, bukan count hasil query. Angka 3 pada STEP_INDEX adalah indeks langkah tiba di lokasi. disc-3 adalah nama icon. Angka role/validasi pada AuthController bukan data statistik.
- Seeder: nama kendaraan, plat, layanan, lokasi dan harga merupakan fixture development yang memang boleh dipertahankan. Tidak ada seeder yang dijalankan ke MySQL.
- Landing: nama Brio/Avanza ditemukan di testimonial landing, di luar dashboard dan secara eksplisit tidak diubah dalam pekerjaan ini.
- Dokumen/test: contoh atau expected assertion, bukan source data dashboard.
- Modal: array empat instruksi Cara Kerja adalah konten bantuan, bukan data transaksi.
- JS dashboard hanya menangani drawer, profile, focus, keyboard, dan responsive behavior. Tidak ada dummy JSON yang mengganti business data.
- Fallback seperti Belum dijadwalkan, Kendaraan tidak tersedia, Servis Kendaraan, dan Servisa Workshop adalah label kondisi kosong/fallback workshop existing. Tidak ada fallback Avanza/Brio/plat/harga pelanggan tertentu.
- Konten merek, bantuan/kontak dan copy hero tetap konten UI existing; tidak diperlakukan sebagai data akun/transaksi.

## Badge

Opsi B: badge = count($notifications), yaitu jumlah event terbaru yang benar-benar ditampilkan. Sebelum audit nilainya sudah dinamis, bukan literal 3. Perbaikan memperjelas makna melalui aria-label/title dan menyembunyikan badge ketika count nol. Tidak mengklaim unread, tidak membuat kolom read/unread, tidak mengubah layout/sidebar style.

Dibuktikan dengan test data 0, 1, 2, 3, 4 event: hasil badge hidden, 1, 2, 3, 3. Setelah event milik pelanggan dihapus dari DB test, badge hilang lagi. Event pelanggan lain tidak masuk hitungan.

## DB vs HTML aktual akun pelanggan

Audit sekitar 2026-09-09 16:30 UTC. Query DB terpisah dibandingkan dengan view data dan elemen DOM HTML masing-masing card/panel; login normal CSRF melalui nginx juga dilakukan.

| Element | DB value | HTML value | Source |
|---|---|---|---|
| Servis Aktif | 1 | 1 | servis scoped id_pelanggan, status selain selesai/dibatalkan |
| Kendaraan stat | 2 | 2 | kendaraan scoped id_pelanggan |
| Jadwal Berikutnya | null | Belum Ada | servis aktif tanggal >= now |
| Total Pembayaran | 460000.00 | Rp 460.000 | pembayaran berhasil JOIN servis milik pelanggan |
| Pesanan Aktif | SV-20260909-001, menuju_lokasi | SV-20260909-001, Mekanik Dalam Perjalanan | servis |
| Layanan pesanan | Pemeriksaan Kelistrikan Mobil | Pemeriksaan Kelistrikan Mobil | detail_servis JOIN layanan |
| Kendaraan pesanan | Toyota Avanza, BP 1234 HH | Toyota Avanza, BP 1234 HH | kendaraan relasi servis |
| Jadwal pesanan | 9 Sep 2026 09:00 UTC | 9 Sep 2026, 16:00 WIB | tanggal_servis, konversi timezone aplikasi UTC ke WIB |
| Lokasi | Jl. Engku Putri, Batam Centre | Jl. Engku Putri, Batam Centre | alamat_lokasi |
| Mekanik | mekanik | mekanik | penugasan_mekanik JOIN users |
| Panel kendaraan | Honda Brio BP 5678 AA, 2021 Merah; Toyota Avanza BP 1234 HH, 2022 Putih | Sama | dua kendaraan terbaru milik pelanggan |
| Layanan Populer | enam layanan aktif pertama menurut id_layanan | enam nama yang sama | layanan aktif |
| Riwayat | SV-20260909-002, Ganti Oli Mobil, Brio BP 5678 AA, 4 Sep 2026, 460000 | Ganti Oli Mobil, Brio BP 5678 AA, 4 Sep 2026, Rp 460.000, Selesai | servis selesai + kendaraan + detail layanan |
| Notifikasi | tiga event terbaru | tiga item | riwayat_status pelanggan; pembayaran berhasil turut dipertimbangkan |
| Sidebar Badge | count event tampil = 3 | 3, label jumlah notifikasi terbaru ditampilkan | dinamis, bukan unread |

Latest riwayat_status, semuanya untuk SV-20260909-001:

| Status | Waktu DB UTC | Judul HTML |
|---|---|---|
| menuju_lokasi | 2026-09-09 10:15:00 | Mekanik sedang dalam perjalanan |
| mekanik_ditugaskan | 2026-09-09 09:50:00 | Mekanik Ditugaskan |
| diterima | 2026-09-09 09:25:00 | Pesanan Diterima |

Subtitle berasal dari catatan row terkait. Waktu relatif saat audit 6, 6, dan 7 jam lalu. Event pembayaran berhasil lebih lama sehingga tidak masuk tiga terbaru. Snapshot seluruh tabel bisnis tidak berubah selama audit.

## Pengujian

Hasil akhir: **37 test Laravel lulus, 363 assertions; 16 test JavaScript lulus. Total 53 test lulus.** Pint dan git diff --check juga lulus.

Dua regression test baru di CustomerDashboardDatabaseTest:

1. HTML akun yang sama berubah setelah DB test berubah: kendaraan 0 menjadi 3; stat aktif 0 menjadi 1 lalu 0; jadwal berubah; kode, layanan, kendaraan, plat, tahun, warna, alamat, mekanik, status/timeline berubah; order selesai masuk riwayat; total pembayaran berubah dari Rp 0 ke Rp 287.500 lalu Rp 612.300. Assertion memakai DOM card/panel tertentu agar angka yang muncul di bagian lain tidak memberi false positive.
2. Badge mengikuti jumlah event ditampilkan (termasuk nol dan lebih dari limit), tidak menghitung event pelanggan lain, dan tidak mengklaim unread.

Test isolasi kendaraan/servis/pembayaran user lain yang sudah ada tetap dijalankan. Semua test Laravel menggunakan SQLite memory terpisah, bukan database bisnis MySQL.

HTTP normal: GET login 200; POST login 302; /dashboard 200; /dashboard/pelanggan 200; POST logout 302. Kedua HTML dashboard lulus perbandingan per elemen dengan database. Tidak ada 500/502 pada request yang diperiksa. Dua sampel TTFB: 3621,53 ms dan 6972,91 ms. Query controller + Blade tetap 20, total SQL 15,72 ms; audit ini tidak mengklaim memperbaiki TTFB.

```sh
docker compose exec -T -e APP_ENV=testing -e DB_CONNECTION=sqlite -e DB_DATABASE=:memory: -e SESSION_DRIVER=array -e CACHE_STORE=array app php artisan test
node --test --test-isolation=none tests/servisa-loader.test.mjs tests/customer-how-it-works.test.mjs
docker compose exec -T app php tools/audit-customer-dashboard.php --http
```

## File pekerjaan ini

- resources/views/layouts/customer.blade.php: arti badge eksplisit dan hide saat kosong.
- tests/Feature/CustomerDashboardDatabaseTest.php: dua regression test mutasi DB/badge dan helper DOM.
- tools/audit-customer-dashboard.php: raw DB verification untuk pesanan, kendaraan, katalog, riwayat, notifikasi; DOM scoped verification diterapkan juga pada HTTP.
- docs/customer-dashboard-hardcode-audit-2026-09-09.md: laporan ini.

Tidak mengubah CustomerDashboardData/controller/model karena sumber datanya sudah benar. Tidak ada redesign, perubahan CSS/hero/CTA/modal/loader/landing/login/register, reseed, perubahan schema, commit atau push.

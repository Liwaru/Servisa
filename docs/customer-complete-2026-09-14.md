# Penyelesaian modul pelanggan Servisa ? 14 September 2026

Implementasi mencakup seluruh halaman pelanggan yang diminta. Pembayaran, Riwayat Servis, dan Notifikasi sudah menggunakan database asli, tanpa halaman placeholder. Pembayaran elektronik merupakan simulasi lokal; konfirmasi cash oleh petugas merupakan lingkup tahap admin/mekanik berikutnya sesuai instruksi.

1. **Pembayaran:** tagihan milik pelanggan yang belum dibayar; pesanan dibatalkan dikecualikan dari tagihan aktif karena tidak dapat dibayar. Riwayat menampilkan record pembayaran aktual, termasuk pengajuan cash yang menunggu. Kedua daftar memakai pagination terpisah.
2. **Simulasi:** hanya servis `selesai_servis`/`selesai` dan `belum_dibayar`. QRIS lokal dan GoPay/DANA/OVO/ShopeePay memperbarui pembayaran menjadi berhasil dan servis menjadi sudah_dibayar dalam transaksi dengan lock baris servis. Jumlah berasal dari `servis.total_biaya`, bukan input pelanggan. Unique `pembayaran.id_servis` dan validasi setelah lock menolak duplikasi. Cash tetap menunggu, tanggal bayar null, tidak menerbitkan invoice. Cash pending tidak dapat dialihkan/diajukan ulang oleh pelanggan. QR SVG berisi teks demo lokal, bukan payload pembayaran eksternal. Tidak ada gateway/dependensi runtime baru.
3. **Invoice:** HTML privat milik pelanggan, hanya pembayaran berhasil dengan servis lunas; logo, kode, pelanggan, HP, kendaraan, rincian layanan/sparepart, subtotal, biaya panggilan, total, metode/channel, tanggal dan LUNAS. Tombol browser print; CSS cetak menyembunyikan kontrol. `is_simulation` mencatat demo secara eksplisit sehingga transaksi historis tidak keliru dianggap simulasi.
4. **Riwayat:** default servis selesai; pilihan dibatalkan. Card menampilkan kendaraan/logo existing, layanan, tanggal, biaya, pembayaran, jenis, mekanik, detail dan invoice jika tersedia. Data yang tidak tercatat memakai tanda kosong, tidak direkayasa.
5. **Filter/search:** server-side Semua/Bulan Ini/3 Bulan Terakhir/Tahun Ini; pencarian kode, merk/model, no polisi; pagination mempertahankan filter. Tiga bulan berarti jendela tiga bulan mundur dari tanggal sekarang. Pencarian topbar kini mencari seluruh katalog aktif dan pesanan sendiri, bukan hanya enam layanan populer.
6. **Schema:** migration `2026_09_14_000001_create_notifikasi_table` menambah id_notifikasi, id_user FK cascade, event_key unique, judul, pesan, tipe, url, dibaca_at, timestamps dan index user/unread/waktu. Migration kedua menambah `pembayaran.is_simulation` boolean default false. Keduanya additive; tidak reseed/truncate.
7. **Events:** service terpusat menangani pesanan dibuat/diterima/ditolak/dibatalkan, assignment, menuju/tiba lokasi, pemeriksaan, perbaikan, selesai, tagihan tersedia, pembayaran berhasil. Model events `RiwayatStatus::created` dan `Pembayaran::saved` menyambungkan flow existing tanpa mengubah booking/approval rules. Penambahan status mekanik ke depan harus melalui model timeline seperti flow existing; bulk SQL tidak menyalakan model events. Event key per servis/status serta per pembayaran mencegah notifikasi duplikat saat retry. Notifikasi turut rollback bersama transaksi bisnis.
8. **Read/unread:** membuka item memakai POST + CSRF lalu redirect aman ke detail; hanya pemilik bisa menandai. Mark all hanya akun sendiri, waktu baca pertama dipertahankan saat item dibuka ulang.
9. **Sidebar:** count semua notifikasi dengan dibaca_at null milik akun, badge disembunyikan saat nol.
10. **Bell:** dropdown native details dengan lima notifikasi terbaru; unread biru, count aktual, link semua notifikasi. Escape menutup dan mengembalikan fokus; klik luar menutup.
11. **Dashboard:** notifikasi dari tabel baru, latest tiga; pembayaran berhasil dan riwayat tetap agregat DB. Layout utama/sidebar/topbar tidak didesain ulang.
12. **Detail pesanan:** Bayar Sekarang saat eligible, invoice saat lunas, hasil pemeriksaan dan catatan mekanik aktual; timeline/layanan/sparepart dan mekanik existing digunakan kembali.
13. **Placeholder dihapus:** `Fitur ... sedang disiapkan`, `Halaman ini belum memproses ...`, tombol `Pembayaran Belum Tersedia`, informasi pembayaran online belum tersedia, dan pesan pencarian status belum tersedia. Fallback status/lokasi untuk data historis yang kosong tetap sah dan bukan fitur placeholder.
14. **Laravel:** hasil verifikasi final dicatat di bawah. Tes lama yang mengharapkan badge sementara atau tombol pembayaran disabled diperbarui sesuai perilaku baru; fixture notifikasi menggunakan model events. Validasi regresi booking/admin/profil/lokasi/vehicle/auth tetap dijalankan.
15. **JavaScript:** 50 tes lulus, termasuk dua tes baru dropdown bell.
16. **Production build:** Vite 7.3.6 lulus, 68 modules; generator ikon existing tetap sama. QR demo dihasilkan sebagai aset SVG lokal dengan CLI qrcode; tidak menambah package runtime.
17. **HTTP:** audit opt-in `tools/verify-customer-account.php --run` menggunakan login normal dengan CSRF, fixture bertanda, dua akun, nginx/FPM/MySQL. Semua fixture dihapus dalam finally. Hasil final dicatat di bawah. Cache route lama sempat menyebabkan 500; diselesaikan dengan `php artisan route:clear`. Percobaan awal fixture dengan nomor polisi terlalu panjang juga diperbaiki; cleanup berhasil pada kedua percobaan.
18. **Database:** sebelum perubahan: users 8, kendaraan 6, layanan 14, servis 9, detail_servis 15, penugasan_mekanik 6, riwayat_status 40, pembayaran 4. Backfill historis asli membuat 43 notifikasi. Tidak ada data pelanggan atau transaksi baseline yang diedit. ID auto-increment dapat maju akibat fixture sementara. Perintah `servisa:notifications-backfill` aman diulang karena event_key unique.
19. **File baru:** `app/Models/Notifikasi.php`; `app/Services/CustomerNotificationService.php`; `app/Services/CustomerPaymentService.php`; `app/Http/Controllers/CustomerAccountController.php`; `app/Console/Commands/BackfillCustomerNotifications.php`; dua migration di atas; views `customer/pembayaran`, `riwayat`, `notifikasi`, `payment-detail`, `invoice`; partial `account-order`, `notification`, `payment-lines`; `public/css/customer-account.css`; `public/images/payment-demo-qr.svg`; `tests/Feature/CustomerAccountTest.php`; `tests/customer-bell.test.mjs`; `tools/customer-db-counts.php`; `tools/verify-customer-account.php`; laporan ini. File existing diubah: `CustomerDashboardController`, `CustomerDashboardData`, model `Pembayaran`, `AppServiceProvider`, `routes/web.php`, layout customer, views dashboard/order-detail/section, `public/js/customer-dashboard.js`, tes CustomerDashboardDatabase dan CustomerOrders. Perubahan tugas-tugas sebelumnya dipertahankan.
20. **Batas verifikasi:** browser plugin tidak memiliki browser tersambung (`No browser is available`, discovery `[]`); tidak mengklaim screenshot/pemeriksaan visual desktop/tablet/mobile atau dialog print sudah dijalankan. Responsive memakai grid dua kolom menjadi satu di <=720px, wrapping, lebar dropdown terbatas viewport, dan CSS print. HTTP lokal masih memiliki TTFB beberapa detik terkait lingkungan Docker Windows yang sudah diaudit terpisah. Tidak ada commit/push.

Audit fitur existing: Register/Login, dashboard, profil/edit/foto, lokasi utama, kendaraan tambah/edit, booking bengkel/panggilan, pesanan/detail/cancel, approval/assignment reflection tercakup regression suite. Modul baru melengkapi pembayaran/invoice/riwayat/notifikasi/read-unread. Tidak mengubah role mapping, fee map, booking rules, loader, seed, landing, login/register, atau dashboard admin/mekanik.


## Verifikasi lanjutan final

Pekerjaan dilanjutkan tanpa implementasi ulang/redesign. Pada tahap finishing hanya alat hitung DB, dua test tambahan, dan laporan diperbarui. Tidak ada migration/service/controller/view duplikat yang dibuat.

- Migration: `docker compose exec -T app php artisan migrate` menghasilkan **Nothing to migrate**.
- Backfill ulang pertama: **43 sebelum, 43 sesudah**.
- Backfill ulang kedua: **43 sebelum, 43 sesudah**. Unique event_key tetap berlaku; tidak ada notifikasi duplikat.
- Full Laravel suite final: **153 tests, 1515 assertions, PASS** (15.466 detik). Tambahan dua test memverifikasi first-read time tetap saat dibuka ulang/mark-all, serta pagination yang mempertahankan status/periode/search dan pencarian nomor polisi.
- Full JS suite: **50 tests PASS**, tidak ada fail/skip.
- Production build: **PASS**, Vite 7.3.6, 68 modules (6.31 detik), generator ikon existing berhasil.
- Pembayaran QRIS dan seluruh empat channel e-wallet berhasil pada database tes sementara; jumlah selalu total server, belum selesai ditolak, cash pending, duplicate ditolak, status pembayaran dan tanggal bayar benar, invoice privat hanya lunas. Fixture tes memakai SQLite in-memory dan RefreshDatabase sehingga tidak menyentuh baseline MySQL.
- Riwayat: ownership, selesai/aktif/dibatalkan, kode/model/no polisi, bulan/tiga bulan/tahun dan pagination tervalidasi.
- Notifikasi: event, deduplikasi, owner-only, first-read time, mark-all, count sidebar/bell, latest lima tervalidasi. Dashboard tetap membaca notifikasi persisted dan agregat pembayaran/riwayat asli.
- Pencarian placeholder case-insensitive menemukan hanya fallback jarak pesanan lama dan status mekanik tidak tercatat di detail pesanan. Tidak ada halaman placeholder aktif.
- Visual browser verification belum dilakukan karena browser tidak tersedia.

Jumlah sebelum audit finishing:

| Tabel | Jumlah |
| --- | ---: |
| users | 8 |
| kendaraan | 6 |
| layanan | 14 |
| sparepart | 15 |
| servis | 9 |
| detail_servis | 15 |
| pembayaran | 4 |
| penugasan_mekanik | 6 |
| riwayat_status | 40 |
| notifikasi | 43 |


Audit HTTP final ulang: **PASS**, login normal menggunakan GET/POST CSRF dan cookie session nginx/FPM/MySQL.

| Pemeriksaan | Hasil |
| --- | --- |
| /dashboard/pelanggan | 200 |
| /dashboard/pelanggan/pembayaran | 200 |
| /dashboard/pelanggan/riwayat | 200 |
| /dashboard/pelanggan/notifikasi | 200 |
| /dashboard/pelanggan/profil | 200 |
| /dashboard/pelanggan/pesanan | 200 |
| Detail pembayaran pemilik | 200 |
| Invoice lunas pemilik | 200; total Rp 500.000 dan LUNAS cocok |
| Servis belum selesai dibayar | 422 |
| Dua pembayaran bersamaan | [302, 422]; tepat satu record pembayaran |
| Cash | 302; servis tetap belum_dibayar |
| Buka notifikasi / mark all | 302; dibaca_at terisi / unread nol |
| Pembayaran akun lain | 404 |
| Invoice akun lain | 404 |
| Buka/tandai notifikasi akun lain | 404 |

Audit final tidak menemukan 500/502 atau placeholder aktif. Dua user, satu kendaraan, tiga servis/detail/timeline, dua pembayaran dan enam notifikasi fixture telah dibersihkan. Pemeriksaan cleanup mengonfirmasi seluruh tabel yang disentuh kembali ke hitungan sebelum audit. Tidak ada transaksi baseline dibayar/diedit. Sequence ID dapat maju karena fixture sementara.

**Konfirmasi fungsional pada tahap laporan ini:** seluruh sisi pelanggan dalam lingkup yang diminta COMPLETE: Register/Login, Dashboard, Profil/Edit/Foto, Lokasi Utama, Kendaraan/Tambah/Edit, Pesan Servis/Panggilan Mekanik, Pesanan Saya/Detail/Cancel, Pembayaran/Invoice, Riwayat, Notifikasi/Read-Unread. Pada tahap tersebut pembayaran elektronik masih simulasi lokal. **Revisi terbaru menggantinya dengan Midtrans Sandbox**; cash tetap menunggu. Hasil migration, 198 Laravel tests, 55 JS tests, build, HTTP, dan baseline final tersedia pada [laporan Midtrans](midtrans-sandbox-integration-2026-09-14.md). Kredensial belum tersedia dan transaksi gateway nyata belum diuji. Batas verifikasi visual tetap berlaku. Tidak melakukan reseed, truncate, commit, atau push.

Pemeriksaan DB final sesudah cleanup: users 8; kendaraan 6; layanan 14; sparepart 15; servis 9; detail_servis 15; pembayaran 4; penugasan_mekanik 6; riwayat_status 40; notifikasi 43. Semua identik dengan jumlah sebelum finishing. git diff --check lulus.

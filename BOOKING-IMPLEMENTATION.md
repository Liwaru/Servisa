# Laporan implementasi Pesan Servis

## Implementasi

- GET `/dashboard/pelanggan/pesan-servis` menggunakan route existing `dashboard.pelanggan.section`; POST pada URL yang sama memakai `dashboard.pelanggan.booking.store`.
- GET dikelola `CustomerDashboardController::section`; POST oleh `CustomerBookingController::store`, validasi `StoreServisRequest`, dan transaksi `ServisBookingService`.
- UI enam section: kendaraan, multi-layanan, jenis servis, jadwal/lokasi, keluhan, review/konfirmasi. Layout customer dan sistem ikon existing dipakai kembali. CSS tambahan scoped pada booking, dengan card satu kolom dan tombol lebar pada mobile.
- Kendaraan berasal dari relasi kendaraan user login, tanpa limit dua kendaraan dashboard. Layanan berasal dari tabel layanan berstatus aktif. JS memfilter mobil/motor/semua; backend memverifikasi ulang kompatibilitas dan ownership di dalam transaksi.
- Jadwal input WIB, divalidasi bukan masa lalu dan dikonversi ke timezone aplikasi saat disimpan. Alamat profil hanya menjadi nilai awal yang dapat diedit, tanpa menulis balik profil. Keluhan dan alamat maksimal 2000 karakter.
- Biaya panggilan terpusat di `config/servisa.php`: Rp 50.000. Bengkel: nol dan alamat/koordinat null. Panggilan: alamat wajib, koordinat null karena map belum tersedia.
- Total = jumlah harga layanan DB (masing-masing jumlah 1) + biaya panggilan. Penjumlahan memakai integer sen agar presisi decimal DB terjaga. Harga, total, pelanggan, dan status kiriman client tidak digunakan.
- Kode `SV-YYYYMMDD-` + 16 karakter acak dibuat server, dengan existence check dan unique index DB existing. Tidak memakai hitungan row sebagai nomor urut.
- `DB::transaction(..., 3)` meliputi pembacaan terkunci kendaraan/layanan, servis, detail, dan status awal. Kegagalan pada detail kedua terbukti me-rollback servis dan detail pertama.
- Setiap booking membuat satu `servis`, N `detail_servis`, satu `riwayat_status`. Status `menunggu` dan `belum_dibayar`; pemeriksaan/catatan mekanik/tanggal selesai null. Tidak membuat pembayaran ataupun penugasan mekanik.
- Sukses diarahkan ke Pesanan Saya dan anchor pesanan baru dengan flash kode. Pesanan Saya membaca pesanan milik user, detail biaya, dan riwayat DB dengan eager loading dan pagination. Validation error mempertahankan old input dan ditampilkan dekat field serta ringkasan error.
- Dashboard tetap menggunakan query/statistik/sorting existing. Test membuktikan Servis Aktif bertambah dan pesanan baru dibaca ketika sesuai prioritas sorting; kartu utama tidak dipaksa menggantikan pesanan yang sedang ditangani.
- Emoji tangan di greeting dihapus, nama tetap dinamis dan styling tidak diubah.

## File baru

- app/Http/Controllers/CustomerBookingController.php
- app/Http/Requests/StoreServisRequest.php
- app/Services/ServisBookingService.php
- config/servisa.php
- resources/views/customer/booking.blade.php
- resources/views/customer/orders.blade.php
- public/css/service-booking.css
- public/js/service-booking.js
- tests/Feature/CustomerBookingTest.php
- tests/service-booking.test.mjs
- tools/verify-service-booking.php
- BOOKING-IMPLEMENTATION.md

## File diubah

- routes/web.php: tambah satu route POST.
- app/Http/Controllers/CustomerDashboardController.php: render booking dan daftar pesanan real.
- app/Services/CustomerDashboardData.php: buka akses mapper ikon layanan untuk reuse.
- resources/views/customer/dashboard.blade.php: hapus emoji greeting.

## Verifikasi

- Seluruh Laravel tests: **57 passed, 719 assertions**. Semua test DB memakai SQLite in-memory dari phpunit.xml; tidak reseed database real.
- Setelah memperkuat rollback pada kegagalan detail kedua: booking tests **6 passed, 85 assertions**.
- Seluruh JS tests: **22 passed** (kompatibilitas, kalkulasi biaya, dan existing loader/modal/vehicle tests).
- Production build: **lulus**, Vite 58 modules transformed.
- Pint dijalankan pada file perubahan; git diff --check lulus.
- Cache route lama dibersihkan agar route POST baru tersedia.
- HTTP login pelanggan dengan CSRF dan GET booking pada server lokal: **200**, empty state kendaraan dan link tambah kendaraan benar; session uji di-logout.

## Verifikasi database Docker dan booking real

Audit lanjutan mengoreksi pemeriksaan awal yang keliru memakai PHP Windows/MySQL lokal. Database yang benar adalah MySQL `servisa` pada container `servisa-db-1`, diakses Laravel container `app` melalui `db:3306`; port Windows ke MySQL container adalah 3307.

- SELECT langsung MySQL Docker: **6 kendaraan**.
- Laravel Docker: connection `mysql`, host `db`, port `3306`, database `servisa`, **6 kendaraan**.
- Kendaraan baseline: Avanza, Brio, Xpander, NMAX, Vario, Innova. Avanza dan Brio dimiliki akun pelanggan id 12.
- Koneksi Laravel Docker benar. Tidak perlu restart, pemulihan volume, reseed, atau pembuatan kendaraan.

Satu booking real dibuat melalui HTTP Docker (login pelanggan, CSRF, POST, redirect, flash sukses, logout):

- Kode: **SV-20260910-9D4O80B9KXFIF6NQ**; id_servis **9**.
- Pelanggan **12**, kendaraan **1** (Toyota Avanza BP 1234 HH).
- Jenis bengkel; Servis Ringan Mobil Rp 200.000 + Tune Up Mobil Rp 300.000; biaya panggilan nol; **total Rp 500.000**.
- Status awal **menunggu**, pembayaran **belum_dibayar**.
- Row servis **8 → 9**, detail_servis **13 → 15**, riwayat_status **39 → 40**.
- Pembayaran tetap **4**; penugasan mekanik tetap **6**.
- Servis Aktif pelanggan **1 → 2**. Kartu Pesanan Aktif tetap `SV-20260909-001` karena sorting existing memprioritaskan servis yang sedang ditangani. Pesanan baru tampil di Pesanan Saya.
- Seluruh sembilan pemeriksaan audit booking lulus, termasuk ownership, total, status, delta row, flash redirect, dan statistik.

Booking uji sengaja tetap disimpan dan diberi keluhan berawalan `[Verifikasi booking end-to-end Servisa]`. Tidak ada kendaraan/data baseline yang diubah.

`docker compose exec -T app php tools/verify-service-booking.php` adalah audit read-only. Opsi `--create` membuat satu booking melalui `http://web`; script mensyaratkan koneksi Docker `db`/`servisa`, kendaraan existing, dan menolak duplikasi marker. Booking uji sudah ada, sehingga opsi tersebut tidak perlu dijalankan lagi.

Browser runtime tidak memiliki browser tersedia. Tampilan desktop/mobile dan interaksi browser belum diverifikasi visual; verifikasi end-to-end real dilakukan melalui HTTP dan DB.

Tidak ada commit/push, truncate, reseed, perubahan schema, atau perubahan landing/login/register/pembayaran/seed/loader/sidebar/sistem ikon kendaraan.
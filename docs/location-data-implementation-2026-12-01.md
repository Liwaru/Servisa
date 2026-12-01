# Implementasi data dinamis dan GPS Servisa

Tanggal 1 Desember 2026.

## Perubahan
- Timer native dibungkus dengan pemanggilan globalThis, sehingga receiver API browser tetap benar.
- GPS hanya dimulai dari tombol pengguna setelah penjelasan izin. Browser menangani izin resminya.
- Koordinat GPS ditampilkan sebagai pin lokal terlebih dahulu. Tombol Periksa Jarak mengirim titik terpilih untuk preview backend. Konfirmasi pin dan alamat diwajibkan sebelum booking.
- Pemindahan pin dan perubahan alamat membatalkan konfirmasi sebelumnya. Pin tetap dapat digeser setelah GPS.
- Pesan khusus tersedia untuk penolakan/blokir, timeout, lokasi tidak tersedia, API tidak tersedia, dan konteks tanpa HTTPS/localhost.
- Alamat otomatis boleh gagal. Pengguna dapat mengetik alamat dan tetap memakai perhitungan jarak backend.
- Backend meminta location_confirmed untuk panggilan dan menghitung ulang biaya dari koordinat.
- Asal data users/servis memakai data_origin. Nilai default unknown, klasifikasi yang digunakan demo, test, operational, unknown. Data baru dari pelanggan mewarisi asal akun, akun baru tetap unknown hingga peninjauan operator.
- Migration aditif diterapkan di Docker. Seluruh akun dan pesanan lama tetap unknown. Seeder development berikutnya memberi demo.
- Laporan pelanggan/servis/pendapatan pemilik hanya menghitung sumber operational. Pembayaran harus berhasil, bukan simulasi, memenuhi verifikasi yang sudah ada dan kanal cash atau midtrans.
- Statistik publik menghitung servis selesai dan mekanik aktif operational, serta jumlah katalog aktif. Rating, testimoni contoh, angka 500+/100+ dan klaim 24/7 di statistik dihapus. Harga landing berasal dari layanan.
- Popularitas menghitung SUM(detail_servis.jumlah) untuk layanan pada servis selesai operational, pelanggan operational, pembayaran berhasil non-simulasi. Tanpa pemakaian yang memenuhi syarat, judul menjadi Layanan Tersedia.
- Dashboard pelanggan, admin, mekanik memberi label akun demo/asal belum diverifikasi. Total pembayaran pelanggan mengecualikan simulasi dan sumber belum diverifikasi.

## Hasil terverifikasi
- PHPUnit akhir lengkap lulus 276 tes, 2912 assertion, termasuk tes konfirmasi lokasi dan sumber statistik. Output akhir lengkap berada di storage/logs/location-implementation-phpunit.txt dan implementation-junit.xml.
- JavaScript lulus 64 tes, termasuk regresi receiver timer native.
- Build Vite berhasil.
- Playwright Chromium 1440 dan 390 px berhasil mendapatkan GPS simulasi, menampilkan marker, memilih pin baru di peta, menerima preview backend, mengonfirmasi, dan membuat dua booking.
- Tidak ada request preview sebelum pengguna menekan Periksa Jarak pada titik GPS. Tidak ada error JavaScript pada dua booking.
- Drag marker asli dengan mouse Playwright lulus di 1440 dan 390 px. Perubahan pin membatalkan konfirmasi, menghasilkan preview 0,94 km/Rp20.000, dan penyimpanan profil berhasil pada database uji.
- Contoh preview backend menghasilkan 8,30 km/Rp50.000 dan 1,18 km/Rp20.000, sesuai tier konfigurasi.
- Dua belas skenario browser di kedua ukuran layar mencakup denied, timeout, unavailable, unsupported, insecure, dan reuse izin. Semua tetap dapat memakai peta manual dan menerima preview tanpa error JavaScript.
- Izin granted/reuse menggunakan context permission dan koordinat Playwright. Error denied/timeout/unavailable/unsupported/insecure disimulasikan pada API/konteks browser, bukan lokasi perangkat fisik.
- Browser menjalankan admin approve/assign, mekanik accept/perjalanan/tiba/pemeriksaan/perbaikan/sparepart/selesai, pelanggan memilih tunai, admin mengonfirmasi, invoice LUNAS, riwayat dan notifikasi.
- Database SQLite terisolasi mengonfirmasi pesanan pertama selesai, sudah_dibayar, pin tersimpan, stok berkurang satu dengan snapshot, nominal pembayaran Rp1.100.000 sesuai total. Pesanan kedua menunggu Rp220.000.
- Pembayaran demo tersebut memiliki is_simulation=0 dari alur tunai, tetapi data_origin=demo tetap mengecualikannya dari laporan operasional.
- Halaman laporan operasional browser HTTP200 menampilkan Rp0 tanpa baris Toyota Avanza demo.
- MySQL utama setelah migration mengembalikan pendapatan operasional Rp0, transaksi0, Cash0, Midtrans0.
- Landing Docker localhost8000 HTTP200 menampilkan katalog database dan statistik dinamis tanpa 500+/100+/4.9 atau testimoni.

## Perubahan database dan persetujuan yang masih diperlukan
Migration hanya menambah kolom dan index data_origin dengan default unknown pada users dan servis. Route cache Docker diperbarui. Nominal, identitas, tanggal, status, dan flag pembayaran utama belum dikoreksi.

Rencana klasifikasi yang memerlukan persetujuan pengguna berdasarkan audit terdahulu
- users id 12–19 menjadi demo.
- servis id 1–8 menjadi demo.
- servis id 9 menjadi test.
- pembayaran id 1 (servis2), 2 (servis5), 3 (servis6), 4 (servis8) menjadi is_simulation=true.
- Semua calon baris telah diidentifikasi melalui kueri read-only. Nilai semula disimpan pada storage/logs/servisa-audit/classification-before.json sebagai snapshot kolom yang akan berubah. Ini bukan backup penuh MySQL.
- Sebelum koreksi diterapkan, buat backup penuh terkini dan validasi ulang marker fixture/kode/nominal terhadap rencana. Terapkan dalam transaksi dengan pemeriksaan nilai semula setelah persetujuan eksplisit.
- Sampai peninjauan disetujui, unknown tetap dikecualikan, sehingga fixture Rp635.000 tidak masuk pendapatan.

## Batas
- Settlement/webhook Midtrans Sandbox eksternal dan persaingan transaksi pada MySQL terisolasi belum diuji pada implementasi ini. PHPUnit memakai simulasi gateway.
- Koordinat bengkel tetap konfigurasi titik acuan. Rancangan master bengkel yang disarankan mencakup nama, alamat, latitude/longitude, radius, status verifikasi, verified_at, verified_by, dan versi tarif. Pengisian alamat nyata memerlukan sumber operasional.
- Akun operational memerlukan peninjauan operator. Form registrasi/profil publik tidak mengizinkan pengguna mengangkat asal datanya sendiri.
- SQLite tidak menggantikan validasi konkurensi MySQL. Pengujian penulisan memakai SQLite terpisah/in-memory.
- Screenshot menggunakan data simulasi. Bukti audit lama dan sebelum perbaikan tersedia di folder yang sama.

## File implementasi
- app/Http/Controllers/LandingController.php
- app/Http/Requests/StoreServisRequest.php
- app/Services/CustomerDashboardData.php
- app/Services/OwnerReportService.php
- app/Services/ServisBookingService.php
- database/migrations/2026_12_01_000001_add_data_origin.php
- database/seeders/DatabaseSeeder.php
- database/seeders/ServisaDevelopmentDataSeeder.php
- public/js/location-picker.js
- public/css/location-map.css
- resources/views/customer/partials/location-picker.blade.php
- resources/views/customer/dashboard.blade.php
- resources/views/landing.blade.php
- resources/views/layouts/customer.blade.php
- resources/views/layouts/admin.blade.php
- resources/views/layouts/mechanic.blade.php
- routes/web.php
- tests/location-picker.test.mjs
- tests/Feature/CustomerBookingTest.php
- tests/Feature/MechanicCallTest.php
- tests/Feature/OwnerReportTest.php
- tests/Feature/CustomerDashboardDatabaseTest.php
- tests/Feature/CustomerDashboardTest.php
- tests/Feature/ExampleTest.php
- tests/Feature/GlobalScrollbarTest.php
- Aset Vite pada public/build diperbarui lewat build sesuai konfigurasi repository.

## Bukti tambahan
Ringkasan terstruktur tersedia pada storage/logs/servisa-audit/gps-results.json. Screenshot kontrol lokasi terbaru terdapat pada location-controls-1440.png dan location-controls-390.png. Screenshot booking GPS terdapat pada gps-1440.png dan gps-390.png. Laporan operasional yang mengecualikan demo terdapat pada operational-report.png, halaman publik Docker pada landing-dynamic.png.

# Laporan Pesanan Saya dan Detail Pesanan

## Route

| Fungsi | Method dan URL | Nama route |
|---|---|---|
| Daftar | GET /dashboard/pelanggan/pesanan | dashboard.pelanggan.section (section=pesanan), tetap route existing |
| Detail | GET /dashboard/pelanggan/pesanan/{servis} | dashboard.pelanggan.orders.show |
| Cancel | POST /dashboard/pelanggan/pesanan/{servis}/cancel | dashboard.pelanggan.orders.cancel |

Parameter servis adalah id_servis numerik, lookup manual melalui relasi user. Seluruh route memakai auth dan level:1.

## Implementasi dan ownership

CustomerDashboardController existing tetap menangani daftar; ditambah method order dan cancelOrder. CustomerOrderService mengatur query daftar/detail, eager loading, dan transaksi pembatalan. OrderDisplay menjadi formatter rupiah, tanggal WIB, label status servis/pembayaran, serta jenis servis.

Semua query servis dimulai dari user->servis(), sehingga id_pelanggan selalu berasal dari user login. Detail atau cancel pesanan user lain mengembalikan 404; role selain pelanggan 403. Kendaraan dalam eager loading juga dibatasi ke pelanggan tersebut. Tidak ada mass assignment dari request cancel.

Relasi yang dimuat: kendaraan, detailServis.layanan, detailServis.sparepart, pembayaran, penugasanMekanik.mekanik, dan riwayatStatus. Penugasan terbaru diurutkan tanggal dan ID descending; riwayat diurutkan waktu dan ID ascending.

## Daftar pesanan

Card memuat kode, ringkasan layanan, kendaraan/no polisi, jadwal, jenis servis, total, status servis/pembayaran, mekanik terbaru atau empty state, dan Lihat Detail. Urutan created_at DESC lalu id_servis DESC.

Filter query status: semua; menunggu; diproses (diterima, mekanik_ditugaskan); berlangsung (menuju_lokasi, tiba_di_lokasi, pemeriksaan, dalam_perbaikan, selesai_servis); selesai; dibatalkan. Pencarian q di server mencakup kode servis, merk, model, dan no polisi. Kondisi OR tetap berada di dalam ownership scope. Pagination 10 per halaman mempertahankan query filter/pencarian. Empty state membedakan belum punya pesanan dan filter tanpa hasil.

## Detail

Header: kode, status, dibuat, jadwal, jenis, pembayaran. Section: kendaraan dengan logo/ikon existing; seluruh layanan dan sparepart beserta keterangan/qty/harga/subtotal; subtotal detail, biaya panggilan dan total tersimpan; keluhan; alamat panggilan atau Servisa Workshop; seluruh penugasan mekanik dengan nama lengkap/fallback username, waktu dan status; timeline kronologis row riwayat_status; serta pembayaran bila ada. Nilai null legacy memiliki fallback aman. Tidak menambahkan event timeline buatan.

Pembayaran menampilkan metode, kanal, jumlah, status, tanggal bayar. Tanpa row menampilkan Belum Ada Pembayaran. Karena halaman pembayaran existing masih placeholder, status selesai_servis/selesai yang belum dibayar menampilkan tombol disabled Pembayaran Belum Tersedia. Tidak membuat gateway atau transaksi pembayaran.

## Pembatalan

Hanya menunggu yang diizinkan. Modal native dialog menggunakan Batalkan pesanan ini?, Tindakan ini tidak dapat dibatalkan., Kembali, dan Ya, Batalkan. Fokus awal di Kembali; background inert/focus trap/Escape dari native dialog; JS memulihkan fokus/scroll dan menutup dialog sebelum navigasi agar loader existing terlihat.

POST memakai CSRF. Dalam DB::transaction, row milik user dikunci dengan lockForUpdate lalu status diverifikasi ulang. Update status_servis=dibatalkan dan tambah tepat satu riwayat_status dengan id_user login, waktu now(), dan catatan Pesanan dibatalkan oleh pelanggan. Tidak menghapus servis, mengubah detail, pembayaran, atau penugasan. Gagal menulis riwayat me-rollback status. Pembatalan kedua ditolak. Request HTML invalid mengikuti Laravel redirect dengan error field cancel; JSON invalid menghasilkan 422.

Sukses redirect ke detail dengan flash Pesanan berhasil dibatalkan. Query dashboard/notifikasi existing otomatis membaca status dan riwayat baru tanpa perubahan visual dashboard.

## Verifikasi

- Laravel seluruh suite: **74 tests passed, 866 assertions** (termasuk 17 cases baru). Database test SQLite in-memory, bukan database business Docker.
- JS seluruh suite: **26 tests passed**, termasuk empat test modal cancel.
- Production build: **lulus**, Vite 58 modules transformed.
- Pint dan git diff --check: **lulus**.
- Query halaman penuh pada fixture test: **list 24, detail 23**, tetap sama ketika pesanan/detail bertambah. Angka mencakup data layout dashboard.
- Query service pada dataset real Docker: **list 10, detail 7**. Perbedaan jumlah berasal dari relasi nonkosong pada hasil list vs satu detail; tidak ada query per row pada loop view.

## Manual verification Docker

Script tools/verify-customer-orders.php dijalankan dalam container app, wajib host db dan database servisa. Login pelanggan melalui HTTP http://web dengan CSRF, GET daftar berfilter kode, GET detail, lalu logout. Semua **13 pemeriksaan lulus**.

Booking **SV-20260910-9D4O80B9KXFIF6NQ**, id_servis **9**, pelanggan **12**:

- Tampil di Pesanan Saya dan tautan detail benar.
- Toyota Avanza BP 1234 HH.
- Dua layanan: Servis Ringan Mobil dan Tune Up Mobil.
- Total Rp 500.000.
- Status Menunggu Konfirmasi dan Belum Dibayar.
- Timeline pembuatan pesanan dan markup modal pembatalan tampil.

Booking baseline **tidak dibatalkan**. Cancel diuji pada satu row fixture clone di transaksi MySQL luar: status fixture berubah, satu riwayat ditambahkan, Servis Aktif berkurang satu. Transaksi luar selalu rollback, sehingga seluruh row fixture hilang. Tidak ada data business permanen berubah.

| Tabel | Sebelum | Setelah audit |
|---|---:|---:|
| kendaraan | 6 | 6 |
| servis | 9 | 9 |
| detail_servis | 15 | 15 |
| riwayat_status | 40 | 40 |
| pembayaran | 4 | 4 |
| penugasan_mekanik | 6 | 6 |

Verifikasi manual dilakukan lewat HTTP dan MySQL. Browser runtime tidak tersedia; tampilan visual desktop/mobile belum diverifikasi dengan browser. CSS menggunakan card, grid detail yang menjadi satu kolom, filter dropdown, pembungkusan teks, dan modal responsif.

## File task ini

Diubah: routes/web.php, app/Http/Controllers/CustomerDashboardController.php, resources/views/customer/orders.blade.php.

Ditambah: app/Services/CustomerOrderService.php, app/Support/OrderDisplay.php, resources/views/customer/order-detail.blade.php, public/css/customer-orders.css, public/js/customer-orders.js, tests/Feature/CustomerOrdersTest.php, tests/customer-orders.test.mjs, tools/verify-customer-orders.php, ORDERS-IMPLEMENTATION.md.

Perubahan booking dari task sebelumnya tetap dipertahankan. Booking service logic, landing, login/register, profile schema, role mapping, seed, dashboard visual, sistem ikon kendaraan, gateway, dan loader tidak diubah pada task ini. Tidak ada business data hardcoded pada production code; kode booking contoh hanya di script audit/laporan. Tidak reseed, truncate, commit, atau push.

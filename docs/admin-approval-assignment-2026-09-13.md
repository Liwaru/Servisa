# Admin approval dan assignment Servisa ? 13 September 2026

## Implementasi

Dashboard admin placeholder diganti daftar pesanan real, memakai role dan model existing. Tidak membuat tabel/enum/migrasi baru. Card menggunakan warna, komponen Lucide, dan stylesheet pesanan Servisa yang sudah tersedia; halaman admin memiliki stylesheet tambahan sendiri.

| Method | URL | Route name | Fungsi |
|---|---|---|---|
| GET | /dashboard/admin | dashboard.admin | Entry dashboard/list admin |
| GET | /dashboard/admin/pesanan | dashboard.admin.orders.index | List, search, filter, pagination |
| GET | /dashboard/admin/pesanan/{servis} | dashboard.admin.orders.show | Detail lengkap |
| POST | /dashboard/admin/pesanan/{servis}/approve | dashboard.admin.orders.approve | Terima booking |
| POST | /dashboard/admin/pesanan/{servis}/reject | dashboard.admin.orders.reject | Tolak/batalkan dengan alasan |
| POST | /dashboard/admin/pesanan/{servis}/assign | dashboard.admin.orders.assign | Assign mekanik |

Semua route ada dalam middleware auth + level:3, termasuk POST. Pemilik level 4 tidak diberi akses karena policy existing memisahkan role. Pelanggan/mekanik ditolak; backend juga memeriksa role pada service dan FormRequest. id_admin selalu berasal dari user terautentikasi, bukan request client. CSRF tetap aktif pada HTTP nyata.

## Aturan state

- Approval: hanya menunggu tanpa penugasan aktif ? diterima. Membuat riwayat dengan actor admin, waktu sekarang, catatan persis `Pesanan diterima oleh admin.`. Tidak auto-assign dan tidak mengubah pembayaran atau harga.
- Penolakan: menunggu/diterima, belum memiliki penugasan aktif, belum dibayar, serta tidak memiliki pembayaran berhasil. Alasan wajib string setelah trim, maksimum 1000 karakter. Status menjadi dibatalkan, alasan tersimpan pada riwayat_status.catatan; servis/detail tidak dihapus.
- Pesanan sudah dibayar tidak dibatalkan melalui fitur ini karena refund belum tersedia. UI menyembunyikan aksi tersebut dan server menolaknya.
- Assignment: hanya diterima, tanpa penugasan aktif; user mekanik harus level 2 dan status_akun aktif. Reassign tidak dibuat.
- Batas tugas aktif: config `servisa.mechanic_active_job_limit`, default 3. Tugas aktif berarti penugasan.status != selesai dan servis.status_servis bukan selesai/dibatalkan. Status selesai_servis masih aktif sesuai definisi tersebut.
- Mekanik penuh terlihat dengan jumlah job tetapi tidak dapat dipilih. Pilihan menampilkan display_name (nama_lengkap, fallback username), no_hp, status akun, dan jumlah job aktif.
- Panggilan: alamat dan koordinat wajib lengkap; koordinat divalidasi ulang terhadap area layanan melalui CallLocationService::quote. Tidak melakukan geocoding atau menulis ulang jarak/biaya tersimpan. Koordinat invalid, kosong, atau di luar area ditolak saat assignment.
- Bengkel: tidak memerlukan koordinat/map. Biaya dan total booking dipertahankan.
- Mekanik ditugaskan, status operasional, selesai, dan dibatalkan hanya dibaca di halaman admin. Progress mekanik tidak ditambahkan pada fitur ini.

## Transaksi dan perlindungan request bersamaan

AdminServiceManagementService menangani approve/reject/assign/availability dan penulisan timeline. Controller hanya validasi input, mengambil data, memanggil service, dan redirect. RejectServisRequest dan AssignMechanicRequest memvalidasi payload.

Semua perubahan memakai DB::transaction dengan retry deadlock maksimal 3. Row servis dikunci sebelum membaca current status; assignment juga mengunci row user mekanik sebelum membaca kapasitas dengan locking read. Ini mencegah dua request pada pesanan yang sama serta dua pesanan berbeda yang berebut kapasitas mekanik.

Assignment membuat satu penugasan_mekanik (id_servis, id_mekanik, id_admin, tanggal_ditugaskan, status=ditugaskan), mengubah servis.status_servis menjadi mekanik_ditugaskan, dan membuat riwayat_status dengan catatan `Mekanik {display_name} ditugaskan.`. Kegagalan penulisan timeline membatalkan seluruh transaksi, termasuk row assignment dan perubahan status.

Tidak ada constraint schema baru; seluruh penulisan fitur ini melalui service dengan locking. Penulis assignment lain di masa depan harus memakai aturan/locking yang sama.

## Halaman dan refleksi pelanggan

List menampilkan kode, pelanggan/no_hp, kendaraan/no_polisi, jenis/jadwal, total, pembayaran, alamat panggilan dan detail link. Urutan mendahulukan menunggu, diterima, lalu status operasional sampai dibatalkan. Filter: Semua, Menunggu, Perlu Mekanik, Berlangsung, Selesai, Dibatalkan. Search server-side kode/nama/username/no_hp/merk/model/no_polisi; pagination 15 dan mempertahankan query string.

Detail menampilkan pelanggan/email, kendaraan, layanan/sparepart, keluhan, jadwal, biaya, pembayaran, penugasan, dan timeline beserta actor display_name/waktu. Peta panggilan memakai entry Leaflet read-only yang sama dengan detail pelanggan. Detail alamat booking existing sudah digabung dalam servis.alamat_lokasi; ditampilkan utuh, tidak mengambil alamat profil pelanggan yang bisa berubah.

Status/timeline/notifikasi pelanggan memakai DB dan riwayat_status existing. Nama mekanik pada ringkasan dashboard kini memakai display_name dengan fallback username; halaman detail sebelumnya sudah mendukungnya. Perubahan terlihat pada pembacaan/request halaman pelanggan berikutnya. Tidak menambah timer refresh, polling, WebSocket, atau notifikasi dummy.

## Pengujian

- Laravel: **122 tests, 1250 assertions, PASS** (87 existing + 35 kasus admin). Durasi 27.512 detik pada host test.
- Cakupan admin: role 1/2/4 dan guest; filter/search/pagination; approve dan approve ulang; semua status terlarang; reject/alasan/payment; assignment user non-mekanik/nonaktif; duplicate; kapasitas dan pengecualian job selesai; koordinat panggilan; read-only map; refleksi pelanggan; rollback saat timeline gagal; jumlah query tidak tumbuh bersama row.
- JS: **38 tests, PASS**. Tidak menambah JavaScript khusus admin; form/select/details native memakai loader existing.
- Production build: **PASS**, Vite 7.3.6, 67 modules, 3.97 detik tahap Vite. Asset peta tetap terpisah.
- Browser runtime dicoba tetapi tidak tersedia. Visual screenshot, interaksi pixel/mobile, dan console browser belum dapat diverifikasi. Render Blade, state form, markup map dan hasil respons diverifikasi melalui tests dan HTTP.

## HTTP nyata: Nginx ? PHP-FPM ? MySQL

Tool CLI `tools/verify-admin-workflow.php --run` membuat fixture unik yang di-commit agar terlihat oleh worker FPM, lalu menghapus hanya fixture tersebut dalam finally. Tests Laravel menggunakan database SQLite memory/transaction untuk isolasi; race concurrency secara terpisah diuji pada MySQL nyata.

| Pemeriksaan | Hasil | TTFB ms |
|---|---|---:|
| Admin dashboard/list | 200 | 10321.23 |
| Detail panggilan admin | 200, markup map tersedia | 9482.40 |
| Approve | 302 ke detail | 6669.53 |
| Dashboard pelanggan setelah approve | 200, event diterima muncul | 9454.05 |
| Pelanggan mencoba approve | 403 | 8514.99 |
| Dua assign bersamaan ke servis yang sama | satu 302, satu 422; satu row assignment/event | ? |
| Detail setelah assigned | 200 | 1299.23 |
| Reject booking fixture | 302, servis tetap ada dengan status dibatalkan | 3250.18 |
| Dua servis berebut slot mekanik terakhir | satu 302, satu 422; total aktif tepat 3 | ? |
| Detail pelanggan setelah assign | 200, nama mekanik/status nyata | 2626.66 |
| Dashboard notifikasi pelanggan | 200, notifikasi assignment nyata | 4059.82 |
| Mekanik mencoba assign dirinya | 403 | 7543.18 |

Tidak ada 500/502 pada rangkaian verifikasi. Token CSRF dan cookie sesi dibuat khusus fixture; tidak dicetak. Ketika dua permintaan assignment dikirim bersamaan dengan curl_multi, server mempertahankan satu penugasan per servis dan batas 3 job aktif.

## DB rows dan kebersihan data

Selama audit dibuat sementara: 3 user, 1 kendaraan, 1 layanan, 5 servis, 5 detail_servis; setelah aksi uji terdapat 3 penugasan dan 13 riwayat_status, 0 pembayaran. Semua status pembayaran tetap belum_dibayar. Sesi fixture juga dihapus. Cleanup melaporkan **0 fixture tersisa**; delete dibatasi ID fixture yang dibuat tool, dengan pengecekan kode/username tag.

Booking baseline tidak diubah. Auto-increment ID dapat maju karena insert fixture walaupun row sudah dibersihkan. Tidak ada reseed, truncate, migrate:fresh, atau penghapusan baseline. Tidak menjalankan migration karena schema existing mencukupi. Tidak ada commit/push.

## Query dan batas performa

Eager loading list menggunakan pelanggan/kendaraan; detail menggunakan pelanggan, kendaraan, detail layanan/sparepart, pembayaran, assignment/mekanik, riwayat/actor. Capacity pilihan mekanik memakai withCount, bukan query di loop.

Pengujian rendered list: **4 query**, tetap 4 setelah menambah 10 servis. Detail: **10 query** pada fixture timeline/assignment, tidak bertambah per row (relasi kosong dapat membuat satu query lebih sedikit). HTTP nyata juga mencakup session/auth; angka test ini bukan total request FPM untuk semua variasi detail.

TTFB Windows bind mount masih variabel seperti audit sebelumnya; penambahan admin tidak mengubah Docker/filesystem atau loader. Tidak mengklaim target TTFB 1?2 detik sudah tercapai.

## File fitur

- routes/web.php: route admin existing diganti controller dan ditambah action routes.
- app/Http/Controllers/AdminServiceController.php.
- app/Http/Requests/AssignMechanicRequest.php dan RejectServisRequest.php.
- app/Services/AdminServiceManagementService.php.
- app/Models/User.php: relasi assignment mekanik.
- app/Models/PenugasanMekanik.php: scope active.
- config/servisa.php: mechanic_active_job_limit.
- app/Services/CustomerDashboardData.php: nama mekanik display_name.
- resources/views/layouts/admin.blade.php.
- resources/views/admin/orders/index.blade.php dan show.blade.php.
- public/css/admin-orders.css.
- tests/Feature/AdminServiceManagementTest.php.
- tools/verify-admin-workflow.php.
- docs/admin-approval-assignment-2026-09-13.md.

Perubahan loader/Docker/audit performa yang sudah berada di workspace dari tugas sebelumnya dipertahankan; bukan bagian implementasi admin ini. Landing, login/register, flow booking, profile schema, map pricing, vehicle icons, loader, role mapping, dan seed baseline tidak diubah oleh fitur admin.

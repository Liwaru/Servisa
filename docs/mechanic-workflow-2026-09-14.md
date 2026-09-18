# Dashboard dan workflow mekanik Servisa

Implementasi 14 September 2026. Tidak membuat migration atau mengubah modul pelanggan/admin/payment yang sudah selesai.

1. **Route dashboard:** `GET /dashboard/mekanik` (name `dashboard.mekanik`) menggantikan placeholder role 2 dengan workspace mekanik. Statistik: Tugas Aktif, Menunggu Diterima, Sedang Berjalan, Selesai Hari Ini; seluruhnya scoped ke mekanik login. Hari ini memakai batas hari Asia/Jakarta.
2. **List/detail:** `GET /dashboard/mekanik/tugas` dan `GET /dashboard/mekanik/tugas/{task}`. ID adalah id_penugasan, bukan id_servis. List prioritas tugas aktif kemudian tanggal penugasan/ID terbaru, pagination 12. Filter Semua/Perlu Diterima/Aktif/Selesai; pencarian kode, nama pelanggan, merk/model/no polisi; parameter filter/search dipertahankan. Detail menampilkan pelanggan, HP/tel, kendaraan/logo, keluhan, jadwal, layanan/sparepart dan biaya tersimpan, pembayaran, lokasi dan timeline.
3. **Authorization:** semua route auth + level:2; service juga memeriksa role dan status akun aktif. Query hanya assignment milik user. Assignment yang sudah digantikan penugasan lebih baru tidak terlihat dan tidak dapat diubah. Riwayat penugasan selesai sendiri tetap boleh dibaca agar filter Selesai usable; seluruh perubahan memerlukan assignment aktif/diterima. Akun lain mendapat 404, role lain 403.
4. **Terima Tugas:** POST `/{task}/accept`; hanya assignment ditugaskan + servis mekanik_ditugaskan. Mengubah assignment menjadi diterima. Satu timeline baru dengan actor mekanik dan catatan `Tugas diterima oleh mekanik.`; status servis tetap mekanik_ditugaskan. Ini peristiwa penerimaan yang berbeda dari assignment admin, bukan replay catatan penugasan. Retry ditolak, sehingga tidak menggandakan penerimaan. Notifikasi assignment existing tetap satu berkat event_key service notifikasi.
5. **Transition:** PATCH `/{task}` membawa target; backend memeriksa current status, status assignment, pemilik, akun aktif dan langkah berikutnya. Button UI hanya menampilkan langkah valid; request manipulasi/skip/retry tetap ditolak server.
6. **Panggilan:** terima tugas; mekanik_ditugaskan -> menuju_lokasi -> tiba_di_lokasi -> pemeriksaan -> dalam_perbaikan -> selesai_servis. Status perjalanan tidak boleh dilewati.
7. **Bengkel:** terima tugas; mekanik_ditugaskan -> pemeriksaan -> dalam_perbaikan -> selesai_servis. Transit menuju/tiba ditolak oleh aturan jenis bengkel, tanpa perubahan enum.
8. **Hasil pemeriksaan:** textarea DB aktual, maksimum 5000 karakter. Dapat disimpan pada tahap pemeriksaan/perbaikan. Wajib terisi sebelum mulai perbaikan dan menyelesaikan pekerjaan. Whitespace-only ditolak untuk syarat wajib.
9. **Catatan mekanik:** maksimum 5000 karakter, boleh draft selama proses dan wajib terisi saat selesai. Simpan draft tidak mengubah status atau menggandakan timeline. expected_status mencegah draft tahap lama disimpan setelah tahap berubah. Validasi gagal me-rollback seluruh perubahan; Blade meng-escape input.
10. **Timeline:** riwayat_status existing, actor id_user mekanik, waktu server; urut waktu/ID kronologis. Setiap transition sukses menambah tepat satu event. Riwayat penerimaan tetap terpisah secara catatan dari assignment admin.
11. **Notifikasi:** menggunakan model event RiwayatStatus::created yang sudah terhubung ke CustomerNotificationService. Menuju/tiba/pemeriksaan/perbaikan/selesai_servis otomatis membuat notifikasi customer. Selesai_servis yang unpaid juga memunculkan tagihan tersedia. Schema/service notifikasi tidak diubah. Semua event berada dalam transaksi workflow.
12. **Customer reflection:** dashboard/detail/notifikasi membaca status, mekanik, hasil pemeriksaan, catatan dan timeline yang sama dari DB. Pembaruan terlihat pada request/muat ulang berikutnya; tidak menambahkan websocket atau polling. Detail pelanggan menampilkan Bayar Sekarang setelah selesai_servis jika masih unpaid.
13. **Concurrency:** transaksi dengan retry deadlock 3, lock urut servis -> user mekanik -> penugasan, selaras dengan lock admin assignment. Guard dievaluasi ulang setelah lock. Double accept/transition ditolak dengan 422; tidak ada duplicate riwayat/notifikasi. Penyelesaian assignment ikut rollback jika transaksi gagal.
14. **Laravel:** full suite **179 tests, 1743 assertions PASS** (18.615 detik). Termasuk 26 test mekanik/228 assertions: role/ownership/inactive/superseded, accept/retry, seluruh transisi valid/invalid, inspeksi/catatan/escaping, stats/search/filter/pagination, map/read-only sparepart, customer reflection, dan rollback. Customer/admin regression tetap lulus.
15. **JavaScript:** seluruh **50 tests PASS**. Workspace mekanik menggunakan native form/navigation, sehingga tidak menambah script mekanik atau mengubah behavior loader/map.
16. **Production build:** **PASS**, Vite 7.3.6, 68 modules, 2.94 detik. Generator ikon existing tetap sama; menggunakan ikon Lucide lokal yang sudah tersedia.
17. **HTTP:** `tools/verify-mechanic-workflow.php --run` memverifikasi nginx/FPM/MySQL melalui login normal akun fixture role mekanik, customer dan mekanik lain. Assignment fixture dibuat melalui AdminServiceManagementService existing. Rincian akhir dicatat di bawah.
18. **Fixture/DB:** alat audit opt-in membuat empat user, satu kendaraan, dua servis/detail dan dua assignment bertanda unik; semua dibersihkan dalam finally termasuk timeline, notifikasi dan session. Tidak membayar transaksi baseline, tidak mengubah stok/harga existing. ID auto-increment dapat maju akibat fixture.
19. **Visual:** browser skill dicoba ke URL dashboard mekanik; hasil `No browser is available`. Visual browser verification belum dilakukan karena browser tidak tersedia. Responsive disiapkan melalui sidebar desktop, layout stack <=760px, grid/detail stack <=1150px, tombol mobile lebar penuh, wrapping dan map read-only existing; tidak mengklaim screenshot atau inspeksi pixel browser.
20. **Batas scope:** tidak reseed, truncate, commit/push, perubahan role mapping, payment simulation, invoice, schema notifikasi, approval logic, map pricing, loader, vehicle icon system, profile schema, landing/customer/admin redesign.

**Aturan selesai:** mekanik menutup pekerjaan pada `selesai_servis`, sekaligus set penugasan.status=selesai dan tanggal_selesai pada servis/penugasan. Ini melepaskan kapasitas tugas aktif mekanik. Servis tetap `selesai_servis`; status_pembayaran tidak diubah. `selesai` adalah penutupan transaksi terpisah; tidak tersedia aksi mekanik menuju selesai bahkan jika sudah dibayar, mengikuti requirement action state read-only pada selesai_servis. Flow pembayaran existing juga tidak diubah. Cash confirmation dan full sparepart usage/recalculation tetap di luar scope.

**Lokasi:** reuse resources/js/location-map.js + readonly renderer/Leaflet existing, pin/koordinat dari snapshot order. Alamat dan patokan booking existing disimpan gabungan pada alamat_lokasi, ditampilkan utuh; tidak menambah schema alamat terpisah. Buka di Maps menggunakan lat/lon dan target=_blank, rel=noopener noreferrer. Tidak geocode ulang atau menghitung ulang ongkos. Kontak memakai tel terfilter.

**File dibuat:** app/Services/MechanicTaskService.php; app/Http/Controllers/MechanicTaskController.php; resources/views/layouts/mechanic.blade.php; resources/views/mechanic/index.blade.php; resources/views/mechanic/show.blade.php; public/css/mechanic-workspace.css; tests/Feature/MechanicTaskTest.php; tools/verify-mechanic-workflow.php; laporan ini. File existing yang diedit untuk task ini hanya routes/web.php untuk route mekanik. Perubahan dari task sebelumnya tetap dipertahankan.


## Hasil HTTP dan cleanup final

**PASS.** Login GET /login 200, POST /login 302. Dashboard, list tugas, detail panggilan, dan detail tugas selesai 200. Terima tugas 302, ulang accept 422. Update sebelum accept dan skip status 422. Dua request menuju_lokasi bersamaan menghasilkan **[302, 422]**, tepat satu event perjalanan. Transisi tiba/pemeriksaan/simpan pemeriksaan/perbaikan/selesai_servis 302; perbaikan tanpa hasil pemeriksaan 422; penyelesaian ulang 422. Bengkel menolak perjalanan 422 dan menerima langsung pemeriksaan 302.

Customer detail pesanan, notifikasi, dan dashboard semuanya 200. Hasil pemeriksaan dan catatan fixture, nama mekanik, timeline selesai, Bayar Sekarang dan Pembayaran tersedia ditemukan di response DB aktual. Mekanik lain tidak melihat tugas di dashboard; GET detail, POST accept, dan PATCH update tugas asing semuanya 404. Tidak ada 500/502 pada audit ini.

Fixture yang dibuat: 4 users, 1 kendaraan, 2 servis, 2 detail_servis, 2 penugasan, 12 timeline, 11 notifikasi, **0 pembayaran**. Seluruhnya dibersihkan otomatis; output fixtures_removed=true.

| Tabel | Sebelum | Sesudah cleanup |
| --- | ---: | ---: |
| users | 8 | 8 |
| kendaraan | 6 | 6 |
| layanan | 14 | 14 |
| sparepart | 15 | 15 |
| servis | 9 | 9 |
| detail_servis | 15 | 15 |
| pembayaran | 4 | 4 |
| penugasan_mekanik | 6 | 6 |
| riwayat_status | 40 | 40 |
| notifikasi | 43 | 43 |

Tidak ada perubahan jumlah baseline atau pembayaran/harga/stok baseline. git diff --check lulus. Workspace mekanik siap digunakan secara fungsional; batas verifikasi visual browser tetap berlaku.

Finishing Midtrans sesudah tahap ini tidak mengubah UI/workflow sparepart. Baseline sparepart tetap 15; hasil pembayaran dan audit DB terbaru tercatat di [laporan final Midtrans/sparepart](midtrans-sandbox-integration-2026-09-14.md). Cash tetap pending dan transaksi Midtrans nyata belum diuji karena key sandbox belum tersedia.

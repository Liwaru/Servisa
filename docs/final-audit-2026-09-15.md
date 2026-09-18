# Final absolute verification — 18 September 2026

**FINAL VERDICT: NOT YET 100%.**

**Status: B. FUNCTIONALLY COMPLETE BUT MANUAL CHECK REMAINS.**

Bagian ini menggantikan status audit historis di bawah. Flow operasional yang diuji berhasil, tetapi settlement Midtrans nyata, pemeriksaan browser dan layout cetak/Office belum dibuktikan. Tidak ada klaim bahwa test suite membuktikan seluruh aplikasi 100%. Satu celah penyimpanan foto ditemukan dan diperbaiki pada audit ini.

## AREA | STATUS | AUTOMATED | MANUAL | NOTES

`COMPLETE` pada tabel berarti pemeriksaan fungsional yang disebutkan lulus; bukan sertifikasi semua kemungkinan input, seluruh browser, atau kesiapan deployment production.

| AREA | STATUS | AUTOMATED | MANUAL | NOTES |
| --- | --- | --- | --- | --- |
| Public | NEEDS MANUAL CHECK | Landing/login/register/bantuan HTTP; asset scan | Desktop/mobile; konten kebijakan resmi | Pemberitahuan kebijakan versi presentasi masih aktif, tidak dibuatkan konten legal fiktif |
| Auth | COMPLETE | Register/login/logout/remember/disabled/wrong password/role matrix; registrasi HTTP nyata; CSRF 419 | UX browser/session expiry | Level 1/2/3/4 dan ownership dites; guest access ditolak |
| Customer | FIXED | HTTP register, profil, lokasi, kendaraan, booking, cash, invoice, riwayat/notifikasi; regresi foto | Desktop/mobile | Foto baru privat; DB nyata dengan fixture terisolasi |
| Vehicle | COMPLETE | Ownership, plate unik, motor/mobil, compatibility, validasi; create/edit HTTP | Logo/tampilan | Model hasil edit dibaca kembali dari DB |
| Booking | COMPLETE | Bengkel/panggilan HTTP; multi-service/limit/radius/fee/rollback tests | Interaksi browser; duplicate-submit serentak belum diukur ulang | Total server-side; bukan total dari request |
| Location | NEEDS MANUAL CHECK | Quote/save lokasi HTTP; JS zoom/drag config; radius/fee/reverse-geocode mock tests | Gesture nyata, geolocation permission, reverse-geocode provider live | Tidak ada browser tersedia |
| Admin | COMPLETE | Approve/reject/assign/cash HTTP; duplicate assignment dan capacity race | Desktop/mobile | Race mendapat [302,422], fixture bersih |
| Mechanic | COMPLETE | Bengkel/panggilan, notes, urutan status, own-task, concurrent transition HTTP | Peta/visual | Tidak boleh skip status atau akses tugas mekanik lain |
| Sparepart | COMPLETE | Add/increase/decrease/remove, snapshot, inactive/incompatible, rollback tests; MySQL last-stock/restore race | Tampilan | Dua order memperebutkan stok satu; tidak oversell/double restore |
| Cash Payment | COMPLETE | Dua flow penuh sampai invoice; duplicate/concurrent confirm [302,422]; wrong role | Tampilan | Satu riwayat completion dan satu notifikasi payment; elektronik tidak dapat dikonfirmasi manual |
| Midtrans | NEEDS MANUAL CHECK | Snap Sandbox Rp10.000 nyata + Get Status; mapping/signature/retry/amount/idempotence mock tests | Simulator settlement, webhook delivery, retry nyata, concurrent remote requests | Token diterima; NO_PAYMENT_METHOD_SELECTED; belum paid |
| Invoice | NEEDS MANUAL CHECK | Invoice cash nyata; owner-only/unpaid/totals/channel/date tests | Layout print | Pending 404, lunas 200; sparepart snapshot tampil |
| Notification | COMPLETE | Event/badge/read/all/ownership/dedup tests; HTTP workflow menciptakan event | Bell/topbar visual | Bukan data notifikasi palsu yang dipresentasikan sebagai hasil payment |
| Owner | COMPLETE | Dashboard empat periode, tiga laporan dan export HTTP | Desktop/mobile | Semua 200, role owner-only |
| Reports | COMPLETE | Shared filter/query consistency, summary/table/chart/export tests | Tata letak | Revenue hanya payment sukses valid, simulasi dikecualikan |
| Charts | NEEDS MANUAL CHECK | 30 hari/12 minggu/12 bulan/5 tahun, WIB/zero buckets dan JS tests; data HTML nyata | Canvas/responsive/console | Grafik browser belum dilihat |
| Export | NEEDS MANUAL CHECK | 3 Print + 3 XLSX + 3 DOCX nyata; MIME/ZIP/XML; filter/search regression | Word/Excel/print layout | File temporary dibersihkan; valid struktur tidak disamakan dengan valid visual |
| Loader | NEEDS MANUAL CHECK | 63 JS suite mencakup minimum 800ms/fade 200ms, failure/race/bfcache | Navigasi dan tampilan browser nyata | Tidak ada delay buatan backend |
| Security | FIXED | Private photo regression + HTTP owner/anonymous/static; auth/ownership/upload/payment tests; secret scan | Production configuration | Runtime tetap local/debug sesuai larangan ubah .env |
| Database | COMPLETE | 11 fingerprint identik; orphan/duplikasi/stok/9 consistency checks nol | — | Tidak reseed/truncate/migrate:fresh DB utama |
| Docker | COMPLETE | Compose config, app/db healthy, web running, localhost:8000 200; migrate/cache | — | Relative mounts, tidak hardcoded Windows path |
| Performance | COMPLETE | TTFB real HTTP dicatat di bawah; bounded query regressions | Benchmark produksi belum dilakukan | Windows bind mount; bukan SLA atau bukti bug aplikasi |
| GitHub | COMPLETE | Diff check, env hash, active-key scan worktree/history; README diperbarui | Review perubahan existing sebelum publikasi | Tidak stage/commit/push; credential demo memang terdokumentasi |

## Bug ditemukan dan diperbaiki pada audit ini

**Akses langsung foto profil melalui storage publik.** Upload sebelumnya disimpan pada disk `public`, walaupun endpoint `/dashboard/pelanggan/profil/foto` hanya melayani pemilik. Mengaktifkan `storage:link` seperti panduan instalasi dapat mengekspos file lewat URL statis dan melewati otorisasi Laravel. Ini adalah temuan source/config; tidak ada klaim bahwa foto baseline telah diakses pihak lain.

Perbaikan: foto baru disimpan pada disk `local` privat; accessor dan controller membaca disk privat lebih dahulu. Foto lama tetap kompatibel tanpa memindahkan/mengubah data baseline. Nginx memblokir prefix `/storage/profile-photos/`, dan Apache memiliki aturan penolakan setara. Penggantian foto menghapus file lama pada disk yang benar. Konfigurasi Nginx lulus `nginx -t` dan sudah reload. Server lain perlu menerapkan aturan setara untuk foto legacy; aturan Apache diperiksa source, tidak dijalankan pada Apache.

Regresi: **18 tests / 172 assertions PASS**, termasuk satu tes baru legacy-to-private. HTTP nyata: upload 302, owner read 200, anonymous read 401, direct public URL 404. File PNG fixture yang benar-benar diletakkan pada lokasi URL publik legacy juga mendapat 404. Seluruh file/user/session fixture tersebut dibersihkan.

## Test results dan batas urutan pengujian

- **Full Laravel dijalankan satu kali:** 272 tests, 2.894 assertions, 0 failures, 0 errors, 0 skipped; 73,494 detik. Migration dari kosong dan semua intended demo seeders dua kali lulus pada SQLite in-memory, bukan DB utama.
- Celah foto ditemukan **setelah** full run itu. Setelah perbaikan, dua kelas profil dijalankan terarah: hasil akhir 18 tests / 172 assertions PASS. Run terarah pertama menemukan masalah umur temporary file pada tes baru; fixture tes diperbaiki sebelum retest lulus. Full suite tidak diulang sesuai permintaan. Karena itu tidak diklaim bahwa 273 tes pada kode final telah lulus dalam satu full run.
- **Full JS:** 63 tests, 63 pass, 0 failures, 0 skipped. Upaya awal terblokir `spawn EPERM` sebelum worker tes berjalan; eksekusi dengan izin subprocess lulus.
- **Build:** PASS, Vite 7.3.6, 72 modules, 7,65 detik. Upaya sandbox awal terblokir esbuild `spawn EPERM`; build aktual dengan izin subprocess berhasil. Perbaikan setelah build hanya PHP/server config/test/docs, tanpa perubahan frontend.
- **Main E2E:** 43 respons halaman HTML (termasuk kunjungan berulang), 43 aset yang dirujuk, seluruh expected HTTP status lulus; 0 unexpected 500/502. Scan seluruh direktori aset publik: **59 aset, 0 failures**. Storage upload bukan bagian asset enumeration.
- **Final internal-link crawl:** 67 pemeriksaan URL halaman/export yang ditemukan dari anchor public dan keempat role, 0 failures/broken links, sesudah build/cache dan perbaikan foto. Ini cakupan link pada data baseline saat audit, bukan semua kombinasi filter atau resource yang mungkin dibuat kelak. Session audit dibersihkan.
- **Owner:** empat group dashboard, tiga laporan, tiga Print, tiga XLSX, tiga DOCX lulus 200. ZIP OOXML dan XML wajib valid; temp export/cookie/user dibersihkan.
- **Concurrency MySQL nyata:** cash bengkel/panggilan, stok terakhir, cancel/restore, duplicate assignment, slot kapasitas terakhir, dan mechanic transition lulus; pasangan mutation [302,422]. Duplicate webhook/electronic request dilindungi reservation/locks dan diverifikasi mock/sequential tests; dua-worker remote Midtrans dan simultaneous duplicate booking belum dibuktikan ulang pada run ini.
- Log lokal tersimpan di `storage/logs/absolute-*.log`, JUnit di `storage/logs/absolute-audit-phpunit.xml`; semuanya ignored. Bukti permanen tanpa row pribadi: [baseline awal](absolute-audit-before-2026-09-18.json) dan [baseline akhir](absolute-audit-after-2026-09-18.json).

## Real end-to-end dan Midtrans

Customer dibuat melalui register HTTP, login dengan CSRF, profil/lokasi disimpan dan dibaca kembali dari DB, kendaraan dibuat/diedit. Booking bengkel dan panggilan masing-masing diproses admin, diterima mekanik, mengikuti tahapan pemeriksaan/perbaikan dan penggunaan sparepart sampai selesai_servis. Customer memilih cash; payment tetap pending, admin mengonfirmasi, servis paid/selesai, invoice tersedia, history/notifikasi tercipta. Salah role dan mutasi stok setelah final ditolak.

Snap Sandbox nyata **Rp10.000** berhasil dibuat menggunakan data sintetis melalui service aplikasi. Get Status menunjukkan **NO_PAYMENT_METHOD_SELECTED**, payment lokal tetap `menunggu`. Tidak memakai uang asli dan tidak memalsukan status paid. Fixture lokal dibersihkan dan fingerprint identik; satu sesi unpaid remote Sandbox tetap tercipta. Token, key dan payload pelanggan tidak dicetak ke laporan.

**Belum diverifikasi nyata:** memilih metode Snap, simulator settlement, refresh backend setelah paid, webhook delivery, invoice/notifikasi hasil settlement remote, expiry/retry remote. Karena browser discovery mengembalikan `No browser is available` dan daftar `[]`, UI tersebut tidak dapat dijalankan di sesi ini. Tidak membuka tunnel. Mock tidak dianggap pengganti settlement nyata.

## Database, route, cache, security

50 route definitions, tanpa duplicate name. Source routes diperiksa untuk public/auth/customer/admin/mechanic/owner/payment/notification/export/webhook: dashboard memakai auth + satu role; mutasi ber-ID dilindungi ownership. Webhook sengaja public dan exempt CSRF, dengan signature + authoritative backend status. Route GET/PUT storage Laravel memakai signed URL; foto legacy diblokir lebih awal oleh web server. Request login tanpa CSRF nyata menghasilkan 419.

Baseline awal/akhir identik untuk users 8, kendaraan 6, layanan 14, sparepart 15, servis 9, detail_servis 15, pembayaran 4, penugasan_mekanik 6, riwayat_status 40, notifikasi 43, midtrans_payment_attempts 0. Fingerprint membandingkan seluruh isi baris, bukan jumlah saja. Sequence ID dapat meningkat akibat fixture. Sesi/cache runtime tidak termasuk business fingerprint.

Orphan FK, duplicate payment/notification event/attempt order/plate/active assignment dan negative stock semuanya **0**. Sembilan pemeriksaan konsistensi bernilai **0**: finished unpaid, success tanpa final service, cash success tanpa receiver, cancelled reserved stock, completed assignment pada tahap awal, line subtotal mismatch, service total mismatch, paid tanpa payment success, vehicle/customer mismatch.

`migrate:status`: 12 migrations Ran. `php artisan migrate`: **Nothing to migrate**. `optimize:clear`, config cache, route cache, view cache semuanya PASS; inventory akhir config_cached/routes_cached true. Auto-review awal menolak gabungan migrate/cache karena dianggap belum diotorisasi; setelah bukti read-only dan rujukan eksplisit butir 30/32 permintaan diberikan, operasi diizinkan dan berhasil. Tidak ada blokir izin yang tersisa untuk langkah tersebut.

`.env` SHA-256 awal/akhir diperiksa, tidak diedit. Runtime masih `APP_ENV=local`, `APP_DEBUG=true`; audit ini bukan persetujuan deployment publik. Scan 348 file tracked/nonignored pada tahap source review dan reachable Git patch history tidak menemukan nilai APP_KEY/Server Key/Client Key aktif. Password default Compose/seeder adalah credential demo yang sengaja didokumentasikan, bukan jaminan tidak ada semua jenis credential dalam source. Tidak ditemukan debug `dd/dump/var_dump/console.log` aktif pada flow yang diperiksa.

Placeholder yang memang ada: pemberitahuan kebijakan landing versi presentasi, bantuan reset email otomatis yang belum disediakan, dan pesan batas reassignment/refund. Fallback data kosong bukan fitur dummy. Tidak menambah fitur/konten kebijakan baru untuk menyembunyikan batas ini.

`git diff --check` PASS; lint seluruh PHP yang diubah pada audit ini PASS; tidak ditemukan merge-conflict marker. Status akhir 46 modified dan 110 untracked entries, termasuk banyak pekerjaan existing sebelum audit, dengan 0 staged. Tidak stage/commit/push. Tool baru `verify-private-profile.php` dan `verify-internal-links.php` adalah audit CLI opt-in yang didokumentasikan, bukan route debug atau fixture yang tertinggal.

## Performance dan manual checks remaining

TTFB berikut sampel pertama dari E2E setelah build/cache, bukan rata-rata benchmark produksi:

| Halaman | TTFB |
| --- | ---: |
| Landing | 7.620 ms |
| Login | 5.647 ms |
| Customer dashboard | 4.419 ms |
| Admin dashboard | 3.458 ms |
| Mechanic dashboard | 2.751 ms |
| Owner dashboard | 3.215 ms |

Sampel login berulang 471–5.647 ms. Host localhost:8000 juga lulus HTTP 200. Bind mount Windows menunjukkan variasi besar; audit tidak memvonisnya sebagai bug aplikasi. Query regressions bounded: admin 4/10, customer list/detail 25/24, owner dashboard/revenue/customer 11/4/8, service report 5.

Manual/coverage yang tetap tersisa: seluruh visual desktop/mobile, overflow/spacing/sidebar/modal, peta/gesture/geolocation/provider live, Chart.js rendering, browser console/network, loader secara visual, Snap simulator/settlement/webhook nyata, serta layout Office dan print. Validasi OOXML tidak membuktikan layout. Tidak ada screenshot browser/Office yang diklaim sebagai bukti.

---

# Histori: Final full-system audit — 15 September 2026

Bagian ini adalah hasil audit terbaru atas 42 butir permintaan. Catatan implementasi/audit sebelumnya di bawah dipertahankan sebagai histori. **Tidak diklaim 100% siap produksi:** pemeriksaan visual/console, settlement/webhook Sandbox dan konfigurasi publik masih perlu verifikasi manual.

## MODULE | STATUS | VERIFIED BY | NOTES

| MODULE | STATUS | VERIFIED BY | NOTES |
| --- | --- | --- | --- |
| Public | NEEDS MANUAL CHECK | HTTP landing/login/register/bantuan 200, asset scan | Visual belum tersedia; dokumen kebijakan landing masih pemberitahuan versi presentasi |
| Auth | FIXED | AuthenticationTest, FullSystemAuditTest, HTTP login/logout guard | Akun nonaktif pada sesi lama kini 403; intended URL dibatasi origin/role; remember-cookie restore diuji |
| Customer | COMPLETE | Customer* feature tests, HTTP seluruh section | Data DB, profil/foto/lokasi, riwayat, read/unread/mark-all; perubahan cash message diperbaiki |
| Vehicle | COMPLETE | CustomerDashboardTest, VehicleIconsTest, booking tests | Ownership, mobil/motor, unique plate, edit dan fallback logo; tidak ada route delete kendaraan |
| Booking | COMPLETE | CustomerBookingTest, MechanicCallTest, E2E bengkel/panggilan | Multi-service, jadwal, snapshot, atomic rollback, limit aktif, history/notifikasi |
| Location | FIXED | location-picker JS + MechanicCallTest, source adapter | Wheel zoom editable sebelumnya false, kini aktif; readonly tetap noninteraktif; visual peta manual |
| Admin | COMPLETE | AdminServiceManagementTest, CashSparepartTest, HTTP | Approval/reject/assignment/capacity, cash pending/detail/confirm, concurrency |
| Mechanic | COMPLETE | MechanicTaskTest, E2E dua jenis servis | Ownership/latest assignment, accepted task, urutan status, notes, kontak/map readonly |
| Sparepart | COMPLETE | CashSparepartTest, dua-worker MySQL HTTP race | Stock delta/restore/snapshot/total; stok 1 hanya satu berhasil, readonly final |
| Cash Payment | COMPLETE | Tests + HTTP concurrent confirm | Pending tetap unpaid, satu confirm, invoice/history/notifikasi, nominal server-side |
| Midtrans | NEEDS MANUAL CHECK | MidtransPaymentTest + real Snap Sandbox create/Get Status | Snap nyata berhasil Rp10.000; belum pilih metode, belum settlement/webhook; nama item kini snapshot |
| Invoice | COMPLETE | CustomerAccountTest/CashSparepartTest, invoice HTTP 200/404 | Ownership, sukses wajib, layanan/sparepart/fee/total/metode/channel/tanggal; print visual manual |
| Notification | FIXED | Shared icon mapping test, account tests, cash/admin regressions | Event-specific Lucide sama pada bell/list/dashboard; cancellation assigned work tidak lagi bertajuk penolakan |
| Owner | COMPLETE | OwnerReportTest + HTTP dashboard/empat periode | Data aktual, role 4 read-only; recent services/payments |
| Reports | COMPLETE | OwnerReportTest, HTTP tiga laporan | Summary/table/chart/export reuse rule dan filter sama; revenue hanya pembayaran sah |
| Charts | COMPLETE | OwnerReportTest, owner-reports JS, HTTP empat group | 30 hari/12 minggu/12 bulan/5 tahun, zero buckets/WIB; visual belum diverifikasi |
| Export | NEEDS MANUAL CHECK | HTTP Print/XLSX/DOCX, OOXML parse, regression export | Tiga format valid, filter/search/filename/cleanup lulus; layout Word/cetak belum dilihat |
| Loader | COMPLETE | 15 fake-clock JS tests, source, HTTP aset | 800 ms + fade 200 ms, request langsung, bfcache/reduced motion/safety; visual manual |
| Docker | COMPLETE | compose ps, migrate, cache commands, HTTP | app/db healthy, web aktif; Nothing to migrate; config/route/view cache berhasil |
| Security | FIXED | Role matrix/disabled session, upload/ownership/payment tests, HTTP CSRF/storage | Bug sesi/redirect diperbaiki. Runtime tetap APP_ENV=local, APP_DEBUG=true; bukan konfigurasi rilis publik |
| GitHub readiness | COMPLETE | git status/diff --check, actual-secret scan, README | Tidak staging/commit/push; batas manual dan mode local didokumentasikan |

## Bug yang ditemukan dan diperbaiki

1. `EnsureUserHasLevel` hanya memeriksa level: sesi lama pelanggan/admin/pemilik yang akunnya dinonaktifkan masih bisa mengakses route. Middleware sekarang menolak akun nonaktif sebelum controller, termasuk mutasi.
2. Login mengikuti intended URL role lain sehingga dapat berakhir pada halaman forbidden. Redirect sekarang hanya mempertahankan URL satu origin dalam prefix role pengguna; tujuan lain kembali ke dashboard role. Remember-me tetap berfungsi dan diuji tanpa sesi menggunakan recaller cookie.
3. Leaflet editable mematikan `scrollWheelZoom`. Sekarang mengikuti `!readonly`, konsisten dengan kontrol zoom, touch, drag, keyboard dan double-click. Mini map readonly tetap tidak berubah.
4. Ikon notifikasi list/bell/dashboard memakai mapping berbeda dan mayoritas event generic. Accessor `Notifikasi::icon` menjadi satu mapping Lucide untuk booking, accepted, assigned, travel, arrival, inspection, repair, billing, paid, finished dan cancelled; semua SVG tersedia.
5. Nama item Snap mengambil nama master sparepart, sementara invoice sudah memakai snapshot. Payload sekarang memprioritaskan `nama_sparepart_snapshot`; regression mempertahankan nama/harga historis setelah master berubah.
6. Pesan setelah customer memilih cash masih menyebut admin/mekanik. Kini hanya menyebut admin sesuai otorisasi konfirmasi.
7. Pembatalan pekerjaan yang sudah ditugaskan mendapat judul **Pesanan ditolak**. Kini hanya penolakan sebelum assignment memakai judul tersebut; assigned work memakai **Pesanan servis dibatalkan**. Tidak mengubah notifikasi baseline historis.

Tidak menambah fitur operasional, redesign, mengubah role mapping, reseed/truncate/migrate:fresh DB utama, atau mengubah `.env`.

## Route, auth, API/internal

**50 route definitions** diinventarisasi lengkap dalam [inventaris awal](full-system-inventory-2026-09-15.json) dan [inventaris akhir](full-system-inventory-final-2026-09-15.json), berisi method, URI, name, middleware, schema/index/FK dan fingerprint baseline. Route parameter section/type/format mencakup beberapa halaman sehingga jumlah definisi bukan jumlah layar.

| Kelompok utama | Jumlah |
| --- | ---: |
| public | 7 |
| customer | 12 |
| admin | 7 |
| mechanic | 8 |
| owner | 2 |
| payment | 7 |
| notification | 3 |
| export | 1 |
| internal | 3 |

Pengelompokan notification mencakup webhook Midtrans; otorisasi tetap dilihat per route, bukan label kelompok. Tidak ada nama route duplicate. Alias `/dashboard`/pelanggan dan dashboard/list admin/mekanik memang memakai handler yang sama untuk navigasi existing, bukan collision method/URI. Semua route dashboard punya auth dan tepat satu level middleware. Endpoint sensitif ber-ID memakai ownership/role pada controller/service.

Webhook public merupakan pengecualian CSRF yang disengaja; signature dan authoritative Get Status diverifikasi backend. Dua route storage framework GET/PUT tidak mempunyai middleware auth pada inventory, tetapi `ServeFile`/`ReceiveFile` memverifikasi signed URL di handler (private disk), bukan akses terbuka. HTTP unsigned GET storage menghasilkan 403. `/up` adalah health public. POST login tanpa token CSRF menghasilkan 419. Tidak ada route debug sementara.

## Bukti pengujian dan HTTP

- **Full Laravel dijalankan sekali:** 272 tests, 2.893 assertions, 271 pass dan 1 failure. Failure berasal dari tes profil lama yang mengharapkan akun nonaktif mendapat 200, bertentangan dengan perbaikan keamanan sesi. Ekspektasi diganti 403, kemudian **retest 1 test / 1 assertion PASS**. Full suite tidak diulang sesuai instruksi. Tidak mengklaim satu full run seluruhnya green.
- Setelah koreksi judul cancellation, regresi terarah admin/cash/sparepart: **62 tests / 393 assertions PASS**. Ini retest bagian terdampak, bukan tambahan jumlah test unik di atas 272.
- Full JS sekali: **63 tests PASS**, termasuk 15 loader dan tes baru opsi interaksi peta.
- Production build sekali: **PASS**, 72 modules, 39,80 detik pada runtime audit ini. Tidak ada artificial backend delay.
- E2E HTTP setelah config/route/view cache: **42 halaman HTML + 43 aset PASS**; aksi sah 302, halaman 200, salah role 403, invoice pending 404, invalid/duplicate mutation 422. Tidak 500/502.
- Cash race pada bengkel dan panggilan: [302,422], satu completion history dan satu payment notification, invoice memuat sparepart.
- Dua servis/dua mekanik memperebutkan stok 1: [302,422], stok tidak negatif. Dua cancel bersamaan: [302,422], restore tepat satu kali.
- Scan semua file aset di direktori publik images/css/js/vendor/build/icons: **59 aset, seluruh HTTP 200**, termasuk bundle Leaflet, Chart.js, logo, Wrench.json. Storage unggahan pengguna sengaja tidak dienumerasi.
- Owner HTTP terpisah: empat group dashboard, tiga laporan, tiga Print, tiga XLSX, tiga DOCX PASS 200; MIME dan OOXML valid, temp download/cookie bersih. Akun sementara dihapus.
- `git diff --check` dan lint PHP alat audit lulus.

## Database, migration dan performance

`docker compose exec -T app php artisan migrate` menghasilkan **Nothing to migrate**. Migration-from-zero dan demo seeder repeatability dijalankan hanya oleh tests pada SQLite :memory: dengan config/route cache test terpisah. Tidak menyentuh seed DB MySQL utama.

| Tabel | Sebelum | Setelah seluruh cleanup |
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
| midtrans_payment_attempts | 0 | 0 |

Fingerprint seluruh baris identik awal/akhir. Seluruh FK orphan count **0**; duplicate payment/service, notification key, attempt order ID, plate, active assignment **0**; negative stock **0**. Line subtotal mismatch, service total mismatch, paid-without-success, vehicle/customer mismatch **0**. Tidak diperlukan perbaikan data baseline. Sequence ID dapat maju karena fixture sementara.

N+1 regression: customer dashboard bounded; customer order list/detail 25/24, admin list/detail 4/10, owner dashboard/revenue/customer 11/4/8 dan report servis 5 query, tidak bertambah linear dengan row tambahan. Relasi mekanik eager loaded; katalog sparepart satu query hanya pada tahap editable. Tidak ditemukan N+1 jelas yang memerlukan refactor. TTFB Windows bind mount bervariasi sekitar 0,05–6 detik pada audit; bukan bukti SLA produksi.

Config cache, route cache dan view cache berhasil dibangun. Smoke memakai route terbaru sesudah cache, tanpa stale route. README mengingatkan refresh cache setelah perubahan source/config. Cache/artefak build tetap ignored.

## Midtrans Sandbox aktual

Readiness: sandbox-only, kedua key terisi, nilainya tidak dicetak. `tools/verify-midtrans-live-sandbox.php --run` memakai service Snap aplikasi dengan data customer sintetis dan tagihan **Rp10.000**, tanpa data pelanggan baseline. **Snap creation nyata berhasil**, token diterima tetapi tidak dicetak/disimpan di laporan. Get Status menghasilkan no payment method selected; payment lokal tetap menunggu.

Kondisi ini sesuai [dokumentasi status Snap Midtrans](https://docs.midtrans.com/docs/transaction-status-cycle): sebelum pengguna memilih metode pada Snap, Core Get Status dapat mengembalikan 404. Tidak dipaksakan menjadi gagal/lunas. Tidak menggunakan uang asli. Sesi Snap unpaid tercipta di merchant Sandbox; fixture DB lokal dihapus dan fingerprint kembali identik. Audit tidak mengklaim menghapus record remote tersebut.

**Belum teruji nyata:** memilih metode via Snap UI, settlement/paid, webhook merchant ke localhost, retry setelah expiry nyata. Browser tidak tersedia dan tunnel tidak disediakan; tidak membuka tunnel baru. Mapping success/failed/retry/signature/amount/identity/idempotence tetap diverifikasi melalui mock API tests. Transaksi ini membuktikan akses Snap/Get Status, bukan keberhasilan pembayaran end-to-end sampai lunas.

## Security, placeholder dan batas manual

Source review mencakup whitelist validated profile/vehicle fields, ownership, role matrix, private invoice/photo handler, upload MIME/2 MB/path/old file cleanup, escaped Blade, report search bindings/whitelist, OOXML formula escaping, payment server-side amounts dan unsafe redirect guards. Tidak ditemukan actual Server Key/Client Key/APP_KEY pada **346 file** tracked/nonignored yang discan. `.env` hash awal/akhir sama dan ignored. Secret scan bukan jaminan semua jenis secret arbitrer.

Runtime existing masih **APP_ENV=local dan APP_DEBUG=true**. `.env` tidak diubah sesuai instruksi. Tests non-debug memastikan error tidak membocorkan stack; runtime ini belum boleh dipublikasikan sebagai deployment production. Konfigurasi debug/HTTPS/credential production perlu disiapkan sebelum rilis.

Pencarian placeholder/debug menemukan batas existing yang jujur: kebijakan resmi landing belum diisi, reset email otomatis tidak ada, reassignment/refund belum tersedia. Tidak membuat implementasi palsu atau konten legal baru. Tidak ada simulasi pembayaran aktif, tombol frontend langsung menandai lunas, dd/var_dump/console.log/debug route pada flow operasional yang diperiksa. Alat `tools/verify-*` adalah audit CLI opt-in yang terdokumentasi, bukan endpoint sementara.

Browser connection dan discovery menghasilkan **No browser is available / []**. Karena itu desktop/mobile, overflow/spacing, gesture peta aktual, icon visual, console/network browser, dan layout cetak/Word **NEEDS MANUAL CHECK**. Unit/source/HTTP tidak dipresentasikan sebagai bukti visual.

Git status akhir: **42 modified, 106 untracked entries, 0 staged**, mencakup pekerjaan lama dan audit ini; tidak ada commit atau push. README dan inventaris route/schema diperbarui. Seluruh fixture lokal bersih; `.env` dan data baseline dipertahankan.

---

# Histori finalisasi sebelumnya

# Finalisasi cash, sparepart dan loader — 15 September 2026

## Hasil final terbaru

Tiga fokus finalisasi sudah diimplementasikan dan diverifikasi. Bagian **Arsip QA sebelum implementasi** di bawah merupakan catatan historis; status gap cash/sparepart dan key kosong di sana telah digantikan oleh hasil terbaru ini.

| Area | Status fungsional | Bukti / batas |
| --- | --- | --- |
| Customer | COMPLETE | Detail sparepart, pembayaran, invoice dan notifikasi terotorisasi |
| Admin | COMPLETE | Daftar cash pending, konfirmasi aktual, pembatalan pekerjaan sebelum final |
| Mechanic | COMPLETE | Sparepart tugas sendiri pada pemeriksaan/perbaikan; selesai menjadi read-only |
| Owner | COMPLETE | Dashboard dan tiga laporan HTTP 200; regression tetap lulus |
| Payment | COMPLETE | Cash aktual selesai; Midtrans mock lulus, transaksi Sandbox nyata belum diuji |
| Sparepart | COMPLETE | Snapshot, stock delta, restore dan concurrency MySQL lulus |
| Reports | COMPLETE | Regresi filter, query, agregasi dan otorisasi lulus |
| Export | COMPLETE | Regresi Print/XLSX/DOCX lulus; visual Word/print aktual belum diperiksa |
| Notification | COMPLETE | Pembayaran Berhasil dan timeline penyelesaian, tanpa duplikasi |
| Loader | COMPLETE | Minimum 800 ms + fade 200 ms, fake-clock tests lulus; visual manual belum diperiksa |
| Docker | COMPLETE | app/db healthy, web aktif; migration additive diterapkan |
| GitHub readiness | COMPLETE | Source/docs siap review; tidak staging/commit/push |

COMPLETE berarti fungsi dalam lingkup permintaan ini sudah diverifikasi, bukan klaim pemeriksaan visual atau kesiapan produksi publik.

## Cash confirmation

Menu **Pembayaran Tunai Menunggu** tersedia pada admin dengan kode servis, pelanggan, kendaraan, mekanik, jumlah, tanggal pengajuan, status, detail dan konfirmasi. Customer memilih cash tetap menghasilkan payment menunggu dan servis selesai_servis/belum_dibayar.

`AdminCashPaymentService` memakai transaction dengan lock servis lalu payment. Hanya admin aktif level 3, cash/channel cash pending, nominal positif sesuai total final, servis selesai_servis/belum_dibayar dan belum dikonfirmasi yang diterima. Payment elektronik atau attempt Midtrans aktif ditolak. Sukses menyimpan penerima/tanggal, payment berhasil, servis sudah_dibayar/selesai; tanggal pekerjaan selesai existing dipertahankan sesuai konvensi.

Timeline: **Pembayaran tunai telah dikonfirmasi dan servis telah diselesaikan.** Notifikasi pembayaran berjudul **Pembayaran Berhasil** dengan link detail. Invoice baru dapat diakses setelah lunas. Dua HTTP confirm bersamaan pada setiap booking bengkel/panggilan menghasilkan **[302, 422]**, tepat satu history selesai dan satu notification payment; tidak ada pembayaran sukses yang disetel lewat SQL audit.

## Sparepart, stock, snapshot dan total

Mekanik hanya mengelola assignment terakhir miliknya yang sudah diterima pada status pemeriksaan/dalam_perbaikan. Server memvalidasi qty, status aktif, kompatibilitas kendaraan/semua, stok dan status pembayaran. Service lock dan stock row lock mengamankan mutasi. Tambah mengurangi stok, perubahan qty memakai delta, hapus mengembalikan seluruh reservasi. Admin dapat membatalkan pekerjaan sebelum selesai_servis; restore terjadi di transaction yang sama dan hanya pada qty yang tercatat pernah dikurangi. Pembatalan final/lunas ditolak.

Migration `2026_09_15_000001_add_stock_tracking_to_detail_servis` berhasil dijalankan melalui `docker compose exec -T app php artisan migrate`. Schema MySQL diverifikasi: `stok_dikurangi INT UNSIGNED NOT NULL DEFAULT 0`, `nama_sparepart_snapshot VARCHAR(100) NULL`. Baris arsip existing tetap 0/read-only, sehingga tidak mengembalikan stok yang tidak pernah dipotong. Tidak migrate:fresh/reseed/truncate.

Snapshot harga/nama disimpan saat penggunaan. Update qty atau perubahan master tidak mengubah harga historis. Booking layanan existing juga menyalin harga ke harga_satuan/subtotal. `ServiceTotalService` menghitung integer cents dari sum(detail_servis.subtotal) + biaya_panggilan setelah mutasi/restore terkait dan sebelum selesai_servis. Total frontend diabaikan. Customer detail, admin detail dan invoice memakai snapshot yang sama.

Audit concurrency menggunakan dua servis dan dua mekanik berbeda melalui curl_multi ke Nginx/FPM/MySQL: stok 1, dua permintaan qty 1 menghasilkan **[302, 422]**, satu unit dialokasikan, stok 0. Dua pembatalan bersamaan menghasilkan **[302, 422]**, stok kembali 1, reservasi 0, satu history pembatalan. Tidak oversell atau double-return.

## Loader global

Satu sumber `public/js/servisa-loader.js` memakai `LOADER_MIN_VISIBLE_MS = 800` dan `LOADER_FADE_MS = 200`. Timestamp inline memakai performance.now saat overlay muncul. Ready cepat menunggu sisa durasi visual; ready lambat langsung masuk fade. Navigasi location.assign dan fetch dimulai langsung; tidak ada timeout sebelum request, tidak ada delay PHP/backend. Owner kini menggunakan komponen global yang sama.

Timer lama dibatalkan ketika siklus baru dimulai. Ready melepaskan pointer/keyboard lock; overlay status mempunyai aria-hidden yang sesuai. Reduced motion melewati animasi; pageshow bfcache dan safety 8 detik memulihkan halaman. Lottie/images/fonts tidak menahan kesiapan. Seluruh 15 tes loader memakai fake clock, mencakup minimum, slow page, fade sekali, overlap/fetch, error, navigation, bfcache dan accessibility/reduced motion.

## Validasi final

- Laravel: **264 tests, 2.686 assertions, PASS**. Termasuk 27 tes cash/sparepart baru; Midtrans, owner/report/export dan modul existing tetap green. Fixture tes mekanik lama dilengkapi detail harga agar total 170.000 yang diharapkan memiliki sumber snapshot yang sah.
- JavaScript: **62 tests, PASS**.
- Production build: **PASS**, Vite 72 modules, 2,86 detik.
- HTTP `tools/verify-final-e2e.php --run`: **PASS**, 42 halaman HTML, 43 aset lokal. Cash pending/confirm, mechanic parts, customer detail, invoice, seluruh dashboard dan tiga owner report valid 200/302; unauthorized 403, invoice pending 404, invalid/duplicate mutations 422 sesuai harapan. Tidak ada 500/502.
- `tools/verify-final-stock-races.php` dijalankan oleh audit utama dalam lifecycle fixture/cleanup yang sama, bukan standalone.
- `tools/stock-schema-audit.php`: migration_applied=true dan kedua kolom valid.
- `git diff --check`: lulus; hanya peringatan normalisasi CRLF/LF. Tidak commit/push. Source scan tidak menemukan key Midtrans nyata/private key pada source/frontend/docs yang diperiksa. .env tetap di-ignore.

## Baseline database setelah cleanup

Seluruh jumlah **dan fingerprint isi baris** sebelum fixture dan setelah cleanup identik (`fixtures_removed=true`, `business_rows_unchanged=true`). Snapshot baseline diambil setelah migration additive. Sequence ID dapat maju selama audit.

| Tabel | Sebelum | Sesudah |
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
| midtrans_payment_attempts | 0 | 0 |

## Konfigurasi dan pemeriksaan manual tersisa

Pemeriksaan lokal terbaru mengembalikan sandbox_only=true, server_key_configured=true, client_key_configured=true, ready=true. Ini berbeda dari audit terdahulu yang mendapati key kosong. Key tidak ditampilkan/disalin dan `.env` tidak ditulis oleh pekerjaan ini; dua pembacaan hash pada finishing identik. Kredensial belum divalidasi ke gateway. Audit HTTP tidak meminta Snap ketika konfigurasi terisi, tidak mengirim request gateway, tidak membuka tunnel, dan tidak membuat transaksi Sandbox nyata. Fail-safe key kosong tetap tercakup automated mock/config tests.

Browser runtime tidak tersedia pada sesi ini: tidak mengklaim visual lulus. Pemeriksaan manual tersisa: desktop/mobile/keyboard dan persepsi animasi loader; layout cetak/Word; transaksi Sandbox nyata beserta callback/webhook terverifikasi pada merchant yang benar. Konfigurasi produksi, kebijakan publik dan reset email tetap di luar lingkup finalisasi ini.

---

# Arsip QA sebelum implementasi cash/sparepart

Catatan di bawah dipertahankan untuk histori. Status, hasil jumlah tes, dan kesiapan key terbaru adalah yang tercantum di atas.

# Final QA, E2E, README dan GitHub readiness — 15 September 2026

## Kesimpulan

Audit selesai tanpa reseed/truncate/migrate:fresh pada DB utama, tanpa perubahan `.env`, tanpa commit/push. Repository dapat dipersiapkan untuk review/commit sebagai proyek sekolah dengan batas implementasi yang dinyatakan terbuka. **Belum boleh diklaim seluruh workflow operasional lengkap atau siap produksi.**

Temuan utama: konfirmasi cash admin tidak ada pada route/controller/service/UI; mekanik hanya membaca detail sparepart dan tidak mempunyai alur input/pengurangan stok/finalisasi biaya sparepart. Kedua hal ini bertentangan dengan asumsi COMPLETE pada status awal dan memerlukan implementasi lanjutan, bukan sekadar menekan tombol pada audit manual. Tidak ditambahkan fitur bisnis baru dalam QA.

## Status modul

| Area | Status | Batas |
| --- | --- | --- |
| CUSTOMER | COMPLETE | Fitur inti tersedia; pembayaran akhir mengikuti batas payment di bawah |
| ADMIN | NEEDS MANUAL CHECK | Approval/assignment lulus; konfirmasi cash memerlukan implementasi |
| MECHANIC | NEEDS MANUAL CHECK | Workflow lulus sampai selesai_servis; pemakaian/stok sparepart memerlukan implementasi |
| OWNER | COMPLETE | Dashboard DB dan otorisasi lulus secara fungsional |
| PAYMENT | NEEDS MANUAL CHECK | Midtrans mock/readiness lulus; key/merchant/webhook nyata belum diuji; cash belum dapat dilunasi melalui UI |
| REPORTS | COMPLETE | Tiga laporan, filter/search/chart/data rules dan no mutation lulus |
| EXPORT | NEEDS MANUAL CHECK | Print/OOXML lulus; layout/pagination cetak aktual Word/browser belum dilihat |
| NOTIFICATION | COMPLETE | Refleksi status dan regression read/unread lulus |
| DOCKER | COMPLETE | Runtime lokal sehat, konfigurasi portable dan dependency valid; clone di PC kedua belum dicoba |
| GITHUB READINESS | COMPLETE | Source/setup/docs siap direview dengan gap di atas; bukan persetujuan rilis production |

Status COMPLETE di tabel berarti pengujian fungsional dalam lingkup tersedia. Semua role tetap memiliki batas visual karena browser runtime tidak tersedia.

## Perubahan QA yang dilakukan

1. README default diubah menjadi panduan Servisa: fitur aktual, role, instalasi clone baru, seed demo, Midtrans, peta, laporan/export, testing, performance/deployment, dan indeks docs. Gap fitur tidak disembunyikan.
2. `.env.example`: APP_NAME Servisa, URL/port 8000, DB_HOST db/user demo sesuai Compose, locale id, placeholder Midtrans kosong, konfigurasi map/workshop demo. `.env` tidak disentuh; SHA-256 sebelum/sesudah identik.
3. `.gitignore` mencakup `.env.*` dengan exception `.env.example`, cache PHP, storage logs dan database SQLite lokal; source penting tidak diabaikan. `.dockerignore` juga mengecualikan varian environment.
4. Seeder development kini menandai pembayaran buatannya `is_simulation=true` agar fixture clone baru tidak masuk pendapatan nyata. Tidak mengubah pembayaran baseline existing atau business rule invoice.
5. View untuk route existing `/lupa-password` yang hilang ditambahkan sebagai halaman informasi bantuan. Tidak mengklaim reset email tersedia dan tidak membuat reset palsu.
6. Tanda pemisah/multiplikasi `?` yang salah pada layout/detail admin diperbaiki, tanpa redesign.
7. Ditambah `FinalReadinessTest` dan `tools/verify-final-e2e.php` untuk pengujian disposable/schema/seeder/error response serta audit lintas role melalui HTTP.

## End-to-end HTTP aktual

`tools/verify-final-e2e.php --run` memakai login normal dengan CSRF di nginx/PHP-FPM/MySQL. Empat akun sementara (customer/admin/mekanik/owner), dua kendaraan melalui endpoint tambah kendaraan, dua booking bengkel/panggilan melalui endpoint booking. Harga layanan dibaca dari katalog DB aktual; tidak hardcode nilai bisnis atau memalsukan pembayaran lunas.

Alur yang lulus untuk kedua jenis servis:

```text
Customer login → profil/halaman akun → tambah kendaraan → booking
Admin lihat detail → approve → assign mekanik
Mekanik lihat tugas → accept
  bengkel: pemeriksaan
  panggilan: menuju_lokasi → tiba_di_lokasi → pemeriksaan
catatan/hasil pemeriksaan → dalam_perbaikan → selesai_servis
Customer lihat tagihan → cash pending → invoice tetap ditolak
Customer riwayat/notifikasi → owner dashboard/tiga laporan
```

Hasil `PASS_AVAILABLE_WORKFLOW`: **34 halaman HTML**, **43 aset lokal** dimuat dengan 200; POST/updates yang sah 302. Salah role 403. Snap tanpa key 503; invoice belum lunas 404 adalah hasil security yang diharapkan, bukan broken link. Tidak ada 500/502 pada HTTP audit.

Cash berhenti menunggu: tidak tersedia route konfirmasi admin. Tidak memodifikasi DB manual untuk melewati gap ini. Penyelesaian Midtrans terverifikasi → selesai/invoice/notifikasi diuji melalui automated mock, bukan transaksi nyata.

Coverage link utama: public landing/login/register/bantuan akun; seluruh section pelanggan; admin list/detail; mekanik dashboard/detail; owner dashboard/report. Ekspor dan empat mode chart juga diperiksa pada audit owner terpisah. Ini smoke test terarah, bukan crawler semua URL/semua kombinasi filter.

## Export HTTP final

`tools/verify-owner-reports.php --run` dijalankan setelah E2E cleanup, tidak bersamaan. Login pemilik sementara sah, dashboard daily/weekly/monthly/yearly, tiga laporan, tiga print, tiga XLSX dan tiga DOCX semuanya 200. Asset chart owner juga 200.

MIME Excel/Word tepat. ZIP OOXML dibuka, `[Content_Types]`/workbook/document parts diuji pada regression; XML runtime export diparse valid. XLSX sekitar 7–8 kB; DOCX sekitar 614 kB termasuk logo. Filename menyertakan tipe dan tanggal awal/akhir, diuji melalui response download. Empty/filter/search/numeric currency/XSS/formula injection tercakup automated tests. Temp file writer dihapus setelah dikirim; temp download/cookie audit juga dibersihkan.

## Database

Audit E2E dan owner masing-masing membandingkan **jumlah dan fingerprint isi seluruh baris** sebelum/sesudah. Keduanya menghasilkan `fixtures_removed=true`, `business_rows_unchanged=true`. Tidak ada fixture pembayaran sukses palsu pada MySQL. Sequence ID dapat maju akibat akun/booking sementara.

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
| midtrans_payment_attempts | 0 | 0 |

**Migration dari kosong:** Laravel RefreshDatabase pada SQLite `:memory:` menjalankan seluruh migration dan schema assertions (termasuk metadata Midtrans, attempt table dan unique payment/service). Ketiga seeder default/development/profile dijalankan dua kali hanya di SQLite tersebut; isi/count tetap sama pada waktu testing yang dibekukan, tanpa FK error/duplikasi. Katalog tetap bersifat upsert/reset stock/price jika diulang pada DB yang telah diedit; README menjelaskan bahwa ini bukan seed operasional yang aman untuk diulang sembarangan. Tidak membuat DB sementara di MySQL utama atau menjalankan migration ulang yang tidak diperlukan.

## Security dan Midtrans readiness

- Role mapping 1/2/3/4 tidak diubah. Customer tidak dapat mengakses admin/mekanik/owner, admin tidak dapat owner/mekanik, mekanik lain ditolak oleh ownership tests. Invoice/payment customer-scoped. Reporting/export owner-only dan read-only.
- Nominal elektronik server-side; callback Snap frontend tidak mark paid; webhook signature + Get Status API, amount/identity guards dan retry/idempotence lulus dalam suite Midtrans existing.
- Readiness akhir: sandbox_only=true, server_key_configured=false, client_key_configured=false, ready=false. Tidak melakukan request gateway nyata, simulator internet, atau membuka tunnel.
- APP_DEBUG=false pada test memastikan 403/404/500 tidak membocorkan sentinel exception/stack trace. Runtime development tidak diubah. README menjelaskan APP_DEBUG=false dan APP_ENV production beserta override Compose untuk deployment.
- Owner query memakai whitelist kolom; Server Key/Client Key/token/password tidak ditambahkan ke source laporan/frontend. Data tabel Blade escaped, chart JSON aman, Excel explicit string mencegah formula injection, Word XML escaping.

## Repository / secret audit

`git status`, `git diff --stat`, `git diff` dan inventaris untracked diperiksa. Git status mencakup pekerjaan fitur sebelumnya, bukan hanya perubahan QA ini. Tidak ada staging/commit/push.

Pencarian working tree sumber/docs/tests/config mencakup referensi MIDTRANS_SERVER_KEY/CLIENT_KEY, password/token/API key/credential dan pola key Midtrans/APP_KEY/private key. **16 revisi Git** juga discan untuk pola key nyata Midtrans, APP_KEY base64 dan private key; tidak ditemukan matching path. Referensi key hanya env/config/backend atau dummy tests. Credential seeder dan Compose adalah nilai development yang sengaja tersedia dan dijelaskan README; tidak boleh digunakan production.

Tidak ditemukan kandidat tracked/untracked nonignored berupa `.env`, dump SQL, log, key, database SQLite, export Office/ZIP atau temp/backup audit. `git check-ignore` memastikan environment variants, vendor, node_modules, build, log dan runtime cache diabaikan; `.env.example` tetap tracked. Source/assets/docs/lockfile dipertahankan. Scan berbasis pola/manual ini bukan sertifikasi bahwa seluruh kemungkinan secret berformat arbitrer pasti terdeteksi.

Static scan tidak menemukan dd()/dump()/console.log() development atau TODO kritis pada source aplikasi yang diperiksa. Dead QR simulation aktif tidak ada. Kata "belum tersedia" pada refund/reassignment/location/gateway adalah batas/error yang nyata; landing legal notice masih presentasi dan dicatat sebagai pekerjaan sebelum publikasi. Branding user-facing memakai Servisa; template default README Laravel dihapus.

## Docker / portability

Compose valid (`docker compose config --quiet`), app/db healthy dan web aktif. app PHP-FPM:9000, Nginx root public dan fastcgi_pass app:9000; DB host db pada network internal. Source/config mount relatif, DB named volume; tidak ada path absolut Windows pada Dockerfile/compose/config Docker yang aktif. Nginx melayani aset langsung tanpa PHP.

Dockerfile PHP 8.2-FPM memasang pdo_mysql, zip dan GD/libpng untuk Office export; `composer check-platform-reqs --no-dev` pada container lulus. Startup tidak Composer/migrate/seed otomatis; README memuat langkah instalasi eksplisit. Compose ini local/dev dengan credential tetap; README tidak menjanjikan production cukup mengganti `.env`. Host DB port dan volume terdokumentasi.

Konfigurasi portable dan migration dari kosong diverifikasi, namun clone lengkap pada komputer kedua belum dilakukan. HTTP runtime memakai dependency/image yang sudah terpasang. Tidak merombak storage/performance atau mengharuskan WSL. TTFB HTML masih sekitar 0,2–7 detik pada audit ini, umumnya beberapa detik; aset statis 5–19 ms. Windows bind mount 3–8 detik tetap menjadi known note. WSL2/Linux filesystem/named volume dependency hanya opsi terdokumentasi.

## Tests / build / dependency

| Pemeriksaan | Hasil |
| --- | --- |
| Full Laravel | **237 tests, 2534 assertions PASS**, 20,411 detik |
| Full JavaScript | **59 PASS**, tanpa fail/skip, sekitar 498 ms |
| Production build | **PASS**, Vite 7.3.6, 72 modules, 3,56 detik |
| Composer validate | Valid |
| Composer audit locked | Tidak ada advisori |
| npm audit (termasuk dev dependencies) | 0 vulnerabilities |
| Runtime PHP requirements | PASS |
| git diff --check / syntax helper audit | PASS |

Tests DB/cache/session/config/routes terisolasi dari runtime. Tidak ada test suite diulang setelah final green. Existing query regression tetap bounded: admin 4/10, owner dashboard/pendapatan/pelanggan/servis 11/4/8/5, tanpa N+1 yang terdeteksi.

## Visual / accessibility / aset

Browser runtime diperiksa kembali dan mengembalikan `[]`; **tidak mengklaim visual desktop/mobile lulus**. Basic source review mencakup label form, aria-label untuk kontrol, focus/keyboard behavior dari JS regression, responsive grid/wrap/scroll serta print CSS. Contrast/rendering/overflow aktual perlu browser. Screenshot atau dokumen hasil render visual tidak dibuat.

43 aset lokal yang direferensikan HTML (logo, hero, service images, CSS/JS, loader Wrench.json, owner chart entry, location entry) memberi 200. Production prebuild juga menghasilkan 18 brand logo dan lima Lucide type icons dari source lokal; chart/Leaflet bundle tersedia. Tidak mengklaim tile OSM, Nominatim, Snap CDN, dan canvas interaktif sudah diuji visual/internet pada audit ini.

## Remaining manual / implementation steps

1. **Implementasi diperlukan:** konfirmasi cash admin dan alur sparepart/stok/final total, dengan aturan bisnis dan pengujian tersendiri. QA ini tidak memalsukan completion keduanya.
2. Isi credential sandbox sendiri, uji Snap melalui merchant sandbox, delivery webhook melalui HTTPS publik/tunnel, Cek Status, retry dan invoice. `.env`/key tetap di luar Git.
3. Visual desktop/mobile lintas role, keyboard/overflow, peta/chart, print dan pagination Word di browser/Office sebenarnya.
4. Bila hendak deployment publik, ganti credential demo/Compose environment, APP_DEBUG=false, HTTPS, provider map/kebijakan legal yang sesuai, kebutuhan recovery akun dan backup. Benchmark pada lingkungan tujuan; uji clone di PC lain.
5. Review diff/source yang masih untracked sebelum commit. Tidak ada commit/push oleh agen. Pengelompokan commit yang dapat dipertimbangkan: core customer/admin/mekanik; payment/reporting; docs/setup/QA, mengikuti dependency antar migration dan service.

## Inventaris Git akhir

Daftar berikut menyertakan semua perubahan sejak commit terakhir, termasuk fitur dari pekerjaan sebelumnya. `M` modified; `??` source/docs baru yang belum tracked. Generated build/dependency/runtime tidak disertakan.


Total: 36 modified, 98 untracked.

```text
 M .dockerignore
 M .env.example
 M .gitignore
 M Dockerfile
 M README.md
 M app/Http/Controllers/CustomerDashboardController.php
 M app/Models/Pembayaran.php
 M app/Models/PenugasanMekanik.php
 M app/Models/User.php
 M app/Providers/AppServiceProvider.php
 M app/Services/CustomerDashboardData.php
 M app/Services/CustomerOrderService.php
 M bootstrap/app.php
 M compose.yaml
 M composer.json
 M composer.lock
 M config/servisa.php
 M database/seeders/ServisaDevelopmentDataSeeder.php
 M package-lock.json
 M package.json
 M public/css/servisa-loader.css
 M public/js/customer-dashboard.js
 M public/js/servisa-loader.js
 M resources/js/location-map.js
 M resources/views/customer/dashboard.blade.php
 M resources/views/customer/order-detail.blade.php
 M resources/views/customer/partials/location-picker.blade.php
 M resources/views/customer/section.blade.php
 M resources/views/layouts/customer.blade.php
 M routes/web.php
 M tests/Feature/CustomerDashboardDatabaseTest.php
 M tests/Feature/CustomerOrdersTest.php
 M tests/Feature/MechanicCallTest.php
 M tests/servisa-loader.test.mjs
 M tools/performance-audit.php
 M vite.config.js
?? app/Console/Commands/BackfillCustomerNotifications.php
?? app/Http/Controllers/AdminServiceController.php
?? app/Http/Controllers/CustomerAccountController.php
?? app/Http/Controllers/MechanicTaskController.php
?? app/Http/Controllers/MidtransPaymentController.php
?? app/Http/Controllers/OwnerReportController.php
?? app/Http/Requests/AssignMechanicRequest.php
?? app/Http/Requests/RejectServisRequest.php
?? app/Models/MidtransPaymentAttempt.php
?? app/Models/Notifikasi.php
?? app/Services/AdminServiceManagementService.php
?? app/Services/CustomerNotificationService.php
?? app/Services/CustomerPaymentService.php
?? app/Services/MechanicTaskService.php
?? app/Services/MidtransGateway.php
?? app/Services/MidtransPaymentService.php
?? app/Services/OwnerReportExport.php
?? app/Services/OwnerReportFilter.php
?? app/Services/OwnerReportService.php
?? config/midtrans.php
?? database/migrations/2026_09_14_000001_create_notifikasi_table.php
?? database/migrations/2026_09_14_000002_add_simulation_flag_to_pembayaran.php
?? database/migrations/2026_09_14_000003_add_midtrans_payment_attempts.php
?? docker/audit-native-fpm.conf
?? docker/nginx/audit-native.conf.example
?? docker/performance-cache.sh
?? docker/performance-check.sh
?? docs/admin-approval-assignment-2026-09-13.md
?? docs/customer-complete-2026-09-14.md
?? docs/customer-profile-redesign-2026-09-14.md
?? docs/final-audit-2026-09-15.md
?? docs/mechanic-workflow-2026-09-14.md
?? docs/midtrans-sandbox-integration-2026-09-14.md
?? docs/owner-dashboard-reports-2026-09-15.md
?? docs/performance-audit-2026-09-13.md
?? public/css/admin-orders.css
?? public/css/customer-account.css
?? public/css/customer-profile.css
?? public/css/mechanic-workspace.css
?? public/css/owner-reports.css
?? public/js/customer-profile.js
?? public/js/midtrans-payment.js
?? public/js/readonly-location-map.js
?? resources/icons/lucide/at-sign.svg
?? resources/icons/lucide/camera.svg
?? resources/icons/lucide/check.svg
?? resources/icons/lucide/mail.svg
?? resources/icons/lucide/pencil.svg
?? resources/icons/lucide/phone.svg
?? resources/icons/lucide/shield-check.svg
?? resources/icons/lucide/user-round.svg
?? resources/js/owner-reports.js
?? resources/views/admin/orders/index.blade.php
?? resources/views/admin/orders/show.blade.php
?? resources/views/auth/forgot-password.blade.php
?? resources/views/customer/invoice.blade.php
?? resources/views/customer/notifikasi.blade.php
?? resources/views/customer/partials/account-order.blade.php
?? resources/views/customer/partials/notification.blade.php
?? resources/views/customer/partials/payment-lines.blade.php
?? resources/views/customer/partials/profile-mini-map.blade.php
?? resources/views/customer/payment-detail.blade.php
?? resources/views/customer/pembayaran.blade.php
?? resources/views/customer/profile.blade.php
?? resources/views/customer/riwayat.blade.php
?? resources/views/layouts/admin.blade.php
?? resources/views/layouts/mechanic.blade.php
?? resources/views/layouts/owner.blade.php
?? resources/views/mechanic/index.blade.php
?? resources/views/mechanic/show.blade.php
?? resources/views/owner/chart.blade.php
?? resources/views/owner/dashboard.blade.php
?? resources/views/owner/filters.blade.php
?? resources/views/owner/print.blade.php
?? resources/views/owner/report.blade.php
?? resources/views/owner/summary.blade.php
?? resources/views/owner/table.blade.php
?? tests/Feature/AdminServiceManagementTest.php
?? tests/Feature/CustomerAccountTest.php
?? tests/Feature/CustomerProfilePageTest.php
?? tests/Feature/FinalReadinessTest.php
?? tests/Feature/MechanicTaskTest.php
?? tests/Feature/MidtransPaymentTest.php
?? tests/Feature/OwnerReportTest.php
?? tests/customer-bell.test.mjs
?? tests/customer-profile.test.mjs
?? tests/midtrans-payment.test.mjs
?? tests/owner-reports.test.mjs
?? tools/customer-db-counts.php
?? tools/midtrans-readiness.php
?? tools/midtrans-schema-audit.php
?? tools/runtime-audit.php
?? tools/verify-admin-workflow.php
?? tools/verify-customer-account.php
?? tools/verify-customer-profile-page.php
?? tools/verify-final-e2e.php
?? tools/verify-mechanic-workflow.php
?? tools/verify-owner-reports.php
```

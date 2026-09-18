# Owner dashboard dan tiga laporan Servisa — 15 September 2026

## Hasil implementasi

Route placeholder pemilik diganti dashboard dari database. Hanya tiga laporan disediakan: Pendapatan, Pelanggan, dan Servis. Tidak ada migration bisnis, perubahan role, redesign customer/admin/mekanik, atau perubahan alur pembayaran/sparepart. Semua query laporan read-only.

Dashboard `/dashboard/pemilik` menampilkan Total Pendapatan, Total Servis, Total Pelanggan Terdaftar, dan Servis Selesai; dua grafik pendapatan/servis; maksimal lima servis terbaru dan lima pembayaran terbaru dalam periode pilihan.

## Routes dan authorization

| Route GET | Fungsi |
| --- | --- |
| `/dashboard/pemilik` | Dashboard pemilik |
| `/dashboard/pemilik/laporan/pendapatan` | Laporan Pendapatan |
| `/dashboard/pemilik/laporan/pelanggan` | Laporan Pelanggan |
| `/dashboard/pemilik/laporan/servis` | Laporan Servis |
| `/dashboard/pemilik/laporan/{type}/print` | Dokumen cetak |
| `/dashboard/pemilik/laporan/{type}/xlsx` | Download Excel asli |
| `/dashboard/pemilik/laporan/{type}/docx` | Download Word asli |

Semua route melewati `auth` dan middleware existing `level:4`. Role pelanggan=1, mekanik=2, admin=3 menerima 403. Guest diarahkan login. Parameter type hanya menerima tiga laporan dan format hanya print/xlsx/docx; lainnya 404. Export dibatasi 20 request per menit. Respons laporan/download `private, no-store`.

## Definisi bisnis

### Pendapatan

Menggunakan record final `pembayaran` yang berstatus berhasil, servis sudah_dibayar, servis tidak dibatalkan, jumlah positif, tanggal_bayar tersedia, dan is_simulation=false. Midtrans memerlukan verified_at; record ber-metode midtrans tanpa verifikasi tidak dihitung meski metadata order kosong. Record historis non-Midtrans yang valid tetap dihitung tanpa mengubah invoice/kompatibilitas lama. Arsip yang ditandai simulasi dikecualikan dari laporan keuangan; datanya tidak dihapus atau ditulis ulang. Payment attempts tidak dijumlahkan, sehingga retry tidak menggandakan pendapatan.

Periode pendapatan berdasarkan tanggal_bayar. Summary berisi total, jumlah transaksi berhasil, rata-rata, nilai Cash, dan nilai Midtrans. Nilai historis valid dengan metode lain masuk total namun bukan kedua subtotal tersebut. Tabel mencakup tanggal bayar, kode servis, pelanggan, kendaraan, metode, channel, total, dan status.

### Servis

Periode menggunakan tanggal_servis, fallback created_at bila jadwal kosong. Servis valid terhubung dengan pelanggan level 1 dan kendaraan. Total mencakup servis dibatalkan agar breakdown tetap dapat direkonsiliasi. Selesai berarti selesai_servis atau selesai; aktif berarti selain kedua status tersebut dan dibatalkan. Summary juga memuat dibatalkan, bengkel, dan panggilan.

Mekanik pada tabel berasal dari assignment dengan ID terbaru per servis, melalui grouped subquery. Riwayat assignment tidak menggandakan baris. Kolom meliputi tanggal servis, kode, pelanggan, kendaraan, jenis, mekanik, status servis, status pembayaran, total biaya.

### Pelanggan

Roster berisi users.level=1 yang terdaftar hingga akhir periode; pelanggan lama tetap ditampilkan. Total pelanggan terdaftar adalah jumlah roster ini, mengikuti search. Pelanggan baru berdasarkan created_at dalam periode. Pelanggan aktif adalah pelanggan unik yang mempunyai servis dalam periode, termasuk servis yang kemudian dibatalkan sesuai definisi aktivitas memiliki servis.

Tabel menampilkan nama, username/no HP, email, jumlah kendaraan saat ini, jumlah servis periode, **nilai Rupiah transaksi lunas periode**, dan servis terakhir dalam periode. Kendaraan adalah snapshot saat ini karena tidak ada histori kendaraan untuk merekonstruksi jumlah masa lalu. Servis terakhir kosong bila pelanggan tidak beraktivitas pada periode tersebut. Grafik pelanggan aktif menghitung unik per bucket; pelanggan yang aktif pada dua minggu muncul pada keduanya, sehingga penjumlahan bucket tidak sama dengan jumlah unik seluruh periode. Keterangan ini tampil di UI.

## Filter, search, pagination

- Hari Ini, Minggu Ini (Senin–Minggu), Bulan Ini, Tahun Ini, Tanggal Khusus, serta Rentang Tren Otomatis.
- Laporan default Bulan Ini; dashboard default rentang tren bulanan. Preset kalender mencakup periode kalender penuh, termasuk jadwal yang belum terjadi pada akhir minggu/bulan/tahun.
- Custom wajib tanggal valid YYYY-MM-DD, mulai <= akhir, maksimal sekitar lima tahun (1827 hari), tahun 2000 sampai tahun depan. Pesan validasi berbahasa Indonesia.
- Zona waktu tampilan/filter/grafik Asia/Jakarta. Timestamp aplikasi UTC dibandingkan dengan batas UTC hasil konversi WIB; batas akhir eksklusif adalah pukul 00:00 WIB hari berikutnya.
- Search pendapatan/servis: kode servis, nama/username, merk/model/no polisi. Search pelanggan: nama, username, no HP, email. Input dibatasi 100 karakter, SQL memakai binding. Operator LIKE memiliki perilaku wildcard standar untuk `%`/`_`.
- Pagination 15 baris, query string filter/search/group dipertahankan. Summary, grafik, tabel, Print, Excel, dan Word memakai service/filter yang sama. Export mencakup semua baris hasil filter, bukan hanya halaman saat ini.

## Grafik

Chart.js **4.5.1**, hanya komponen line, point, category/linear scale, tooltip, dan legend yang didaftarkan. Entry Vite `resources/js/owner-reports.js` hanya dimuat layout owner. Tidak menambah chart dependency global pada layout lain. Bundle owner 155,27 kB / gzip 54,42 kB pada build final.

Data berasal dari agregasi SQL di backend, disematkan dengan `Js::encode` yang aman. Tidak ada endpoint chart publik. SVG server dan tabel rincian tetap tersedia bila JavaScript gagal/dinonaktifkan. Grafik interaktif menampilkan tooltip angka Indonesia; animasi dimatikan, sumbu dimulai nol, jumlah label dibatasi agar terbaca. Print/Word/Excel fokus tabel, tanpa grafik canvas.

| Mode | Agregasi | Rentang otomatis |
| --- | --- | --- |
| Harian | Tanggal WIB | 30 hari termasuk hari ini |
| Mingguan | Senin awal minggu | 12 minggu termasuk minggu berjalan |
| Bulanan | Awal bulan | 12 bulan termasuk bulan berjalan |
| Tahunan | Awal tahun | 5 tahun termasuk tahun berjalan |

Preset/custom menentukan range yang sama untuk summary/tabel/grafik. Mode grafik hanya mengganti grouping; pilih Rentang Tren Otomatis untuk default rolling di atas. Bucket tanpa data diisi nol. Bucket pertama/terakhir bisa parsial karena custom range. Agregasi memakai GROUP BY SQL (MySQL DATE_ADD/DATE_FORMAT/WEEKDAY, SQLite date/strftime pada tests), bukan satu query per label. Minggu lintas tahun dan batas WIB diuji.

## Export

- Print: dedicated view, logo Servisa, judul, periode, waktu cetak, search, summary, tabel dan footer; tanpa sidebar/filter/navigation. CSS A4 landscape, header tabel berulang, baris dihindarkan terpotong.
- Excel: PhpSpreadsheet **5.9.0**, workbook OOXML asli, sheet sesuai nama laporan, header bold/navy, periode/waktu/search, summary, tabel, freeze pane dan autofilter. Angka/currency disimpan numeric. Teks pengguna memakai explicit string sehingga `=HYPERLINK(...)` tidak menjadi formula.
- Word: PHPWord **1.4.0**, OOXML asli, logo, judul, periode, waktu/search, summary, tabel landscape dengan header berulang, footer/nomor halaman. XML output escaping diaktifkan; tidak memasukkan raw HTML dari data.
- Filename mencakup tipe dan tanggal mulai/akhir. Semua export mengikuti search dan periode. Empty dataset tetap menghasilkan dokumen dengan summary dan pesan tidak ada data.
- Export sinkron maksimal 5.000 baris. Jika melebihi batas, ditolak 422 dengan permintaan mempersempit filter, tanpa memotong data diam-diam. Query count tidak bertambah per baris. File sementara dibuat di direktori temp server, dihapus setelah dikirim atau jika writer gagal; tidak disimpan dalam public/storage download.

## Dependencies dan runtime

Composer menambah phpoffice/phpspreadsheet ^5.9 dan phpoffice/phpword ^1.4 beserta dependency transitif terkunci pada composer.lock. Tidak memakai wrapper Laravel tambahan. npm menambah chart.js ^4.5.1 dengan lockfile. Instalasi Composer dijalankan tanpa script setup/migration. Audit instalasi tidak melaporkan vulnerability.

Dockerfile menambah libpng-dev dan PHP GD, kemudian image app dibangun dan container app diperbarui tanpa menyentuh volume DB. `composer check-platform-reqs --no-dev` di container lulus. Route cache lama dibersihkan agar route baru aktif. `.env` tidak diubah; key Midtrans tidak diperlukan untuk laporan, dan tidak ada request payment gateway dilakukan.

## Pengujian

| Pemeriksaan | Hasil |
| --- | --- |
| Seluruh Laravel regression | **234 tests, 2493 assertions PASS**, 40,352 detik |
| Owner feature suite setelah markup/bundle chart final | **36 tests, 619 assertions PASS**, 3,446 detik |
| Seluruh JS termasuk empat test owner chart | **59 tests PASS**, tanpa fail/skip |
| Production build final | **PASS**, Vite 7.3.6, 72 modules, 3,24 detik |
| Pint file PHP owner | PASS |
| git diff --check | PASS |

Automated Laravel memakai SQLite :memory:, cache/config/routes/session testing terisolasi. Tests mencakup semua role dan export authorization, pendapatan valid/exclusions, metrics, periode dan WIB boundaries, roster/new/active, distinct per bucket, latest mechanic assignment, search, zero buckets, invalid date/range, pagination, XSS dan formula injection, valid ZIP/XML Excel/Word, numeric currency, filter/search export, dan empty export. Midtrans regression tetap mock API, tanpa transaksi nyata.

Query count feature audit (tidak termasuk query session HTTP): dashboard **11**, pendapatan **4**, pelanggan **8**, servis **5**. Jumlah tetap sama setelah penambahan data. Query yang terekam untuk membaca halaman tidak melakukan INSERT/UPDATE/DELETE. Dashboard recent data dibatasi lima, tabel 15 per halaman, chart grouped di DB. Aggregation memakai COALESCE tanggal/DATE conversion; pada dataset produksi besar dapat memerlukan strategi indexing/summary tambahan, tidak diklaim sebagai benchmark skala besar.

## HTTP dan database

Audit `tools/verify-owner-reports.php --run` memakai login normal GET/CSRF POST melalui nginx/FPM/MySQL, dengan satu akun pemilik aktif sementara. Password tidak ditampilkan atau mengubah akun pemilik existing. Tidak membuat fixture pelanggan/servis/pembayaran.

Dashboard daily/weekly/monthly/yearly, ketiga laporan, ketiga print, tiga xlsx dan tiga docx semuanya **200**. Login POST **302**. MIME download benar, XLSX sekitar 7–8 kB, DOCX sekitar 614 kB (termasuk logo); struktur ZIP/OOXML dibaca dan XML diparse valid. Tidak ada 500/502. TTFB pada audit awal sekitar 2,7–8,1 detik; bind mount Docker Windows masih memiliki overhead, bukan klaim respons produksi cepat.

Audit tambahan `--run --charts-only` **PASS**: keempat mode dashboard kembali 200, aset `owner-reports-Ck3YdYrl.js` 200 dengan MIME application/javascript (155.265 bytes). `fixtures_removed=true` dan `business_rows_unchanged=true` kembali terkonfirmasi sesudah cleanup. Tidak ada request gateway nyata.

Snapshot jumlah **dan fingerprint seluruh isi baris** sepuluh tabel bisnis ditambah payment attempts dibandingkan sebelum/sesudah audit. Akun audit, session login, cookie jar dan file download pemeriksaan dibersihkan. Audit penuh: `fixtures_removed=true`, `business_rows_unchanged=true`.

| Tabel | Sebelum | Setelah cleanup |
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

## Batas visual dan cakupan akhir

Runtime Browser telah dicoba sesuai skill; tidak tersedia browser (`list=[]`). Karena itu screenshot desktop/mobile, canvas rendering aktual, serta pagination cetak Word/browser secara visual belum diverifikasi. Respons HTML, fallback SVG, CSS responsive, chart initialization/failure tests, dan struktur file Office telah diuji; hal itu tidak menggantikan pemeriksaan visual. Tabel memiliki horizontal scroll, filter/export wrap, kartu menjadi dua kolom mobile, sidebar menjadi navigasi atas.

Modul owner selesai secara implementasi dan pengujian fungsional di atas. Hanya tiga laporan dibuat. Tidak reseed, truncate, migrate:fresh, commit, push, atau perubahan data bisnis baseline. Pekerjaan customer/admin/mekanik/Midtrans sebelumnya dipertahankan.

Referensi dependency resmi: [PhpSpreadsheet](https://phpspreadsheet.readthedocs.io/en/latest/), [PHPWord](https://phpoffice.github.io/PHPWord/install.html), [Chart.js integration](https://www.chartjs.org/docs/latest/getting-started/integration.html).

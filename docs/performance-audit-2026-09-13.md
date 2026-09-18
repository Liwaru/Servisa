# Audit loader dan TTFB Servisa — 13 September 2026

## Kesimpulan

Bottleneck dominan adalah pembacaan file aplikasi/vendor/Blade melalui bind mount Windows. Profil CLI yang sama: **13.831,39 ms pada mount**, **508,31 ms pada salinan filesystem Linux**; database, user audit, dan APP_DEBUG=true tetap sama. HTTP melalui pool FPM audit pada salinan Linux juga jauh lebih cepat. Salinan ini adalah eksperimen, **bukan migrasi aplikasi utama**.

Loader kini mulai fade saat DOMContentLoaded, tidak menunggu gambar/font/Lottie, fade 180 ms, navigation timer 0 ms. Tampilan transparan, blur 5px, dan Wrench di tengah dipertahankan. Perubahan ini mengurangi penahanan visual hingga 970 ms, tetapi tidak dapat mengurangi waktu tunggu HTML dari server.

## Metode dan batas pengukuran

- Tiga request berurutan per path, Nginx → PHP-FPM. Angka dalam ms; tidak mengikuti redirect. Path dashboard memakai sesi sementara pelanggan aktif, dihapus dalam finally. Tidak ada SQL, cookie, atau identitas pelanggan pada hasil audit.
- Dua URL pendek yang diminta memang 404. URL sebenarnya juga diukur; route aplikasi tidak diubah.
- Baseline HTTP diambil sebelum cache/autoload diubah. Sebagian profil CLI/tests berjalan bersamaan dengan baseline, sehingga angka bukan benchmark laboratorium terisolasi.
- Putaran HTTP tambahan yang berbarengan dengan copy filesystem dan Composer dibuang dari perbandingan utama. Tidak dipakai untuk menyatakan manfaat autoload.
- Native: salinan sementara /tmp/servisa-performance, pool FPM terpisah dua worker, Nginx port 81 internal (tidak dipublikasikan ke host), database yang sama. OPcache pool terpisah dan variasi cache/worker merupakan faktor pembanding tambahan; hasil CLI independen juga mendukung temuan filesystem.
- Waktu PHP dilaporkan sebagai profil CLI terpisah, **bukan Server-Timing per HTTP request**. Kernel timing tidak termasuk bootstrap yang sudah diukur terpisah.
- Browser runtime telah dicoba dan daftar browser kosong. Screenshot, paint timing, console/network browser, dan interaksi visual nyata belum terverifikasi. Pengujian JS memakai simulasi DOM/timer.

## HTTP baseline dan pembanding Linux

| Path | Status | Baseline TTFB (3 sampel) | Rata-rata | Linux TTFB (3 sampel) | Rata-rata |
|---|---:|---|---:|---|---:|
| `/` | 200 | 11616.04 / 11650.33 / 4106.26 | 9124.21 | 779.62 / 1042.87 / 1200.72 | 1007.74 |
| `/login` | 200 | 7535.76 / 4777.9 / 5165.86 | 5826.51 | 613 / 483.37 / 593.31 | 563.23 |
| `/register` | 200 | 8110.72 / 3425.23 / 5140.88 | 5558.94 | 666.14 / 365.28 / 258.54 | 429.99 |
| `/dashboard` | 200 | 9995.33 / 8421.4 / 4933.3 | 7783.34 | 634.89 / 87.65 / 85.12 | 269.22 |
| `/dashboard/pelanggan` | 200 | 5135.44 / 5221.85 / 6427.92 | 5595.07 | 570.95 / 84.58 / 98.87 | 251.47 |
| `/dashboard/pesan-servis` | 404 | 3756.73 / 3685.09 / 3528.11 | 3656.64 | 36.06 / 27.09 / 19.43 | 27.53 |
| `/dashboard/pesanan` | 404 | 8002.44 / 3206.37 / 2299.15 | 4502.65 | 21.74 / 15.41 / 42.2 | 26.45 |
| `/dashboard/pelanggan/pesan-servis` | 200 | 15593.49 / 10742.98 / 12283.04 | 12873.17 | 671.45 / 80.99 / 112.14 | 288.19 |
| `/dashboard/pelanggan/pesanan` | 200 | 19957.39 / 6360.38 / 7177.63 | 11165.13 | 585.52 / 788.35 / 559.1 | 644.32 |

Total HTTP (urutan sampel sama):

| Path | Baseline total | Linux total |
|---|---|---|
| `/` | 11616.3 / 11650.78 / 4106.61 | 779.93 / 1043.24 / 1201.16 |
| `/login` | 7535.86 / 4778.29 / 5166.23 | 613.26 / 483.62 / 593.61 |
| `/register` | 8111.05 / 3425.61 / 5141.25 | 666.43 / 365.57 / 258.77 |
| `/dashboard` | 9996.35 / 8422.03 / 4934.31 | 635.28 / 88.13 / 85.73 |
| `/dashboard/pelanggan` | 5136.44 / 5222.27 / 6428.74 | 571.5 / 84.89 / 99.84 |
| `/dashboard/pesan-servis` | 3756.92 / 3685.26 / 3528.33 | 36.22 / 27.47 / 19.68 |
| `/dashboard/pesanan` | 8002.87 / 3206.49 / 2299.18 | 21.93 / 15.71 / 42.44 |
| `/dashboard/pelanggan/pesan-servis` | 15593.71 / 10743.4 / 12284.63 | 671.96 / 81.71 / 112.82 |
| `/dashboard/pelanggan/pesanan` | 19957.73 / 6360.81 / 7178.1 | 586.14 / 788.68 / 559.56 |

## Profil PHP, database, dan session

| Fase CLI | Windows mount | Salinan Linux |
|---|---:|---:|
| Autoload | 1607.54 | 37.67 |
| Bootstrap | 6298.41 | 166.27 |
| DB connect | 49.39 | 4.14 |
| Session start/save/delete | 31.91 | 25.22 |
| Controller/view construction | 1952.49 | 75.44 |
| Blade render | 2015.74 | 154.72 |
| Query count | 25 | 25 |
| Total query | 69.03 | 51.66 |
| Total CLI | 13831.39 | 508.31 |

Profil kernel per route pada mount, CLI OPcache nonaktif, sebelum cache Laravel; setup pelanggan/bootstrap dikeluarkan dari hitungan query berikut:

| Path | Autoload | Bootstrap | Kernel handle | Query count | Query ms |
|---|---:|---:|---:|---:|---:|
| /dashboard | 972.90 | 10570.87 | 12107.53 | 22 | 27.32 |
| /dashboard/pelanggan | 879.09 | 5714.36 | 6560.70 | 23 | 1908.82 |
| /dashboard/pelanggan/pesan-servis | 1252.91 | 6061.10 | 7324.16 | 24 | 28.63 |
| /dashboard/pelanggan/pesanan | 1066.84 | 5995.67 | 5873.78 | 32 | 37.48 |

Ada outlier query 1908.82 ms pada satu profil alias; tidak diabaikan. Pengukuran lain puluhan ms dan salinan Linux dengan DB sama cepat, sehingga tidak ada alasan mengubah query/session driver. Query count profil mencakup middleware/session, berbeda dari pengujian controller saja.

Artisan --version, termasuk overhead Docker/PowerShell: mount **8902 ms**, Linux **1171 ms**. Ini bukan waktu PHP murni; dijalankan saat cache benchmark masih dipersiapkan.

## Loader dan navigasi

- Sebelum: gambar critical termasuk fetchpriority=high bisa menahan hingga 900 ms + fade 250 ms; klik internal timer 60 ms.
- Sesudah: image wait 0 ms, langsung reveal/fade saat DOM siap; fade 180 ms, reduced motion langsung hide; klik timer 0 ms (penjadwalan browser bukan jaminan hard realtime).
- Tidak ada minimum durasi palsu. Safety 8 detik tetap merupakan batas pemulihan ketika navigasi/script gagal, bukan penantian normal.
- Valid submit tetap ditangani tanpa menonaktifkan submitter name/value. Invalid/custom form, link external/download/modifier/fragment tetap aman.
- pageshow biasa membersihkan preloader; bfcache selalu membersihkan overlay/session UI. pageshow biasa tidak menyembunyikan loader request aktif yang baru dimulai.
- Lottie memakai satu instance per root, pause/resume, async, dan tidak menghalangi dismissal meski library terlambat atau hilang.
- 38 JS tests mencakup timer, gambar tidak resolve, Lottie terlambat, navigasi, forms, reduced motion, dan bfcache; bukan pengganti pemeriksaan pixel di browser.

## PHP-FPM, startup, dan autoload

- PHP 8.2.33; OPcache enable=1, enable_cli=0, validate_timestamps=1, revalidate_freq=2, memory_consumption=128 MB, max_accelerated_files=10000.
- realpath_cache_size=4096K, realpath_cache_ttl=120; Xdebug absent, debug build=no. APP_DEBUG tetap true.
- Pool default dynamic: max_children=5, start_servers=2, min_spare_servers=1, max_spare_servers=3. Tidak menambah worker untuk menutupi filesystem lambat.
- Startup lama menjalankan composer install, key generation bila kosong, config:clear, migrate --force, db:seed --force, lalu php-fpm. Itu berjalan setiap startup, **bukan setiap request**.
- Compose sekarang langsung php-fpm; setup/dependency/migration/seeder dipindahkan menjadi perintah manual di README. Healthcheck memeriksa listener 9000 dan web menunggu app healthy. Ini memverifikasi listener, bukan kecepatan Laravel/DB.
- Composer sudah optimize-autoloader=true. dump-autoload -o --no-scripts selesai; classmap tetap **6549** entri sebelum/sesudah. Tidak ada peningkatan cakupan classmap yang bisa diklaim. Regenerasi di Windows mount sendiri memakan beberapa menit; tidak cocok untuk startup normal.

## Asset, peta, logging

Nginx static location sudah memakai try_files =404 untuk CSS/JS/images/JSON/font; file hilang tidak dilempar ke Laravel. ETag dan versioned cache policy tetap. Pengukuran host ke localhost, satu sampel per asset:

| Asset | Status | TTFB | Total |
|---|---:|---:|---:|
| CSS loader | 200 | 41.23 | 43.77 |
| JS loader | 200 | 53.39 | 54.12 |
| Wrench.json | 200 | 35.87 | 37.34 |
| lottie.min.js | 200 | 250.06 | 258.04 |
| dashboard hero | 200 | 14.59 | 60.09 |
| Leaflet production JS | 200 | 143.60 | 147.34 |
| favicon SVG | 200 | 58.84 | 76.17 |

Brand SVG terbundel lokal; dashboard icon inline dibaca dari resource lokal, tidak memanggil API. Leaflet entry hanya pada booking/profil/detail peta; import Leaflet dinamis. Landing/dashboard biasa tidak memuatnya. Nominatim dipanggil saat dibutuhkan oleh interaksi pemilihan titik, bukan otomatis saat load. Tes existing primary-location/no-geocoding-on-load lulus.

Session driver database dipertahankan. Logging stack/single normal, direktori log sekitar 872 KB; tidak ditemukan enableQueryLog/DB::listen berat pada app runtime. Listener query hanya ada pada tool CLI audit.

## Pengujian

- Laravel: **87 tests, 1010 assertions, lulus**. Run pertama gagal satu tes pembatasan geocoding karena jendela realtime 1.1 detik lewat pada host lambat. Tes sekarang memastikan gate sudah dibuat lalu memperpanjang gate khusus skenario uji; kode geocoding produksi tetap.
- JS: **38 tests, lulus**.
- Production build: Vite 7.3.6, **67 modules, sukses**, 8.56 detik untuk tahap Vite; aset Leaflet terpisah.
- PHP syntax tools audit lulus; git diff --check lulus; Compose config dan nginx -t lulus.
- npm dijalankan via npm.cmd karena execution policy PowerShell; JS runner membutuhkan izin subprocess di luar sandbox.
- Tidak ada commit/push.

## Langkah aman untuk project sekolah

Gunakan checkout aktif pada filesystem Linux WSL, buka lewat editor WSL, jalankan Compose dari folder Linux. Salin dan verifikasi dahulu; jangan hapus sumber Windows. Pertahankan project name servisa dan volume database, jangan down -v atau menyalakan dua stack bersamaan. Alternatif named volume vendor/generated views membutuhkan setup dependensi/sinkronisasi tambahan; tidak diterapkan diam-diam. Arsitektur nginx + PHP-FPM + MySQL dan data tetap.

Cache config/route hanya opsi benchmark atau konfigurasi stabil; lihat docker/performance-cache.sh enable|clear. Jangan mempertahankan cache config/route tanpa memahami bahwa perubahan .env/config/routes perlu clear/rebuild.

## Eksperimen cache Laravel (Windows mount)

config:cache, route:cache, view:cache semuanya berhasil. Putaran berikut dilakukan setelah Composer dan copy selesai, tanpa profil CLI/tests berat bersamaan. Autoload tetap 6549 kelas. Manfaat tidak konsisten: booking membaik, landing justru lebih lambat. Ini bukan jaminan cache menyelesaikan bottleneck filesystem.

| Path | TTFB cached (3 sampel) | Total cached (3 sampel) |
|---|---|---|
| `/` | 10116.14 / 9531.96 / 11050.96 | 10116.61 / 9532.41 / 11051.28 |
| `/login` | 4008.27 / 3648.38 / 5180.45 | 4008.4 / 3648.55 / 5180.58 |
| `/register` | 5503.02 / 5608.08 / 4746.26 | 5503.2 / 5608.49 / 4746.54 |
| `/dashboard` | 7912.07 / 6027.55 / 6175.24 | 7912.53 / 6028.23 / 6175.81 |
| `/dashboard/pelanggan` | 5037.95 / 4913.47 / 5565.79 | 5038.83 / 4914.22 / 5566.48 |
| `/dashboard/pesan-servis` | 3515.12 / 3508.84 / 3141.96 | 3515.46 / 3509.05 / 3142.2 |
| `/dashboard/pesanan` | 2873.78 / 2993.2 / 3078.71 | 2873.94 / 2993.22 / 3078.91 |
| `/dashboard/pelanggan/pesan-servis` | 4711.62 / 4923.97 / 4796.45 | 4712.01 / 4924.37 / 4796.7 |
| `/dashboard/pelanggan/pesanan` | 8370.8 / 7436.63 / 8224.62 | 8371.02 / 7436.85 / 8224.84 |

Setelah eksperimen, config:clear, route:clear, view:clear berhasil untuk memulihkan development. Tidak meninggalkan config/route cache yang menyembunyikan perubahan .env/routes. Generated views akan dibuat ulang normal oleh Laravel.

## Readiness dan keadaan runtime akhir

Startup baru sudah diterapkan dengan recreate app/web saja. FPM menjadi PID 1, log running dan ready pada detik yang sama (13:10:24 UTC). Recreate sampai seluruh layanan menunggu healthy: **19659 ms**, termasuk stop container lama dan interval healthcheck; bukan waktu boot PHP saja. Database tidak direstart, migration/seeder tidak dijalankan.

OPcache dan Xdebug dicek ulang setelah restart: setting tetap seperti di atas; autoload **880.23 ms** dibanding probe awal **871.33 ms**, classmap tetap 6549. Regenerasi optimized autoload tidak memberi manfaat terukur yang konsisten pada mount ini.

Listener Nginx audit sudah dihapus dan nginx -t lulus. Recreate app juga menghapus salinan /tmp dan pool FPM audit. Config/route cache tidak ada pada kondisi akhir; session/database driver tetap. Tidak ada migrasi filesystem aktif atau perubahan data aplikasi selain sesi audit sementara.

## HTTP sesudah perubahan pada aplikasi utama (development, cache normal)

Diambil setelah restart app/web, cache config/route/view sudah dibersihkan. Sampel pertama mencakup pemanasan worker/kompilasi view. Ini hasil akhir nyata pada mount Windows, bukan hasil salinan Linux.

| Path | Sebelum mean TTFB | Sesudah TTFB (3 sampel) | Sesudah mean TTFB | Sesudah total (3 sampel) |
|---|---:|---|---:|---|
| `/` | 9124.21 | 10971.56 / 8900.81 / 8199.68 | 9357.35 | 10971.83 / 8901.05 / 8200.12 |
| `/login` | 5826.51 | 3607.59 / 4016.64 / 7894.84 | 5173.02 | 3607.97 / 4016.82 / 7895 |
| `/register` | 5558.94 | 3973.8 / 3369.89 / 8221.72 | 5188.47 | 3973.89 / 3370.07 / 8221.87 |
| `/dashboard` | 7783.34 | 10306.67 / 5354.89 / 10342.45 | 8668.00 | 10307.08 / 5355.19 / 10342.91 |
| `/dashboard/pelanggan` | 5595.07 | 8891.58 / 4230.69 / 4274.19 | 5798.82 | 8891.94 / 4230.99 / 4274.63 |
| `/dashboard/pesan-servis` | 3656.64 | 3462.74 / 3106.01 / 3377.48 | 3315.41 | 3462.78 / 3106.1 / 3377.5 |
| `/dashboard/pesanan` | 4502.65 | 2670.5 / 203.46 / 6169.94 | 3014.63 | 2670.57 / 203.57 / 6170.12 |
| `/dashboard/pelanggan/pesan-servis` | 12873.17 | 6191.03 / 5867.63 / 10100.2 | 7386.29 | 6191.22 / 5868.38 / 10100.88 |
| `/dashboard/pelanggan/pesanan` | 11165.13 | 5644.31 / 3792.2 / 9792.12 | 6409.54 | 5644.83 / 3792.68 / 9792.34 |

**Target TTFB <1–2 detik belum tercapai pada aplikasi utama dengan mount Windows.** Jangan menafsirkan perbedaan mean sebagai seluruhnya akibat perubahan kode: variasi worker/filesystem besar dan restart mengosongkan OPcache. Hasil terbaik halaman nyata pada pembanding Linux: dashboard 85.12 ms, booking 80.99 ms; pada aplikasi utama akhir: login 3607.59 ms, register 3369.89 ms, dashboard 5354.89 ms. Loader 180 ms setelah DOM bukan total durasi navigasi; waktu HTML/asset sebelum DOM tetap dihitung pengguna.

## File yang diubah

Profil tambahan halaman publik setelah pengukuran HTTP akhir (CLI, tanpa cache config/route; query setup pelanggan tidak termasuk):

| Path | Status | Autoload ms | Bootstrap ms | Kernel ms | Query count | Query ms |
|---|---:|---:|---:|---:|---:|---:|
| / | 200 | 1083.03 | 6387.34 | 3104.76 | 2 | 2.11 |
| /login | 200 | 1164.10 | 5055.71 | 2940.35 | 2 | 2.37 |
| /register | 200 | 1339.46 | 5185.96 | 2129.01 | 2 | 1.63 |

Sekali lagi, bootstrap/filesystem dominan; angka kernel ini bukan waktu HTTP dan tidak boleh dijumlahkan dengan TTFB.

### Daftar perubahan

- public/js/servisa-loader.js — hapus penantian image, fade/reduced motion/pageshow/navigation.
- public/css/servisa-loader.css — fade 180 ms; tampilan lainnya tetap.
- compose.yaml — startup langsung FPM, healthcheck listener, dependency web healthy.
- README.md — setup manual, cache opt-in, dan workflow WSL.
- tests/servisa-loader.test.mjs — regresi loader dan fetch/navigation.
- tests/Feature/MechanicCallTest.php — stabilkan jendela throttle khusus tes pada host lambat.
- tools/performance-audit.php — tambah route, HTTP error handling, pool audit lokal, profil kernel/query.
- tools/runtime-audit.php — setting OPcache/Xdebug/classmap tanpa dump environment.
- docker/performance-check.sh — profil route yang dapat diulang.
- docker/performance-cache.sh — enable/clear cache benchmark secara eksplisit.
- docker/audit-native-fpm.conf — konfigurasi pool audit sementara, tidak masuk startup normal.
- docker/nginx/audit-native.conf.example — contoh listener HTTP internal untuk audit filesystem.
- docs/performance-audit-2026-09-13.md — laporan ini.

Generated vendor/autoload, compiled views, dan public/build tidak dikomit. Dockerfile, query/controller/auth/session driver, serta desain Blade tidak diubah.

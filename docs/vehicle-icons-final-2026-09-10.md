# Sistem icon dan brand kendaraan Servisa — 10 September 2026

## Pilihan dan sumber

Menggunakan **Iconify JSON, koleksi Simple Icons**, diambil melalui devDependency @iconify-json/simple-icons **1.2.95** (koleksi Simple Icons **16.30.0**). Tidak memasang runtime Iconify atau paket Simple Icons kedua. Hanya 18 logo terpilih (23.502 byte JSON) yang dipakai Laravel. Logo dirender sebagai SVG inline dari asset library lokal; tidak ada CDN, request per kendaraan, atau fetch per keypress. Lucide memakai setup SVG lokal existing dari lucide-static 0.468.0.

Referensi resmi: [Iconify icon data](https://iconify.design/docs/icons/icon-data.html), [koleksi Simple Icons](https://icon-sets.iconify.design/simple-icons/). Availability diverifikasi langsung terhadap icons.json paket terpasang. Notice sumber/lisensi dicatat di resources/data/VEHICLE-ICONS-NOTICE.md.

## Mapping brand final

| Merek | Iconify ID |
|---|---|
| Toyota | simple-icons:toyota |
| Honda | simple-icons:honda |
| Yamaha | simple-icons:yamahamotorcorporation |
| Tesla | simple-icons:tesla |
| Mitsubishi | simple-icons:mitsubishi |
| BMW | simple-icons:bmw |
| Mercedes-Benz | simple-icons:mercedes |
| Nissan | simple-icons:nissan |
| Hyundai | simple-icons:hyundai |
| Kia | simple-icons:kia |
| Suzuki | simple-icons:suzuki |
| Mazda | simple-icons:mazda |
| Ford | simple-icons:ford |
| Volkswagen | simple-icons:volkswagen |
| Audi | simple-icons:audi |
| Volvo | simple-icons:volvo |
| Chevrolet | simple-icons:chevrolet |
| Ducati | simple-icons:ducati |

Yamaha menggunakan perusahaan motor, bukan yamahacorporation (instrumen musik). Slug yamaha tidak tersedia sehingga tidak digunakan.

Fallback karena tidak tersedia di koleksi ini: Lexus, Daihatsu, Wuling, Isuzu, Kawasaki, Harley-Davidson. Brand lain yang belum dipetakan juga fallback. Alias harley davidson tetap dinormalisasi ke harley-davidson sebelum fallback.

Normalisasi terpusat: trim, lowercase, collapse whitespace; alias mercedes/mercedes benz/mercedes-benz, vw/volkswagen, mitsubishi motors/mitsubishi, yamaha motor/yamaha. Model tidak pernah menjadi input mapping; Avanza, Fortuner, Beat, Vario, NMAX dan Model 3 tetap teks model.

## Lucide jenis kendaraan

| Jenis | Icon |
|---|---|
| mobil | car-front |
| motor | bike |
| pickup | truck |
| van | bus-front |
| truck | truck |
| bus | bus |
| unknown | car-front |

Motorcycle tidak tersedia dalam versi Lucide project, sehingga motor memakai Bike sesuai fallback yang diminta. Seluruh SVG di atas diverifikasi tersedia. Mapping future-ready tidak mengubah enum database: form saat ini hanya menerima mobil/motor.

## Komponen dan integrasi

- resources/data/vehicle-icons-map.json: satu sumber mapping tipe, brand dan alias.
- resources/data/vehicle-brand-icons.json: subset SVG dari paket terpasang; generated, bukan gambar manual.
- app/Support/VehicleIcons.php: normalisasi, lookup, pemeriksaan asset dan fallback.
- x-vehicle-icon: icon jenis, size opsional, class dan aria attributes.
- x-vehicle-brand-logo: logo brand atau fallback Lucide sesuai jenis; size opsional, class, aria attributes; currentColor dan preserveAspectRatio. Default decorative karena nama kendaraan selalu ditampilkan sebagai teks.
- tools/build-vehicle-icons.mjs: regenerate subset dan copy SVG jenis yang tersedia; gagal jika mapping memakai slug tidak tersedia. npm run icons:build dan prebuild memanggil script ini.

Tidak ada runtime request yang bisa meninggalkan area logo kosong. Jika registry/logo lokal hilang, helper menghasilkan Lucide; preview mempertahankan fallback sesuai tipe. Asset server-side sudah ada sebelum JS berjalan, sehingga mematikan JS tidak menghilangkan logo awal.

Dashboard: badge teks merek diganti logo, secondary icon mengikuti jenis. Icon jenis pesanan aktif dan riwayat juga memakai komponen bersama. Service hanya menambahkan jenis_kendaraan yang sudah eager-loaded ke data presentasi; filter, query, payment logic, service logic, timeline dan sumber data tidak diubah.

Kendaraan Saya sebelumnya placeholder. Kini GET route existing menampilkan daftar DB milik user login (10 per halaman), logo, model, plat, tahun, warna, jenis dan link Edit. Shell/sidebar/card existing digunakan; tidak ada redesign halaman lain.

Form tambah/edit sebelumnya belum ada. Ditambahkan form sederhana pada halaman yang sama, dengan radio Mobil/Motor, merek, model, plat, tahun, warna. GET ?edit=id membaca record milik user; POST /dashboard/pelanggan/kendaraan dan PATCH /dashboard/pelanggan/kendaraan/{kendaraan} menulis hanya field kendaraan tervalidasi. Route existing tidak diganti, auth tetap sama. ID pemilik dari request diabaikan; kendaraan user lain tidak bisa dibaca untuk edit atau diupdate. Plat dinormalisasi uppercase dan unique dengan pengecualian ID sendiri. Jenis divalidasi sesuai enum current DB.

public/js/vehicle-form.js memakai mapping JSON yang sama dan template komponen dari server. Preview awal mengikuti merk/type existing; input brand mengganti logo, radio jenis mengganti type/fallback. Tidak menyentuh model atau reset field. Tidak ada network API; perubahan sinkron hanya mengganti satu fragment SVG lokal dan textContent. Unknown/missing logo tetap memperlihatkan tipe dan teks merek.

## Verifikasi DB real

Audit read-only tools/audit-vehicle-icons.php merender dashboard dan Kendaraan Saya ketiga pelanggan, membaca elemen article kendaraan (bukan template preview) dan membandingkan dengan record DB.

| Data DB | Logo HTML di kedua halaman | Lucide |
|---|---|---|
| Honda Brio — BP 5678 AA | simple-icons:honda | car-front |
| Toyota Avanza — BP 1234 HH | simple-icons:toyota | car-front |
| Yamaha NMAX — BP 7788 NM | simple-icons:yamahamotorcorporation | bike |
| Mitsubishi Xpander — BP 2468 XY | simple-icons:mitsubishi | car-front |
| Toyota Innova — BP 9988 IN | simple-icons:toyota | car-front |
| Honda Vario — BP 3344 VR | simple-icons:honda | bike |
| Brand Tidak Ada (render komponen, tanpa insert DB) | fallback | bike untuk motor |

Snapshot semua tabel bisnis sebelum/sesudah audit identik. Tidak ada reseed, migration/schema change, atau field icon/logo di DB. Seluruh merk/model kendaraan tersimpan dan dibaca dari kendaraan; form hanya mengubahnya atas submit pelanggan.

Browser runtime tidak menyediakan browser pada sesi ini. Karena itu pemeriksaan screenshot/pixel layout dan interaksi browser langsung belum terverifikasi. Bukti di atas adalah render HTML server-side dari DB real, pengujian HTTP Laravel, serta JS tests preview, bukan klaim inspeksi visual Browser.

## Test/build

- Seluruh Laravel: **51 passed / 634 assertions**.
- Seluruh JavaScript: **20 passed** (16 existing + 4 preview).
- **npm run build berhasil**, termasuk generate icon subset dan Vite build.
- Pint dan git diff --check lulus.

Test baru mencakup semua mapping tipe; seluruh 18 logo; aliases/case-insensitive; fallback unsupported; model tidak menjadi brand; logo dan tipe dari DB pada dashboard/list/edit; perubahan brand; penyimpanan tambah/edit, kepemilikan, plat unique, enum DB, dan tidak ada kolom icon. JS menguji initial edit values, pergantian logo/alias, pergantian tipe, fallback unknown/missing asset, model bukan brand, serta teks input tidak dijalankan sebagai HTML.

```sh
npm run icons:build
npm run build
docker compose exec -T -e APP_ENV=testing -e DB_CONNECTION=sqlite -e DB_DATABASE=:memory: -e DB_URL= -e SESSION_DRIVER=array -e CACHE_STORE=array app php artisan test
node --test --test-isolation=none tests/servisa-loader.test.mjs tests/customer-how-it-works.test.mjs tests/vehicle-form.test.mjs
docker compose exec -T app php tools/audit-vehicle-icons.php
```

## File pekerjaan ini

Ditambah: VehicleIcons helper, CustomerVehicleController, dua komponen Blade, customer/vehicles.blade.php, vehicle-form.js, VehicleIconsTest.php, vehicle-form.test.mjs, build/audit tools, mapping/subset/notice JSON/Markdown, serta empat SVG Lucide yang belum ada (bike, truck, bus, bus-front).

Diubah: CustomerDashboardController untuk section kendaraan, CustomerDashboardData untuk proyeksi jenis saja, dashboard Blade, CSS icon/form yang scoped, routes/web.php untuk dua endpoint baru, package.json/package-lock.json. Cache route diregenerasi agar endpoint baru dikenali; tidak ada restart/reseed container.

Perubahan audit profil yang sudah ada sebelum tugas ini dipertahankan. Tidak ada perubahan landing, login/register, auth, loader, timeline, data seed, schema users, payment/service logic, commit atau push.

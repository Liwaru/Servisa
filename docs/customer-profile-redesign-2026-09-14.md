# Redesign profil pelanggan Servisa ? 14 September 2026

## Halaman dan struktur

URL tetap `/dashboard/pelanggan/profil`, middleware serta endpoint penyimpanan existing tetap. Controller hanya memilih view `customer.profile` khusus profil. Layout `layouts.customer`, sidebar, topbar, navigasi, dan background dashboard tidak diedit.

Urutan halaman:

1. Breadcrumb ringan Beranda / Profil.
2. Judul **Profil Saya** dan subtitle pengelolaan informasi pribadi/lokasi.
3. Header card dengan avatar besar, nama real, @username, badge role/status, dan Edit Profil.
4. Dua card **Informasi Pribadi** dan **Informasi Akun**.
5. Panel edit inline yang dapat dibuka/ditutup.
6. Card **Lokasi Utama** yang menyatu dengan grid halaman.

Placeholder profil lama, avatar kecil terpisah, list teks polos, serta tombol besar Kembali ke Beranda di halaman profil telah dihapus. Halaman placeholder untuk section lain tetap memakai view existing.

## Header dan information cards

Avatar 96px pada desktop, 84px pada mobile, lingkaran dengan latar/border soft blue. Foto berasal dari accessor foto profil existing dan endpoint privat pemilik; tanpa foto memakai initial display_name. Nama menggunakan nama_lengkap dengan fallback username.

Informasi Pribadi: nama lengkap, nomor HP, email, alamat. Label kecil dengan value tegas, icon Lucide, dan pembungkus teks panjang. Informasi Akun: username, role dari level user, status akun dari DB, serta created_at yang diformat tanggal Indonesia dalam zona Asia/Jakarta. created_at null memakai `-`. Field pribadi kosong memakai `Belum diisi`.

Badge aktif hijau lembut; status lain memakai badge warna amber dan teks status DB, tidak dipaksa menjadi Aktif. Role tampil sebagai pill blue kecil. Tidak ada nama/email/alamat/username/status dummy.

Delapan SVG yang belum ada di folder resource disalin dari `lucide-static` existing beserta license header: user-round, phone, mail, at-sign, shield-check, pencil, camera, check. Sistem vehicle logo, generator logo, dan komponen icon existing tidak diubah.

## Edit profil dan foto

Tombol Edit Profil membuka panel inline native details dan memfokuskan nama lengkap. Panel tetap dapat dibuka melalui summary native. Form POST multipart memakai method override PATCH ke route `dashboard.pelanggan.profile.update`, dengan CSRF.

Field yang ditampilkan hanya nama_lengkap, no_hp, email, alamat, foto_profil. Tidak ada input username, role/level, status_akun, id_user, atau password. Backend validasi, otorisasi pemilik, penyimpanan foto, dan whitelist field existing tidak diubah.

Simpan Perubahan memakai submit normal; Batal mereset form lokal, menutup panel, dan mengembalikan fokus. Input lama dipertahankan saat validasi gagal, panel dibuka kembali, error ditampilkan dekat field dengan aria-describedby/aria-invalid. Flash sukses tetap **Profil berhasil diperbarui.**

Foto mendukung JPG/JPEG/PNG/WebP dan batas 2 MB sesuai backend. Preview memakai object URL lokal; tidak mengirim foto sampai submit. URL preview dilepas saat file diganti, Batal, dan pagehide. File salah format/terlalu besar/tidak terbaca menampilkan error lokal dan tidak boleh disubmit. Validasi backend tetap menjadi otoritas akhir; preview bukan jaminan file diterima server.

## Lokasi utama

Alamat, detail_alamat, latitude, longitude semuanya dari user DB. Tanpa koordinat/alamat lengkap: empty state compact dan Atur Lokasi; tidak membuat peta ringkas kosong yang terlihat. Template map bersifat inert sampai lokasi berhasil disimpan.

Dengan lokasi: alamat/patokan, mini map read-only 250px desktop / 240px mobile, dan Ubah Lokasi. Editor existing `customer.partials.location-picker` dipakai dengan opsi tampilan compact khusus profil. Editor disembunyikan sampai diminta; booking tetap memakai tampilan dan perilaku existing.

JS picker/Nominatim, CallLocationService, geolocation, aturan radius, dan pricing tidak diedit. Tambahan helper read-only hanya memakai adapter Leaflet existing, menyimpan satu instance per map, dan memperbarui pin setelah penyimpanan lokasi berhasil. Tidak melakukan geocoding tambahan atau menulis biaya.

Ringkasan lokasi dan alamat pribadi diperbarui hanya ketika picker existing mengonfirmasi PATCH sukses. Save gagal tidak mengubah ringkasan. Peta direfresh/dibuat melalui adapter read-only; editor ditutup setelah sukses. Draft alamat yang sedang diedit di form pribadi tidak ditimpa oleh save lokasi. Error/input lama form profil tidak bocor ke editor lokasi.

## Responsive dan visual

CSS di-scope pada `.profile-page`. Desktop memakai header horizontal dan grid informasi dua kolom; di bawah 720px card menjadi satu kolom, header wrap, tombol utama melebar, dan tombol form tersusun vertikal. Card berwarna putih dengan border soft, radius 20px, shadow ringan, padding 28px desktop / 22px mobile, serta gap 20?24px. Teks panjang dapat wrap dan grid memakai min-width:0 untuk mencegah overflow.

Browser runtime dicoba, tetapi tidak tersedia. Karena itu screenshot, pemeriksaan pixel desktop/mobile, gesture, serta console browser belum terverifikasi secara langsung. Struktur Blade/DOM hasil render, responsive CSS, dan interaksi JS diuji secara terpisah; tidak diklaim sebagai pemeriksaan visual browser.

## Hasil pengujian

- **Laravel full suite: 130 tests, 1336 assertions, PASS**, 58.605 detik. Termasuk seluruh tests admin, booking, profil, lokasi, dan upload existing; tambahan 8 test UI profil.
- **JS full suite: 48 tests, PASS**. Tambahan 10 test mencakup validasi/preview foto, Batal/fokus, cleanup object URL, refleksi lokasi sukses/gagal, draft alamat, dan reuse/race read-only map.
- Setelah melengkapi 8 SVG Lucide, test UI profil dijalankan lagi dengan assertion icon aktual: **8 tests, 94 assertions, PASS**.
- **Production build: PASS**, Vite 7.3.6, 68 modules, 19.45 detik tahap Vite. Chunk lokasi `location-map-DYs59Pmx.js`; CSS/JS profil lokal dilayani langsung seperti asset existing.
- PHP syntax tool verifikasi dan `git diff --check` lulus.
- Test keamanan existing tetap membuktikan update hanya user sendiri, field auth tidak dapat diubah, uniqueness valid, dan upload tersimpan/diganti/diakses sesuai pemilik. Test upload baru juga menolak file di atas 2 MB.

## Verifikasi akun pelanggan real

Tool CLI `tools/verify-customer-profile-page.php` membaca akun pelanggan aktif existing dan memakai sesi audit sementara. Hanya GET, tanpa submit/update profil/lokasi.

- `/dashboard/pelanggan/profil`: **HTTP 200**.
- Field nama/username/no_hp/email/alamat yang terisi cocok dengan DB.
- Akun yang diperiksa belum memiliki foto/lokasi utama: fallback avatar dan Atur Lokasi sesuai state DB.
- Header, info cards, panel edit/upload, section lokasi, dan hilangnya placeholder lama terkonfirmasi pada respons HTML.
- CSS profil, JS profil, dan production location-map JS: **HTTP 200**.
- Snapshot atribut user sebelum/sesudah sama; sesi audit dihapus.
- Kasus foto/lokasi tersimpan diverifikasi pada test terisolasi, bukan dengan mengubah akun baseline untuk screenshot.

## File yang diubah untuk tugas profil

- `app/Http/Controllers/CustomerDashboardController.php`: pemilihan view profil khusus.
- `resources/views/customer/profile.blade.php`: struktur profil, informasi, edit dan ringkasan lokasi.
- `resources/views/customer/section.blade.php`: hapus cabang placeholder profil lama.
- `resources/views/customer/partials/profile-mini-map.blade.php`: markup mini map read-only.
- `resources/views/customer/partials/location-picker.blade.php`: opsi presentasi compact dan isolasi old input/error profil.
- `public/css/customer-profile.css`: styling profil yang terpisah dari layout global.
- `public/js/customer-profile.js`: buka/Batal panel, preview foto, refleksi save lokasi.
- `public/js/readonly-location-map.js`: reuse instance peta read-only dan refresh pin.
- `resources/js/location-map.js`: integrasi renderer read-only existing dengan event refresh UI.
- `resources/icons/lucide/{user-round,phone,mail,at-sign,shield-check,pencil,camera,check}.svg`: aset dari paket Lucide existing.
- `tests/Feature/CustomerProfilePageTest.php`.
- `tests/customer-profile.test.mjs`.
- `tools/verify-customer-profile-page.php`.
- `docs/customer-profile-redesign-2026-09-14.md`.

Tidak ada perubahan schema, business logic, role mapping, layout/sidebar/topbar, booking/payment, vehicle logo system, atau loader dalam tugas ini. Perubahan dari tugas admin/performa sebelumnya yang masih ada di workspace dipertahankan. Tidak reseed database baseline, tidak commit, tidak push. Seeder yang merupakan bagian tests existing berjalan hanya pada database test terisolasi.

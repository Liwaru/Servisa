# Finalisasi Midtrans Sandbox dan status sparepart — 14 September 2026

## Lingkup

Penutupan integrasi yang sudah diimplementasikan. Tidak ada redesign, fitur baru, reseed, truncate, migrate:fresh, commit, push, atau perubahan `.env`. Catatan pembayaran simulasi pada laporan pelanggan sebelumnya adalah kondisi historis; alur elektronik aktif kini memakai Midtrans Sandbox.

Sparepart tetap ditampilkan dari rincian servis pada detail mekanik/pelanggan. Finishing ini tidak mengubah UI, stok, harga, atau workflow sparepart. Tidak dibuat halaman konfirmasi cash/admin baru; admin menampilkan rincian pembayaran pada detail pesanan dan cash tetap pending.

## Arsitektur yang ditutup

- Laravel HTTP client memanggil Snap Sandbox menggunakan Basic Auth Server Key di backend. Tidak menambah SDK atau endpoint production. Konfigurasi production ditolak.
- POST `/dashboard/pelanggan/pembayaran/{servis}/snap`: pemilik servis yang selesai dan belum lunas; nominal dihitung server, bukan request browser. Payload memakai data pelanggan sebenarnya dan tidak membatasi daftar metode pembayaran Snap secara lokal.
- Item menggunakan subtotal per baris dengan quantity 1, jumlah unit dicantumkan pada nama. Total wajib positif dan Rupiah utuh; selisih pembulatan kecil direkonsiliasi, rincian yang tidak cocok ditolak. Nilai DB tidak ditulis ulang untuk pembulatan.
- Token aktif hanya digunakan ulang bila nominal tetap cocok. Setiap retry setelah kegagalan definitif memiliki order ID/attempt baru; satu record pembayaran final per servis tetap dipertahankan. Pembuatan token dengan hasil jaringan ambigu tetap pending/unknown dan memblokir charge ulang atau pindah cash sampai direkonsiliasi.
- Callback Snap frontend hanya menampilkan pesan/navigasi. Tidak menandai pembayaran berhasil.
- POST publik `/payments/midtrans/notification`: pengecualian CSRF khusus endpoint ini, validasi signature SHA-512 dengan pembandingan aman, lalu selalu Get Status API. Order ID, identitas transaksi, serta nominal attempt/header/servis diverifikasi. Payload yang disimpan dibatasi metadata yang diperlukan.
- POST milik pelanggan `/dashboard/pelanggan/pembayaran/{servis}/refresh`: mengambil status langsung dari gateway. Status 404 sebelum pilihan metode tetap pending.
- Settlement atau capture dengan fraud accept menjadi berhasil; pending/challenge tetap menunggu; deny/cancel/expire/failure menjadi gagal. Notifikasi berulang idempotent; sukses tidak diturunkan menjadi pending/gagal.
- Pembayaran terverifikasi mengisi tanggal bayar, menyelesaikan servis yang pekerjaannya selesai, menambahkan timeline dan notifikasi. Invoice Midtrans memerlukan `verified_at`; invoice historis non-Midtrans yang sudah lunas tetap kompatibel.

## Migration dan schema aktual

Migration `2026_09_14_000003_add_midtrans_payment_attempts` berhasil diterapkan pada MySQL Docker pada pekerjaan sebelumnya. Pemanggilan final `docker compose exec -T app php artisan migrate` menghasilkan **Nothing to migrate**.

Audit metadata schema langsung berhasil:

- `pembayaran`: 16 kolom; metode varchar(40), channel varchar(80), metadata Midtrans dan verified_at tersedia. Unique `id_servis` dan unique nullable `midtrans_order_id` tetap ada.
- `midtrans_payment_attempts`: 17 kolom, termasuk nominal decimal(12,2), status/creation_state, token, metadata, verified_at/paid_at. Unique order ID, index pembayaran+id, dan foreign key ke pembayaran dengan cascade tersedia.
- Perintah `artisan db:table` terhambat formatter yang membutuhkan ekstensi intl; verifikasi diselesaikan lewat `tools/midtrans-schema-audit.php` tanpa mengubah container/aplikasi.

Docker Desktop sempat mati; instalasi pengguna dijalankan kembali. Container app/db sehat dan web aktif pada port 8000.

## Pengujian final

| Pemeriksaan | Hasil |
| --- | --- |
| Laravel seluruh suite, termasuk guard nominal reuse/identitas gateway terakhir | **198 tests, 1874 assertions PASS**, 58,607 detik |
| JavaScript seluruh suite pada run terakhir | **55 tests PASS**, tanpa gagal/skip |
| Production build pada run terakhir | **PASS**, Vite 7.3.6, 68 modules, 2,13 detik |

Suite Laravel memakai SQLite in-memory dan cache/session testing terisolasi; Midtrans memakai mock HTTP, tanpa request gateway nyata. JS/build yang sudah green tidak diulang. Perubahan finishing sesudah suite hanya helper audit dan laporan, bukan implementasi aplikasi.

## HTTP dan baseline DB final

Audit `tools/verify-customer-account.php --run` pada nginx/FPM/MySQL Docker **PASS**:

| Request/perilaku | Hasil |
| --- | --- |
| Customer payment page | 200 |
| Customer payment detail | 200 |
| Invoice belum lunas | 404 |
| Payment detail/invoice milik akun lain | 404 |
| Endpoint elektronik lokal lama dengan channel QRIS | 422 |
| Snap tanpa konfigurasi | 503; pesan konfigurasi diverifikasi |
| Cash | 302; servis tetap belum_dibayar |
| Admin detail pesanan dengan pembayaran cash | 200 |
| Dashboard, riwayat, notifikasi, profil, pesanan pelanggan | 200 |
| Buka/read-all notifikasi | 302 |

Tidak ada 500/502. TTFB audit sekitar 108–8652 ms; ini bukan klaim performa produksi. Invoice sukses terverifikasi dicakup automated mock tests; tidak dibuat transaksi sukses palsu pada database runtime. Detail mekanik/sparepart tidak disentuh pada revisi Midtrans/finishing sehingga HTTP mekanik tidak diulang; hasil audit sebelumnya tercatat di laporan workflow mekanik.

Fixture audit: 3 pengguna, 1 kendaraan, 3 servis/detail/timeline, 1 pembayaran cash, 5 notifikasi. Cleanup `fixtures_removed=true`; tidak ada payment attempt dibuat. Sequence ID dapat maju karena fixture sementara.

| Tabel | Sebelum audit | Setelah cleanup |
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

## Konfigurasi dan audit source

Readiness Docker: `sandbox_only=true`, `server_key_configured=false`, `client_key_configured=false`, `ready=false`.

`.env.example` berisi `MIDTRANS_IS_PRODUCTION=false` serta placeholder kosong `MIDTRANS_SERVER_KEY`, `MIDTRANS_CLIENT_KEY`, dan `MIDTRANS_MERCHANT_ID`. `.env` tidak diubah dan tetap diabaikan Git. Referensi Server Key hanya berada pada konfigurasi/backend; pencarian frontend dan pola key Midtrans pada source tracked tidak menemukan key. Client Key memang diperlukan Snap apabila konfigurasi tersedia.

Endpoint pembayaran lokal menerima cash saja, tetap menunggu tanpa tanggal bayar. QR demo lama sudah dihapus dan tidak memiliki referensi aktif. Tidak ada tombol/callback frontend yang langsung mengubah status menjadi berhasil. Flag historis `is_simulation` tetap dipertahankan untuk kompatibilitas arsip.

## Batas verifikasi dan konfigurasi berikutnya

**Kredensial sandbox belum tersedia; transaksi Midtrans nyata belum diuji.** Tidak dilakukan transaksi internet, webhook palsu pada DB runtime, atau perubahan `.env`. Uji mock tidak membuktikan koneksi merchant, metode yang diaktifkan, popup Snap aktual, atau delivery webhook internet.

Setelah pengelola menyediakan key sandbox, konfigurasi merchant dapat dilakukan terpisah: notification URL harus HTTPS publik menuju endpoint notification. Localhost Docker tidak dapat menerima callback langsung; gunakan URL tunnel yang disetujui atau lingkungan publik. Tombol Cek Status memakai API backend dan tidak membutuhkan callback masuk. Tidak ada tunnel dibuat dalam pekerjaan ini.

Pengujian sandbox manual nantinya: buka tagihan yang layak, pilih metode di Snap, gunakan simulator resmi sesuai metode, lalu periksa status terverifikasi, timeline, notifikasi, invoice, dan retry. Jangan gunakan pembayaran uang nyata. Refund/status di luar pemetaan perlu rekonsiliasi tersendiri; bukan fitur finishing ini.

Referensi resmi: [Snap backend](https://docs.midtrans.com/reference/backend-integration), [Snap frontend](https://docs.midtrans.com/docs/snap-snap-integration-guide), [Webhook](https://docs.midtrans.com/docs/https-notification-webhooks), [Get Status](https://docs.midtrans.com/reference/get-transaction-status), [Pengujian sandbox](https://docs.midtrans.com/docs/testing-payment-on-sandbox).

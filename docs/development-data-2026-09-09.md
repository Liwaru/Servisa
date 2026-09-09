# Servisa development data — 9 September 2026

Seeder: `database/seeders/ServisaDevelopmentDataSeeder.php`.

Run manually (not registered in DatabaseSeeder, so container startup does not reset development orders):

```sh
docker compose exec -T app php artisan db:seed --class=ServisaDevelopmentDataSeeder
```

The seeder runs only in local/testing, uses one transaction, preserves existing users/catalogs, and skips existing service codes with their entire graph. It never truncates or deletes rows. Existing vehicle plate ownership conflicts abort the transaction. Missing catalog entries also roll back the transaction. Run serially; concurrent seeder execution is not supported.

Roles confirmed from AuthController and DatabaseSeeder: pelanggan=1, mekanik=2, admin=3, pemilik=4.
Reused users: pelanggan (12), mekanik (13), admin (14). Pemilik (15) preserved.
Added: dev_pelanggan_1 (16), dev_pelanggan_2 (17), dev_mekanik_1 (18), dev_mekanik_2 (19).
New development accounts use password `ServisaDev!2026`, stored through Hash::make(). Existing credentials are untouched.

| Table | Before | After |
|---|---:|---:|
| users | 4 | 8 |
| kendaraan | 0 | 6 |
| layanan | 14 | 14 |
| sparepart | 15 | 15 |
| servis | 0 | 8 |
| detail_servis | 0 | 13 |
| pembayaran | 0 | 4 |
| penugasan_mekanik | 0 | 6 |
| riwayat_status | 0 | 39 |

Dates range from 22 August through 12 September 2026. Future appointments have booking/assignment history on 9 September. Workshop orders omit travel statuses. Unperformed work is marked as an estimate; the cancelled order retains an estimate without payment or assignment. `tanggal_selesai` on servis is filled only for `selesai`; mechanical assignment completion is recorded for both `selesai_servis` and `selesai`.

| Code | Customer | Vehicle | Mechanic | Service status | Total IDR | Payment status | Method/channel |
|---|---|---|---|---|---:|---|---|
| SV-20260909-001 | pelanggan | Avanza BP 1234 HH | mekanik | menuju_lokasi | 150000 | belum_dibayar | — |
| SV-20260909-002 | pelanggan | Brio BP 5678 AA | mekanik | selesai | 460000 | sudah_dibayar | qris/qris |
| SV-20260909-003 | pelanggan | Avanza BP 1234 HH | — | dibatalkan | 100000 | belum_dibayar | — |
| SV-20260909-004 | dev_pelanggan_1 | Xpander BP 2468 XY | — | menunggu | 200000 | belum_dibayar | — |
| SV-20260909-005 | dev_pelanggan_1 | NMAX BP 7788 NM | dev_mekanik_1 | dalam_perbaikan | 220000 | belum_dibayar | cash/cash (menunggu) |
| SV-20260909-006 | dev_pelanggan_2 | Vario BP 3344 VR | dev_mekanik_1 | selesai | 175000 | sudah_dibayar | e_wallet/gopay |
| SV-20260909-007 | dev_pelanggan_2 | Innova BP 9988 IN | dev_mekanik_2 | mekanik_ditugaskan | 175000 | belum_dibayar | — |
| SV-20260909-008 | dev_pelanggan_2 | Innova BP 9988 IN | dev_mekanik_2 | selesai_servis | 130000 | belum_dibayar | qris/qris (menunggu) |

Verification: `tools/verify-development-data.php` invokes the seeder twice and compares complete business-table snapshots. Existing users, catalogs and system tables were unchanged during seeding. Prices, vehicle compatibility, totals, payment states, assignment roles, and timeline checks passed. No FK or duplicate-key errors.

```sh
docker compose exec -T app php tools/verify-development-data.php
docker compose exec -T -e APP_ENV=testing -e DB_CONNECTION=sqlite -e DB_DATABASE=:memory: -e SESSION_DRIVER=array -e CACHE_STORE=array app php artisan test
node --test --test-isolation=none tests/servisa-loader.test.mjs tests/customer-how-it-works.test.mjs
```

Laravel: 21 passed, 208 assertions. JavaScript: 16 passed. Initial Laravel attempt inherited Docker APP_ENV=local and returned CSRF 419; explicit testing environment fixed execution without application changes. Node process isolation was disabled to avoid Windows sandbox child-process EPERM.
HTTP smoke checks: /, /login, /register each returned 200; no 500/502 on those requests.
PHP formatting passed through Pint for the three new PHP files.

No UI, auth, routes, dashboard integration, existing migrations or catalog seeder changes. No commit/push.

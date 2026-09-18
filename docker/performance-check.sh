#!/bin/sh
# Run explicitly inside app; no migrations, seeds, or cache mutations.
set -eu
php tools/runtime-audit.php
for path in / /login /register /dashboard /dashboard/pelanggan /dashboard/pelanggan/pesan-servis /dashboard/pelanggan/pesanan; do
    php tools/performance-audit.php route "$path"
done
